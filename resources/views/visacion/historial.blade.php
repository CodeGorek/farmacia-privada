@extends('layouts.app')

@section('content')
@php
    $montoTotalVisado = (float) $recetas->whereIn('estado', ['APROBADA', 'PROCESADA'])->sum('monto_total');
    $totalEvaluadas = $totalAprobadas + $totalRechazadas;
@endphp
<div class="container-fluid px-0">
    <!-- Hero Banner Clínico de Archivo de Recetas Visadas ISP -->
    <div class="p-4 mb-4 rounded-4 text-white position-relative overflow-hidden"
         style="background: linear-gradient(125deg, #064E3B 0%, #047857 52%, #0F172A 100%); box-shadow: 0 14px 32px -8px rgba(4, 120, 87, 0.38);">
        <div class="row align-items-center g-3">
            <div class="col-lg-8">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="badge bg-warning text-dark fw-bold px-3 py-1 rounded-pill">
                        <i class="bi bi-shield-check me-1"></i>ARCHIVO SANITARIO ISP • DS 466 / DS 404 / DS 405
                    </span>
                    <span class="badge text-white px-3 py-1 rounded-pill border border-white border-opacity-25 font-mono small" style="background: rgba(255, 255, 255, 0.14);">
                        Trazabilidad de Firmas Digitales Q.F.
                    </span>
                </div>
                <h2 class="fw-extrabold mb-1">Historial Oficial de Recetas Visadas y Resoluciones Q.F.</h2>
                <p class="mb-0 text-white-50 small">
                    Auditoría clínica completa de recetas retenidas, recetas cheque y psicotrópicos evaluados por Dirección Técnica con sello digital verificable.
                </p>
            </div>
            <div class="col-lg-4 text-lg-end">
                <div class="d-flex flex-wrap justify-content-lg-end gap-2">
                    <a href="{{ route('visacion.exportar-excel') }}" class="btn btn-excel-pro rounded-pill px-4 py-2">
                        <i class="bi bi-file-earmark-excel-fill me-1"></i>Exportar Excel (.xlsx)
                    </a>
                    <a href="{{ route('visacion.index') }}" class="btn btn-outline-light fw-bold rounded-pill px-3 py-2">
                        <i class="bi bi-inbox-fill me-1"></i>Bandeja en Vivo
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- 4 KPIs Clínicos de Visación -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-bold text-uppercase" style="font-size: 0.72rem;">Total Recetas Evaluadas</div>
                        <h3 class="fw-extrabold font-mono text-dark mb-0 mt-1">{{ $totalEvaluadas }}</h3>
                        <div class="small text-muted mt-1">Expedientes auditados por D.T.</div>
                    </div>
                    <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-journal-medical"></i></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-bold text-uppercase" style="font-size: 0.72rem;">Aprobadas / Dispensadas</div>
                        <h3 class="fw-extrabold font-mono text-success mb-0 mt-1">{{ $totalAprobadas }}</h3>
                        <div class="small text-success fw-semibold mt-1">Con firma digital Q.F. emitida</div>
                    </div>
                    <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-patch-check-fill"></i></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-bold text-uppercase" style="font-size: 0.72rem;">Rechazadas por Norma</div>
                        <h3 class="fw-extrabold font-mono text-danger mb-0 mt-1">{{ $totalRechazadas }}</h3>
                        <div class="small text-muted mt-1">Bloqueadas antes del cobro POS</div>
                    </div>
                    <div class="kpi-icon bg-danger-subtle text-danger"><i class="bi bi-shield-fill-x"></i></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-bold text-uppercase" style="font-size: 0.72rem;">Monto Visado Visible</div>
                        <h3 class="fw-extrabold font-mono text-primary mb-0 mt-1">${{ number_format($montoTotalVisado, 0, ',', '.') }}</h3>
                        <div class="small text-muted mt-1">Dispensación autorizada CLP</div>
                    </div>
                    <div class="kpi-icon bg-info-subtle text-info-emphasis"><i class="bi bi-cash-stack"></i></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Barra de Filtros Avanzados -->
    <div class="card-pro mb-4">
        <div class="card-body p-3">
            <form method="GET" action="{{ route('visacion.historial') }}" class="row g-2 align-items-center">
                <div class="col-lg-6">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-dark text-white"><i class="bi bi-search"></i></span>
                        <input type="text" name="q" value="{{ $q }}" class="form-control" placeholder="Buscar por RUT paciente, nombre, folio de receta, médico o código de firma Q.F...">
                    </div>
                </div>
                <div class="col-lg-3">
                    <select name="estado" class="form-select form-select-sm fw-semibold">
                        <option value="APROBADA" {{ $estado === 'APROBADA' ? 'selected' : '' }}>✓ Recetas Aprobadas / Dispensadas</option>
                        <option value="TODAS" {{ $estado === 'TODAS' ? 'selected' : '' }}>◈ Todas las Resoluciones (Aprobadas y Rechazadas)</option>
                        <option value="RECHAZADA" {{ $estado === 'RECHAZADA' ? 'selected' : '' }}>✕ Solo Recetas Rechazadas</option>
                    </select>
                </div>
                <div class="col-lg-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm fw-bold px-4 flex-grow-1">
                        <i class="bi bi-funnel-fill me-1"></i>Aplicar Filtro
                    </button>
                    <a href="{{ route('visacion.historial') }}" class="btn btn-outline-secondary btn-sm px-3">Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Tabla de Recetas Visadas -->
    <div class="card-pro">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <i class="bi bi-clipboard2-pulse-fill text-success me-2"></i>
                <span>Libro Electrónico de Visaciones y Dictámenes Sanitarios</span>
            </div>
            <span class="badge bg-dark rounded-pill font-mono">{{ $recetas->count() }} {{ $recetas->count() === 1 ? 'expediente' : 'expedientes' }}</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th class="ps-3">Expediente / Fecha</th>
                            <th>Resolución & Sello Digital</th>
                            <th>Paciente</th>
                            <th>Médico Prescriptor & Folio</th>
                            <th>Prescripción & Monto</th>
                            <th>Q.F. Firmante</th>
                            <th class="pe-3">Dictamen Clínico</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recetas as $rec)
                            @php
                                $tiposRecetaMap = [
                                    'RECETA_CHEQUE' => 'Receta Cheque Estupefaciente',
                                    'RECETA_RETENIDA' => 'Receta Médica Retenida',
                                    'RECETA_SIMPLE' => 'Receta Médica Simple',
                                ];
                                $esAprobada = in_array($rec->estado, ['APROBADA', 'PROCESADA'], true);
                            @endphp
                            <tr>
                                <td class="ps-3 small">
                                    <span class="badge bg-dark font-mono px-2.5 py-1">VIS-{{ str_pad($rec->id, 4, '0', STR_PAD_LEFT) }}</span>
                                    <div class="text-muted font-mono mt-1" style="font-size: 0.74rem;">
                                        {{ ($rec->aprobada_at ?? $rec->updated_at)->format('d/m/Y H:i') }}
                                    </div>
                                </td>
                                <td>
                                    @if($rec->estado === 'PROCESADA')
                                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1">
                                            <i class="bi bi-check2-all me-1"></i>DISPENSADA EN CAJA
                                        </span>
                                    @elseif($esAprobada)
                                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle px-2.5 py-1">
                                            <i class="bi bi-patch-check-fill me-1"></i>APROBADA Q.F.
                                        </span>
                                    @else
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2.5 py-1">
                                            <i class="bi bi-x-octagon-fill me-1"></i>RECHAZADA
                                        </span>
                                    @endif
                                    @if($rec->codigo_firma_qf)
                                        <div class="mt-1">
                                            <span class="badge bg-light text-primary border font-mono" style="font-size: 0.72rem;">
                                                <i class="bi bi-key-fill me-1"></i>{{ $rec->codigo_firma_qf }}
                                            </span>
                                        </div>
                                    @endif
                                </td>
                                <td class="small">
                                    <div class="fw-bold text-dark">{{ $rec->nombre_paciente }}</div>
                                    <div class="text-muted font-mono" style="font-size: 0.76rem;">RUT: {{ $rec->rut_paciente }}</div>
                                </td>
                                <td class="small">
                                    <div class="fw-semibold text-dark">{{ $rec->nombre_medico }}</div>
                                    <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-mono">
                                            {{ $rec->numero_receta }}
                                        </span>
                                    </div>
                                    <div class="text-muted mt-0.5" style="font-size: 0.72rem;">
                                        {{ $tiposRecetaMap[$rec->tipo_receta] ?? ucwords(strtolower(str_replace('_', ' ', $rec->tipo_receta))) }}
                                    </div>
                                </td>
                                <td class="small">
                                    @foreach(($rec->items_json ?? []) as $it)
                                        <div class="d-flex align-items-center gap-1 mb-0.5">
                                            <span class="fw-bold text-dark">{{ $it['nombre_comercial'] ?? 'Medicamento' }}</span>
                                            <span class="badge bg-dark font-mono">x{{ $it['cantidad'] ?? 1 }}</span>
                                            @if(!empty($it['es_controlado']))
                                                <span class="badge bg-danger" style="font-size: 0.65rem;">CTRL</span>
                                            @endif
                                        </div>
                                    @endforeach
                                    <div class="text-success fw-extrabold font-mono mt-1">
                                        ${{ number_format($rec->monto_total, 0, ',', '.') }}
                                    </div>
                                </td>
                                <td class="small">
                                    <div class="fw-bold text-dark">{{ $rec->quimico->name ?? 'Director Técnico Q.F.' }}</div>
                                    <div class="text-muted" style="font-size: 0.73rem;">
                                        Caja origen: <strong>{{ $rec->vendedor->name ?? 'Terminal POS' }}</strong>
                                    </div>
                                </td>
                                <td class="pe-3 small text-muted" style="max-width: 230px;">
                                    {{ $rec->observaciones_qf ?: 'Prescripción validada conforme a DS 466 MINSAL.' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-5">
                                    <i class="bi bi-clipboard2-x fs-2 d-block mb-2 opacity-50"></i>
                                    No se encontraron expedientes de recetas para el criterio consultado.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
