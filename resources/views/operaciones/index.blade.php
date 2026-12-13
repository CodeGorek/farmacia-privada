@extends('layouts.app')

@section('content')
@php
    $puedeVerSanitario = auth()->check() && in_array(auth()->user()->rol, ['qf', 'admin', 'superadmin', 'bodeguero'], true);
    $esVendedor = !$puedeVerSanitario;
    $tabActiva = request('tab', session('active_tab', 'recall'));
    if (!in_array($tabActiva, ['recall', 'oc', 'ram'], true)) {
        $tabActiva = 'recall';
    }
    $vinoDeTabAbajo = session()->has('active_tab') || request()->has('tab');
@endphp
<div class="container-fluid px-0">
    <!-- Banner Principal de Operaciones Sanitarias y ERP -->
    <div class="p-4 mb-4 rounded-4 text-white d-flex flex-wrap justify-content-between align-items-center gap-3"
         style="background: linear-gradient(125deg, #0F172A 0%, #1E3A8A 50%, #047857 100%); box-shadow: 0 12px 28px -8px rgba(15, 23, 42, 0.35);">
        <div>
            @if($esVendedor)
                <span class="badge bg-info text-dark fw-bold px-3 py-1 rounded-pill mb-2 text-wrap text-start">
                    <i class="bi bi-receipt me-1"></i>MÓDULO DE CAJA Y FACTURACIÓN SII
                </span>
                <h2 class="fw-extrabold mb-1">Mi Caja Z y Boletas Electrónicas SII</h2>
                <p class="mb-0 text-white-50 small">
                    Apertura, arqueo y cierre de turno (Reporte Z), impresión de Boletas Electrónicas DTE 39 y emisión de Notas de Crédito DTE 61.
                </p>
            @else
                <span class="badge bg-warning text-dark fw-bold px-3 py-1 rounded-pill mb-2 text-wrap text-start">
                    <i class="bi bi-building-check me-1"></i>CUMPLIMIENTO SII • ISP • SEREMI • LEY CENABAST
                </span>
                <h2 class="fw-extrabold mb-1">Centro de Operaciones: Caja Z, Boletas SII, Cadena de Frío, Recall ISP y CENABAST</h2>
                <p class="mb-0 text-white-50 small">
                    Arqueo y cierre de turno (Reporte Z), emisión de Boletas Electrónicas DTE 39 / Notas de Crédito DTE 61, bitácora térmica DS 466, bloqueo de lotes por Recall ISP y Farmacovigilancia.
                </p>
            @endif
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="{{ route('operaciones.exportar-excel') }}" class="btn btn-excel-pro rounded-pill px-4 py-2 text-nowrap">
                <i class="bi bi-file-earmark-excel-fill me-1"></i>{{ $esVendedor ? 'Exportar Mi Caja Z (.xlsx)' : 'Exportar Operaciones (.xlsx)' }}
            </a>
        </div>
    </div>

    @if(session('success') && !$vinoDeTabAbajo)
        <div class="alert alert-success border-0 shadow-sm rounded-4 d-flex align-items-center gap-2 mb-4">
            <i class="bi bi-check-circle-fill fs-5"></i>
            <span class="fw-semibold">{{ session('success') }}</span>
        </div>
    @endif

    @if(session('webpay_error') && !$vinoDeTabAbajo)
        <div class="alert alert-danger border-0 shadow-sm rounded-4 d-flex align-items-center gap-2 mb-4">
            <i class="bi bi-exclamation-octagon-fill fs-5"></i>
            <span class="fw-semibold">{{ session('webpay_error') }}</span>
        </div>
    @endif

    <!-- FILA 1: APERTURA / ARQUEO DE CAJA Z Y BITÁCORA DE TEMPERATURA / CADENA DE FRÍO ISP -->
    <div class="row g-4 mb-4">
        <!-- 1. Apertura, Arqueo y Cierre de Caja Z por Turno -->
        <div class="{{ $esVendedor ? 'col-12' : 'col-lg-6' }}">
            <div class="card-pro h-100">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <i class="bi bi-cash-stack text-success me-2"></i>
                        <span>1. Apertura, Arqueo y Cierre de Caja #{{ $numeroCaja }} (Reporte Z)</span>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        @if(auth()->check() && auth()->user()->isAdminOrSuper())
                            <div class="btn-group btn-group-sm" role="group" aria-label="Selector de Caja">
                                @for($c = 1; $c <= 4; $c++)
                                    <a href="{{ route('operaciones.index', ['caja' => $c]) }}"
                                       class="btn {{ $numeroCaja === $c ? 'btn-primary fw-bold' : 'btn-outline-primary' }}">
                                        Caja {{ $c }}
                                    </a>
                                @endfor
                            </div>
                        @else
                            <span class="badge bg-primary rounded-pill">Tu Turno: Caja #{{ $numeroCaja }}</span>
                        @endif
                        @if($cajaActual)
                            <span class="badge bg-success rounded-pill">CAJA #{{ $numeroCaja }} ABIERTA</span>
                        @else
                            <span class="badge bg-secondary rounded-pill">CAJA #{{ $numeroCaja }} CERRADA</span>
                        @endif
                    </div>
                </div>
                <div class="card-body p-4">
                    @php
                        $fondoInicial = $cajaActual ? (float) $cajaActual->fondo_fijo_inicial : 50000;
                        $efectivoEsperado = $fondoInicial + $efectivoHoy;
                    @endphp
                    <div class="row g-2 mb-3 text-center">
                        <div class="col-6 col-sm-3">
                            <div class="p-2 rounded-3 bg-light border h-100">
                                <div class="text-muted" style="font-size: 0.7rem;">Fondo Inicial</div>
                                <div class="fw-bold font-mono">${{ number_format($fondoInicial, 0, ',', '.') }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-3">
                            <div class="p-2 rounded-3 bg-success-subtle border border-success-subtle h-100">
                                <div class="text-success" style="font-size: 0.7rem;">Ventas Efectivo</div>
                                <div class="fw-bold font-mono text-success">${{ number_format($efectivoHoy, 0, ',', '.') }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-3">
                            <div class="p-2 rounded-3 bg-primary-subtle border border-primary-subtle h-100">
                                <div class="text-primary" style="font-size: 0.7rem;">TBK Débito/Créd.</div>
                                <div class="fw-bold font-mono text-primary">${{ number_format($debitoHoy + $creditoHoy, 0, ',', '.') }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-3">
                            <div class="p-2 rounded-3 bg-warning-subtle border border-warning-subtle h-100">
                                <div class="text-dark fw-semibold" style="font-size: 0.7rem;">Esperado Gaveta</div>
                                <div class="fw-extrabold font-mono text-dark">${{ number_format($efectivoEsperado, 0, ',', '.') }}</div>
                            </div>
                        </div>
                    </div>

                    @if($cajaActual)
                        <form action="{{ route('operaciones.caja.cerrar', $cajaActual) }}" method="POST" class="p-3 rounded-3 border bg-light">
                            @csrf
                            <h6 class="fw-bold small mb-2"><i class="bi bi-calculator me-1 text-primary"></i>Ejecutar Cierre y Arqueo Z de Turno</h6>
                            <div class="row g-2 align-items-end">
                                <div class="col-md-5">
                                    <label class="form-label small fw-bold mb-1">Efectivo Físico Contado ($)</label>
                                    <input type="number" name="efectivo_fisico_declarado" class="form-control form-control-sm font-mono fw-bold" value="{{ $efectivoEsperado }}" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold mb-1">Observación Arqueo</label>
                                    <input type="text" name="observaciones" class="form-control form-control-sm" placeholder="Cuadratura exacta">
                                </div>
                                <div class="col-md-3 d-grid">
                                    <button type="submit" class="btn btn-sm btn-danger fw-bold py-2">
                                        Emitir Cierre Z
                                    </button>
                                </div>
                            </div>
                        </form>
                    @else
                        <form action="{{ route('operaciones.caja.abrir') }}" method="POST" class="p-3 rounded-3 border bg-light">
                            @csrf
                            <input type="hidden" name="numero_caja" value="{{ $numeroCaja }}">
                            <h6 class="fw-bold small mb-2">Abrir Nuevo Turno en Caja #{{ $numeroCaja }}</h6>
                            <div class="row g-2 align-items-end">
                                <div class="col-md-5">
                                    <label class="form-label small fw-bold mb-1">Fondo Fijo Inicial (Sencillo $)</label>
                                    <input type="number" name="fondo_fijo_inicial" class="form-control form-control-sm font-mono fw-bold" value="50000" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold mb-1">Observación</label>
                                    <input type="text" name="observaciones" class="form-control form-control-sm" value="Apertura Turno Mañana">
                                </div>
                                <div class="col-md-3 d-grid">
                                    <button type="submit" class="btn btn-sm btn-verde-medico fw-bold py-2">
                                        Abrir Caja
                                    </button>
                                </div>
                            </div>
                        </form>
                    @endif

                    <!-- Historial de Cierres Z Emitidos para esta Caja -->
                    <div class="mt-3 pt-3 border-top">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small fw-bold text-uppercase text-muted"><i class="bi bi-clock-history me-1"></i>Historial de Cierres Z — Caja #{{ $numeroCaja }}</span>
                            <span class="badge bg-light text-dark border">{{ $historialCajas->where('estado', 'CERRADA')->count() }} emitidos</span>
                        </div>
                        <div class="table-responsive border rounded-3">
                            <table class="table table-sm table-hover mb-0 align-middle small">
                                <thead class="table-light">
                                    <tr>
                                        <th>Folio Z / Cierre</th>
                                        <th>Cajero</th>
                                        <th class="text-end">Declarado</th>
                                        <th class="text-end">Dif.</th>
                                        <th class="text-end">Reporte</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($historialCajas->where('estado', 'CERRADA')->take(5) as $hc)
                                        <tr>
                                            <td class="font-mono">
                                                <strong>Z-{{ str_pad($hc->id, 4, '0', STR_PAD_LEFT) }}</strong>
                                                <div class="text-muted" style="font-size: 0.7rem;">{{ $hc->cierre_at?->format('d/m/Y H:i') }}</div>
                                            </td>
                                            <td>{{ \Illuminate\Support\Str::limit($hc->user->name ?? 'N/A', 18) }}</td>
                                            <td class="text-end font-mono fw-bold">${{ number_format($hc->efectivo_fisico_declarado, 0, ',', '.') }}</td>
                                            <td class="text-end font-mono fw-bold {{ (float) $hc->diferencia_arqueo == 0 ? 'text-success' : 'text-danger' }}">
                                                ${{ number_format($hc->diferencia_arqueo, 0, ',', '.') }}
                                            </td>
                                            <td class="text-end text-nowrap">
                                                <a href="{{ route('operaciones.caja.reporte-z', $hc) }}" target="_blank" class="btn btn-xs btn-outline-dark py-0 px-2 small fw-bold text-nowrap">
                                                    <i class="bi bi-printer me-1"></i>Ver Z
                                                </a>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center text-muted py-2">Aún no se han emitido Cierres Z en Caja #{{ $numeroCaja }}.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @if(!$esVendedor)
        <!-- 2. Bitácora Diaria de Temperatura y Cadena de Frío ISP (DS 466) -->
        <div class="col-lg-6">
            <div class="card-pro h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-thermometer-snow text-info me-2"></i>2. Bitácora de Temperatura y Cadena de Frío ISP (DS 466)</span>
                    <span class="badge bg-info-subtle text-info-emphasis rounded-pill">2 Controles Diarios</span>
                </div>
                <div class="card-body p-4">
                    <form action="{{ route('operaciones.temperatura.store') }}" method="POST" class="mb-3">
                        @csrf
                        <div class="row g-2 align-items-end">
                            <div class="col-md-3">
                                <label class="form-label small fw-bold mb-1">Jornada</label>
                                <select name="jornada" class="form-select form-select-sm fw-semibold">
                                    <option value="MANANA_09H">☀️ 09:00 AM</option>
                                    <option value="TARDE_17H">🌇 17:00 PM</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold mb-1">Sala (18°-25°C)</label>
                                <input type="number" step="0.1" name="temp_sala" class="form-control form-control-sm font-mono fw-bold" value="21.4" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold mb-1">HR (%)</label>
                                <input type="number" name="humedad_sala" class="form-control form-control-sm font-mono" value="48" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold mb-1 text-primary">Refrig. Frío (2°-8°C)</label>
                                <div class="input-group input-group-sm">
                                    <input type="number" step="0.1" name="temp_refrigerador" class="form-control font-mono fw-bold border-primary" value="4.2" required>
                                    <button type="submit" class="btn btn-primary fw-bold">Registrar</button>
                                </div>
                            </div>
                        </div>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0 align-middle small">
                            <thead class="table-light">
                                <tr>
                                    <th>Fecha / Jornada</th>
                                    <th>Sala / HR</th>
                                    <th>Refrigerador</th>
                                    <th>Estado ISP</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($temperaturas->take(3) as $t)
                                    <tr>
                                        <td class="font-mono text-nowrap">{{ $t->created_at->format('d/m H:i') }} <span class="text-muted">({{ $t->jornada === 'MANANA_09H' ? 'Mañana 09:00' : 'Tarde 17:00' }})</span></td>
                                        <td class="font-mono">{{ $t->temp_sala }}°C • {{ $t->humedad_sala }}%</td>
                                        <td class="font-mono fw-bold text-primary">{{ $t->temp_refrigerador }}°C</td>
                                        <td>
                                            @if($t->conforme_isp)
                                                <span class="badge bg-success-subtle text-success">✓ Conforme DS 466</span>
                                            @else
                                                <span class="badge bg-danger">⚠️ Fuera de Rango</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        @endif
    </div>

    <!-- FILA 2: BOLETAS ELECTRÓNICAS SII (DTE 39) Y NOTAS DE CRÉDITO / ANULACIONES (DTE 61) -->
    <div class="card-pro mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <i class="bi bi-receipt text-primary me-2"></i>
                <span>3. Emisión de Boletas Electrónicas SII (DTE 39) y Anulación con Nota de Crédito (DTE 61 + Reintegro FEFO)</span>
            </div>
            <span class="badge bg-primary-subtle text-primary rounded-pill">Facturación Electrónica SII</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light text-muted small text-uppercase">
                        <tr>
                            <th>Folio SII / Hora</th>
                            <th>RUT Cliente / Convenio</th>
                            <th>Medicamentos & Lotes FEFO</th>
                            <th>Medio Pago / TBK</th>
                            <th class="text-end">Total</th>
                            <th class="text-end">Acciones Tributarias SII</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($ultimasVentas as $v)
                            <tr class="{{ $v->anulada ? 'table-danger bg-opacity-10' : '' }}">
                                <td>
                                    <span class="badge {{ $v->anulada ? 'bg-danger' : 'bg-dark' }} font-mono">
                                        {{ $v->folio_dte_sii ?? ('DTE39-0010' . $v->id) }}
                                    </span>
                                    <div class="text-muted font-mono" style="font-size: 0.72rem;">{{ $v->created_at->format('d/m/Y H:i') }}</div>
                                </td>
                                <td class="small">
                                    <div class="fw-bold font-mono">{{ $v->rut_cliente ?: 'Particular' }}</div>
                                    <div class="text-muted">{{ $v->convenio->nombre ?? 'Tarifa Normal' }}</div>
                                </td>
                                <td class="small">
                                    @foreach($v->detalles as $d)
                                        <div>
                                            <strong>{{ $d->medicamento->nombre_comercial ?? 'Med' }}</strong>
                                            <span class="badge bg-primary-subtle text-primary font-mono ms-1">{{ $d->numero_lote }} (x{{ $d->cantidad }})</span>
                                        </div>
                                    @endforeach
                                </td>
                                <td class="small">
                                    <span class="badge bg-info-subtle text-info-emphasis border text-uppercase">{{ $v->metodo_pago }}</span>
                                    @if($v->codigo_autorizacion_tbk)
                                        <div class="font-mono text-muted" style="font-size: 0.7rem;">{{ $v->codigo_autorizacion_tbk }}</div>
                                    @endif
                                </td>
                                <td class="text-end fw-extrabold font-mono {{ $v->anulada ? 'text-decoration-line-through text-danger' : 'text-success' }}">
                                    ${{ number_format($v->total, 0, ',', '.') }}
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex gap-1">
                                        <a href="{{ route('operaciones.boleta', $v) }}" class="btn btn-sm btn-outline-dark fw-semibold text-nowrap">
                                            <i class="bi bi-printer me-1"></i>Boleta SII
                                        </a>
                                        @if(!$v->anulada)
                                            <form action="{{ route('operaciones.venta.anular', $v) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-danger fw-semibold text-nowrap" title="Emitir Nota de Crédito DTE 61 y devolver stock al lote FEFO">
                                                    <i class="bi bi-arrow-counterclockwise me-1"></i>Nota Crédito DTE 61
                                                </button>
                                            </form>
                                        @else
                                            <span class="badge bg-danger">ANULADA (NC 61)</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if(!$esVendedor)
    <!-- PESTAÑAS INDEPENDIENTES: 4. RECALL ISP | 5. ÓRDENES DE COMPRA & CSV | 6. FARMACOVIGILANCIA RAM -->
    <div class="card-pro" id="seccion-pestanas-sanitarias">
        <div class="card-header p-3 bg-light">
            <ul class="nav nav-pills gap-2" id="tabsOperacionesSanitarias" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ $tabActiva === 'recall' ? 'active' : '' }} fw-bold rounded-pill px-4" id="tab-recall-btn" data-bs-toggle="pill" data-bs-target="#pane-recall" type="button" role="tab">
                        <i class="bi bi-radioactive text-danger me-1"></i>4. Recall ISP y Cuarentena de Lotes
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ $tabActiva === 'oc' ? 'active' : '' }} fw-bold rounded-pill px-4" id="tab-oc-btn" data-bs-toggle="pill" data-bs-target="#pane-oc" type="button" role="tab">
                        <i class="bi bi-truck me-1"></i>5. Órdenes de Compra & Ley CENABAST (+ CSV)
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ $tabActiva === 'ram' ? 'active' : '' }} fw-bold rounded-pill px-4" id="tab-ram-btn" data-bs-toggle="pill" data-bs-target="#pane-ram" type="button" role="tab">
                        <i class="bi bi-heart-pulse-fill text-danger me-1"></i>6. Farmacovigilancia RAM & Reclamos
                    </button>
                </li>
            </ul>
        </div>
        <div class="card-body p-4">
            @if(session('success') && $vinoDeTabAbajo)
                <div class="alert alert-success border-0 shadow-sm rounded-3 d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-check-circle-fill fs-5"></i>
                        <span class="fw-semibold">{{ session('success') }}</span>
                    </div>
                    @if(session('oc_pdf_url') || session('oc_csv_url'))
                        <div class="d-flex flex-wrap gap-2">
                            @if(session('oc_csv_url'))
                                <a href="{{ session('oc_csv_url') }}" class="btn btn-sm btn-success fw-bold rounded-pill px-3 text-nowrap">
                                    <i class="bi bi-filetype-csv me-1"></i>Descargar CSV de esta OC
                                </a>
                            @endif
                            @if(session('oc_pdf_url'))
                                <a href="{{ session('oc_pdf_url') }}" target="_blank" class="btn btn-sm btn-danger fw-bold rounded-pill px-3 text-nowrap">
                                    <i class="bi bi-file-earmark-pdf-fill me-1"></i>Ver Orden de Compra en PDF
                                </a>
                            @endif
                        </div>
                    @endif
                </div>
            @endif

            @if(session('webpay_error') && $vinoDeTabAbajo)
                <div class="alert alert-danger border-0 shadow-sm rounded-3 d-flex align-items-center gap-2 mb-3">
                    <i class="bi bi-exclamation-octagon-fill fs-5"></i>
                    <span class="fw-semibold">{{ session('webpay_error') }}</span>
                </div>
            @endif

            <div class="tab-content" id="tabsOperacionesContent">
                <!-- PESTAÑA 4: RECALL ISP Y CUARENTENA DE LOTES -->
                <div class="tab-pane fade {{ $tabActiva === 'recall' ? 'show active' : '' }}" id="pane-recall" role="tabpanel">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="fw-extrabold mb-0"><i class="bi bi-radioactive text-danger me-2"></i>Recall ISP y Cuarentena de Lotes</h6>
                        <span class="badge bg-danger-subtle text-danger rounded-pill">Seguridad Sanitaria ISP</span>
                    </div>
                    <div class="table-responsive border rounded-3">
                        <table class="table table-hover mb-0 align-middle small">
                            <thead class="table-light text-muted text-uppercase">
                                <tr>
                                    <th>Lote</th>
                                    <th>Medicamento / Vencimiento</th>
                                    <th class="text-center">Vitrina / Cuarentena</th>
                                    <th class="text-end">Acción ISP</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($lotes as $lote)
                                    <tr class="{{ $lote->bloqueado_recall_isp ? 'table-danger' : '' }}">
                                        <td><span class="badge bg-dark font-mono">{{ $lote->numero_lote }}</span></td>
                                        <td>
                                            <div class="fw-bold">{{ $lote->medicamento->nombre_comercial ?? '' }}</div>
                                            <div class="text-muted">Vence: {{ $lote->fecha_vencimiento->format('d/m/Y') }}</div>
                                        </td>
                                        <td class="text-center font-mono">
                                            <span class="badge bg-primary-subtle text-primary">Vit: {{ $lote->stock_vitrina }} u.</span>
                                            @if($lote->stock_cuarentena > 0)
                                                <span class="badge bg-danger ms-1">Cuar: {{ $lote->stock_cuarentena }} u.</span>
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            <form action="{{ route('operaciones.lote.recall', $lote) }}" method="POST" class="m-0">
                                                @csrf
                                                @if($lote->bloqueado_recall_isp)
                                                    <button type="submit" class="btn btn-sm btn-success fw-bold">Liberar Lote</button>
                                                @else
                                                    <button type="submit" class="btn btn-sm btn-outline-danger fw-semibold">Bloquear Recall ISP</button>
                                                @endif
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- PESTAÑA 5: ÓRDENES DE COMPRA & LEY CENABAST + IMPORTACIÓN CSV -->
                <div class="tab-pane fade {{ $tabActiva === 'oc' ? 'show active' : '' }}" id="pane-oc" role="tabpanel">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <h6 class="fw-extrabold mb-0"><i class="bi bi-truck text-primary me-2"></i>Órdenes de Compra & Ley CENABAST</h6>
                        <a href="{{ route('operaciones.oc.plantilla-csv') }}" class="btn btn-sm btn-outline-success fw-bold rounded-pill px-3" title="Descarga todas las OCs emitidas pendientes en formato CSV listo para recepcionar">
                            <i class="bi bi-download me-1"></i>Descargar CSV de OCs Emitidas / Plantilla
                        </a>
                    </div>

                    <div class="row g-4 mb-4">
                        <div class="col-lg-6">
                            <form action="{{ route('operaciones.oc.store') }}" method="POST" class="p-3 rounded-3 bg-light border h-100">
                                @csrf
                                <div class="fw-bold small mb-2 text-primary"><i class="bi bi-cart-plus me-1"></i>Emitir Orden de Compra Directa</div>
                                <div class="row g-2 mb-2">
                                    <div class="col-6">
                                        <label class="form-label small fw-bold mb-1">Proveedor / Droguería</label>
                                        <select name="proveedor" class="form-select form-select-sm fw-semibold">
                                            <option value="CENABAST (Ley 21.198)">CENABAST (Ley 21.198)</option>
                                            <option value="Droguería Socofar">Droguería Socofar</option>
                                            <option value="Laboratorio Chile">Laboratorio Chile</option>
                                            <option value="Laboratorio Saval">Laboratorio Saval</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-bold mb-1">Medicamento</label>
                                        <select name="medicamento_id" class="form-select form-select-sm">
                                            @foreach($medicamentos as $m)
                                                <option value="{{ $m->id }}">{{ $m->nombre_comercial }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="row g-2 align-items-end">
                                    <div class="col-4">
                                        <label class="form-label small fw-bold mb-1">Cantidad</label>
                                        <input type="number" name="cantidad_solicitada" class="form-control form-control-sm font-mono" value="100" required>
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label small fw-bold mb-1">Costo Neto ($)</label>
                                        <input type="number" name="costo_unitario_neto" class="form-control form-control-sm font-mono" value="950" required>
                                    </div>
                                    <div class="col-4 d-grid">
                                        <button type="submit" class="btn btn-sm btn-primary fw-bold">Emitir OC</button>
                                    </div>
                                </div>
                            </form>
                        </div>

                        <div class="col-lg-6">
                            <form action="{{ route('operaciones.oc.importar-csv') }}" method="POST" enctype="multipart/form-data" class="p-3 rounded-3 bg-success-subtle bg-opacity-25 border border-success-subtle h-100">
                                @csrf
                                <div class="fw-bold small mb-2 text-success"><i class="bi bi-file-earmark-spreadsheet-fill me-1"></i>Opción 1: Importar al Inventario por CSV (Revisión Operador → Supervisor)</div>
                                <div class="row g-2 align-items-end">
                                    <div class="col-md-5">
                                        <label class="form-label small fw-bold mb-1">Proveedor</label>
                                        <select name="proveedor_csv" class="form-select form-select-sm fw-semibold" required>
                                            <option value="CENABAST (Ley 21.198)">CENABAST (Ley 21.198)</option>
                                            <option value="Droguería Socofar">Droguería Socofar</option>
                                            <option value="Laboratorio Chile">Laboratorio Chile</option>
                                            <option value="Laboratorio Saval">Laboratorio Saval</option>
                                        </select>
                                    </div>
                                    <div class="col-md-7">
                                        <label class="form-label small fw-bold mb-1">Archivo CSV (.csv)</label>
                                        <input type="file" name="archivo_csv" accept=".csv,.txt" class="form-control form-control-sm" required>
                                    </div>
                                    <div class="col-12 d-grid mt-2">
                                        <button type="submit" class="btn btn-verde-medico btn-sm fw-bold py-2">
                                            <i class="bi bi-upload me-1"></i>Subir CSV a Revisión Operador / Supervisor
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <h6 class="fw-bold small text-uppercase text-muted mb-2">Flujo de Importaciones CSV (Revisión Operador → Revisión Supervisor)</h6>
                    <div class="table-responsive border rounded-3 mb-4">
                        <table class="table table-hover mb-0 align-middle small">
                            <thead class="table-light text-muted text-uppercase">
                                <tr>
                                    <th>Folio / Archivo</th>
                                    <th>Proveedor & Resumen</th>
                                    <th>Estado</th>
                                    <th>Revisión Operador</th>
                                    <th>Revisión Supervisor</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($importacionesOc as $imp)
                                    <tr>
                                        <td>
                                            <span class="badge bg-dark font-mono">{{ $imp->folio_importacion }}</span>
                                            <div class="text-muted mt-1">{{ $imp->archivo_nombre }}</div>
                                        </td>
                                        <td>
                                            <div class="fw-bold">{{ $imp->proveedor }}</div>
                                            <div class="text-muted">{{ $imp->total_items }} ítems • {{ $imp->total_unidades }} u. • ${{ number_format($imp->total_neto, 0, ',', '.') }}</div>
                                        </td>
                                        <td>
                                            @if($imp->estado_revision === 'PENDIENTE_OPERADOR')
                                                <span class="badge bg-warning text-dark">1. Pendiente Operador</span>
                                            @elseif($imp->estado_revision === 'REVISADO_OPERADOR')
                                                <span class="badge bg-info text-dark">2. Pendiente Supervisor</span>
                                            @elseif($imp->estado_revision === 'APROBADO_SUPERVISOR')
                                                <span class="badge bg-success">✓ Ingresado a Stock</span>
                                            @else
                                                <span class="badge bg-danger">✕ Rechazado</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if($imp->operador)
                                                <div class="fw-semibold text-success">{{ $imp->operador->name }}</div>
                                                <div class="text-muted font-mono" style="font-size: 0.72rem;">{{ $imp->operador_revisado_at?->format('d/m/Y H:i') }}</div>
                                            @else
                                                <span class="text-muted">Pendiente</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if($imp->supervisor)
                                                <div class="fw-semibold text-primary">{{ $imp->supervisor->name }}</div>
                                                <div class="text-muted font-mono" style="font-size: 0.72rem;">{{ $imp->supervisor_aprobado_at?->format('d/m/Y H:i') }}</div>
                                            @else
                                                <span class="text-muted">Pendiente</span>
                                            @endif
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <a href="{{ route('operaciones.oc.csv-pdf', $imp) }}" target="_blank" class="btn btn-sm btn-outline-danger fw-semibold me-1" title="Visualizar Orden de Compra en PDF">
                                                <i class="bi bi-file-earmark-pdf-fill me-1"></i>PDF
                                            </a>
                                            @if($imp->estado_revision === 'PENDIENTE_OPERADOR')
                                                <form action="{{ route('operaciones.oc.rev-operador', $imp) }}" method="POST" class="d-inline">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-primary fw-bold">Validar Operador</button>
                                                </form>
                                                <form action="{{ route('operaciones.oc.rechazar', $imp) }}" method="POST" class="d-inline">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg"></i></button>
                                                </form>
                                            @elseif($imp->estado_revision === 'REVISADO_OPERADOR')
                                                <form action="{{ route('operaciones.oc.rev-supervisor', $imp) }}" method="POST" class="d-inline">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-verde-medico fw-bold">Aprobar Supervisor (+ Stock)</button>
                                                </form>
                                                <form action="{{ route('operaciones.oc.rechazar', $imp) }}" method="POST" class="d-inline">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg"></i></button>
                                                </form>
                                            @else
                                                <span class="text-muted small">Cerrado</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted py-3">Sin importaciones CSV registradas aún.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <h6 class="fw-bold small text-uppercase text-muted mb-2">Últimas Órdenes de Compra Emitidas</h6>
                    <div class="table-responsive border rounded-3">
                        <table class="table table-sm table-hover mb-0 align-middle small">
                            <thead class="table-light">
                                <tr>
                                    <th>Folio OC</th>
                                    <th>Proveedor</th>
                                    <th>Producto / Cantidad</th>
                                    <th>Estado</th>
                                    <th class="text-end">Total Neto</th>
                                    <th class="text-end">Descargar / Ver</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($ordenesCompra as $oc)
                                    <tr>
                                        <td><span class="badge bg-dark font-mono">{{ $oc->folio_oc }}</span></td>
                                        <td class="fw-bold">{{ $oc->proveedor }}</td>
                                        <td>{{ $oc->medicamento->nombre_comercial ?? '' }} (x{{ $oc->cantidad_solicitada }})</td>
                                        <td>
                                            @if($oc->estado === 'RECEPCIONADA')
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">Recepcionada</span>
                                            @else
                                                <span class="badge bg-warning-subtle text-dark border border-warning-subtle">Emitida</span>
                                            @endif
                                        </td>
                                        <td class="text-end fw-bold font-mono">${{ number_format($oc->total_neto, 0, ',', '.') }}</td>
                                        <td class="text-end text-nowrap">
                                            <a href="{{ route('operaciones.oc.excel', $oc) }}" class="btn btn-sm btn-excel-pro rounded-pill px-2.5 me-1" title="Descargar Orden de Compra en Excel Corporativo (.xlsx)">
                                                <i class="bi bi-file-earmark-excel-fill me-1"></i>Excel
                                            </a>
                                            <a href="{{ route('operaciones.oc.csv-individual', $oc) }}" class="btn btn-sm btn-outline-success fw-semibold me-1" title="Descargar plantilla CSV de esta OC para importar recepción">
                                                <i class="bi bi-filetype-csv me-1"></i>CSV
                                            </a>
                                            <a href="{{ route('operaciones.oc.pdf', $oc) }}" target="_blank" class="btn btn-sm btn-outline-danger fw-semibold">
                                                <i class="bi bi-file-earmark-pdf-fill me-1"></i>PDF
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- PESTAÑA 6: FARMACOVIGILANCIA RAM & RECLAMOS -->
                <div class="tab-pane fade {{ $tabActiva === 'ram' ? 'show active' : '' }}" id="pane-ram" role="tabpanel">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="fw-extrabold mb-0"><i class="bi bi-heart-pulse-fill text-danger me-2"></i>Farmacovigilancia RAM & Libro de Reclamos SEREMI</h6>
                        <span class="badge bg-warning-subtle text-dark rounded-pill">Red RAM ISP</span>
                    </div>
                    <form action="{{ route('operaciones.ram.store') }}" method="POST" class="mb-4 p-3 rounded-3 bg-light border">
                        @csrf
                        <div class="row g-2 mb-2">
                            <div class="col-md-3">
                                <label class="form-label small fw-bold mb-1">Tipo de Registro</label>
                                <select name="tipo_registro" class="form-select form-select-sm fw-semibold">
                                    <option value="RAM_ISP">Reacción Adversa (RAM ISP)</option>
                                    <option value="RECLAMO_SEREMI">Reclamo Sanitario SEREMI</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold mb-1">Severidad</label>
                                <select name="severidad" class="form-select form-select-sm">
                                    <option value="LEVE">Severidad Leve</option>
                                    <option value="MODERADA" selected>Severidad Moderada</option>
                                    <option value="GRAVE">Severidad Grave (Urgente ISP)</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold mb-1">RUT Paciente</label>
                                <input type="text" name="rut_paciente" class="form-control form-control-sm font-mono" placeholder="12.345.678-5" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold mb-1">Nombre Paciente</label>
                                <input type="text" name="nombre_paciente" class="form-control form-control-sm" placeholder="Nombre completo" required>
                            </div>
                        </div>
                        <div class="input-group input-group-sm">
                            <input type="text" name="descripcion_clinica" class="form-control" placeholder="Describir reacción adversa clínica o reclamo sanitario..." required>
                            <button type="submit" class="btn btn-danger fw-bold px-4">Notificar ISP / SEREMI</button>
                        </div>
                    </form>

                    <div class="table-responsive border rounded-3">
                        <table class="table table-hover mb-0 align-middle small">
                            <thead class="table-light text-muted text-uppercase">
                                <tr>
                                    <th>Tipo</th>
                                    <th>Paciente</th>
                                    <th>Descripción Clínica / Reclamo</th>
                                    <th>Severidad</th>
                                    <th>Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($reportesRam as $ram)
                                    <tr>
                                        <td><span class="badge bg-danger-subtle text-danger text-nowrap">{{ $ram->tipo_registro === 'RAM_ISP' ? 'RAM ISP' : 'Reclamo SEREMI' }}</span></td>
                                        <td class="fw-bold">{{ $ram->nombre_paciente }}</td>
                                        <td class="text-muted">{{ $ram->descripcion_clinica }}</td>
                                        <td><span class="badge bg-warning-subtle text-dark">{{ ucfirst(strtolower($ram->severidad)) }}</span></td>
                                        <td><span class="badge bg-dark text-nowrap">{{ $ram->estado_reporte === 'REPORTADO_RED_RAM_ISP' ? 'Reportado Red RAM' : 'Libro SEREMI' }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    const STORAGE_SCROLL = 'pharmacore_operaciones_scroll_y';
    const savedY = sessionStorage.getItem(STORAGE_SCROLL);
    if (savedY !== null) {
        sessionStorage.removeItem(STORAGE_SCROLL);
        const y = parseInt(savedY, 10);
        if (!isNaN(y) && y > 0) {
            window.scrollTo(0, y);
        }
    } else if (new URLSearchParams(window.location.search).has('tab')) {
        const el = document.getElementById('seccion-pestanas-sanitarias');
        if (el) el.scrollIntoView({ block: 'start' });
    }

    document.querySelectorAll('form').forEach(form => {
        if (form.action && form.action.includes('/logout')) return;
        form.addEventListener('submit', () => {
            sessionStorage.setItem(STORAGE_SCROLL, String(window.scrollY));
        });
    });
})();
</script>
@endpush
