<?php

namespace Tests\Feature;

use App\Models\AuditoriaSistema;
use App\Models\Lote;
use App\Models\Medicamento;
use App\Models\SolicitudBodega;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BodegaYAlertasTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuario(string $rol, string $email, string $rut): User
    {
        return User::create([
            'rut' => $rut,
            'name' => 'Test ' . strtoupper($rol),
            'email' => $email,
            'rol' => $rol,
            'activo' => true,
            'password' => Hash::make('Password#2026!'),
        ]);
    }

    public function test_flujo_completo_vendedor_solicita_bodeguero_firma_y_vendedor_agrega_a_vitrina(): void
    {
        $vendedor = $this->crearUsuario('vendedor', 'vend.bod@farmacia.cl', '17.100.200-1');
        $bodeguero = $this->crearUsuario('bodeguero', 'bod.test@farmacia.cl', '16.200.300-2');
        $admin = $this->crearUsuario('admin', 'adm.bod@farmacia.cl', '10.300.400-3');
        $superAdmin = $this->crearUsuario('superadmin', 'sup.bod@farmacia.cl', '9.400.500-4');

        $med = Medicamento::create([
            'codigo_barra' => '780555666777',
            'nombre_comercial' => 'Paracetamol 500mg Test Bodega',
            'principio_activo' => 'Paracetamol',
            'laboratorio' => 'Laboratorio Chile',
            'precio_unitario' => 1990,
            'stock_minimo' => 10,
        ]);

        $lote = Lote::create([
            'medicamento_id' => $med->id,
            'numero_lote' => 'LOT-BOD-01',
            'fecha_elaboracion' => now()->subMonths(2)->format('Y-m-d'),
            'fecha_vencimiento' => now()->addMonths(8)->format('Y-m-d'),
            'stock_vitrina' => 5,
            'stock_bodega' => 40,
        ]);

        // 1. Vendedor NO puede traspasar stock directo desde bodega sin aprobación del bodeguero
        $resDirecto = $this->actingAs($vendedor)->post(route('inventario.lotes.traspasar', $lote), [
            'cantidad' => 10,
        ]);
        $resDirecto->assertRedirect(route('inventario.index'))
            ->assertSessionHas('rbac_warning');
        $this->assertEquals(40, $lote->fresh()->stock_bodega);
        $this->assertEquals(5, $lote->fresh()->stock_vitrina);

        // 2. Vendedor envía solicitud formal a Bodega por 15 unidades
        $resSol = $this->actingAs($vendedor)->post(route('bodega.solicitar'), [
            'lote_id' => $lote->id,
            'cantidad_solicitada' => 15,
            'observacion_vendedor' => 'Reposición urgente mesón',
        ]);
        $resSol->assertRedirect(route('inventario.index'));

        $solicitud = SolicitudBodega::first();
        $this->assertNotNull($solicitud);
        $this->assertEquals('PENDIENTE_BODEGA', $solicitud->estado);
        $this->assertEquals(40, $lote->fresh()->stock_bodega);
        $this->assertEquals(5, $lote->fresh()->stock_vitrina);

        // 3. Admin NO puede emitir la firma digital del bodeguero (segregación RBAC)
        $resAdminFirma = $this->actingAs($admin)->post(route('bodega.aprobar', $solicitud), [
            'cantidad_despachada' => 15,
            'confirmar_firma_digital' => '1',
        ]);
        $resAdminFirma->assertSessionHas('rbac_warning');
        $this->assertEquals('PENDIENTE_BODEGA', $solicitud->fresh()->estado);

        // 4. Bodeguero aprueba con Firma Digital -> descuenta de stock_bodega (40 -> 25), vitrina sigue en 5
        $resBodFirma = $this->actingAs($bodeguero)->post(route('bodega.aprobar', $solicitud), [
            'cantidad_despachada' => 15,
            'observacion_bodeguero' => 'Entregado en bandeja sellada',
            'confirmar_firma_digital' => '1',
        ]);
        $resBodFirma->assertRedirect(route('bodega.index'));

        $solicitud->refresh();
        $this->assertEquals('DESPACHADA_BODEGA', $solicitud->estado);
        $this->assertEquals(15, $solicitud->cantidad_despachada);
        $this->assertStringStartsWith('FIRMA-BOD-', (string) $solicitud->firma_digital_bodeguero);
        $this->assertEquals(64, strlen((string) $solicitud->hash_integridad));
        $this->assertEquals(25, $lote->fresh()->stock_bodega);
        $this->assertEquals(5, $lote->fresh()->stock_vitrina);

        // 5. Vendedor confirma recepción y agrega a Vitrina (5 -> 20)
        $resRecibir = $this->actingAs($vendedor)->post(route('bodega.recibir-vitrina', $solicitud));
        $resRecibir->assertRedirect(route('inventario.index'));

        $solicitud->refresh();
        $this->assertEquals('RECIBIDA_VITRINA', $solicitud->estado);
        $this->assertNotNull($solicitud->recibida_vitrina_at);
        $this->assertEquals(25, $lote->fresh()->stock_bodega);
        $this->assertEquals(20, $lote->fresh()->stock_vitrina);

        // 6. Trazabilidad visible en cuentas de Bodeguero, Admin y SuperAdmin
        $this->actingAs($bodeguero)->get(route('bodega.index'))
            ->assertStatus(200)
            ->assertSee($solicitud->folio)
            ->assertSee($solicitud->firma_digital_bodeguero);

        $this->actingAs($admin)->get(route('bodega.index'))
            ->assertStatus(200)
            ->assertSee($solicitud->folio)
            ->assertSee($solicitud->firma_digital_bodeguero);

        $this->actingAs($superAdmin)->get(route('bodega.index'))
            ->assertStatus(200)
            ->assertSee($solicitud->folio)
            ->assertSee($solicitud->firma_digital_bodeguero);
    }

    public function test_rbac_bodeguero_restringido_solo_a_sus_modulos(): void
    {
        $bodeguero = $this->crearUsuario('bodeguero', 'bod.rbac@farmacia.cl', '16.888.999-5');

        $this->actingAs($bodeguero)->get(route('bodega.index'))->assertStatus(200);
        $this->actingAs($bodeguero)->get(route('inventario.index'))->assertStatus(200);

        $this->actingAs($bodeguero)->get(route('pos.index'))->assertRedirect(route('bodega.index'));
        $this->actingAs($bodeguero)->get(route('dashboard'))->assertRedirect(route('bodega.index'));
        $this->actingAs($bodeguero)->get(route('visacion.index'))->assertRedirect(route('bodega.index'));
        $this->actingAs($bodeguero)->get(route('operaciones.index'))->assertRedirect(route('bodega.index'));
        $this->actingAs($bodeguero)->get(route('clientes.index'))->assertRedirect(route('bodega.index'));
        $this->actingAs($bodeguero)->get(route('admin.personal.index'))->assertRedirect(route('bodega.index'));
        $this->actingAs($bodeguero)->get(route('admin.seguridad.index'))->assertRedirect(route('bodega.index'));
        $this->actingAs($bodeguero)->getJson(route('dashboard.realtime'))->assertStatus(403);
    }

    public function test_alertas_campanita_admin_superadmin_incluyen_fefo_con_boton_descuento_y_riesgos_soc(): void
    {
        $admin = $this->crearUsuario('admin', 'adm.alert@farmacia.cl', '10.111.222-3');
        $superAdmin = $this->crearUsuario('superadmin', 'sup.alert@farmacia.cl', '9.222.333-4');
        $vendedor = $this->crearUsuario('vendedor', 'vend.alert@farmacia.cl', '17.333.444-5');
        $bodeguero = $this->crearUsuario('bodeguero', 'bod.alert@farmacia.cl', '16.444.555-6');

        $med = Medicamento::create([
            'codigo_barra' => '780999888777',
            'nombre_comercial' => 'Amoxicilina FEFO Crítico',
            'principio_activo' => 'Amoxicilina',
            'laboratorio' => 'Mintlab',
            'precio_unitario' => 4290,
            'stock_minimo' => 15,
        ]);

        Lote::create([
            'medicamento_id' => $med->id,
            'numero_lote' => 'LOT-CRIT-20D',
            'fecha_elaboracion' => now()->subYear()->format('Y-m-d'),
            'fecha_vencimiento' => now()->addDays(20)->format('Y-m-d'),
            'stock_vitrina' => 8,
            'stock_bodega' => 10,
        ]);

        AuditoriaSistema::create([
            'user_id' => null,
            'usuario_nombre' => 'Anónimo',
            'usuario_rol' => 'visitante',
            'accion' => 'BLOQUEO_FUERZA_BRUTA_429',
            'modulo' => 'Seguridad / Anti-BruteForce',
            'detalle' => 'Bloqueo 429 simulado en login',
            'ip' => '10.0.0.99',
        ]);

        // Admin y SuperAdmin acceden al feed con alertas FEFO (enlace a descuentos) y SOC
        foreach ([$admin, $superAdmin] as $usr) {
            $res = $this->actingAs($usr)->getJson(route('admin.seguridad.alertas.json'));
            $res->assertStatus(200)
                ->assertJson(['status' => 'ok']);

            $alertas = $res->json('alertas');
            $this->assertNotEmpty($alertas);

            $fefo = collect($alertas)->firstWhere('tipo', 'FEFO');
            $this->assertNotNull($fefo);
            $this->assertStringContainsString('filtro=fefo#seccion-descuentos-fefo', $fefo['cta_url']);

            $soc = collect($alertas)->firstWhere('tipo', 'SEGURIDAD');
            $this->assertNotNull($soc);
        }

        // Vendedor y Bodeguero reciben 403 en alertas administrativas
        $this->actingAs($vendedor)->getJson(route('admin.seguridad.alertas.json'))->assertStatus(403);
        $this->actingAs($bodeguero)->getJson(route('admin.seguridad.alertas.json'))->assertStatus(403);
    }
}
