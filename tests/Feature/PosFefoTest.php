<?php

namespace Tests\Feature;

use App\Models\Lote;
use App\Models\Medicamento;
use App\Models\SolicitudVisacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PosFefoTest extends TestCase
{
    use RefreshDatabase;

    public function test_qf_accede_a_caja_y_conserva_su_bandeja(): void
    {
        $qf = $this->crearQf();
        $this->actingAs($qf)->get(route('pos.index'))->assertOk()
            ->assertSee('Terminal Caja POS')->assertSee('Visación Recetas ISP')->assertSee('Otro químico farmacéutico');
        $med = $this->crearMedicamentoControlado();
        $med->update(['es_controlado' => false, 'requiere_receta' => false]);
        $this->postJson('/pos/procesar-venta', [
            'medicamento_id' => $med->id, 'cantidad' => 1,
        ])->assertOk()->assertJson(['status' => 'success']);
        $this->assertDatabaseHas('ventas', ['user_id' => $qf->id, 'numero_caja' => $qf->cajaAsignada()]);
        $this->assertEquals(4, Lote::first()->stock_vitrina);
    }

    private function crearQf(): User
    {
        return User::create([
            'rut' => '11.111.111-1', 'name' => 'QF Caja',
            'email' => 'qf.caja@example.test', 'rol' => 'qf',
            'activo' => true, 'password' => Hash::make('test'),
        ]);
    }

    public function test_algoritmo_fefo_descuenta_primero_el_lote_mas_proximo_a_vencer(): void
    {
        $medicamento = Medicamento::create([
            'codigo_barra' => '780999111',
            'nombre_comercial' => 'Ibuprofeno 400mg',
            'principio_activo' => 'Ibuprofeno',
            'laboratorio' => 'Mintlab',
            'precio_unitario' => 2500,
            'requiere_receta' => false,
            'es_controlado' => false,
            'stock_minimo' => 10,
        ]);

        // Lote con vencimiento lejano (+18 meses)
        $loteLejano = Lote::create([
            'medicamento_id' => $medicamento->id,
            'numero_lote' => 'LOTE-2028',
            'fecha_elaboracion' => now()->subMonths(6)->format('Y-m-d'),
            'fecha_vencimiento' => now()->addMonths(18)->format('Y-m-d'),
            'stock_vitrina' => 10,
            'stock_bodega' => 20,
        ]);

        // Lote con vencimiento más próximo (+2 meses) -> Debe descontarse primero
        $loteProximo = Lote::create([
            'medicamento_id' => $medicamento->id,
            'numero_lote' => 'LOTE-2026',
            'fecha_elaboracion' => now()->subMonths(6)->format('Y-m-d'),
            'fecha_vencimiento' => now()->addMonths(2)->format('Y-m-d'),
            'stock_vitrina' => 5,
            'stock_bodega' => 0,
        ]);

        // Solicitamos 8 unidades: debe tomar 5 de LOTE-2026 y 3 de LOTE-2028
        $response = $this->postJson('/api/pos/procesar-venta', [
            'medicamento_id' => $medicamento->id,
            'cantidad' => 8,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'lotes_fefo' => [
                    ['lote' => 'LOTE-2026', 'cantidad' => 5],
                    ['lote' => 'LOTE-2028', 'cantidad' => 3],
                ],
            ]);

        $this->assertEquals(0, $loteProximo->fresh()->stock_vitrina);
        $this->assertEquals(7, $loteLejano->fresh()->stock_vitrina);
    }

    private function crearMedicamentoControlado(): Medicamento
    {
        $med = Medicamento::create([
            'codigo_barra' => '780999222',
            'nombre_comercial' => 'Clonazepam 2mg Test',
            'principio_activo' => 'Clonazepam',
            'laboratorio' => 'Saval',
            'precio_unitario' => 6490,
            'requiere_receta' => true,
            'es_controlado' => true,
            'stock_minimo' => 5,
        ]);

        Lote::create([
            'medicamento_id' => $med->id,
            'numero_lote' => 'LOTE-CTRL-1',
            'fecha_elaboracion' => '2025-01-01',
            'fecha_vencimiento' => now()->addYear()->toDateString(),
            'stock_vitrina' => 5,
            'stock_bodega' => 10,
        ]);

        return $med;
    }

    public function test_vendedor_requiere_visacion_qf_aprobada_para_medicamento_controlado(): void
    {
        $vendedor = User::create([
            'rut' => '17.450.221-8',
            'name' => 'Vendedor Prueba',
            'email' => 'vendedor.test@farmacia.cl',
            'rol' => 'vendedor',
            'activo' => true,
            'password' => Hash::make('123456'),
        ]);

        $med = $this->crearMedicamentoControlado();

        // Sin visación aprobada debe ser rechazado con 422
        $resSinVisacion = $this->actingAs($vendedor)->postJson('/pos/procesar-venta', [
            'medicamento_id' => $med->id,
            'cantidad' => 1,
        ]);
        $resSinVisacion->assertStatus(422);

        // Con visación APROBADA por Q.F. debe permitir el cobro y pasar la solicitud a PROCESADA
        $visacion = SolicitudVisacion::create([
            'vendedor_id' => $vendedor->id,
            'estado' => 'APROBADA',
            'tipo_receta' => 'RECETA_CHEQUE',
            'rut_paciente' => '12.345.678-5',
            'nombre_paciente' => 'Paciente Test',
            'rut_medico' => '9.412.880-2',
            'nombre_medico' => 'Dr. Test',
            'numero_receta' => 'REC-TEST-001',
            'items_json' => [['medicamento_id' => $med->id, 'cantidad' => 1]],
            'monto_total' => 6490,
            'codigo_firma_qf' => 'QF-ISP-TEST01',
            'aprobada_at' => now(),
        ]);

        $resConVisacion = $this->actingAs($vendedor)->postJson('/pos/procesar-venta', [
            'medicamento_id' => $med->id,
            'cantidad' => 1,
            'solicitud_visacion_id' => $visacion->id,
        ]);
        $resConVisacion->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $this->assertEquals('PROCESADA', $visacion->fresh()->estado);
    }

    public function test_qf_en_caja_necesita_visacion_independiente_para_controlados(): void
    {
        $qf = $this->crearQf();
        $otro = User::create([
            'rut' => '22.222.222-2', 'name' => 'QF Revisor',
            'email' => 'revisor@example.test', 'rol' => 'qf',
            'activo' => true, 'password' => Hash::make('test'),
        ]);
        $med = $this->crearMedicamentoControlado();
        $this->actingAs($qf)->postJson('/pos/solicitar-visacion-qf', [
            'rut_paciente' => '12.345.678-5', 'nombre_paciente' => 'Paciente Test',
            'rut_medico' => '9.412.880-2', 'nombre_medico' => 'Dr. Test',
            'numero_receta' => 'REC-TEST-002', 'monto_total' => 6490,
            'items' => [['medicamento_id' => $med->id, 'cantidad' => 1]],
        ])->assertOk();
        $visacion = SolicitudVisacion::sole();
        $sinFirma = ['medicamento_id' => $med->id, 'cantidad' => 1];
        $this->actingAs($qf)->postJson('/pos/procesar-venta', $sinFirma)->assertStatus(422);
        $this->postJson('/pos/webpay/iniciar', $sinFirma)->assertStatus(422);
        $url = route('visacion.aprobar', $visacion);
        $this->actingAs($qf)->postJson($url)->assertForbidden();
        $this->assertSame('PENDIENTE', $visacion->fresh()->estado);
        $this->actingAs($otro)->postJson($url)->assertOk();
        $carrito = ['medicamento_id' => $med->id, 'solicitud_visacion_id' => $visacion->id];
        $this->actingAs($qf)->postJson('/pos/procesar-venta', $carrito + ['cantidad' => 2])->assertStatus(422);
        $this->postJson('/pos/procesar-venta', $carrito + ['cantidad' => 1])->assertOk();
        $this->assertSame('PROCESADA', $visacion->fresh()->estado);
        $this->postJson('/pos/procesar-venta', $carrito + ['cantidad' => 1])->assertStatus(422);
        $this->assertEquals(4, Lote::first()->stock_vitrina);
    }
}
