<?php

namespace App\Http\Controllers;

use App\Models\SolicitudVisacion;
use App\Models\LibroControlado;
use App\Models\Medicamento;
use App\Models\AuditoriaSistema;
use App\Support\ExcelWorkbookBuilder;
use Illuminate\Http\Request;

class VisacionQfController extends Controller
{
    private function verificarPermisoQf()
    {
        $user = auth()->user();
        if ($user && in_array($user->rol, ['vendedor', 'bodeguero'], true)) {
            AuditoriaSistema::registrar(
                'ACCESO_DENEGADO_RBAC',
                'Visación Q.F.',
                "Intento no autorizado de {$user->name} ({$user->rol_nombre}) para acceder a Visación de Recetas ISP."
            );
            $rutaDestino = $user->rol === 'bodeguero' ? 'bodega.index' : 'pos.index';
            return redirect()->route($rutaDestino)->with(
                'rbac_warning',
                "Acceso Restringido (Rol actual: {$user->rol_nombre}): Únicamente el Químico Farmacéutico (Director Técnico) está facultado para visar y aprobar recetas médicas."
            );
        }
        return null;
    }

    public function index()
    {
        if ($redirect = $this->verificarPermisoQf()) {
            return $redirect;
        }

        $pendientes = SolicitudVisacion::with('vendedor')
            ->where('estado', 'PENDIENTE')
            ->orderBy('created_at', 'asc')
            ->get();

        $historial = SolicitudVisacion::with(['vendedor', 'quimico'])
            ->whereIn('estado', ['APROBADA', 'RECHAZADA', 'PROCESADA'])
            ->latest()
            ->take(20)
            ->get();

        $libroControlados = LibroControlado::with(['medicamento', 'lote', 'venta'])
            ->latest()
            ->take(15)
            ->get();

        return view('visacion.index', compact('pendientes', 'historial', 'libroControlados'));
    }

    /**
     * Módulo dedicado para revisar el historial de recetas aprobadas y resueltas
     */
    public function historial(Request $request)
    {
        if ($redirect = $this->verificarPermisoQf()) {
            return $redirect;
        }

        $estado = $request->query('estado', 'APROBADA');
        $q = trim((string) $request->query('q', ''));

        $query = SolicitudVisacion::with(['vendedor', 'quimico'])
            ->whereIn('estado', ['APROBADA', 'PROCESADA', 'RECHAZADA'])
            ->latest('aprobada_at')
            ->latest('id');

        if ($estado === 'APROBADA') {
            $query->whereIn('estado', ['APROBADA', 'PROCESADA']);
        } elseif ($estado === 'RECHAZADA') {
            $query->where('estado', 'RECHAZADA');
        }

        if ($q !== '') {
            $query->where(function ($b) use ($q) {
                $b->where('rut_paciente', 'like', "%{$q}%")
                    ->orWhere('nombre_paciente', 'like', "%{$q}%")
                    ->orWhere('numero_receta', 'like', "%{$q}%")
                    ->orWhere('nombre_medico', 'like', "%{$q}%")
                    ->orWhere('codigo_firma_qf', 'like', "%{$q}%");
            });
        }

        $recetas = $query->get();
        $totalAprobadas = SolicitudVisacion::whereIn('estado', ['APROBADA', 'PROCESADA'])->count();
        $totalRechazadas = SolicitudVisacion::where('estado', 'RECHAZADA')->count();

        return view('visacion.historial', compact('recetas', 'estado', 'q', 'totalAprobadas', 'totalRechazadas'));
    }

