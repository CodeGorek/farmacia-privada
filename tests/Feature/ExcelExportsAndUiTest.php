<?php

namespace Tests\Feature;

use App\Models\CajaTurno;
use App\Models\Cliente;
use App\Models\Lote;
use App\Models\Medicamento;
use App\Models\OrdenCompra;
use App\Models\SolicitudBodega;
use App\Models\SolicitudVisacion;
use App\Models\User;
use App\Support\ExcelWorkbookBuilder;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ExcelExportsAndUiTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuario(string $rol, string $email, string $rut): User
    {
        return User::create([
            'rut' => $rut,
            'name' => 'Test ' . strtoupper($rol),
            'email' => $email,
            'rol' => $rol,
            'registro_isp' => $rol === 'qf' ? 'SIS-QF-77777' : null,
            'horario_habitual' => 'Lunes a Viernes 08:30 - 17:30',
            'activo' => true,
            'password' => Hash::make('ClaveSegura#2026!'),
        ]);
    }

    /**
     * Valida que el binario devuelto sea un archivo OpenXML .xlsx 100% íntegro:
     * firma ZIP PK\x03\x04, workbook.xml, styles.xml y todas las hojas sheet1..N con XML válido.
     */
    private function assertValidXlsxResponse($response, int $expectedSheets): array
    {
        $response->assertStatus(200);
        $this->assertStringContainsString(
            ExcelWorkbookBuilder::MIME_XLSX,
            (string) $response->headers->get('Content-Type')
        );

        $binary = $response->streamedContent();
        $this->assertNotEmpty($binary, 'El contenido binario .xlsx no debe estar vacío.');
        $this->assertSame("PK\x03\x04", substr($binary, 0, 4), 'Cabecera mágica ZIP PK inválida.');

        $entries = ExcelWorkbookBuilder::readZipEntriesFromBinary($binary);
        $this->assertNotEmpty($entries, 'No se pudieron extraer las entradas OpenXML del contenedor ZIP.');

        $requiredEntries = [
            '[Content_Types].xml',
            '_rels/.rels',
            'xl/workbook.xml',
            'xl/_rels/workbook.xml.rels',
            'xl/styles.xml',
        ];
        foreach ($requiredEntries as $entry) {
            $this->assertArrayHasKey($entry, $entries, "Falta el componente OpenXML obligatorio: {$entry}");
            $dom = new DOMDocument();
            $this->assertTrue($dom->loadXML($entries[$entry]), "XML mal formado en {$entry}");
        }

        $sheetsXml = [];
        for ($i = 1; $i <= $expectedSheets; $i++) {
            $key = "xl/worksheets/sheet{$i}.xml";
            $this->assertArrayHasKey($key, $entries, "Falta la hoja esperada {$key}");
            $dom = new DOMDocument();
            $this->assertTrue($dom->loadXML($entries[$key]), "XML mal formado en sheet{$i}.xml");
            $sheetsXml[$i] = $entries[$key];
        }

        return $sheetsXml;
    }

    public function test_todos_los_modulos_exportan_libros_excel_xlsx_multitabla_validos(): void
    {
        $admin = $this->crearUsuario('admin', 'admin.xlsx@farmacia.cl', '10.111.222-3');
        $bodeguero = $this->crearUsuario('bodeguero', 'bod.xlsx@farmacia.cl', '14.111.222-4');
        $qf = $this->crearUsuario('qf', 'qf.xlsx@farmacia.cl', '13.111.222-5');
        $vendedor = $this->crearUsuario('vendedor', 'vend.xlsx@farmacia.cl', '15.111.222-6');

        $med = Medicamento::create([
            'codigo_barra' => '780910020030',
            'nombre_comercial' => '=CMD|\' /C calc\'!A0', // Prueba anti-Formula Injection OWASP
            'principio_activo' => 'Losartán Potásico',
            'laboratorio' => 'Laboratorio Chile',
            'precio_unitario' => 4990,
            'stock_minimo' => 10,
        ]);

        $lote = Lote::create([
            'medicamento_id' => $med->id,
            'numero_lote' => 'LOT-XLSX-01',
            'fecha_elaboracion' => now()->subMonths(2)->format('Y-m-d'),
            'fecha_vencimiento' => now()->addDays(25)->format('Y-m-d'),
            'stock_vitrina' => 8,
            'stock_bodega' => 40,
        ]);

        Cliente::create([
            'rut' => '12345678-5',
            'nombre_completo' => 'María Paz Contreras',
            'telefono' => '+56 9 8765 4321',
            'email' => 'maria@ejemplo.cl',
            'activo' => true,
        ]);

        SolicitudBodega::create([
            'folio' => 'BOD-0999',
            'vendedor_id' => $vendedor->id,
            'bodeguero_id' => $bodeguero->id,
            'medicamento_id' => $med->id,
            'lote_id' => $lote->id,
            'cantidad_solicitada' => 10,
            'cantidad_despachada' => 10,
            'estado' => 'DESPACHADA_BODEGA',
            'firma_digital_bodeguero' => 'FIRMA-BOD-0999-TEST',
            'hash_firma' => hash('sha256', 'BOD-0999'),
            'despachada_at' => now(),
        ]);

        SolicitudVisacion::create([
            'vendedor_id' => $vendedor->id,
            'qf_id' => $qf->id,
            'rut_paciente' => '12.345.678-5',
            'nombre_paciente' => 'Paciente Prueba',
            'rut_medico' => '9.876.543-3',
            'nombre_medico' => 'Dr. Roberto Silva',
            'numero_receta' => 'REC-2026-88',
            'tipo_receta' => 'RECETA_RETENIDA',
            'items_json' => [['nombre_comercial' => 'Clonazepam 2mg', 'cantidad' => 1, 'es_controlado' => true]],
            'monto_total' => 6990,
            'estado' => 'APROBADA',
            'codigo_firma_qf' => 'QF-FIRMA-2026',
            'aprobada_at' => now(),
        ]);

        $oc = OrdenCompra::create([
            'folio_oc' => 'OC-2026-0500',
            'proveedor' => 'CENABAST (Ley 21.198)',
            'medicamento_id' => $med->id,
            'cantidad_solicitada' => 120,
            'costo_unitario_neto' => 1200,
            'total_neto' => 144000,
            'estado' => 'EMITIDA',
        ]);

        // 1. Dashboard Ejecutivo BI (4 hojas) + Verificación Anti-Formula Injection
        $dashSheets = $this->assertValidXlsxResponse(
            $this->actingAs($admin)->get(route('dashboard.exportar-excel')),
            4
        );
        $this->assertStringContainsString('&apos;=CMD|', $dashSheets[2], 'Debe anteponer comilla simple contra Formula Injection.');

        // 2. Inventario Maestro FEFO (3 hojas)
        $this->assertValidXlsxResponse(
            $this->actingAs($bodeguero)->get(route('inventario.exportar-excel')),
            3
        );

        // 3. Bodega y Firmas Digitales (2 hojas)
        $this->assertValidXlsxResponse(
            $this->actingAs($bodeguero)->get(route('bodega.exportar-excel')),
            2
        );

        // 4. Operaciones Sanitarias y Caja Z (4 hojas para QF/Admin; 2 hojas para Vendedor)
        $this->assertValidXlsxResponse(
            $this->actingAs($qf)->get(route('operaciones.exportar-excel')),
            4
        );
        $this->assertValidXlsxResponse(
            $this->actingAs($vendedor)->get(route('operaciones.exportar-excel')),
            2
        );

        // 5. Orden de Compra Individual (.xlsx)
        $this->assertValidXlsxResponse(
            $this->actingAs($admin)->get(route('operaciones.oc.excel', $oc)),
            1
        );

        // 6. Padrón de Clientes (.xlsx)
        $this->assertValidXlsxResponse(
            $this->actingAs($vendedor)->get(route('clientes.exportar-excel')),
            1
        );

        // 7. Historial de Recetas Visadas Q.F. (.xlsx)
        $this->assertValidXlsxResponse(
            $this->actingAs($qf)->get(route('visacion.exportar-excel')),
            1
        );

        // 8. RRHH, Turnos, Licencias y Auditoría SOC (4 hojas)
        $this->assertValidXlsxResponse(
            $this->actingAs($admin)->get(route('admin.personal.exportar-excel')),
            4
        );
    }

    public function test_rbac_restringe_exportaciones_excel_segun_rol_y_vistas_redisenadas_responden_200(): void
    {
        $admin = $this->crearUsuario('admin', 'adm.ui@farmacia.cl', '10.333.444-5');
        $vendedor = $this->crearUsuario('vendedor', 'ven.ui@farmacia.cl', '15.333.444-6');
        $bodeguero = $this->crearUsuario('bodeguero', 'bod.ui@farmacia.cl', '14.333.444-7');

        // Vendedor bloqueado en exportaciones gerenciales, inventario maestro, bodega, visación y admin
        $this->actingAs($vendedor)->get(route('dashboard.exportar-excel'))->assertRedirect(route('pos.index'));
        $this->actingAs($vendedor)->get(route('inventario.exportar-excel'))->assertRedirect(route('inventario.index'));
        $this->actingAs($vendedor)->get(route('bodega.exportar-excel'))->assertRedirect(route('inventario.index'));
        $this->actingAs($vendedor)->get(route('visacion.exportar-excel'))->assertRedirect(route('pos.index'));
        $this->actingAs($vendedor)->get(route('admin.personal.exportar-excel'))->assertRedirect(route('pos.index'));

        // Bodeguero bloqueado en clientes, operaciones y admin
        $this->actingAs($bodeguero)->get(route('clientes.exportar-excel'))->assertRedirect(route('bodega.index'));
        $this->actingAs($bodeguero)->get(route('operaciones.exportar-excel'))->assertRedirect(route('bodega.index'));
        $this->actingAs($bodeguero)->get(route('admin.personal.exportar-excel'))->assertRedirect(route('bodega.index'));

        // Vistas rediseñadas y documentos oficiales responden HTTP 200
        $this->get(route('login'))->assertStatus(200);
        $this->actingAs($admin)->get(route('clientes.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('visacion.historial'))->assertStatus(200);
        $this->actingAs($admin)->get(route('inventario.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('bodega.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('dashboard.exportar-pdf'))->assertStatus(200);

        $caja = CajaTurno::create([
            'user_id' => $vendedor->id,
            'numero_caja' => 1,
            'estado' => 'CERRADA',
            'fondo_fijo_inicial' => 50000,
            'ventas_efectivo_sistema' => 25000,
            'ventas_tbk_debito' => 40000,
            'ventas_tbk_credito' => 15000,
            'total_descuentos_convenio' => 3000,
            'efectivo_fisico_declarado' => 75000,
            'diferencia_arqueo' => 0,
            'cierre_at' => now(),
        ]);
        $this->actingAs($admin)->get(route('operaciones.caja.reporte-z', $caja))->assertStatus(200);
    }
}
