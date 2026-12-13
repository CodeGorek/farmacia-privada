<?php

namespace App\Http\Controllers;

use App\Models\Venta;
use App\Models\Lote;
use App\Models\Medicamento;
use App\Models\CajaTurno;
use App\Models\BitacoraTemperatura;
use App\Models\OrdenCompra;
use App\Models\ImportacionOc;
use App\Models\Farmacovigilancia;
use App\Models\AuditoriaSistema;
use App\Support\ExcelWorkbookBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OperacionesSanitariasController extends Controller
{
    /**
     * Centro de Operaciones Sanitarias, Caja Z, CENABAST, Cadena de Frío y Farmacovigilancia
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        if ($user && $user->rol === 'bodeguero') {
            return redirect()->route('bodega.index')->with(
                'rbac_warning',
                'Acceso Restringido: El módulo de Caja Z, Boletas SII y Operaciones Clínicas no corresponde al rol Encargado de Bodega.'
            );
        }
        $cajaAsignadaUsuario = $user ? $user->cajaAsignada() : 1;

        // Admin/SuperAdmin pueden inspeccionar cualquiera de las 4 cajas (?caja=1..4); los demás ven su caja asignada por turno
        if ($user && $user->isAdminOrSuper() && in_array((int) $request->query('caja'), [1, 2, 3, 4], true)) {
            $numeroCaja = (int) $request->query('caja');
        } else {
            $numeroCaja = $cajaAsignadaUsuario;
        }

        $cajaActual = CajaTurno::with('user')
            ->where('numero_caja', $numeroCaja)
            ->where('estado', 'ABIERTA')
            ->latest()
            ->first();

        $historialCajas = CajaTurno::with('user')
            ->where('numero_caja', $numeroCaja)
            ->orderBy('id', 'desc')
            ->take(10)
            ->get();

        // Totales reales del día EXCLUSIVOS de esta Caja #X para el Arqueo Z independiente
        $ventasActivasHoy = Venta::whereDate('created_at', today())
            ->where('anulada', false)
            ->where('numero_caja', $numeroCaja);
        $efectivoHoy = (float) (clone $ventasActivasHoy)->where('metodo_pago', 'efectivo')->sum('total');
        $debitoHoy = (float) (clone $ventasActivasHoy)->whereIn('metodo_pago', ['debito', 'prepago'])->sum('total');
        $creditoHoy = (float) (clone $ventasActivasHoy)->where('metodo_pago', 'credito')->sum('total');
        $descuentosHoy = (float) (clone $ventasActivasHoy)->sum('descuento');

        $ultimasVentas = Venta::with(['detalles.medicamento', 'convenio', 'user'])
            ->latest()
            ->take(12)
            ->get();

        $temperaturas = BitacoraTemperatura::with('user')->latest()->take(10)->get();
        $ordenesCompra = OrdenCompra::with('medicamento')->latest()->take(12)->get();
        $importacionesOc = ImportacionOc::with(['creador', 'operador', 'supervisor'])->latest()->take(15)->get();
        $reportesRam = Farmacovigilancia::with(['medicamento', 'user'])->latest()->take(10)->get();
        $medicamentos = Medicamento::with('lotes')->orderBy('nombre_comercial')->get();
        $lotes = Lote::with('medicamento')->orderBy('fecha_vencimiento', 'asc')->get();

        return view('operaciones.index', compact(
            'numeroCaja',
            'cajaAsignadaUsuario',
            'cajaActual',
            'historialCajas',
            'efectivoHoy',
            'debitoHoy',
            'creditoHoy',
            'descuentosHoy',
            'ultimasVentas',
            'temperaturas',
            'ordenesCompra',
            'importacionesOc',
            'reportesRam',
            'medicamentos',
            'lotes'
        ));
    }

    /**
     * Vista de Impresión de Boleta Electrónica Térmica 80mm SII (DTE 39) + Voucher Transbank
     */
    public function verBoletaSii(Venta $venta)
    {
        $venta->load(['detalles.medicamento', 'convenio', 'user']);
        return view('operaciones.boleta_sii', compact('venta'));
    }

    /**
     * Emitir Nota de Crédito Electrónica SII (DTE 61) / Anular Venta y Reintegrar Stock a su Lote FEFO original
     */
    public function anularVentaConNotaCredito(Venta $venta)
    {
        if ($venta->anulada) {
            return back()->with('webpay_error', "La venta #{$venta->id} ya se encuentra anulada.");
        }

        DB::transaction(function () use ($venta) {
            $venta->load('detalles');
            foreach ($venta->detalles as $det) {
                if ($det->lote_id) {
                    $lote = Lote::lockForUpdate()->find($det->lote_id);
                    if ($lote) {
                        $lote->stock_vitrina += $det->cantidad;
                        $lote->save();
                    }
                }
            }

            $venta->update([
                'anulada' => true,
                'estado' => 'anulada_nc61',
                'tipo_dte' => 'NOTA_CREDITO_61',
            ]);
        });

        AuditoriaSistema::registrar(
            'ANULAR_VENTA_NC61',
            'Operaciones Tributarias SII',
            "Emitió Nota de Crédito DTE 61 para Venta #{$venta->id} ({$venta->folio_dte_sii}) por $" . number_format((float) $venta->total, 0, ',', '.') . " con reintegro FEFO."
        );

        return back()->with('success', "Nota de Crédito Electrónica SII (DTE 61) emitida para Venta #{$venta->id}. Todas las unidades fueron reintegradas a sus lotes FEFO originales.");
    }

    /**
     * Abrir Turno de Caja con Fondo Fijo Inicial
     */
    public function abrirCaja(Request $request)
    {
        $request->validate([
            'fondo_fijo_inicial' => 'required|numeric|min:0',
            'numero_caja' => 'nullable|integer|in:1,2,3,4',
            'observaciones' => 'nullable|string|max:200',
        ]);

        $user = auth()->user();
        $numCaja = ($user && $user->isAdminOrSuper() && $request->filled('numero_caja'))
            ? (int) $request->numero_caja
            : ($user ? $user->cajaAsignada() : 1);

        // Solo cierra la sesión anterior de ESTA misma caja (#1, #2, #3 o #4), manteniendo las otras cajas independientes
        CajaTurno::where('numero_caja', $numCaja)
            ->where('estado', 'ABIERTA')
            ->update(['estado' => 'CERRADA', 'cierre_at' => now()]);

        CajaTurno::create([
            'user_id' => auth()->id(),
            'numero_caja' => $numCaja,
            'estado' => 'ABIERTA',
            'fondo_fijo_inicial' => $request->fondo_fijo_inicial,
            'apertura_at' => now(),
            'observaciones' => $request->observaciones ?: "Apertura Turno Caja #{$numCaja}",
        ]);

        AuditoriaSistema::registrar('ABRIR_CAJA', 'Caja Z', "Abrió Caja #{$numCaja} con fondo fijo $" . number_format((float) $request->fondo_fijo_inicial, 0, ',', '.') . ".");

        return redirect()->route('operaciones.index', ['caja' => $numCaja])
            ->with('success', "Apertura de Caja #{$numCaja} registrada correctamente con fondo fijo inicial.");
    }

    /**
     * Realizar Arqueo y Cierre de Caja Z independiente para la caja correspondiente
     */
    public function cerrarCajaZ(Request $request, CajaTurno $caja)
    {
        $request->validate([
            'efectivo_fisico_declarado' => 'required|numeric|min:0',
            'observaciones' => 'nullable|string|max:200',
        ]);

        $numCaja = (int) ($caja->numero_caja ?? 1);
        $ventasActivasHoy = Venta::whereDate('created_at', today())
            ->where('anulada', false)
            ->where('numero_caja', $numCaja);
        $efectivoSistema = (float) (clone $ventasActivasHoy)->where('metodo_pago', 'efectivo')->sum('total');
        $debitoSistema = (float) (clone $ventasActivasHoy)->whereIn('metodo_pago', ['debito', 'prepago'])->sum('total');
        $creditoSistema = (float) (clone $ventasActivasHoy)->where('metodo_pago', 'credito')->sum('total');
        $descuentos = (float) (clone $ventasActivasHoy)->sum('descuento');

        $efectivoEsperadoEnGaveta = (float) $caja->fondo_fijo_inicial + $efectivoSistema;
        $declarado = (float) $request->efectivo_fisico_declarado;
        $diferencia = $declarado - $efectivoEsperadoEnGaveta;

        $caja->update([
            'estado' => 'CERRADA',
            'ventas_efectivo_sistema' => $efectivoSistema,
            'ventas_tbk_debito' => $debitoSistema,
            'ventas_tbk_credito' => $creditoSistema,
            'total_descuentos_convenio' => $descuentos,
            'efectivo_fisico_declarado' => $declarado,
            'diferencia_arqueo' => $diferencia,
            'cierre_at' => now(),
            'observaciones' => $request->observaciones ?: "Cierre Z Caja #{$numCaja} conforme",
        ]);

        AuditoriaSistema::registrar('CERRAR_CAJA_Z', 'Caja Z', "Emitió Cierre Z de Caja #{$numCaja}. Diferencia arqueo: $" . number_format($diferencia, 0, ',', '.') . ".");

        return redirect()->route('operaciones.index', ['caja' => $numCaja])
            ->with('success', "Reporte Z de Cierre de Caja #{$numCaja} emitido. Diferencia de arqueo: $" . number_format($diferencia, 0, ',', '.'));
    }

    /**
     * Comprobante Imprimible de Reporte Z (Cierre de Caja por Turno)
     */
    public function verReporteZ(CajaTurno $caja)
    {
        $caja->load('user');
        return view('operaciones.reporte_z', compact('caja'));
    }

    /**
     * Registrar medición oficial en la Bitácora de Temperatura y Cadena de Frío ISP (DS 466)
     */
    public function storeTemperatura(Request $request)
    {
        if (auth()->check() && !in_array(auth()->user()->rol, ['qf', 'admin', 'superadmin'], true)) {
            AuditoriaSistema::registrar('ACCESO_DENEGADO_RBAC', 'Cadena de Frío ISP', 'Intento no autorizado de registrar temperatura DS 466.');
            return redirect()->route('operaciones.index')->with('rbac_warning', 'Acceso Restringido: Solo Dirección Técnica o Administración pueden registrar controles térmicos ISP.');
        }
        $validated = $request->validate([
            'jornada' => 'required|string|max:30',
            'temp_sala' => 'required|numeric',
            'humedad_sala' => 'required|integer|min:10|max:99',
            'temp_refrigerador' => 'required|numeric',
            'observaciones' => 'nullable|string|max:200',
        ]);

        $conforme = ($validated['temp_sala'] >= 18.0 && $validated['temp_sala'] <= 25.0)
            && ($validated['temp_refrigerador'] >= 2.0 && $validated['temp_refrigerador'] <= 8.0);

        BitacoraTemperatura::create([
            'user_id' => auth()->id(),
            'jornada' => $validated['jornada'],
            'temp_sala' => $validated['temp_sala'],
            'humedad_sala' => $validated['humedad_sala'],
            'temp_refrigerador' => $validated['temp_refrigerador'],
            'conforme_isp' => $conforme,
            'observaciones' => $validated['observaciones'] ?: ($conforme ? 'Parámetros dentro de norma ISP DS 466' : 'ALERTA TÉRMICA: Revisar equipo de frío'),
        ]);

        return back()->with('success', 'Registro de Temperatura de Sala y Cadena de Frío guardado en la bitácora sanitaria.');
    }

    /**
     * Bloquear / Desbloquear un Lote por Alerta Recall ISP o pasar unidades a Cuarentena de Vencidos
     */
    public function toggleRecallCuarentena(Request $request, Lote $lote)
    {
        if (auth()->check() && !in_array(auth()->user()->rol, ['qf', 'admin', 'superadmin'], true)) {
            return redirect()->route('operaciones.index')->with(
                'rbac_warning',
                'Acceso Restringido: Solo el Químico Farmacéutico o el Administrador pueden decretar bloqueos por Alerta Recall ISP o emitir Órdenes de Compra.'
            );
        }

        $lote->bloqueado_recall_isp = !$lote->bloqueado_recall_isp;
        if ($lote->bloqueado_recall_isp) {
            $unidadesMovidas = $lote->stock_vitrina;
            $lote->stock_cuarentena += $unidadesMovidas;
            $lote->stock_vitrina = 0;
            $lote->motivo_bloqueo = $request->input('motivo_bloqueo') ?: 'Retiro preventivo por Alerta Sanitaria ISP / Cuarentena FEFO';
        } else {
            $lote->stock_vitrina += $lote->stock_cuarentena;
            $lote->stock_cuarentena = 0;
            $lote->motivo_bloqueo = null;
        }
        $lote->save();

        $msg = $lote->bloqueado_recall_isp
            ? "Lote {$lote->numero_lote} BLOQUEADO y movido a Cuarentena Sanitaria ISP. No podrá ser vendido en caja."
            : "Lote {$lote->numero_lote} liberado de cuarentena y reintegrado a vitrina.";

        return redirect(route('operaciones.index', ['tab' => 'recall']))
            ->with('active_tab', 'recall')
            ->with('success', $msg);
    }

    /**
     * Emitir Orden de Compra a Droguería / CENABAST y Recepcionar Stock automáticamente si se solicita
     */
    public function storeOrdenCompra(Request $request)
    {
        if (auth()->check() && !in_array(auth()->user()->rol, ['qf', 'admin', 'superadmin'], true)) {
            return redirect()->route('operaciones.index')->with(
                'rbac_warning',
                'Acceso Restringido: Solo el Químico Farmacéutico o el Administrador pueden decretar bloqueos por Alerta Recall ISP o emitir Órdenes de Compra.'
            );
        }

        $validated = $request->validate([
            'proveedor' => 'required|string|max:100',
            'medicamento_id' => 'required|exists:medicamentos,id',
            'cantidad_solicitada' => 'required|integer|min:1',
            'costo_unitario_neto' => 'required|numeric|min:1',
        ]);

        $folio = 'OC-' . strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $validated['proveedor']), 0, 4)) . '-' . mt_rand(1000, 9999);
        $totalNeto = (float) $validated['costo_unitario_neto'] * (int) $validated['cantidad_solicitada'];

        $oc = OrdenCompra::create([
            'folio_oc' => $folio,
            'proveedor' => $validated['proveedor'],
            'medicamento_id' => $validated['medicamento_id'],
            'cantidad_solicitada' => $validated['cantidad_solicitada'],
            'costo_unitario_neto' => $validated['costo_unitario_neto'],
            'total_neto' => $totalNeto,
            'estado' => 'EMITIDA',
        ]);

        AuditoriaSistema::registrar(
            'EMITIR_OC',
            'Órdenes de Compra',
            "Emitió Orden de Compra {$folio} a {$validated['proveedor']} por $" . number_format($totalNeto, 0, ',', '.') . " neto."
        );

        return redirect(route('operaciones.index', ['tab' => 'oc']))
            ->with('active_tab', 'oc')
            ->with('oc_pdf_url', route('operaciones.oc.pdf', $oc))
            ->with('oc_csv_url', route('operaciones.oc.csv-individual', $oc))
            ->with('success', "Orden de Compra {$folio} emitida a {$validated['proveedor']} por $" . number_format($totalNeto, 0, ',', '.') . " (neto).");
    }

    /**
     * Registrar Notificación de Farmacovigilancia (RAM ISP) o Reclamo Sanitario SEREMI
     */
    public function storeFarmacovigilancia(Request $request)
    {
        if (auth()->check() && !in_array(auth()->user()->rol, ['qf', 'admin', 'superadmin'], true)) {
            AuditoriaSistema::registrar('ACCESO_DENEGADO_RBAC', 'Farmacovigilancia ISP', 'Intento no autorizado de registrar reporte RAM.');
            return redirect()->route('operaciones.index')->with('rbac_warning', 'Acceso Restringido: Solo el Químico Farmacéutico o Administración pueden emitir notificaciones RAM al ISP.');
        }
        $validated = $request->validate([
            'tipo_registro' => 'required|in:RAM_ISP,RECLAMO_SEREMI,SUGERENCIA',
            'rut_paciente' => 'required|string|max:20',
            'nombre_paciente' => 'required|string|max:150',
            'medicamento_id' => 'nullable|exists:medicamentos,id',
            'numero_lote' => 'nullable|string|max:30',
            'severidad' => 'required|in:LEVE,MODERADA,GRAVE',
            'descripcion_clinica' => 'required|string|max:600',
        ]);

        $validated['user_id'] = auth()->id();
        $validated['estado_reporte'] = $validated['tipo_registro'] === 'RAM_ISP' ? 'REPORTADO_RED_RAM_ISP' : 'REGISTRADO_LIBRO_SEREMI';

        Farmacovigilancia::create($validated);

        return redirect(route('operaciones.index', ['tab' => 'ram']))
            ->with('active_tab', 'ram')
            ->with('success', 'Reporte registrado oficialmente en el Libro Digital de Farmacovigilancia / SEREMI.');
    }

    /**
     * Construye una línea CSV limpia (Anti-CSV-Injection) a partir de una OrdenCompra
     */
    private function filaCsvDesdeOrden(OrdenCompra $oc): string
    {
        $med = $oc->medicamento;
        $safe = function ($val): string {
            $s = str_replace([';', "\r", "\n"], [',', ' ', ' '], trim((string) $val));
            if ($s !== '' && in_array($s[0], ['=', '+', '-', '@'], true)) {
                $s = "'" . $s;
            }
            return $s;
        };

        $cantTotal = max(1, (int) $oc->cantidad_solicitada);
        $stockVitrina = min($cantTotal, max(1, (int) round($cantTotal * 0.2)));
        $stockBodega = max(0, $cantTotal - $stockVitrina);
        $costo = (int) round((float) $oc->costo_unitario_neto);
        $precio = (int) round((float) ($med->precio_unitario ?? max($costo * 2, 1000)));
        $loteSugerido = 'LOT-' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $oc->folio_oc));

        return implode(';', [
            $safe($med->codigo_barra ?? '780000000001'),
            $safe($med->nombre_comercial ?? 'Medicamento OC'),
            $safe($med->principio_activo ?? 'Principio Activo'),
            $safe($med->laboratorio ?: $oc->proveedor),
            $safe($loteSugerido),
            now()->format('Y-m-d'),
            now()->addMonths(18)->format('Y-m-d'),
            $stockVitrina,
            $stockBodega,
            $costo,
            $precio,
        ]);
    }

    /**
     * Descargar CSV dinámico con todas las Órdenes de Compra EMITIDAS pendientes de recepción
     * (o filas de ejemplo si aún no hay ninguna OC emitida)
     */
    public function descargarPlantillaOcCsv()
    {
        $ordenesPendientes = OrdenCompra::with('medicamento')
            ->where('estado', 'EMITIDA')
            ->latest()
            ->get();

        $lineas = [
            "codigo_barra;nombre_comercial;principio_activo;laboratorio;numero_lote;fecha_elaboracion;fecha_vencimiento;stock_vitrina;stock_bodega;costo_unitario;precio_unitario"
        ];

        if ($ordenesPendientes->isNotEmpty()) {
            foreach ($ordenesPendientes as $oc) {
                $lineas[] = $this->filaCsvDesdeOrden($oc);
            }
            $filename = 'ordenes_compra_emitidas_' . now()->format('Ymd_His') . '.csv';
        } else {
            $lineas[] = "780123456010;Ibuprofeno 600mg Caja x20;Ibuprofeno;Laboratorio Chile;LOT-IBU-2027A;2026-01-15;2028-01-15;15;60;1450;3490";
            $lineas[] = "780123456011;Omeprazol 20mg Caja x30;Omeprazol;Laboratorio Saval;LOT-OME-2027B;2026-02-01;2027-11-30;20;80;1200;2990";
            $filename = 'plantilla_orden_compra_pharmacore.csv';
        }

        $csv = "\xEF\xBB\xBF" . implode("\n", $lineas) . "\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Descargar CSV individual de una Orden de Compra específica lista para importar a recepción
     */
    public function descargarOcIndividualCsv(OrdenCompra $ordenCompra)
    {
        $ordenCompra->load('medicamento');
        $header = "codigo_barra;nombre_comercial;principio_activo;laboratorio;numero_lote;fecha_elaboracion;fecha_vencimiento;stock_vitrina;stock_bodega;costo_unitario;precio_unitario";
        $csv = "\xEF\xBB\xBF" . $header . "\n" . $this->filaCsvDesdeOrden($ordenCompra) . "\n";
        $filename = strtolower($ordenCompra->folio_oc) . '_recepcion.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Opción 1 Orden de Compra: Importar archivo CSV (queda en estado PENDIENTE_OPERADOR)
     */
    public function importarOcCsv(Request $request)
    {
        if (auth()->check() && !in_array(auth()->user()->rol, ['qf', 'admin', 'superadmin', 'bodeguero'], true)) {
            return back()->with('rbac_warning', 'Acceso Restringido: No tienes permisos para importar órdenes de compra CSV.');
        }

        $request->validate([
            'proveedor_csv' => 'required|string|max:120',
            'archivo_csv' => 'required|file|mimes:csv,txt|max:4096',
        ]);

        $file = $request->file('archivo_csv');
        $rawContent = file_get_contents($file->getRealPath());
        $rawContent = preg_replace('/^\xEF\xBB\xBF/', '', (string) $rawContent);
        $lines = preg_split('/\r\n|\r|\n/', trim($rawContent));

        if (count($lines) < 2) {
            return redirect(route('operaciones.index', ['tab' => 'oc']))
                ->with('active_tab', 'oc')
                ->with('webpay_error', 'El archivo CSV debe contener encabezados y al menos una fila de productos.');
        }

        $delimiter = str_contains($lines[0], ';') ? ';' : ',';
        $headers = array_map(fn($h) => strtolower(trim($h)), str_getcsv($lines[0], $delimiter));

        $items = [];
        $totalUnidades = 0;
        $totalNeto = 0;

        for ($i = 1; $i < count($lines); $i++) {
            if (trim($lines[$i]) === '') continue;
            $cols = str_getcsv($lines[$i], $delimiter);
            $row = [];
            foreach ($headers as $idx => $key) {
                $row[$key] = isset($cols[$idx]) ? trim($cols[$idx]) : '';
            }

            $cleanStr = fn($v) => trim(strip_tags((string) $v), " \t\n\r\0\x0B=+@");
            $codigo = preg_replace('/[^A-Za-z0-9\-_]/', '', (string) ($row['codigo_barra'] ?? ''));
            $nombre = $cleanStr($row['nombre_comercial'] ?? '');
            if ($codigo === '' || $nombre === '') continue;

            $vit = max(0, (int) ($row['stock_vitrina'] ?? 0));
            $bod = max(0, (int) ($row['stock_bodega'] ?? 0));
            $costo = max(0, (float) ($row['costo_unitario'] ?? 0));
            $precio = max(0, (float) ($row['precio_unitario'] ?? ($costo * 2)));
            $unidadesLinea = $vit + $bod;

            $items[] = [
                'codigo_barra' => $codigo,
                'nombre_comercial' => $nombre,
                'principio_activo' => $cleanStr($row['principio_activo'] ?? '') ?: 'Principio Activo',
                'laboratorio' => $cleanStr($row['laboratorio'] ?? '') ?: $cleanStr($request->proveedor_csv),
                'numero_lote' => $cleanStr($row['numero_lote'] ?? '') ?: ('LOT-CSV-' . date('Ym') . '-' . $i),
                'fecha_elaboracion' => ($row['fecha_elaboracion'] ?? '') ?: today()->subMonth()->format('Y-m-d'),
                'fecha_vencimiento' => ($row['fecha_vencimiento'] ?? '') ?: today()->addYear()->format('Y-m-d'),
                'stock_vitrina' => $vit,
                'stock_bodega' => $bod,
                'costo_unitario' => $costo,
                'precio_unitario' => $precio,
            ];

            $totalUnidades += $unidadesLinea;
            $totalNeto += ($unidadesLinea * $costo);
        }

        if (count($items) === 0) {
            return redirect(route('operaciones.index', ['tab' => 'oc']))
                ->with('active_tab', 'oc')
                ->with('webpay_error', 'No se encontraron filas válidas en el CSV. Verifica usar la plantilla oficial.');
        }

        $folio = 'IMP-OC-' . str_pad((string) (ImportacionOc::count() + 101), 4, '0', STR_PAD_LEFT);
        $imp = ImportacionOc::create([
            'folio_importacion' => $folio,
            'proveedor' => $request->proveedor_csv,
            'archivo_nombre' => $file->getClientOriginalName(),
            'items_json' => $items,
            'total_items' => count($items),
            'total_unidades' => $totalUnidades,
            'total_neto' => $totalNeto,
            'estado_revision' => 'PENDIENTE_OPERADOR',
            'creado_por_id' => auth()->id(),
            'observaciones' => 'Cargado vía CSV. Pendiente de Revisión Operador y aprobación de Supervisor.',
        ]);

        AuditoriaSistema::registrar(
            'IMPORTAR_OC_CSV',
            'Órdenes de Compra CSV',
            "Importó archivo {$imp->archivo_nombre} ({$imp->folio_importacion}, {$imp->total_items} productos, {$imp->total_unidades} u.). Estado: PENDIENTE_OPERADOR."
        );

        return redirect(route('operaciones.index', ['tab' => 'oc']))
            ->with('active_tab', 'oc')
            ->with('oc_pdf_url', route('operaciones.oc.csv-pdf', $imp))
            ->with('success', "Importación {$folio} cargada ({$imp->total_items} ítems, {$totalUnidades} u.). Paso siguiente: Revisión Operador.");
    }

    /**
     * Paso 1: Revisión Operador (verifica cantidades y lotes antes de pasar al Supervisor)
     */
    public function revisarOperadorOc(ImportacionOc $importacion)
    {
        if ($importacion->estado_revision !== 'PENDIENTE_OPERADOR') {
            return redirect(route('operaciones.index', ['tab' => 'oc']))
                ->with('active_tab', 'oc')
                ->with('webpay_error', "La importación {$importacion->folio_importacion} ya fue revisada por operador.");
        }

        $importacion->update([
            'estado_revision' => 'REVISADO_OPERADOR',
            'operador_id' => auth()->id(),
            'operador_revisado_at' => now(),
            'observaciones' => 'Verificado físicamente por Operador. Listo para aprobación final de Supervisor.',
        ]);

        AuditoriaSistema::registrar(
            'REVISION_OPERADOR_OC',
            'Órdenes de Compra CSV',
            "Operador validó la importación CSV {$importacion->folio_importacion}. Pasa a Revisión Supervisor."
        );

        return redirect(route('operaciones.index', ['tab' => 'oc']))
            ->with('active_tab', 'oc')
            ->with('success', "Revisión Operador completada para {$importacion->folio_importacion}. Ahora espera aprobación de Supervisor.");
    }

    /**
     * Paso 2: Revisión Supervisor -> Aprueba e ingresa automáticamente medicamentos y lotes al Inventario FEFO
     */
    public function aprobarSupervisorOc(ImportacionOc $importacion)
    {
        if (!auth()->check() || !in_array(auth()->user()->rol, ['admin', 'superadmin', 'qf'], true)) {
            return redirect(route('operaciones.index', ['tab' => 'oc']))
                ->with('active_tab', 'oc')
                ->with('rbac_warning', 'Acceso Restringido: Solo un Supervisor (Administrador, Super Admin o Químico Farmacéutico) puede aprobar el ingreso al inventario.');
        }

        if ($importacion->estado_revision !== 'REVISADO_OPERADOR') {
            return redirect(route('operaciones.index', ['tab' => 'oc']))
                ->with('active_tab', 'oc')
                ->with('webpay_error', "La importación {$importacion->folio_importacion} debe contar primero con la Revisión Operador.");
        }

        DB::transaction(function () use ($importacion) {
            foreach (($importacion->items_json ?? []) as $item) {
                $med = Medicamento::firstOrCreate(
                    ['codigo_barra' => $item['codigo_barra']],
                    [
                        'nombre_comercial' => $item['nombre_comercial'],
                        'principio_activo' => $item['principio_activo'] ?? 'Principio Activo',
                        'laboratorio' => $item['laboratorio'] ?? $importacion->proveedor,
                        'es_medicamento' => true,
                        'categoria_producto' => 'Medicamento',
                        'precio_unitario' => (float) ($item['precio_unitario'] ?? 0),
                        'costo_neto_referencia' => (float) ($item['costo_unitario'] ?? 0),
                        'stock_minimo' => 10,
                        'requiere_receta' => false,
                        'es_controlado' => false,
                    ]
                );

                Lote::create([
                    'medicamento_id' => $med->id,
                    'numero_lote' => $item['numero_lote'],
                    'fecha_elaboracion' => $item['fecha_elaboracion'],
                    'fecha_vencimiento' => $item['fecha_vencimiento'],
                    'stock_vitrina' => (int) ($item['stock_vitrina'] ?? 0),
                    'stock_bodega' => (int) ($item['stock_bodega'] ?? 0),
                    'costo_unitario_compra' => (float) ($item['costo_unitario'] ?? 0),
                ]);

                OrdenCompra::where('medicamento_id', $med->id)
                    ->where('estado', 'EMITIDA')
                    ->update(['estado' => 'RECEPCIONADA']);
            }

            $importacion->update([
                'estado_revision' => 'APROBADO_SUPERVISOR',
                'supervisor_id' => auth()->id(),
                'supervisor_aprobado_at' => now(),
                'observaciones' => 'Aprobado por Supervisor e ingresado automáticamente al Inventario FEFO.',
            ]);
        });

        AuditoriaSistema::registrar(
            'APROBACION_SUPERVISOR_OC',
            'Órdenes de Compra CSV',
            "Supervisor aprobó {$importacion->folio_importacion} e ingresó {$importacion->total_items} ítems ({$importacion->total_unidades} u.) al Inventario FEFO."
        );

        return redirect(route('operaciones.index', ['tab' => 'oc']))
            ->with('active_tab', 'oc')
            ->with('oc_pdf_url', route('operaciones.oc.csv-pdf', $importacion))
            ->with('success', "¡Importación {$importacion->folio_importacion} aprobada por Supervisor! Todos los lotes fueron agregados automáticamente al Inventario FEFO.");
    }

    /**
     * Rechazar una importación CSV
     */
    public function rechazarOcCsv(ImportacionOc $importacion)
    {
        $importacion->update([
            'estado_revision' => 'RECHAZADO',
            'supervisor_id' => auth()->id(),
            'supervisor_aprobado_at' => now(),
            'observaciones' => 'Rechazado durante el proceso de revisión.',
        ]);

        AuditoriaSistema::registrar(
            'RECHAZAR_OC_CSV',
            'Órdenes de Compra CSV',
            "Rechazó la importación CSV {$importacion->folio_importacion}."
        );

        return redirect(route('operaciones.index', ['tab' => 'oc']))
            ->with('active_tab', 'oc')
            ->with('success', "Importación {$importacion->folio_importacion} marcada como RECHAZADA.");
    }

    /**
     * Visualizar / Imprimir Orden de Compra Directa en formato A4 PDF
     */
    public function verOrdenCompraPdf(OrdenCompra $ordenCompra)
    {
        if (!auth()->check() || !in_array(auth()->user()->rol, ['qf', 'admin', 'superadmin', 'bodeguero'], true)) {
            return redirect()->route('operaciones.index')->with('rbac_warning', 'Acceso Restringido: Solo personal autorizado puede visualizar Órdenes de Compra.');
        }

        $ordenCompra->load('medicamento');
        $med = $ordenCompra->medicamento;

        $lineas = [[
            'codigo_barra' => $med->codigo_barra ?? '—',
            'nombre_comercial' => $med->nombre_comercial ?? 'Medicamento solicitado',
            'principio_activo' => $med->principio_activo ?? '—',
            'laboratorio' => $med->laboratorio ?? $ordenCompra->proveedor,
            'numero_lote' => 'Según despacho droguería',
            'fecha_vencimiento' => 'Mín. 12 meses FEFO',
            'cantidad' => (int) $ordenCompra->cantidad_solicitada,
            'costo_unitario' => (float) $ordenCompra->costo_unitario_neto,
            'subtotal_neto' => (float) $ordenCompra->total_neto,
        ]];

        $subtotalNeto = (float) $ordenCompra->total_neto;
        $iva = round($subtotalNeto * 0.19);
        $totalBruto = $subtotalNeto + $iva;

        return view('operaciones.orden_compra_pdf', [
            'tipoDocumento' => 'ORDEN DE COMPRA DIRECTA',
            'folio' => $ordenCompra->folio_oc,
            'proveedor' => $ordenCompra->proveedor,
            'fechaEmision' => $ordenCompra->created_at ?? now(),
            'estado' => $ordenCompra->estado,
            'esCenabast' => stripos($ordenCompra->proveedor, 'CENABAST') !== false,
            'lineas' => $lineas,
            'totalUnidades' => (int) $ordenCompra->cantidad_solicitada,
            'subtotalNeto' => $subtotalNeto,
            'iva' => $iva,
            'totalBruto' => $totalBruto,
            'operadorNombre' => auth()->user()->name ?? 'Adquisiciones',
            'operadorFecha' => ($ordenCompra->created_at ?? now())->format('d/m/Y H:i'),
            'supervisorNombre' => 'Dirección Técnica / Administración',
            'supervisorFecha' => ($ordenCompra->created_at ?? now())->format('d/m/Y H:i'),
            'observaciones' => 'Despacho sujeto a control de Cadena de Frío DS 466 MINSAL y vigencia mínima FEFO.',
        ]);
    }

    /**
     * Visualizar / Imprimir Orden de Compra Masiva CSV en formato A4 PDF
     */
    public function verImportacionOcPdf(ImportacionOc $importacion)
    {
        if (!auth()->check() || !in_array(auth()->user()->rol, ['qf', 'admin', 'superadmin', 'bodeguero'], true)) {
            return redirect()->route('operaciones.index')->with('rbac_warning', 'Acceso Restringido: Solo personal autorizado puede visualizar Órdenes de Compra.');
        }

        $importacion->load(['creador', 'operador', 'supervisor']);

        $lineas = [];
        foreach (($importacion->items_json ?? []) as $it) {
            $cant = (int) ($it['stock_vitrina'] ?? 0) + (int) ($it['stock_bodega'] ?? 0);
            $costo = (float) ($it['costo_unitario'] ?? 0);
            $lineas[] = [
                'codigo_barra' => $it['codigo_barra'] ?? '—',
                'nombre_comercial' => $it['nombre_comercial'] ?? 'Producto',
                'principio_activo' => $it['principio_activo'] ?? '—',
                'laboratorio' => $it['laboratorio'] ?? $importacion->proveedor,
                'numero_lote' => $it['numero_lote'] ?? '—',
                'fecha_vencimiento' => $it['fecha_vencimiento'] ?? '—',
                'cantidad' => $cant,
                'costo_unitario' => $costo,
                'subtotal_neto' => $cant * $costo,
            ];
        }

        $subtotalNeto = (float) $importacion->total_neto;
        $iva = round($subtotalNeto * 0.19);
        $totalBruto = $subtotalNeto + $iva;

        return view('operaciones.orden_compra_pdf', [
            'tipoDocumento' => 'ORDEN DE COMPRA / RECEPCIÓN MASIVA CSV',
            'folio' => $importacion->folio_importacion,
            'proveedor' => $importacion->proveedor,
            'fechaEmision' => $importacion->created_at ?? now(),
            'estado' => str_replace('_', ' ', $importacion->estado_revision),
            'esCenabast' => stripos($importacion->proveedor, 'CENABAST') !== false,
            'lineas' => $lineas,
            'totalUnidades' => (int) $importacion->total_unidades,
            'subtotalNeto' => $subtotalNeto,
            'iva' => $iva,
            'totalBruto' => $totalBruto,
            'operadorNombre' => $importacion->operador->name ?? 'Pendiente de firma Operador',
            'operadorFecha' => $importacion->operador_revisado_at ? $importacion->operador_revisado_at->format('d/m/Y H:i') : 'En espera',
            'supervisorNombre' => $importacion->supervisor->name ?? 'Pendiente de firma Supervisor',
            'supervisorFecha' => $importacion->supervisor_aprobado_at ? $importacion->supervisor_aprobado_at->format('d/m/Y H:i') : 'En espera',
            'observaciones' => $importacion->observaciones ?: "Archivo origen: {$importacion->archivo_nombre}",
        ]);
    }

    /**
     * Exportar Orden de Compra Individual en formato Excel Corporativo (.xlsx) con IVA 19% SII
     */
    public function exportarOcExcel(OrdenCompra $ordenCompra)
    {
        if (!auth()->check() || !in_array(auth()->user()->rol, ['qf', 'admin', 'superadmin', 'bodeguero'], true)) {
            return redirect()->route('operaciones.index')->with(
                'rbac_warning',
                'Acceso Restringido: Solo personal autorizado puede exportar Órdenes de Compra.'
            );
        }

        $ordenCompra->load('medicamento');
        $med = $ordenCompra->medicamento;

        $cant = max(1, (int) $ordenCompra->cantidad_solicitada);
        $costo = (float) $ordenCompra->costo_unitario_neto;
        $subtotalNeto = (float) $ordenCompra->total_neto;
        $iva = round($subtotalNeto * 0.19);
        $totalBruto = $subtotalNeto + $iva;
        $loteSugerido = 'LOT-' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $ordenCompra->folio_oc));

        AuditoriaSistema::registrar(
            'EXPORTAR_EXCEL',
            'Órdenes de Compra',
            "Exportó Orden de Compra {$ordenCompra->folio_oc} ({$ordenCompra->proveedor}) en Excel (.xlsx)."
        );

        $wb = new ExcelWorkbookBuilder("Orden de Compra {$ordenCompra->folio_oc} — PharmaCore ERP");
        $wb->addCorporateSheet('Orden de Compra', [
            'title'    => "ORDEN DE COMPRA OFICIAL {$ordenCompra->folio_oc}  •  PROVEEDOR: " . mb_strtoupper($ordenCompra->proveedor),
            'subtitle' => 'Abastecimiento Farmacéutico DS 466 MINSAL • Ley N° 21.198 CENABAST • Valores en Pesos Chilenos ($ CLP)',
            'kpis'     => [
                ['label' => 'Unidades Solicitadas', 'value' => $cant, 'type' => 'integer'],
                ['label' => 'Subtotal Neto Afecto', 'value' => $subtotalNeto, 'type' => 'currency'],
                ['label' => 'IVA Crédito Fiscal 19%', 'value' => $iva, 'type' => 'currency'],
                ['label' => 'Total Orden Bruto', 'value' => $totalBruto, 'type' => 'currency'],
            ],
            'tables'   => [
                [
                    'section' => 'DETALLE DE LÍNEAS SOLICITADAS A PROVEEDOR / DROGUERÍA',
                    'headers' => [
                        ['label' => 'Folio OC', 'align' => 'center'],
                        ['label' => 'Código EAN-13', 'align' => 'center'],
                        'Medicamento / Producto',
                        'Principio Activo',
                        'Laboratorio / Proveedor',
                        ['label' => 'Lote Recepción Sugerido', 'align' => 'center'],
                        ['label' => 'Estado OC', 'align' => 'center'],
                        ['label' => 'Cantidad', 'align' => 'right'],
                        ['label' => 'Costo Neto Unit.', 'align' => 'right'],
                        ['label' => 'Subtotal Neto', 'align' => 'right'],
                        ['label' => 'IVA 19%', 'align' => 'right'],
                        ['label' => 'Total Bruto', 'align' => 'right'],
                    ],
                    'rows'    => [
                        [
                            ExcelWorkbookBuilder::code($ordenCompra->folio_oc),
                            ExcelWorkbookBuilder::code($med->codigo_barra ?? '—'),
                            ['value' => $med->nombre_comercial ?? 'Medicamento solicitado', 'type' => 'bold'],
                            $med->principio_activo ?? '—',
                            $ordenCompra->proveedor,
                            ExcelWorkbookBuilder::code($loteSugerido),
                            ExcelWorkbookBuilder::badge($ordenCompra->estado, $ordenCompra->estado === 'RECEPCIONADA' ? 'success' : 'warning'),
                            ExcelWorkbookBuilder::integer($cant, null, true),
                            ExcelWorkbookBuilder::currency($costo),
                            ExcelWorkbookBuilder::currency($subtotalNeto),
                            ExcelWorkbookBuilder::currency($iva),
                            ExcelWorkbookBuilder::currency($totalBruto, 'success', true),
                        ],
                    ],
                    'totals'  => [
                        'TOTAL ORDEN DE COMPRA',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        ['value' => $cant, 'type' => 'integer'],
                        '',
                        ['value' => $subtotalNeto, 'type' => 'currency'],
                        ['value' => $iva, 'type' => 'currency'],
                        ['value' => $totalBruto, 'type' => 'currency'],
                    ],
                ],
            ],
        ]);

        return $wb->download('Orden_Compra_' . $ordenCompra->folio_oc . '.xlsx');
    }

    /**
     * Exportar Libro Consolidado de Operaciones Sanitarias, Caja Z, Boletas SII, Cadena de Frío, OC y RAM en Excel (.xlsx)
     */
    public function exportarExcel()
    {
        $user = auth()->user();
        if (!$user || $user->rol === 'bodeguero') {
            return redirect()->route('bodega.index')->with(
                'rbac_warning',
                'Acceso Restringido: El módulo de Caja Z y Operaciones Clínicas no corresponde al rol Encargado de Bodega.'
            );
        }

        $esSanitario = in_array($user->rol, ['qf', 'admin', 'superadmin'], true);
        $cajaUsuario = $user->cajaAsignada();

        $cajasQuery = CajaTurno::with('user')->latest('id');
        $ventasQuery = Venta::with(['user', 'convenio'])->latest('id');
        if (!$esSanitario) {
            $cajasQuery->where('numero_caja', $cajaUsuario);
            $ventasQuery->where('numero_caja', $cajaUsuario);
        }

        $cajas = $cajasQuery->take(60)->get();
        $ventas = $ventasQuery->take(120)->get();

        AuditoriaSistema::registrar(
            'EXPORTAR_EXCEL',
            'Operaciones / Caja Z',
            'Exportó libro de Caja Z, Boletas SII' . ($esSanitario ? ' y Operaciones Sanitarias ISP' : '') . ' en Excel (.xlsx).'
        );

        $wb = new ExcelWorkbookBuilder('Operaciones, Caja Z y Cumplimiento Sanitario — PharmaCore ERP');

        // Hoja 1: Arqueos de Caja Z
        $cajaRows = [];
        foreach ($cajas as $c) {
            $dif = (float) ($c->diferencia_arqueo ?? 0);
            $difStatus = $c->estado === 'ABIERTA' ? 'info' : (abs($dif) < 1 ? 'success' : ($dif < 0 ? 'danger' : 'warning'));

            $cajaRows[] = [
                ExcelWorkbookBuilder::code('Z-' . str_pad((string) $c->id, 4, '0', STR_PAD_LEFT)),
                ExcelWorkbookBuilder::code('CAJA #' . ($c->numero_caja ?? 1)),
                $c->user->name ?? 'Cajero',
                ExcelWorkbookBuilder::badge($c->estado, $c->estado === 'ABIERTA' ? 'info' : 'success'),
                ExcelWorkbookBuilder::code($c->created_at ? $c->created_at->format('d/m/Y H:i') : ''),
                ExcelWorkbookBuilder::code($c->cierre_at ? $c->cierre_at->format('d/m/Y H:i') : 'EN TURNO'),
                ExcelWorkbookBuilder::currency($c->fondo_fijo_inicial),
                ExcelWorkbookBuilder::currency($c->ventas_efectivo_sistema),
                ExcelWorkbookBuilder::currency(($c->ventas_tbk_debito ?? 0) + ($c->ventas_tbk_credito ?? 0)),
                ExcelWorkbookBuilder::currency($c->efectivo_fisico_declarado),
                ExcelWorkbookBuilder::currency($dif, $difStatus, true),
                $c->observaciones ?: '—',
            ];
        }

        $wb->addCorporateSheet('1. Arqueos Caja Z', [
            'title'    => 'BITÁCORA DE APERTURAS, ARQUEOS Y CIERRES DE CAJA (REPORTE Z)',
            'subtitle' => 'Conciliación de Efectivo en Gaveta vs Ventas Registradas y Vouchers Transbank por Terminal',
            'tables'   => [
                [
                    'headers' => [
                        ['label' => 'Folio Z', 'align' => 'center'],
                        ['label' => 'Terminal', 'align' => 'center'],
                        'Cajero Responsable',
                        ['label' => 'Estado', 'align' => 'center'],
                        ['label' => 'Apertura', 'align' => 'center'],
                        ['label' => 'Cierre Z', 'align' => 'center'],
                        ['label' => 'Fondo Inicial', 'align' => 'right'],
                        ['label' => 'Ventas Efectivo', 'align' => 'right'],
                        ['label' => 'Ventas TBK', 'align' => 'right'],
                        ['label' => 'Efectivo Contado', 'align' => 'right'],
                        ['label' => 'Diferencia Arqueo', 'align' => 'right'],
                        'Observaciones',
                    ],
                    'rows'    => $cajaRows,
                ],
            ],
        ]);

        // Hoja 2: Boletas SII DTE 39 y Notas de Crédito DTE 61
        $bolRows = [];
        $sumVigentes = 0.0;
        foreach ($ventas as $v) {
            if (!$v->anulada) {
                $sumVigentes += (float) $v->total;
            }
            $bolRows[] = [
                ExcelWorkbookBuilder::code($v->folio_boleta_sii ?: ('BOL-' . $v->id)),
                ExcelWorkbookBuilder::code($v->created_at ? $v->created_at->format('d/m/Y H:i') : ''),
                ExcelWorkbookBuilder::code('CAJA #' . ($v->numero_caja ?? 1)),
                $v->user->name ?? 'Cajero',
                ExcelWorkbookBuilder::code($v->rut_paciente ?: 'PARTICULAR'),
                $v->convenio->nombre ?? 'Particular',
                ExcelWorkbookBuilder::code(strtoupper((string) $v->metodo_pago)),
                $v->anulada
                    ? ExcelWorkbookBuilder::badge('ANULADA NC61 (' . ($v->folio_nota_credito ?: 'DTE 61') . ')', 'danger')
                    : ExcelWorkbookBuilder::badge('VIGENTE DTE 39', 'success'),
                ExcelWorkbookBuilder::currency($v->subtotal),
                ExcelWorkbookBuilder::currency($v->descuento),
                ExcelWorkbookBuilder::currency($v->total, $v->anulada ? 'danger' : null, true),
            ];
        }

        $wb->addCorporateSheet('2. Boletas SII DTE', [
            'title'    => 'EMISIÓN TRIBUTARIA DE BOLETAS ELECTRÓNICAS DTE 39 Y NOTAS DE CRÉDITO DTE 61',
            'subtitle' => 'Cumplimiento Servicio de Impuestos Internos (SII Chile) • Trazabilidad de Anulaciones y Reintegro FEFO',
            'tables'   => [
                [
                    'headers' => [
                        ['label' => 'Folio DTE 39', 'align' => 'center'],
                        ['label' => 'Fecha Emisión', 'align' => 'center'],
                        ['label' => 'Caja', 'align' => 'center'],
                        'Cajero',
                        ['label' => 'RUT Cliente', 'align' => 'center'],
                        'Convenio',
                        ['label' => 'Pago', 'align' => 'center'],
                        ['label' => 'Estado Tributario SII', 'align' => 'center'],
                        ['label' => 'Subtotal', 'align' => 'right'],
                        ['label' => 'Descuento', 'align' => 'right'],
                        ['label' => 'Total Boleta', 'align' => 'right'],
                    ],
                    'rows'    => $bolRows,
                    'totals'  => [
                        'RECAUDACIÓN VIGENTE',
                        count($bolRows) . ' documentos',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        ['value' => $sumVigentes, 'type' => 'currency'],
                    ],
                ],
            ],
        ]);

        if ($esSanitario) {
            // Hoja 3: Cadena de Frío DS 466
            $temps = BitacoraTemperatura::with('user')->latest('id')->take(100)->get();
            $tempRows = [];
            foreach ($temps as $t) {
                $tempRows[] = [
                    ExcelWorkbookBuilder::code($t->created_at ? $t->created_at->format('d/m/Y H:i') : ''),
                    $t->jornada,
                    $t->user->name ?? 'Q.F. Turno',
                    ExcelWorkbookBuilder::code(number_format((float) $t->temp_sala, 1) . ' °C'),
                    ExcelWorkbookBuilder::code($t->humedad_sala . ' %'),
                    ExcelWorkbookBuilder::code(number_format((float) $t->temp_refrigerador, 1) . ' °C'),
                    $t->conforme_isp
                        ? ExcelWorkbookBuilder::badge('CONFORME DS 466', 'success')
                        : ExcelWorkbookBuilder::badge('DESVIACIÓN TÉRMICA', 'danger'),
                    $t->observaciones ?: '—',
                ];
            }

            $wb->addCorporateSheet('3. Cadena de Frio ISP', [
                'title'    => 'BITÁCORA SANITARIA DE TEMPERATURA AMBIENTAL Y CADENA DE FRÍO (DS 466 MINSAL)',
                'subtitle' => 'Rangos Normativos ISP: Sala de Ventas 18°C a 25°C  •  Refrigerador Biológicos / Insulinas 2°C a 8°C',
                'tables'   => [
                    [
                        'headers' => [
                            ['label' => 'Fecha / Hora', 'align' => 'center'],
                            'Jornada Control',
                            'Profesional Responsable',
                            ['label' => 'Temp. Sala', 'align' => 'center'],
                            ['label' => 'Humedad Rel.', 'align' => 'center'],
                            ['label' => 'Refrigerador', 'align' => 'center'],
                            ['label' => 'Dictamen ISP', 'align' => 'center'],
                            'Observaciones Técnicas',
                        ],
                        'rows'    => $tempRows,
                    ],
                ],
            ]);

            // Hoja 4: Órdenes de Compra CENABAST & Droguerías + Farmacovigilancia RAM
            $ocs = OrdenCompra::with('medicamento')->latest('id')->take(80)->get();
            $ocRows = [];
            $sumOcNeto = 0.0;
            foreach ($ocs as $oc) {
                $sumOcNeto += (float) $oc->total_neto;
                $ocRows[] = [
                    ExcelWorkbookBuilder::code($oc->folio_oc),
                    ExcelWorkbookBuilder::code($oc->created_at ? $oc->created_at->format('d/m/Y') : ''),
                    $oc->proveedor,
                    ['value' => $oc->medicamento->nombre_comercial ?? 'Medicamento', 'type' => 'bold'],
                    ExcelWorkbookBuilder::integer($oc->cantidad_solicitada),
                    ExcelWorkbookBuilder::currency($oc->costo_unitario_neto),
                    ExcelWorkbookBuilder::currency($oc->total_neto, null, true),
                    ExcelWorkbookBuilder::currency(round((float) $oc->total_neto * 1.19)),
                    ExcelWorkbookBuilder::badge($oc->estado, $oc->estado === 'RECEPCIONADA' ? 'success' : 'warning'),
                ];
            }

            $rams = Farmacovigilancia::with(['medicamento', 'user'])->latest('id')->take(60)->get();
            $ramRows = [];
            foreach ($rams as $r) {
                $sevStatus = match ($r->severidad) {
                    'GRAVE'    => 'danger',
                    'MODERADA' => 'warning',
                    default    => 'info',
                };
                $ramRows[] = [
                    ExcelWorkbookBuilder::code($r->created_at ? $r->created_at->format('d/m/Y H:i') : ''),
                    ExcelWorkbookBuilder::badge($r->tipo_registro === 'RAM_ISP' ? 'RAM ISP' : 'RECLAMO SEREMI', 'danger'),
                    $r->nombre_paciente,
                    ExcelWorkbookBuilder::code($r->rut_paciente),
                    ExcelWorkbookBuilder::badge($r->severidad, $sevStatus),
                    $r->descripcion_clinica,
                    $r->estado_reporte,
                ];
            }

            $wb->addCorporateSheet('4. Abastecimiento y RAM', [
                'title'       => 'ÓRDENES DE COMPRA CENABAST (LEY 21.198) Y NOTIFICACIONES DE FARMACOVIGILANCIA RAM',
                'subtitle'    => 'Gestión de Abastecimiento Farmacéutico + Red Nacional de Farmacovigilancia ISP y Libro SEREMI',
                'freeze_row'  => null,
                'tables'      => [
                    [
                        'section'    => '1. ÓRDENES DE COMPRA EMITIDAS A CENABAST Y DROGUERÍAS',
                        'autofilter' => false,
                        'headers'    => [
                            ['label' => 'Folio OC', 'align' => 'center'],
                            ['label' => 'Fecha', 'align' => 'center'],
                            'Proveedor',
                            'Medicamento Solicitado',
                            ['label' => 'Cantidad', 'align' => 'right'],
                            ['label' => 'Costo Neto', 'align' => 'right'],
                            ['label' => 'Total Neto', 'align' => 'right'],
                            ['label' => 'Total c/IVA', 'align' => 'right'],
                            ['label' => 'Estado', 'align' => 'center'],
                        ],
                        'rows'       => $ocRows,
                        'totals'     => [
                            'TOTAL ABASTECIMIENTO',
                            count($ocRows) . ' órdenes',
                            '',
                            '',
                            '',
                            '',
                            ['value' => $sumOcNeto, 'type' => 'currency'],
                            ['value' => round($sumOcNeto * 1.19), 'type' => 'currency'],
                            '',
                        ],
                    ],
                    [
                        'section'    => '2. LIBRO DE FARMACOVIGILANCIA RAM ISP Y RECLAMOS SANITARIOS SEREMI',
                        'autofilter' => false,
                        'headers'    => [
                            ['label' => 'Fecha', 'align' => 'center'],
                            ['label' => 'Tipo', 'align' => 'center'],
                            'Paciente',
                            ['label' => 'RUT Paciente', 'align' => 'center'],
                            ['label' => 'Severidad', 'align' => 'center'],
                            'Descripción Clínica / Evento',
                            'Canal Reportado',
                        ],
                        'rows'       => $ramRows,
                    ],
                ],
            ]);
        }

        return $wb->download('Operaciones_CajaZ_Sanitario_' . now()->format('Ymd_His') . '.xlsx');
    }
}
