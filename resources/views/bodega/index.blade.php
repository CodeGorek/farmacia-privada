@extends('layouts.app')

@section('content')
<div class="container-fluid px-0">
    <!-- Hero Banner Central de Bodega FEFO -->
    <div class="p-4 mb-4 rounded-4 text-white position-relative overflow-hidden"
         style="background: linear-gradient(125deg, #0F172A 0%, #0E7490 55%, #059669 100%); box-shadow: 0 14px 32px -8px rgba(14, 116, 144, 0.35);">
        <div class="row align-items-center g-3">
            <div class="col-lg-8">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="badge bg-warning text-dark fw-bold px-3 py-1 rounded-pill">
                        @if($esBodeguero)
                            VISTA EXCLUSIVA ENCARGADO DE BODEGA FEFO
                        @else
                            CONTROL GERENCIAL DE BODEGA Y TRAZABILIDAD DE FIRMAS
                        @endif
                    </span>
                    <span class="badge text-white px-3 py-1 rounded-pill d-inline-flex align-items-center gap-2 border border-white border-opacity-25" style="background: rgba(255, 255, 255, 0.14);">
                        <span class="scanner-dot" style="background: #34D399;"></span>
                        Escuchando solicitudes de Vendedores en vivo (4s)
                    </span>
                </div>
                <h2 class="fw-extrabold mb-1">
                    <i class="bi bi-box-seam-fill me-2 text-info"></i>Central de Bodega, Despachos Firmados y Reposición a Vitrina
                </h2>
                <p class="mb-0 text-white-50 small">
                    @if($esBodeguero)
                        Aprueba con tu <strong>Firma Digital</strong> las solicitudes de reposición de los vendedores. Al firmar, el stock se descuenta automáticamente de Bodega y queda habilitado para que el vendedor lo agregue a Vitrina.
                    @else
                        Supervisión en tiempo real de todos los movimientos de Bodega, firmas digitales emitidas por el Bodeguero y confirmaciones de ingreso a Vitrina.
                    @endif
                </p>
            </div>
            <div class="col-lg-4 text-lg-end">
                <div class="d-inline-flex flex-wrap justify-content-lg-end align-items-center gap-2">
                    <a href="{{ route('bodega.exportar-excel') }}" class="btn btn-excel-pro rounded-pill px-4 py-2">
                        <i class="bi bi-file-earmark-excel-fill me-1"></i>Exportar Bodega (.xlsx)
                    </a>
                    <div class="px-3 py-2 rounded-4 border border-white border-opacity-20 text-center" style="background: rgba(15, 23, 42, 0.45);">
                        <div class="small text-white-50 text-uppercase fw-bold" style="font-size: 0.68rem;">Pendientes</div>
                        <div class="fs-3 fw-extrabold font-mono text-warning lh-1" id="bodegaPendientesHero">{{ $pendientes->count() }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 shadow-sm d-flex align-items-center gap-2 rounded-4 mb-4">
            <i class="bi bi-patch-check-fill fs-5"></i>
            <span class="fw-semibold">{{ session('success') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger border-0 shadow-sm rounded-4 mb-4">
            <div class="fw-bold mb-1"><i class="bi bi-exclamation-octagon-fill me-1"></i>No se pudo completar la operación:</div>
            <ul class="mb-0 small">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- 4 KPIs de Control de Bodega -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-muted small fw-bold text-uppercase" style="font-size: 0.72rem;">Pendientes de Firma</span>
                    <div class="kpi-icon bg-warning-subtle text-warning-emphasis" style="width: 40px; height: 40px;">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                </div>
                <h3 class="fw-extrabold font-mono text-warning-emphasis mb-0" id="kpiBodegaPendientes">{{ $pendientes->count() }}</h3>
                <div class="small text-muted mt-1">Esperando validación del Bodeguero</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-muted small fw-bold text-uppercase" style="font-size: 0.72rem;">En Tránsito a Vitrina</span>
                    <div class="kpi-icon bg-info-subtle text-info-emphasis" style="width: 40px; height: 40px;">
                        <i class="bi bi-truck"></i>
                    </div>
                </div>
                <h3 class="fw-extrabold font-mono text-info-emphasis mb-0">{{ $enTransito->count() }}</h3>
                <div class="small text-muted mt-1">Descontadas de bodega, por recibir en mesón</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-muted small fw-bold text-uppercase" style="font-size: 0.72rem;">Stock Total en Bodega</span>
                    <div class="kpi-icon bg-primary-subtle text-primary" style="width: 40px; height: 40px;">
                        <i class="bi bi-boxes"></i>
                    </div>
                </div>
                <h3 class="fw-extrabold font-mono text-primary mb-0">{{ number_format($totalUnidadesBodega, 0, ',', '.') }} <small class="fs-6 fw-normal">u.</small></h3>
                <div class="small text-muted mt-1">Vitrina actual: <strong class="font-mono text-dark">{{ number_format($totalUnidadesVitrina, 0, ',', '.') }} u.</strong></div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-muted small fw-bold text-uppercase" style="font-size: 0.72rem;">Despachos Firmados Hoy</span>
                    <div class="kpi-icon bg-success-subtle text-success" style="width: 40px; height: 40px;">
                        <i class="bi bi-pen-fill"></i>
                    </div>
                </div>
                <h3 class="fw-extrabold font-mono text-success mb-0">{{ $despachadasHoy }}</h3>
                <div class="small text-muted mt-1">Lotes FEFO ≤60d en bodega: <strong class="text-danger">{{ $lotesBodegaCriticos->count() }}</strong></div>
            </div>
        </div>
    </div>

    <!-- Bandeja de Solicitudes Pendientes de Firma Digital -->
    <div class="card-pro mb-4 border-warning">
        <div class="card-header bg-warning-subtle d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-extrabold text-dark">
                <i class="bi bi-bell-fill text-danger me-2"></i>1. Solicitudes de Reposición Pendientes (Enviadas por Vendedores)
            </span>
            <span class="badge bg-danger rounded-pill px-3" id="badgePendientesBodegaCard">{{ $pendientes->count() }} pendientes</span>
        </div>
        <div class="card-body p-4">
            @forelse($pendientes as $sol)
                <div class="border rounded-4 p-3 mb-3 shadow-sm bg-white">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-2 mb-3 border-bottom">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="badge bg-dark font-mono px-2.5 py-1.5">{{ $sol->folio }}</span>
                            <span class="badge bg-warning text-dark fw-bold">PENDIENTE DE FIRMA BODEGUERO</span>
                            <span class="small text-muted">
                                <i class="bi bi-person-badge me-1"></i>Solicitado por: <strong>{{ $sol->vendedor->name ?? 'Vendedor POS' }}</strong>
                                ({{ $sol->created_at ? $sol->created_at->format('d/m/Y H:i') : '' }})
                            </span>
                        </div>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-mono fs-6 px-3 py-1">
                            Solicita: {{ $sol->cantidad_solicitada }} u.
                        </span>
                    </div>

                    <div class="row g-3 align-items-center mb-3">
                        <div class="col-md-5">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <div class="text-muted text-uppercase fw-bold" style="font-size: 0.68rem;">Producto y Lote FEFO</div>
                                <div class="fw-extrabold text-dark">{{ $sol->medicamento->nombre_comercial ?? 'Producto' }}</div>
                                <div class="small text-muted">{{ $sol->medicamento->principio_activo ?? '' }} • {{ $sol->medicamento->laboratorio ?? '' }}</div>
                                <div class="mt-2 d-flex flex-wrap gap-2">
                                    <span class="badge bg-dark font-mono">Lote: {{ $sol->lote->numero_lote ?? 'N/A' }}</span>
                                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">
                                        Vence: {{ $sol->lote && $sol->lote->fecha_vencimiento ? $sol->lote->fecha_vencimiento->format('d/m/Y') : '-' }}
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <div class="text-muted text-uppercase fw-bold" style="font-size: 0.68rem;">Disponibilidad Actual</div>
                                <div class="d-flex gap-3 mt-1">
                                    <div>
                                        <div class="small text-muted">En Bodega</div>
                                        <div class="fs-5 fw-extrabold font-mono text-primary">{{ $sol->lote->stock_bodega ?? 0 }} u.</div>
                                    </div>
                                    <div class="border-start ps-3">
                                        <div class="small text-muted">En Vitrina</div>
                                        <div class="fs-5 fw-extrabold font-mono text-success">{{ $sol->lote->stock_vitrina ?? 0 }} u.</div>
                                    </div>
                                </div>
                                @if($sol->observacion_vendedor)
                                    <div class="small text-muted mt-2 pt-2 border-top">
                                        <i class="bi bi-chat-left-text me-1"></i>"{{ $sol->observacion_vendedor }}"
                                    </div>
                                @endif
                            </div>
                        </div>
                        <div class="col-md-3">
                            @if($esBodeguero)
                                <form action="{{ route('bodega.rechazar', $sol) }}" method="POST" class="p-2.5 rounded-3 bg-danger-subtle bg-opacity-25 border border-danger-subtle">
                                    @csrf
                                    <label class="form-label small fw-bold text-danger mb-1">Rechazar solicitud</label>
                                    <input type="text" name="observacion_bodeguero" class="form-control form-control-sm mb-2" placeholder="Motivo (ej. Lote dañado)..." required>
                                    <button type="submit" class="btn btn-outline-danger btn-sm w-100 fw-bold">
                                        <i class="bi bi-x-circle me-1"></i>Rechazar
                                    </button>
                                </form>
                            @else
                                <div class="p-3 rounded-3 bg-light border text-center small text-muted h-100 d-flex flex-column justify-content-center">
                                    <i class="bi bi-shield-lock fs-4 text-primary mb-1"></i>
                                    <div>Solo el <strong>Bodeguero</strong> puede emitir la Firma Digital de salida.</div>
                                </div>
                            @endif
                        </div>
                    </div>

                    @if($esBodeguero)
                        <form action="{{ route('bodega.aprobar', $sol) }}" method="POST" class="p-3 rounded-4 border border-success bg-success-subtle bg-opacity-25">
                            @csrf
                            <div class="row g-2 align-items-end">
                                <div class="col-md-2">
                                    <label class="form-label small fw-bold mb-1">Cant. a Despachar</label>
                                    <input type="number" name="cantidad_despachada" class="form-control form-control-sm font-mono fw-bold text-center"
                                           min="1" max="{{ min($sol->cantidad_solicitada, max(1, (int) ($sol->lote->stock_bodega ?? 1))) }}"
                                           value="{{ min($sol->cantidad_solicitada, (int) ($sol->lote->stock_bodega ?? 0)) }}" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold mb-1">Observación de Despacho (Opcional)</label>
                                    <input type="text" name="observacion_bodeguero" class="form-control form-control-sm" placeholder="Ej. Lote sellado, entregado en bandeja #2">
                                </div>
                                <div class="col-md-3">
                                    <div class="form-check p-2 rounded-3 bg-white border border-success-subtle">
                                        <input class="form-check-input ms-0 me-2" type="checkbox" name="confirmar_firma_digital" value="1" id="firmaCheck{{ $sol->id }}" required>
                                        <label class="form-check-label small fw-bold text-success-emphasis" for="firmaCheck{{ $sol->id }}">
                                            <i class="bi bi-pen-fill me-1"></i>Aplicar mi Firma Digital ({{ auth()->user()->rut }})
                                        </label>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <button type="submit" class="btn btn-verde-medico w-100 fw-bold py-2 rounded-3">
                                        <i class="bi bi-patch-check-fill me-1"></i>Firmar y Descontar Bodega
                                    </button>
                                </div>
                            </div>
                        </form>
                    @endif
                </div>
            @empty
                <div class="text-center py-4 text-muted">
                    <i class="bi bi-check2-circle fs-1 text-success d-block mb-2"></i>
                    <div class="fw-bold text-dark">Sin solicitudes pendientes en Bodega</div>
                    <div class="small">Cuando un Vendedor solicite reposición de productos desde Inventario o POS, aparecerá aquí automáticamente.</div>
                </div>
            @endforelse
        </div>
    </div>

    <!-- Historial Completo de Despachos Firmados y Recepciones en Vitrina (Visible para Bodeguero y Admin/SuperAdmin) -->
    <div class="card-pro mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span><i class="bi bi-journal-check text-primary me-2"></i>2. Registro Oficial de Despachos con Firma Digital y Recepciones en Vitrina</span>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Control Bodeguero • Admin • Super Admin</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light text-muted small text-uppercase">
                        <tr>
                            <th>Folio</th>
                            <th>Producto / Lote FEFO</th>
                            <th>Vendedor Solicitante</th>
                            <th>Bodeguero & Firma Digital</th>
                            <th class="text-center">Cant.</th>
                            <th class="text-center">Estado del Flujo</th>
                            <th>Trazabilidad Temporal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($historial as $h)
                            <tr>
                                <td><span class="badge bg-dark font-mono">{{ $h->folio }}</span></td>
                                <td>
                                    <div class="fw-bold small">{{ $h->medicamento->nombre_comercial ?? 'Producto' }}</div>
                                    <div class="small text-muted font-mono">Lote: {{ $h->lote->numero_lote ?? 'N/A' }}</div>
                                </td>
                                <td>
                                    <div class="small fw-semibold">{{ $h->vendedor->name ?? 'Vendedor' }}</div>
                                    @if($h->observacion_vendedor)
                                        <div class="text-muted" style="font-size: 0.72rem;">{{ $h->observacion_vendedor }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="small fw-semibold">{{ $h->bodeguero->name ?? '—' }}</div>
                                    @if($h->firma_digital_bodeguero)
                                        <span class="badge bg-success-subtle text-success border border-success-subtle font-mono" style="font-size: 0.72rem;">
                                            <i class="bi bi-patch-check-fill me-1"></i>{{ $h->firma_digital_bodeguero }}
                                        </span>
                                        @if($h->hash_integridad)
                                            <div class="text-muted font-mono" style="font-size: 0.65rem;" title="SHA-256: {{ $h->hash_integridad }}">
                                                SHA-256: {{ substr($h->hash_integridad, 0, 14) }}…
                                            </div>
                                        @endif
                                    @elseif($h->observacion_bodeguero)
                                        <div class="text-danger small">{{ $h->observacion_bodeguero }}</div>
                                    @endif
                                </td>
                                <td class="text-center font-mono fw-bold">
                                    {{ $h->estado === 'RECHAZADA' ? $h->cantidad_solicitada : $h->cantidad_despachada }} u.
                                </td>
                                <td class="text-center">
                                    @if($h->estado === 'RECIBIDA_VITRINA')
                                        <span class="badge bg-success text-white rounded-pill px-2.5">
                                            <i class="bi bi-check-all me-1"></i>EN VITRINA
                                        </span>
                                    @elseif($h->estado === 'DESPACHADA_BODEGA')
                                        <span class="badge bg-info text-dark rounded-pill px-2.5">
                                            <i class="bi bi-truck me-1"></i>DESPACHADA (Por recibir)
                                        </span>
                                    @else
                                        <span class="badge bg-danger text-white rounded-pill px-2.5">
                                            <i class="bi bi-x-octagon me-1"></i>RECHAZADA
                                        </span>
                                    @endif
                                </td>
                                <td class="small text-muted font-mono" style="font-size: 0.74rem;">
                                    <div><i class="bi bi-send me-1"></i>Sol.: {{ $h->created_at ? $h->created_at->format('d/m H:i') : '-' }}</div>
                                    @if($h->despachada_at)
                                        <div class="text-primary"><i class="bi bi-pen me-1"></i>Firma: {{ $h->despachada_at->format('d/m H:i') }}</div>
                                    @endif
                                    @if($h->recibida_vitrina_at)
                                        <div class="text-success"><i class="bi bi-shop me-1"></i>Vitrina: {{ $h->recibida_vitrina_at->format('d/m H:i') }}</div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">Aún no existen movimientos registrados en Bodega.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function() {
        let lastCount = {{ $pendientes->count() }};
        setInterval(async () => {
            try {
                const res = await fetch("{{ route('bodega.pendientes.json') }}", { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const data = await res.json();
                if (typeof data.count === 'number' && data.count !== lastCount) {
                    if (data.count > lastCount && window.playScannerBeep) {
                        window.playScannerBeep(true);
                    }
                    window.location.reload();
                }
            } catch (e) {}
        }, 4000);
    })();
</script>
@endpush