    /**
     * Endpoint JSON en tiempo real para que el Químico Farmacéutico vea llegar solicitudes sin recargar
     */
    public function pendientesJson()
    {
        if (auth()->check() && in_array(auth()->user()->rol, ['vendedor', 'bodeguero'], true)) {
            return response()->json(['status' => 'forbidden'], 403);
        }

        $pendientes = SolicitudVisacion::with('vendedor')
            ->where('estado', 'PENDIENTE')
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json([
            'status' => 'ok',
            'count' => $pendientes->count(),
            'pendientes' => $pendientes->map(fn($s) => [
                'id' => $s->id,
                'folio' => 'VIS-' . str_pad($s->id, 4, '0', STR_PAD_LEFT),
                'vendedor' => $s->vendedor->name ?? 'Vendedor de Caja',
                'tipo_receta' => $s->tipo_receta,
                'rut_paciente' => $s->rut_paciente,
                'nombre_paciente' => $s->nombre_paciente,
                'rut_medico' => $s->rut_medico,
                'nombre_medico' => $s->nombre_medico,
                'numero_receta' => $s->numero_receta,
                'items' => $s->items_json,
                'monto_total' => (float) $s->monto_total,
                'hora' => $s->created_at->format('d/m/Y H:i:s'),
            ]),
        ]);
    }

    /**
     * El Vendedor desde /pos envía una solicitud de aprobación al Químico Farmacéutico
     */
    public function crearSolicitudDesdePos(Request $request)
    {
        $request->validate([
            'rut_paciente' => 'required|string|max:20',
            'nombre_paciente' => 'required|string|max:150',
            'rut_medico' => 'required|string|max:20',
            'nombre_medico' => 'required|string|max:150',
            'numero_receta' => 'required|string|max:50',
            'tipo_receta' => 'nullable|string|max:40',
            'items' => 'required|array|min:1',
            'monto_total' => 'required|numeric|min:0',
        ]);

        $itemsDetalle = [];
        foreach ($request->items as $item) {
            $med = Medicamento::find($item['medicamento_id'] ?? 0);
            if ($med) {
                $itemsDetalle[] = [
                    'medicamento_id' => $med->id,
                    'codigo_barra' => $med->codigo_barra,
                    'nombre_comercial' => $med->nombre_comercial,
                    'principio_activo' => $med->principio_activo,
                    'es_controlado' => (bool) $med->es_controlado,
                    'requiere_receta' => (bool) $med->requiere_receta,
                    'cantidad' => (int) ($item['cantidad'] ?? 1),
                    'precio_unitario' => (float) $med->precio_unitario,
                ];
            }
        }

        $solicitud = SolicitudVisacion::create([
            'vendedor_id' => auth()->id(),
            'estado' => 'PENDIENTE',
            'tipo_receta' => $request->input('tipo_receta', 'RECETA_RETENIDA'),
            'rut_paciente' => $request->rut_paciente,
            'nombre_paciente' => $request->nombre_paciente,
            'rut_medico' => $request->rut_medico,
            'nombre_medico' => $request->nombre_medico,
            'numero_receta' => $request->numero_receta,
            'items_json' => $itemsDetalle,
            'monto_total' => $request->monto_total,
        ]);

        return response()->json([
            'status' => 'ok',
            'solicitud_id' => $solicitud->id,
            'estado_url' => route('pos.estado-visacion', $solicitud),
            'folio' => 'VIS-' . str_pad($solicitud->id, 4, '0', STR_PAD_LEFT),
            'estado' => $solicitud->estado,
            'mensaje' => 'Solicitud enviada a la bandeja del Químico Farmacéutico. Esperando visación...',
        ]);
    }

    /**
     * El POS del vendedor consulta en tiempo real si el QF ya aprobó o rechazó su solicitud
     */
    public function estadoSolicitudPos(SolicitudVisacion $solicitud)
    {
        return response()->json([
            'status' => 'ok',
            'solicitud_id' => $solicitud->id,
            'folio' => 'VIS-' . str_pad($solicitud->id, 4, '0', STR_PAD_LEFT),
            'estado' => $solicitud->estado,
            'qf_nombre' => $solicitud->quimico->name ?? 'Químico Farmacéutico de Turno',
            'codigo_firma_qf' => $solicitud->codigo_firma_qf,
            'observaciones_qf' => $solicitud->observaciones_qf,
            'aprobada_at' => $solicitud->aprobada_at ? $solicitud->aprobada_at->format('d/m/Y H:i:s') : null,
        ]);
    }

