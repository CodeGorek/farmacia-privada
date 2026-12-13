<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte Z-{{ str_pad($caja->id, 4, '0', STR_PAD_LEFT) }} • Caja #{{ $caja->numero_caja ?? 1 }} — PharmaCore ERP</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        @page { size: A4; margin: 12mm; }
        body {
            background: linear-gradient(180deg, #E2E8F0 0%, #F8FAFC 100%);
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            color: #0F172A;
            min-height: 100vh;
        }
        .font-mono { font-family: 'JetBrains Mono', Consolas, monospace; }
        .z-sheet {
            max-width: 780px;
            margin: 28px auto;
            background: #ffffff;
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 22px 50px -12px rgba(15, 23, 42, 0.18);
            border: 1px solid #CBD5E1;
        }
        .z-masthead {
            background: linear-gradient(130deg, #0F172A 0%, #1E3A8A 55%, #047857 100%);
            color: #ffffff;
            padding: 28px 34px;
        }
        .z-folio-box {
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.28);
            border-radius: 16px;
            padding: 14px 20px;
            text-align: center;
            backdrop-filter: blur(8px);
        }
        .z-kpi {
            background: #F8FAFC;
            border: 1px solid #E2E8F0;
            border-radius: 14px;
            padding: 14px 16px;
            height: 100%;
        }
        .z-sign-line {
            border-top: 1.5px dashed #64748B;
            padding-top: 10px;
            margin-top: 44px;
            text-align: center;
        }
        @media print {
            body { background: #ffffff !important; }
            .no-print { display: none !important; }
            .z-sheet { margin: 0; max-width: 100%; box-shadow: none; border-radius: 0; border: none; }
            .z-masthead { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    @include('partials.svg-icons')

    <!-- Barra de Acciones Superior -->
    <div class="bg-dark text-white py-2.5 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2 no-print" style="padding: 12px 24px;">
        <div class="d-flex align-items-center gap-3">
            <a href="{{ route('operaciones.index', ['caja' => $caja->numero_caja ?? 1]) }}" class="btn btn-sm btn-outline-light rounded-pill px-3 fw-semibold">
                <i class="bi bi-arrow-left me-1"></i>Volver a Centro de Operaciones
            </a>
            <span class="fw-bold small text-white-50">
                <i class="bi bi-receipt-cutoff text-info me-1"></i>Acta Oficial de Arqueo y Cierre de Turno (Reporte Z)
            </span>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('operaciones.exportar-excel') }}" class="btn btn-sm btn-outline-success text-white border-success fw-bold rounded-pill px-3">
                <i class="bi bi-file-earmark-excel-fill me-1"></i>Exportar Excel (.xlsx)
            </a>
            <button onclick="window.print()" class="btn btn-sm btn-success fw-bold rounded-pill px-4">
                <i class="bi bi-printer-fill me-1"></i>Imprimir / Guardar PDF
            </button>
        </div>
    </div>

    @php
        $esperado = (float) $caja->fondo_fijo_inicial + (float) $caja->ventas_efectivo_sistema;
        $totalTbk = (float) $caja->ventas_tbk_debito + (float) $caja->ventas_tbk_credito;
        $totalVentas = (float) $caja->ventas_efectivo_sistema + $totalTbk;
        $diferencia = (float) $caja->diferencia_arqueo;
        $cuadrada = abs($diferencia) < 1;
        $hashSello = strtoupper(substr(hash('sha256', 'Z-' . $caja->id . '|' . ($caja->numero_caja ?? 1) . '|' . $esperado . '|' . ($caja->cierre_at ?? $caja->created_at)), 0, 20));
    @endphp

    <div class="z-sheet">
        <!-- Membrete Corporativo -->
        <div class="z-masthead">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="p-2 rounded-4" style="background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.2);">
                        <svg width="48" height="48"><use href="#icon-pharmacore-logo"></use></svg>
                    </div>
                    <div>
                        <div class="badge bg-warning text-dark fw-bold rounded-pill px-3 py-1 mb-1" style="font-size: 0.7rem;">
                            TESORERÍA Y CONCILIACIÓN SII • DTE 39 / TRANSBANK
                        </div>
                        <h4 class="fw-extrabold mb-0">Farmacia Privada PharmaCore SpA</h4>
                        <div class="small text-white-50">RUT: <span class="font-mono text-white">76.543.210-K</span> • Av. Providencia 1450, Santiago</div>
                    </div>
                </div>

                <div class="z-folio-box">
                    <div class="text-uppercase fw-bold text-warning" style="font-size: 0.7rem; letter-spacing: 0.8px;">REPORTE FISCAL Z</div>
                    <div class="fs-4 fw-extrabold font-mono lh-1 my-1">Z-{{ str_pad($caja->id, 4, '0', STR_PAD_LEFT) }}</div>
                    <span class="badge {{ $caja->estado === 'CERRADA' ? 'bg-success' : 'bg-info text-dark' }} rounded-pill px-3">
                        CAJA #{{ $caja->numero_caja ?? 1 }} • {{ $caja->estado }}
                    </span>
                </div>
            </div>
        </div>

        <div class="p-4 p-md-5">
            <!-- Metadatos del Turno -->
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <div class="z-kpi">
                        <div class="text-muted text-uppercase fw-bold" style="font-size: 0.7rem;">Responsable de Terminal POS</div>
                        <div class="fw-extrabold fs-6 text-dark mt-1">{{ $caja->user->name ?? 'Operador de Turno' }}</div>
                        <div class="small text-muted font-mono">RUT: {{ $caja->user->rut ?? 'Registrado en Nómina' }} • Terminal #{{ $caja->numero_caja ?? 1 }}</div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="z-kpi">
                        <div class="text-muted text-uppercase fw-bold" style="font-size: 0.7rem;">Ventana Horaria Auditada</div>
                        <div class="small mt-1"><strong>Apertura Turno:</strong> <span class="font-mono">{{ ($caja->apertura_at ?? $caja->created_at)?->format('d/m/Y H:i:s') ?? '—' }}</span></div>
                        <div class="small"><strong>Cierre Arqueo Z:</strong> <span class="font-mono">{{ $caja->cierre_at?->format('d/m/Y H:i:s') ?? 'Turno Abierto en Curso' }}</span></div>
                    </div>
                </div>
            </div>

            <!-- 4 Indicadores Clave del Arqueo -->
            <div class="row g-3 mb-4 text-center">
                <div class="col-6 col-md-3">
                    <div class="z-kpi">
                        <div class="text-muted small fw-bold" style="font-size: 0.72rem;">Fondo Fijo Inicial</div>
                        <div class="fs-5 fw-extrabold font-mono text-dark mt-1">${{ number_format($caja->fondo_fijo_inicial, 0, ',', '.') }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="z-kpi">
                        <div class="text-muted small fw-bold" style="font-size: 0.72rem;">Ventas Efectivo</div>
                        <div class="fs-5 fw-extrabold font-mono text-success mt-1">${{ number_format($caja->ventas_efectivo_sistema, 0, ',', '.') }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="z-kpi">
                        <div class="text-muted small fw-bold" style="font-size: 0.72rem;">Transbank Tarjetas</div>
                        <div class="fs-5 fw-extrabold font-mono text-primary mt-1">${{ number_format($totalTbk, 0, ',', '.') }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="z-kpi" style="background: #EFF6FF; border-color: #BFDBFE;">
                        <div class="text-primary small fw-bold" style="font-size: 0.72rem;">Total Ventas Turno</div>
                        <div class="fs-5 fw-extrabold font-mono text-primary mt-1">${{ number_format($totalVentas, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>

            <!-- Desglose Contable -->
            <div class="row g-4 mb-4">
                <div class="col-md-7">
                    <h6 class="fw-extrabold text-uppercase text-secondary small mb-2">1. Desglose de Ingresos por Medio de Pago</h6>
                    <div class="table-responsive border rounded-3">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Concepto Operacional</th>
                                    <th class="text-end pe-3">Monto ($ CLP)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="ps-3">Fondo Fijo de Apertura en Gaveta</td>
                                    <td class="text-end pe-3 font-mono">${{ number_format($caja->fondo_fijo_inicial, 0, ',', '.') }}</td>
                                </tr>
                                <tr>
                                    <td class="ps-3">Recaudación Ventas en Efectivo</td>
                                    <td class="text-end pe-3 font-mono fw-semibold">${{ number_format($caja->ventas_efectivo_sistema, 0, ',', '.') }}</td>
                                </tr>
                                <tr>
                                    <td class="ps-3">Transbank Webpay — Débito / Redcompra / Prepago</td>
                                    <td class="text-end pe-3 font-mono">${{ number_format($caja->ventas_tbk_debito, 0, ',', '.') }}</td>
                                </tr>
                                <tr>
                                    <td class="ps-3">Transbank Webpay — Tarjetas de Crédito</td>
                                    <td class="text-end pe-3 font-mono">${{ number_format($caja->ventas_tbk_credito, 0, ',', '.') }}</td>
                                </tr>
                                <tr>
                                    <td class="ps-3 text-muted">Bonificaciones Aplicadas (Convenios / FEFO / 2×1)</td>
                                    <td class="text-end pe-3 font-mono text-danger">-${{ number_format($caja->total_descuentos_convenio, 0, ',', '.') }}</td>
                                </tr>
                                <tr class="table-primary fw-extrabold">
                                    <td class="ps-3">TOTAL VENTAS NETAS RECAUDADAS EN TURNO</td>
                                    <td class="text-end pe-3 font-mono">${{ number_format($totalVentas, 0, ',', '.') }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="col-md-5">
                    <h6 class="fw-extrabold text-uppercase text-secondary small mb-2">2. Cuadratura Física de Gaveta</h6>
                    <div class="p-3 rounded-4 border h-100 {{ $cuadrada ? 'bg-success-subtle border-success-subtle' : 'bg-danger-subtle border-danger-subtle' }}">
                        <div class="d-flex justify-content-between small mb-2">
                            <span class="text-secondary fw-semibold">Efectivo Esperado Sistema:</span>
                            <span class="font-mono fw-bold">${{ number_format($esperado, 0, ',', '.') }}</span>
                        </div>
                        <div class="d-flex justify-content-between small mb-3 pb-2 border-bottom border-dark border-opacity-10">
                            <span class="text-secondary fw-semibold">Efectivo Físico Declarado:</span>
                            <span class="font-mono fw-bold">${{ number_format($caja->efectivo_fisico_declarado, 0, ',', '.') }}</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="fw-extrabold small text-uppercase">Diferencia Arqueo:</span>
                            <span class="fs-5 fw-extrabold font-mono {{ $cuadrada ? 'text-success' : 'text-danger' }}">
                                {{ $diferencia > 0 ? '+' : '' }}${{ number_format($diferencia, 0, ',', '.') }}
                            </span>
                        </div>
                        <div class="badge w-100 py-2 {{ $cuadrada ? 'bg-success text-white' : 'bg-danger text-white' }}">
                            <i class="bi {{ $cuadrada ? 'bi-patch-check-fill' : 'bi-exclamation-triangle-fill' }} me-1"></i>
                            {{ $cuadrada ? 'CAJA CUADRADA CONFORME' : ($diferencia < 0 ? 'FALTANTE EN ARQUEO' : 'SOBRANTE EN ARQUEO') }}
                        </div>
                        <div class="small text-muted mt-3">
                            <strong>Observación de Cierre:</strong><br>
                            {{ $caja->observaciones ?: 'Cierre de turno ejecutado conforme a protocolo.' }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Firmas de Conformidad -->
            <div class="row g-4 pt-2">
                <div class="col-6">
                    <div class="z-sign-line small">
                        <div class="fw-bold text-dark">{{ $caja->user->name ?? 'Cajero(a) Responsable' }}</div>
                        <div class="text-muted">Firma Cajero(a) Terminal #{{ $caja->numero_caja ?? 1 }}</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="z-sign-line small">
                        <div class="fw-bold text-dark">Administración / Dirección Técnica Q.F.</div>
                        <div class="text-muted">Recepción Conforme de Valores y Vouchers TBK</div>
                    </div>
                </div>
            </div>

            <!-- Pie Criptográfico -->
            <div class="mt-4 pt-3 border-top d-flex flex-wrap justify-content-between align-items-center gap-2 small text-muted">
                <span>Emitido por <strong>PharmaCore ERP</strong> el {{ now()->format('d/m/Y H:i:s') }} (Hora Oficial Chile)</span>
                <span class="font-mono" style="font-size: 0.72rem;">Sello SHA-256: {{ $hashSello }}</span>
            </div>
        </div>
    </div>
</body>
</html>
