<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte Ejecutivo Financiero y Sanitario — PharmaCore ERP</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        @page { size: A4; margin: 10mm; }
        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            background: #E2E8F0;
            color: #0F172A;
        }
        .font-mono { font-family: 'JetBrains Mono', Consolas, monospace; }
        .sheet {
            max-width: 1000px;
            margin: 24px auto;
            background: #ffffff;
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 24px 60px -12px rgba(15, 23, 42, 0.2);
            border: 1px solid #CBD5E1;
        }
        .exec-masthead {
            background: linear-gradient(130deg, #090E1A 0%, #1E3A8A 55%, #059669 100%);
            color: #ffffff;
            padding: 30px 38px;
        }
        .exec-kpi {
            border: 1px solid #E2E8F0;
            border-radius: 16px;
            padding: 16px 18px;
            background: linear-gradient(180deg, #FFFFFF 0%, #F8FAFC 100%);
            height: 100%;
        }
        .section-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #EFF6FF;
            color: #1E40AF;
            border: 1px solid #BFDBFE;
            font-weight: 800;
            font-size: 0.74rem;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            padding: 5px 12px;
            border-radius: 999px;
            margin-bottom: 10px;
        }
        .sign-line {
            border-top: 1.5px dashed #64748B;
            padding-top: 10px;
            margin-top: 40px;
            text-align: center;
        }
        @media print {
            body { background: #ffffff !important; }
            .no-print { display: none !important; }
            .sheet { margin: 0; max-width: 100%; box-shadow: none; border-radius: 0; border: none; }
            .exec-masthead { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    @include('partials.svg-icons')

    <!-- Barra Superior Interactiva -->
    <div class="bg-dark text-white py-2.5 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2 no-print" style="padding: 12px 24px;">
        <div class="d-flex align-items-center gap-3">
            <a href="{{ route('dashboard') }}" class="btn btn-sm btn-outline-light rounded-pill px-3 fw-semibold">
                <i class="bi bi-arrow-left me-1"></i>Volver al Dashboard BI
            </a>
            <span class="fw-bold small text-white-50">
                <i class="bi bi-file-earmark-bar-graph-fill text-info me-1"></i>Informe Ejecutivo de Directorio (Formato A4 / PDF)
            </span>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('dashboard.exportar-excel') }}" class="btn btn-sm btn-outline-success text-white border-success fw-bold rounded-pill px-3">
                <i class="bi bi-file-earmark-excel-fill me-1"></i>Descargar Libro Excel (.xlsx)
            </a>
            <button onclick="window.print()" class="btn btn-sm btn-success fw-bold px-4 rounded-pill">
                <i class="bi bi-printer-fill me-1"></i>Guardar como PDF / Imprimir
            </button>
        </div>
    </div>

    <div class="sheet">
        <!-- Membrete Corporativo de Directorio -->
        <div class="exec-masthead">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="p-2.5 rounded-4" style="background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.22); padding: 10px;">
                        <svg width="52" height="52"><use href="#icon-pharmacore-logo"></use></svg>
                    </div>
                    <div>
                        <span class="badge bg-warning text-dark fw-bold rounded-pill px-3 py-1 mb-1" style="font-size: 0.7rem;">
                            INFORME GERENCIAL CONFIDENCIAL • DS 466 MINSAL & SII CHILE
                        </span>
                        <h3 class="fw-extrabold mb-0">PharmaCore ERP — Balance Financiero y Sanitario</h3>
                        <div class="small text-white-50">
                            Farmacia Privada PharmaCore SpA • RUT <span class="font-mono text-white">76.543.210-K</span> • Dirección Técnica Q.F. Reg. ISP SIS-QF-48291
                        </div>
                    </div>
                </div>
                <div class="text-md-end small p-3 rounded-4" style="background: rgba(15,23,42,0.45); border: 1px solid rgba(255,255,255,0.2);">
                    <div class="text-white-50 text-uppercase fw-bold" style="font-size: 0.68rem;">Fecha y Hora de Corte</div>
                    <div class="fw-extrabold font-mono text-white fs-6">{{ now()->format('d/m/Y H:i:s') }}</div>
                    <div class="text-info small">Emitido por: <strong>{{ auth()->user()->name ?? 'Dirección General' }}</strong></div>
                </div>
            </div>
        </div>

        <div class="p-4 p-md-5">
            <!-- 1. KPIs Financieros Principales -->
            <div class="section-pill"><i class="bi bi-graph-up-arrow"></i>1. Indicadores Clave de Desempeño Financiero y Tributario</div>
            <div class="row g-3 mb-4">
                <div class="col-md-3 col-6">
                    <div class="exec-kpi border-start border-4 border-success">
                        <div class="text-muted small fw-bold text-uppercase" style="font-size: 0.7rem;">Total Recaudado (IVA Incl.)</div>
                        <div class="fs-4 fw-extrabold text-success font-mono mt-1">${{ number_format($totalRecaudado, 0, ',', '.') }}</div>
                        <div class="small text-muted">Bruto lista: <span class="font-mono">${{ number_format($ventasBrutas, 0, ',', '.') }}</span></div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="exec-kpi border-start border-4 border-primary">
                        <div class="text-muted small fw-bold text-uppercase" style="font-size: 0.7rem;">Ventas Netas & IVA SII</div>
                        <div class="fs-4 fw-extrabold text-dark font-mono mt-1">${{ number_format($ventasNetasSinIva, 0, ',', '.') }}</div>
                        <div class="small text-primary fw-semibold font-mono">IVA 19%: ${{ number_format($ivaDebitoFiscal, 0, ',', '.') }}</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="exec-kpi border-start border-4 border-info">
                        <div class="text-muted small fw-bold text-uppercase" style="font-size: 0.7rem;">Abono Líquido Bancario</div>
                        <div class="fs-4 fw-extrabold text-primary font-mono mt-1">${{ number_format($abonoLiquidoBanco, 0, ',', '.') }}</div>
                        <div class="small text-danger font-mono">Comisión TBK: -${{ number_format($comisionTbk + $ivaComisionTbk, 0, ',', '.') }}</div>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="exec-kpi border-start border-4 border-warning">
                        <div class="text-muted small fw-bold text-uppercase" style="font-size: 0.7rem;">Utilidad Bruta & Margen</div>
                        <div class="fs-4 fw-extrabold text-dark font-mono mt-1">${{ number_format($utilidadBruta, 0, ',', '.') }}</div>
                        <div class="d-flex align-items-center gap-2 mt-1">
                            <span class="badge bg-success-subtle text-success border border-success-subtle font-mono">{{ $margenBrutoPct }}% margen</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Matriz Cruzada Contable & Valorización FEFO -->
            <div class="row g-4 mb-4">
                <div class="col-md-6">
                    <div class="section-pill"><i class="bi bi-bank"></i>2. Estado de Resultados & Conciliación</div>
                    <div class="table-responsive border rounded-3">
                        <table class="table table-sm align-middle small mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Partida Financiera</th>
                                    <th class="text-end pe-3">Monto ($ CLP)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="ps-3">Ventas Brutas de Mostrador</td>
                                    <td class="text-end pe-3 font-mono">${{ number_format($ventasBrutas, 0, ',', '.') }}</td>
                                </tr>
                                <tr>
                                    <td class="ps-3">Bonificaciones Convenios / FEFO / 2×1</td>
                                    <td class="text-end pe-3 font-mono text-danger">-${{ number_format($totalDescuentos, 0, ',', '.') }}</td>
                                </tr>
                                <tr>
                                    <td class="ps-3">Efectivo en Cajas / Débito / Crédito</td>
                                    <td class="text-end pe-3 font-mono">${{ number_format($efectivo, 0, ',', '.') }} / ${{ number_format($debito, 0, ',', '.') }} / ${{ number_format($credito, 0, ',', '.') }}</td>
                                </tr>
                                <tr>
                                    <td class="ps-3">Costo Directo Mercadería Vendida</td>
                                    <td class="text-end pe-3 font-mono">-${{ number_format($costoVendido, 0, ',', '.') }}</td>
                                </tr>
                                <tr class="table-success fw-extrabold">
                                    <td class="ps-3">UTILIDAD BRUTA OPERACIONAL</td>
                                    <td class="text-end pe-3 font-mono">${{ number_format($utilidadBruta, 0, ',', '.') }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="section-pill"><i class="bi bi-boxes"></i>3. Activo en Inventario & Exposición FEFO</div>
                    <div class="table-responsive border rounded-3">
                        <table class="table table-sm align-middle small mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Indicador Logístico / Sanitario</th>
                                    <th class="text-end pe-3">Valor / Stock</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="ps-3">Valorización Inventario a Precio Venta (PVP)</td>
                                    <td class="text-end pe-3 font-mono fw-bold text-primary">${{ number_format($valorInventarioVenta, 0, ',', '.') }}</td>
                                </tr>
                                <tr>
                                    <td class="ps-3">Valorización Inventario a Costo Neto</td>
                                    <td class="text-end pe-3 font-mono">${{ number_format($valorInventarioCosto, 0, ',', '.') }}</td>
                                </tr>
                                <tr>
                                    <td class="ps-3">Unidades Físicas (Vitrina Sala / Bodega)</td>
                                    <td class="text-end pe-3 font-mono">{{ number_format($stockVitrina, 0, ',', '.') }} u. / {{ number_format($stockBodega, 0, ',', '.') }} u.</td>
                                </tr>
                                <tr>
                                    <td class="ps-3">Capital en Riesgo Crítico FEFO (≤ 30 días)</td>
                                    <td class="text-end pe-3 font-mono fw-bold {{ $valorRiesgoFefo30 > 0 ? 'text-danger' : 'text-success' }}">
                                        ${{ number_format($valorRiesgoFefo30, 0, ',', '.') }}
                                    </td>
                                </tr>
                                <tr>
                                    <td class="ps-3">Capital Prioritario FEFO (31 a 60 días)</td>
                                    <td class="text-end pe-3 font-mono fw-semibold text-warning-emphasis">${{ number_format($valorRiesgoFefo60, 0, ',', '.') }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- 3. Detalle de Lotes Ordenados por Algoritmo FEFO -->
            <div class="section-pill"><i class="bi bi-shield-check"></i>4. Auditoría de Lotes FEFO, Semáforo de Caducidad y Valorización</div>
            <div class="table-responsive border rounded-3 mb-4">
                <table class="table table-sm table-hover align-middle small mb-0">
                    <thead class="table-light text-uppercase" style="font-size: 0.72rem;">
                        <tr>
                            <th class="ps-3">N° Lote</th>
                            <th>Medicamento / Producto</th>
                            <th class="text-center">Vencimiento</th>
                            <th class="text-center">Semáforo FEFO</th>
                            <th class="text-center">Vitrina / Bodega</th>
                            <th class="text-end">Precio PVP</th>
                            <th class="text-end pe-3">Valorizado PVP</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($lotes as $l)
                            @php
                                $u = (int) $l->stock_vitrina + (int) $l->stock_bodega;
                                $pv = (float) ($l->medicamento->precio_unitario ?? 0);
                                $dias = (int) now()->startOfDay()->diffInDays($l->fecha_vencimiento, false);
                            @endphp
                            <tr>
                                <td class="ps-3 font-mono fw-bold">{{ $l->numero_lote }}</td>
                                <td>
                                    <div class="fw-bold">{{ $l->medicamento->nombre_comercial ?? 'N/A' }}</div>
                                    <div class="text-muted" style="font-size: 0.72rem;">{{ $l->medicamento->laboratorio ?? '' }}</div>
                                </td>
                                <td class="text-center font-mono">{{ $l->fecha_vencimiento->format('d/m/Y') }}</td>
                                <td class="text-center">
                                    @if($l->bloqueado_recall_isp)
                                        <span class="badge bg-danger">RECALL ISP</span>
                                    @elseif($dias <= 30)
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Crítico ({{ $dias }}d)</span>
                                    @elseif($dias <= 90)
                                        <span class="badge bg-warning-subtle text-dark border border-warning-subtle">Próximo ({{ $dias }}d)</span>
                                    @else
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">Óptimo ({{ $dias }}d)</span>
                                    @endif
                                </td>
                                <td class="text-center font-mono">{{ $l->stock_vitrina }} / {{ $l->stock_bodega }}</td>
                                <td class="text-end font-mono">${{ number_format($pv, 0, ',', '.') }}</td>
                                <td class="text-end pe-3 font-mono fw-bold">${{ number_format($u * $pv, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <!-- Bloques de Firma Institucional -->
            <div class="row g-4">
                <div class="col-6">
                    <div class="sign-line small">
                        <div class="fw-bold text-dark">{{ auth()->user()->name ?? 'Administración General' }}</div>
                        <div class="text-muted">Gerencia / Administración Financiera PharmaCore SpA</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="sign-line small">
                        <div class="fw-bold text-dark">Dr. Sebastián Morales (Q.F. Titular)</div>
                        <div class="text-muted">Dirección Técnica DS 466 • Reg. ISP SIS-QF-48291</div>
                    </div>
                </div>
            </div>

            <div class="text-center text-muted small border-top pt-3 mt-4">
                PharmaCore ERP — Documento Oficial Auditado • Cumplimiento Normativo DS 466 MINSAL, Ley CENABAST 21.198 & SII Chile
            </div>
        </div>
    </div>
</body>
</html>
