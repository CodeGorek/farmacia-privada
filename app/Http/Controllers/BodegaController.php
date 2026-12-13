<?php

namespace App\Http\Controllers;

use App\Models\AuditoriaSistema;
use App\Models\Lote;
use App\Models\SolicitudBodega;
use App\Support\ExcelWorkbookBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BodegaController extends Controller
{
    private function verificarAccesoPanelBodega()
    {
        $user = auth()->user();
        if (!$user || !in_array($user->rol, ['bodeguero', 'admin', 'superadmin'], true)) {
            AuditoriaSistema::registrar(
                'ACCESO_DENEGADO_RBAC',
                'Bodega FEFO',
                'Intento de acceso a panel de Bodega por rol no autorizado: ' . ($user->rol ?? 'anonimo'),
                $user
            );
            $ruta = match ($user->rol ?? '') {
                'qf' => 'visacion.index',
                default => 'inventario.index',
            };
            return redirect()->route($ruta)->with(
                'rbac_warning',
                'Acceso Restringido: El Panel de Despacho de Bodega es exclusivo del Encargado de Bodega (y supervisión de Administración).'
            );
        }
        return null;
    }

    /**
     * Panel Central de Bodega FEFO — Solicitudes entrantes, firma digital y trazabilidad completa
     */
    public function index()
    {
        if ($redirect = $this->verificarAccesoPanelBodega()) {
            return $redirect;
        }

        $pendientes = SolicitudBodega::with(['vendedor', 'medicamento', 'lote'])
            ->where('estado', 'PENDIENTE_BODEGA')
            ->orderBy('created_at', 'asc')
            ->get();

        $enTransito = SolicitudBodega::with(['vendedor', 'bodeguero', 'medicamento', 'lote'])
            ->where('estado', 'DESPACHADA_BODEGA')
            ->latest('despachada_at')
            ->get();

        $historial = SolicitudBodega::with(['vendedor', 'bodeguero', 'medicamento', 'lote'])
            ->whereIn('estado', ['DESPACHADA_BODEGA', 'RECIBIDA_VITRINA', 'RECHAZADA'])
            ->latest('id')
            ->take(40)
            ->get();

        $totalUnidadesBodega = (int) Lote::where('bloqueado_recall_isp', false)->sum('stock_bodega');
        $totalUnidadesVitrina = (int) Lote::where('bloqueado_recall_isp', false)->sum('stock_vitrina');
        $lotesBodegaCriticos = Lote::with('medicamento')
            ->where('stock_bodega', '>', 0)
            ->where('bloqueado_recall_isp', false)
            ->whereDate('fecha_vencimiento', '<=', now()->addDays(60))
            ->orderBy('fecha_vencimiento', 'asc')
            ->get();

        $despachadasHoy = SolicitudBodega::whereIn('estado', ['DESPACHADA_BODEGA', 'RECIBIDA_VITRINA'])
            ->whereDate('despachada_at', today())
            ->count();

        $esBodeguero = auth()->user()->rol === 'bodeguero';

        return view('bodega.index', compact(
            'pendientes',
            'enTransito',
            'historial',
            'totalUnidadesBodega',
            'totalUnidadesVitrina',
            'lotesBodegaCriticos',
            'despachadasHoy',
            'esBodeguero'
        ));
    }

    /**
     * Polling JSON en vivo para el Bodeguero y Administradores
     */
    public function pendientesJson()
    {
        $user = auth()->user();
        if (!$user || !in_array($user->rol, ['bodeguero', 'admin', 'superadmin'], true)) {
            return response()->json(['status' => 'forbidden'], 403);
        }

        $pendientes = SolicitudBodega::with(['vendedor', 'medicamento', 'lote'])
            ->where('estado', 'PENDIENTE_BODEGA')
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json([
            'status' => 'ok',
            'count' => $pendientes->count(),
            'pendientes' => $pendientes->map(fn($s) => [
                'id' => $s->id,
                'folio' => $s->folio,
                'vendedor' => $s->vendedor->name ?? 'Vendedor POS',
                'medicamento' => $s->medicamento->nombre_comercial ?? 'Producto',
                'lote' => $s->lote->numero_lote ?? 'N/A',
                'stock_bodega' => (int) ($s->lote->stock_bodega ?? 0),
                'cantidad_solicitada' => (int) $s->cantidad_solicitada,
                'observacion' => $s->observacion_vendedor,
                'hora' => $s->created_at ? $s->created_at->format('H:i:s') : '',
            ]),
        ]);
    }

    /**
     * El Vendedor envía una solicitud de reposición de productos desde Bodega
     */
    public function solicitarDesdeVendedor(Request $request)
    {
        $user = auth()->user();
        if (!$user || $user->rol === 'bodeguero') {
            return redirect()->route('bodega.index')->with(
                'rbac_warning',
                'Como Encargado de Bodega apruebas y firmas solicitudes; no necesitas crear solicitudes de vendedor.'
            );
        }

        $validated = $request->validate([
            'lote_id' => 'required|integer|exists:lotes,id',
            'cantidad_solicitada' => 'required|integer|min:1|max:5000',
            'observacion_vendedor' => 'nullable|string|max:250',
        ]);

        $lote = Lote::with('medicamento')->findOrFail($validated['lote_id']);

        if ($lote->bloqueado_recall_isp) {
            return back()->withErrors(['lote_id' => "El lote {$lote->numero_lote} está bloqueado por Recall ISP / Cuarentena y no puede solicitarse."]);
        }

        if ($lote->fecha_vencimiento && $lote->fecha_vencimiento->lt(today())) {
            return back()->withErrors(['lote_id' => "El lote {$lote->numero_lote} se encuentra vencido y no puede solicitarse a vitrina."]);
        }

        if ($lote->stock_bodega < (int) $validated['cantidad_solicitada']) {
            return back()->withErrors(['cantidad_solicitada' => "Stock insuficiente en bodega para {$lote->numero_lote}. Disponible en bodega: {$lote->stock_bodega} u."]);
        }

        $solicitud = SolicitudBodega::create([
            'folio' => SolicitudBodega::generarFolio(),
            'vendedor_id' => $user->id,
            'medicamento_id' => $lote->medicamento_id,
            'lote_id' => $lote->id,
            'cantidad_solicitada' => (int) $validated['cantidad_solicitada'],
            'cantidad_despachada' => 0,
            'estado' => 'PENDIENTE_BODEGA',
            'observacion_vendedor' => $validated['observacion_vendedor'] ?? null,
        ]);

        AuditoriaSistema::registrar(
            'SOLICITUD_BODEGA',
            'Bodega FEFO',
            "Solicitó reposición {$solicitud->folio}: {$solicitud->cantidad_solicitada} u. de " . ($lote->medicamento->nombre_comercial ?? 'Producto') . " (Lote {$lote->numero_lote}).",
            $user
        );

        return redirect()->route('inventario.index')->with(
            'success',
            "Solicitud {$solicitud->folio} enviada a Bodega ({$solicitud->cantidad_solicitada} u. de {$lote->numero_lote}). Queda pendiente de firma digital del Bodeguero."
        );
    }

    /**
     * El Bodeguero aprueba con Firma Digital: descuenta atómicamente de stock_bodega y libera para recepción en vitrina
     */
    public function aprobarYFirmar(Request $request, SolicitudBodega $solicitud)
    {
        $user = auth()->user();
        if (!$user || $user->rol !== 'bodeguero') {
            AuditoriaSistema::registrar(
                'ACCESO_DENEGADO_RBAC',
                'Bodega FEFO',
                "Intento de firmar despacho {$solicitud->folio} por rol no autorizado (" . ($user->rol ?? 'anonimo') . ").",
                $user
            );
            return redirect()->back()->with(
                'rbac_warning',
                'Segregación de Deberes (RBAC): Únicamente el Encargado de Bodega puede emitir la Firma Digital de despacho y descontar unidades de bodega.'
            );
        }

        $validated = $request->validate([
            'cantidad_despachada' => 'nullable|integer|min:1|max:5000',
            'observacion_bodeguero' => 'nullable|string|max:250',
            'confirmar_firma_digital' => 'accepted',
        ], [
            'confirmar_firma_digital.accepted' => 'Debes marcar la casilla de Firma Digital del Bodeguero para autorizar la salida de bodega.',
        ]);

        try {
            $resultado = DB::transaction(function () use ($solicitud, $validated, $user) {
                $sol = SolicitudBodega::lockForUpdate()->findOrFail($solicitud->id);
                if ($sol->estado !== 'PENDIENTE_BODEGA') {
                    throw new \RuntimeException("La solicitud {$sol->folio} ya fue procesada (estado actual: {$sol->estado}).");
                }

                $lote = Lote::with('medicamento')->lockForUpdate()->findOrFail($sol->lote_id);
                if ($lote->bloqueado_recall_isp) {
                    throw new \RuntimeException("El lote {$lote->numero_lote} está bloqueado por Recall ISP y no puede despacharse.");
                }

                $cantidad = (int) ($validated['cantidad_despachada'] ?? $sol->cantidad_solicitada);
                if ($cantidad > $sol->cantidad_solicitada) {
                    $cantidad = $sol->cantidad_solicitada;
                }
                if ($lote->stock_bodega < $cantidad) {
                    throw new \RuntimeException("Stock insuficiente en bodega ({$lote->stock_bodega} u. disponibles vs {$cantidad} u. a despachar).");
                }

                // Descontar del total en bodega (aún no se suma a vitrina hasta confirmación del vendedor)
                $lote->stock_bodega -= $cantidad;
                $lote->save();

                $ahora = now();
                $payloadFirma = implode('|', [
                    $sol->folio,
                    $lote->numero_lote,
                    $cantidad,
                    $user->rut ?? $user->email,
                    $ahora->toIso8601String(),
                ]);
                $hashIntegridad = hash('sha256', $payloadFirma);
                $codigoFirma = 'FIRMA-BOD-' . strtoupper(substr($hashIntegridad, 0, 8));

                $sol->update([
                    'bodeguero_id' => $user->id,
                    'cantidad_despachada' => $cantidad,
                    'estado' => 'DESPACHADA_BODEGA',
                    'observacion_bodeguero' => $validated['observacion_bodeguero'] ?? 'Despacho autorizado y verificado en bodega FEFO.',
                    'firma_digital_bodeguero' => $codigoFirma,
                    'hash_integridad' => $hashIntegridad,
                    'despachada_at' => $ahora,
                ]);

                return [$sol->fresh(['medicamento', 'lote']), $lote];
            });
        } catch (\Throwable $e) {
            return redirect()->route('bodega.index')->withErrors(['bodega' => $e->getMessage()]);
        }

        /** @var SolicitudBodega $solActualizada */
        [$solActualizada, $loteActualizado] = $resultado;

        AuditoriaSistema::registrar(
            'DESPACHO_BODEGA_FIRMADO',
            'Bodega FEFO',
            "Firmó despacho {$solActualizada->folio} ({$solActualizada->firma_digital_bodeguero}): descontó {$solActualizada->cantidad_despachada} u. de bodega del lote {$loteActualizado->numero_lote} (" . ($loteActualizado->medicamento->nombre_comercial ?? 'Producto') . "). Saldo bodega: {$loteActualizado->stock_bodega} u.",
            $user
        );

        return redirect()->route('bodega.index')->with(
            'success',
            "Despacho {$solActualizada->folio} aprobado con Firma Digital {$solActualizada->firma_digital_bodeguero}. Se descontaron {$solActualizada->cantidad_despachada} u. de bodega y quedaron listas para que el Vendedor las agregue a vitrina."
        );
    }

    /**
     * El Bodeguero rechaza una solicitud indicando el motivo
     */
    public function rechazar(Request $request, SolicitudBodega $solicitud)
    {
        $user = auth()->user();
        if (!$user || $user->rol !== 'bodeguero') {
            return redirect()->back()->with(
                'rbac_warning',
                'Acceso Restringido: Solo el Encargado de Bodega puede rechazar solicitudes de despacho.'
            );
        }

        $validated = $request->validate([
            'observacion_bodeguero' => 'required|string|max:250',
        ]);

        if ($solicitud->estado !== 'PENDIENTE_BODEGA') {
            return redirect()->route('bodega.index')->withErrors(['bodega' => "La solicitud {$solicitud->folio} ya no está pendiente."]);
        }

        $solicitud->update([
            'bodeguero_id' => $user->id,
            'estado' => 'RECHAZADA',
            'observacion_bodeguero' => $validated['observacion_bodeguero'],
        ]);

        AuditoriaSistema::registrar(
            'RECHAZO_BODEGA',
            'Bodega FEFO',
            "Rechazó solicitud {$solicitud->folio}: {$validated['observacion_bodeguero']}",
            $user
        );

        return redirect()->route('bodega.index')->with('success', "Solicitud {$solicitud->folio} rechazada con registro en bitácora.");
    }

    /**
     * El Vendedor confirma la recepción física del despacho firmado y agrega las unidades a Vitrina
     */
    public function confirmarRecepcionVitrina(SolicitudBodega $solicitud)
    {
        $user = auth()->user();
        if (!$user || $user->rol === 'bodeguero') {
            return redirect()->route('bodega.index')->with(
                'rbac_warning',
                'Segregación de Deberes (RBAC): El ingreso final a vitrina debe ser confirmado por el Vendedor en mesón (o supervisión de Administración/Q.F.).'
            );
        }

        try {
            $resultado = DB::transaction(function () use ($solicitud) {
                $sol = SolicitudBodega::lockForUpdate()->findOrFail($solicitud->id);
                if ($sol->estado !== 'DESPACHADA_BODEGA') {
                    throw new \RuntimeException("La solicitud {$sol->folio} no está pendiente de ingreso a vitrina (estado: {$sol->estado}).");
                }

                $lote = Lote::with('medicamento')->lockForUpdate()->findOrFail($sol->lote_id);
                $lote->stock_vitrina += $sol->cantidad_despachada;
                $lote->save();

                $sol->update([
                    'estado' => 'RECIBIDA_VITRINA',
                    'recibida_vitrina_at' => now(),
                ]);

                return [$sol, $lote];
            });
        } catch (\Throwable $e) {
            return redirect()->route('inventario.index')->withErrors(['bodega' => $e->getMessage()]);
        }

        [$solOk, $loteOk] = $resultado;

        AuditoriaSistema::registrar(
            'RECEPCION_VITRINA_CONFIRMADA',
            'Bodega FEFO',
            "Confirmó ingreso a vitrina de {$solOk->folio} (Firma {$solOk->firma_digital_bodeguero}): +{$solOk->cantidad_despachada} u. en lote {$loteOk->numero_lote}. Stock vitrina actual: {$loteOk->stock_vitrina} u.",
            $user
        );

        return redirect()->route('inventario.index')->with(
            'success',
            "¡Recepción confirmada ({$solOk->folio})! Se agregaron +{$solOk->cantidad_despachada} u. a vitrina del lote {$loteOk->numero_lote} (Stock vitrina: {$loteOk->stock_vitrina} u.)."
        );
    }

    /**
     * Exportar Reporte Oficial de Bodega FEFO y Trazabilidad de Firmas Digitales en Excel (.xlsx)
     */
    public function exportarExcel()
    {
        if ($redirect = $this->verificarAccesoPanelBodega()) {
            return $redirect;
        }

        $solicitudes = SolicitudBodega::with(['vendedor', 'bodeguero', 'medicamento', 'lote'])
            ->latest('id')
            ->get();
        $lotesBodega = Lote::with('medicamento')
            ->orderBy('fecha_vencimiento', 'asc')
            ->get();

        AuditoriaSistema::registrar(
            'EXPORTAR_EXCEL',
            'Bodega FEFO',
            'Exportó libro de despachos firmados de Bodega y existencias FEFO en Excel (.xlsx).'
        );

        $wb = new ExcelWorkbookBuilder('Control de Bodega y Firmas Digitales — PharmaCore ERP');

        $solRows = [];
        $totSolicitado = 0;
        $totDespachado = 0;
        $firmadasCount = 0;

        foreach ($solicitudes as $s) {
            $totSolicitado += (int) $s->cantidad_solicitada;
            $totDespachado += (int) $s->cantidad_despachada;
            if (!empty($s->firma_digital_bodeguero)) {
                $firmadasCount++;
            }

            $estadoBadge = match ($s->estado) {
                'RECIBIDA_VITRINA'  => ExcelWorkbookBuilder::badge('RECIBIDA EN VITRINA', 'success'),
                'DESPACHADA_BODEGA' => ExcelWorkbookBuilder::badge('DESPACHADA / EN TRÁNSITO', 'info'),
                'RECHAZADA'         => ExcelWorkbookBuilder::badge('RECHAZADA', 'danger'),
                default             => ExcelWorkbookBuilder::badge('PENDIENTE FIRMA', 'warning'),
            };

            $solRows[] = [
                ExcelWorkbookBuilder::code($s->folio),
                ExcelWorkbookBuilder::code($s->created_at ? $s->created_at->format('d/m/Y H:i') : ''),
                ['value' => $s->medicamento->nombre_comercial ?? 'Producto', 'type' => 'bold'],
                ExcelWorkbookBuilder::code($s->lote->numero_lote ?? '—'),
                ExcelWorkbookBuilder::integer($s->cantidad_solicitada),
                ExcelWorkbookBuilder::integer($s->cantidad_despachada, null, true),
                $s->vendedor->name ?? 'Vendedor POS',
                $s->bodeguero->name ?? 'En espera',
                ExcelWorkbookBuilder::code($s->firma_digital_bodeguero ?: 'PENDIENTE'),
                ExcelWorkbookBuilder::code($s->hash_firma ? strtoupper(substr($s->hash_firma, 0, 18)) : '—'),
                ExcelWorkbookBuilder::code($s->despachada_at ? $s->despachada_at->format('d/m/Y H:i') : '—'),
                ExcelWorkbookBuilder::code($s->recibida_vitrina_at ? $s->recibida_vitrina_at->format('d/m/Y H:i') : '—'),
                $estadoBadge,
                $s->observaciones_bodega ?: ($s->motivo_solicitud ?: 'Reposición operativa'),
            ];
        }

        $wb->addCorporateSheet('1. Despachos y Firmas', [
            'title'    => 'BITÁCORA DE SOLICITUDES DE REPOSICIÓN Y FIRMAS DIGITALES DE BODEGA',
            'subtitle' => 'Flujo Auditado Vendedor → Firma Digital Bodeguero (SHA-256) → Confirmación Vitrina • Segregación de Funciones',
            'kpis'     => [
                ['label' => 'Total Solicitudes', 'value' => count($solRows), 'type' => 'integer'],
                ['label' => 'Despachos Firmados', 'value' => $firmadasCount, 'type' => 'integer'],
                ['label' => 'Unidades Solicitadas', 'value' => $totSolicitado, 'type' => 'integer'],
                ['label' => 'Unidades Despachadas', 'value' => $totDespachado, 'type' => 'integer'],
            ],
            'tables'   => [
                [
                    'headers' => [
                        ['label' => 'Folio', 'align' => 'center'],
                        ['label' => 'Fecha Solicitud', 'align' => 'center'],
                        'Medicamento / Producto',
                        ['label' => 'Lote FEFO', 'align' => 'center'],
                        ['label' => 'Cant. Pedida', 'align' => 'right'],
                        ['label' => 'Cant. Firmada', 'align' => 'right'],
                        'Solicitante (Vendedor)',
                        'Bodeguero Autorizador',
                        ['label' => 'Firma Digital', 'align' => 'center'],
                        ['label' => 'Hash SHA-256', 'align' => 'center'],
                        ['label' => 'Fecha Firma', 'align' => 'center'],
                        ['label' => 'Ingreso Vitrina', 'align' => 'center'],
                        ['label' => 'Estado', 'align' => 'center'],
                        'Observaciones / Motivo',
                    ],
                    'rows'    => $solRows,
                    'totals'  => [
                        'TOTAL ACUMULADO',
                        count($solRows) . ' folios',
                        '',
                        '',
                        ['value' => $totSolicitado, 'type' => 'integer'],
                        ['value' => $totDespachado, 'type' => 'integer'],
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                    ],
                ],
            ],
        ]);

        // Hoja 2: Existencias en Bodega FEFO
        $loteRows = [];
        $sumBodega = 0;
        $sumVitrina = 0;
        foreach ($lotesBodega as $l) {
            $dias = (int) now()->startOfDay()->diffInDays($l->fecha_vencimiento, false);
            $sumBodega += (int) $l->stock_bodega;
            $sumVitrina += (int) $l->stock_vitrina;

            $prioridad = $l->bloqueado_recall_isp
                ? ExcelWorkbookBuilder::badge('CUARENTENA RECALL', 'danger')
                : ($dias <= 30
                    ? ExcelWorkbookBuilder::badge('DESPACHAR HOY (≤30d)', 'danger')
                    : ($dias <= 90 ? ExcelWorkbookBuilder::badge('PRIORIDAD FEFO (≤90d)', 'warning') : ExcelWorkbookBuilder::badge('VIGENCIA ÓPTIMA', 'success')));

            $loteRows[] = [
                ExcelWorkbookBuilder::code($l->numero_lote),
                ExcelWorkbookBuilder::code($l->medicamento->codigo_barra ?? ''),
                ['value' => $l->medicamento->nombre_comercial ?? 'Producto', 'type' => 'bold'],
                $l->medicamento->laboratorio ?? '—',
                ExcelWorkbookBuilder::code($l->fecha_vencimiento->format('d/m/Y')),
                ExcelWorkbookBuilder::integer($dias),
                $prioridad,
                ExcelWorkbookBuilder::integer($l->stock_bodega, null, true),
                ExcelWorkbookBuilder::integer($l->stock_vitrina),
                ExcelWorkbookBuilder::integer((int) $l->stock_bodega + (int) $l->stock_vitrina),
            ];
        }

        $wb->addCorporateSheet('2. Existencias Bodega FEFO', [
            'title'    => 'EXISTENCIAS EN BODEGA CENTRAL ORDENADAS POR PRIORIDAD FEFO',
            'subtitle' => 'Control Físico de Estanterías • Priorización de Salida del Lote con Vencimiento Más Próximo',
            'tables'   => [
                [
                    'headers' => [
                        ['label' => 'N° Lote', 'align' => 'center'],
                        ['label' => 'Código EAN-13', 'align' => 'center'],
                        'Medicamento / Producto',
                        'Laboratorio',
                        ['label' => 'Vencimiento', 'align' => 'center'],
                        ['label' => 'Días Rest.', 'align' => 'right'],
                        ['label' => 'Prioridad Salida', 'align' => 'center'],
                        ['label' => 'Stock Bodega', 'align' => 'right'],
                        ['label' => 'Stock Vitrina', 'align' => 'right'],
                        ['label' => 'Total Fisico', 'align' => 'right'],
                    ],
                    'rows'    => $loteRows,
                    'totals'  => [
                        'TOTAL UNIDADES',
                        '',
                        count($loteRows) . ' lotes',
                        '',
                        '',
                        '',
                        '',
                        ['value' => $sumBodega, 'type' => 'integer'],
                        ['value' => $sumVitrina, 'type' => 'integer'],
                        ['value' => $sumBodega + $sumVitrina, 'type' => 'integer'],
                    ],
                ],
            ],
        ]);

        return $wb->download('Bodega_Firmas_FEFO_PharmaCore_' . now()->format('Ymd_His') . '.xlsx');
    }
}