    /**
     * El Químico Farmacéutico aprueba la receta desde /visacion-qf
     */
    public function aprobar(Request $request, SolicitudVisacion $solicitud)
    {
        if ($redirect = $this->verificarPermisoQf()) {
            return $redirect;
        }

        if (auth()->user()->rol === 'qf' && (int) $solicitud->vendedor_id === (int) auth()->id()) {
            $mensaje = 'La solicitud de tu caja debe aprobarla otro químico farmacéutico.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'message' => $mensaje], 403)
                : redirect()->route('visacion.index')->with('rbac_warning', $mensaje);
        }

        $firma = 'QF-ISP-' . strtoupper(substr(md5($solicitud->id . microtime()), 0, 6));

        $solicitud->update([
            'qf_id' => auth()->id(),
            'estado' => 'APROBADA',
            'observaciones_qf' => $request->input('observaciones_qf') ?: 'Visación conforme a Decreto Supremo 466 / 404 MINSAL.',
            'codigo_firma_qf' => $firma,
            'aprobada_at' => now(),
        ]);

        AuditoriaSistema::registrar(
            'APROBAR_RECETA',
            'Visación Q.F.',
            "Aprobó receta {$solicitud->numero_receta} del paciente {$solicitud->nombre_paciente} ({$solicitud->rut_paciente}). Firma: {$firma}."
        );

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'ok',
                'estado' => 'APROBADA',
                'codigo_firma_qf' => $firma,
            ]);
        }

        return redirect()->route('visacion.index')->with('success', "Solicitud VIS-{$solicitud->id} APROBADA con firma digital {$firma}. El vendedor ya tiene liberado el cobro en caja.");
    }

    /**
     * El Químico Farmacéutico rechaza la receta desde /visacion-qf
     */
    public function rechazar(Request $request, SolicitudVisacion $solicitud)
    {
        if ($redirect = $this->verificarPermisoQf()) {
            return $redirect;
        }

        $motivo = $request->input('observaciones_qf') ?: 'Receta rechazada por incumplimiento sanitario (enmendadura o vigencia > 30 días).';

        $solicitud->update([
            'qf_id' => auth()->id(),
            'estado' => 'RECHAZADA',
            'observaciones_qf' => $motivo,
            'aprobada_at' => now(),
        ]);

        AuditoriaSistema::registrar(
            'RECHAZAR_RECETA',
            'Visación Q.F.',
            "Rechazó receta {$solicitud->numero_receta} del paciente {$solicitud->nombre_paciente}. Motivo: {$motivo}"
        );

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'ok',
                'estado' => 'RECHAZADA',
            ]);
        }

        return redirect()->route('visacion.index')->with('success', "Solicitud VIS-{$solicitud->id} RECHAZADA. Se notificó inmediatamente a la caja del vendedor.");
    }

    /**
     * Exportar Historial Oficial de Recetas Visadas por Dirección Técnica (Q.F.) en Excel (.xlsx)
     */
    public function exportarExcel()
    {
        if ($redirect = $this->verificarPermisoQf()) {
            return $redirect;
        }

        $recetas = SolicitudVisacion::with(['vendedor', 'quimico'])
            ->whereIn('estado', ['APROBADA', 'PROCESADA', 'RECHAZADA'])
            ->latest('aprobada_at')
            ->latest('id')
            ->get();

        AuditoriaSistema::registrar(
            'EXPORTAR_EXCEL',
            'Visación Q.F.',
            'Exportó registro sanitario de recetas visadas y controlados ISP en Excel (.xlsx).'
        );

        $aprobadas = $recetas->whereIn('estado', ['APROBADA', 'PROCESADA'])->count();
        $rechazadas = $recetas->where('estado', 'RECHAZADA')->count();
        $montoTotal = (float) $recetas->whereIn('estado', ['APROBADA', 'PROCESADA'])->sum('monto_total');

        $rows = [];
        foreach ($recetas as $r) {
            $meds = collect($r->items_json ?? [])->map(function ($it) {
                $tag = !empty($it['es_controlado']) ? ' [CTRL]' : '';
                return ($it['nombre_comercial'] ?? 'Medicamento') . ' x' . ($it['cantidad'] ?? 1) . $tag;
            })->implode(' | ');

            $estBadge = match ($r->estado) {
                'PROCESADA' => ExcelWorkbookBuilder::badge('DISPENSADA EN CAJA', 'success'),
                'APROBADA'  => ExcelWorkbookBuilder::badge('APROBADA QF', 'info'),
                default     => ExcelWorkbookBuilder::badge('RECHAZADA QF', 'danger'),
            };

            $rows[] = [
                ExcelWorkbookBuilder::code('VIS-' . str_pad((string) $r->id, 4, '0', STR_PAD_LEFT)),
                ExcelWorkbookBuilder::code(($r->aprobada_at ?? $r->created_at)?->format('d/m/Y H:i') ?? ''),
                $r->nombre_paciente,
                ExcelWorkbookBuilder::code($r->rut_paciente),
                $r->nombre_medico,
                ExcelWorkbookBuilder::code($r->rut_medico),
                ExcelWorkbookBuilder::code($r->numero_receta),
                ExcelWorkbookBuilder::badge($r->tipo_receta, str_contains(strtoupper((string) $r->tipo_receta), 'CHEQUE') || str_contains(strtoupper((string) $r->tipo_receta), 'RETENIDA') ? 'warning' : 'info'),
                $meds ?: '—',
                $r->quimico->name ?? 'Q.F. de Turno',
                ExcelWorkbookBuilder::code($r->codigo_firma_qf ?: 'SIN FIRMA'),
                $estBadge,
                ExcelWorkbookBuilder::currency($r->monto_total, null, true),
                $r->observaciones_qf ?: 'Conforme DS 466',
            ];
        }

        $wb = new ExcelWorkbookBuilder('Historial Sanitario de Recetas Visadas — PharmaCore ERP');
        $wb->addCorporateSheet('Recetas Visadas ISP', [
            'title'    => 'REGISTRO SANITARIO DE VISACIÓN DE RECETAS Y FIRMAS DIGITALES Q.F.',
            'subtitle' => 'Fiscalización Dirección Técnica DS 466 / DS 404 / DS 405 MINSAL • Trazabilidad Paciente, Médico y Sello Q.F.',
            'kpis'     => [
                ['label' => 'Total Evaluadas', 'value' => $recetas->count(), 'type' => 'integer'],
                ['label' => 'Visadas y Aprobadas', 'value' => $aprobadas, 'type' => 'integer'],
                ['label' => 'Rechazadas por Q.F.', 'value' => $rechazadas, 'type' => 'integer'],
                ['label' => 'Monto Total Visado', 'value' => $montoTotal, 'type' => 'currency'],
            ],
            'tables'   => [
                [
                    'headers' => [
                        ['label' => 'Folio Visación', 'align' => 'center'],
                        ['label' => 'Fecha Visación', 'align' => 'center'],
                        'Paciente',
                        ['label' => 'RUT Paciente', 'align' => 'center'],
                        'Médico Prescriptor',
                        ['label' => 'RUT Médico', 'align' => 'center'],
                        ['label' => 'N° Receta', 'align' => 'center'],
                        ['label' => 'Tipo Receta', 'align' => 'center'],
                        'Medicamentos Prescritos',
                        'Químico Farmacéutico',
                        ['label' => 'Firma Digital Q.F.', 'align' => 'center'],
                        ['label' => 'Estado', 'align' => 'center'],
                        ['label' => 'Monto Ticket', 'align' => 'right'],
                        'Dictamen / Observación Sanitaria',
                    ],
                    'rows'    => $rows,
                    'totals'  => [
                        'TOTAL VISADO',
                        count($rows) . ' recetas',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        ['value' => $montoTotal, 'type' => 'currency'],
                        '',
                    ],
                ],
            ],
        ]);

        return $wb->download('Historial_Recetas_Visadas_ISP_' . now()->format('Ymd_His') . '.xlsx');
    }
}
