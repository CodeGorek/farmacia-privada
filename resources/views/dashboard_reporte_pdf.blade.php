<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte Ejecutivo Financiero — PharmaCore ERP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        @page { size: A4; margin: 12mm; }
        body { font-family: 'Segoe UI', system-ui, sans-serif; background: #F1F5F9; color: #0F172A; }
        .sheet { max-width: 960px; margin: 24px auto; background: #fff; border-radius: 16px; padding: 32px; box-shadow: 0 12px 35px rgba(15,23,42,0.1); }
        .kpi-box { border: 1px solid #E2E8F0; border-radius: 12px; padding: 12px 14px; background: #F8FAFC; }
        .font-mono { font-family: Consolas, monospace; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .sheet { margin: 0; padding: 0; box-shadow: none; border-radius: 0; max-width: 100%; }
        }
    </style>
</head>
<body>
    <div class="bg-dark text-white py-3 px-4 d-flex justify-content-between align-items-center no-print">
        <div class="d-flex align-items-center gap-3">
            <a href="{{ route('dashboard') }}" class="btn btn-sm btn-outline-light rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i>Volver al Dashboard
            </a>
            <span class="fw-bold">Reporte Ejecutivo Financiero & Operativo (A4 / PDF)</span>
        </div>
        <button onclick="window.print()" class="btn btn-sm btn-success fw-bold px-4 rounded-pill">
            <i class="bi bi-file-earmark-pdf-fill me-1"></i>Guardar como PDF / Imprimir
        </button>
    </div>

    <div class="sheet">
        <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-4">
            <div>
                <h3 class="fw-bold text-primary mb-1">PharmaCore ERP — Reporte Ejecutivo de Farmacia</h3>
                <div class="text-muted small">Estado Financiero, Tributario (SII / IVA 19%), Comisiones Transbank y Riesgo de Merma FEFO</div>
            </div>
            <div class="text-end small">
                <div><strong>Fecha Emisión:</strong> {{ now()->format('d/m/Y H:i:s') }}</div>
                <div><strong>Emitido por:</strong> {{ auth()->user()->name ?? 'Administrador' }}</div>
            </div>
        </div>

        <h6 class="fw-bold text-uppercase text-secondary mb-2">1. Resumen Financiero, Tributario y Rentabilidad</h6>
        <div class="row g-2 mb-4">
            <div class="col-md-3 col-6">
                <div class="kpi-box">
                    <div class="small text-muted">Total Recaudado (Bruto)</div>
                    <div class="fs-5 fw-bold text-success font-mono">${{ number_format($totalRecaudado, 0, ',', '.') }}</div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="kpi-box">
                    <div class="small text-muted">Ventas Netas / IVA 19%</div>
                    <div class="fw-bold font-mono">${{ number_format($ventasNetasSinIva, 0, ',', '.') }}</div>
                    <div class="small text-muted font-mono">IVA: ${{ number_format($ivaDebitoFiscal, 0, ',', '.') }}</div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="kpi-box">
                    <div class="small text-muted">Abono Líquido Banco</div>
                    <div class="fs-5 fw-bold text-primary font-mono">${{ number_format($abonoLiquidoBanco, 0, ',', '.') }}</div>
                    <div class="small text-danger font-mono">TBK+IVA: -${{ number_format($comisionTbk + $ivaComisionTbk, 0, ',', '.') }}</div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="kpi-box">
                    <div class="small text-muted">Utilidad Bruta & Margen</div>
                    <div class="fs-5 fw-bold text-dark font-mono">${{ number_format($utilidadBruta, 0, ',', '.') }}</div>
                    <div class="small text-success fw-bold">Margen: {{ $margenBrutoPct }}%</div>
                </div>
            </div>
        </div>

        <table class="table table-sm table-bordered small mb-4">
            <thead class="table-light">
                <tr>
                    <th>Concepto Contable / Operacional</th>
                    <th class="text-end">Monto ($ CLP)</th>
                    <th>Concepto Inventario / FEFO</th>
                    <th class="text-end">Valor / Cantidad</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Ventas Brutas (Antes de descuentos)</td>
                    <td class="text-end font-mono">${{ number_format($ventasBrutas, 0, ',', '.') }}</td>
                    <td>Valorización Stock a Precio Venta</td>
                    <td class="text-end font-mono fw-bold">${{ number_format($valorInventarioVenta, 0, ',', '.') }}</td>
                </tr>
                <tr>
                    <td>Descuentos (Convenios / FEFO / 2×1)</td>
                    <td class="text-end font-mono text-danger">-${{ number_format($totalDescuentos, 0, ',', '.') }}</td>
                    <td>Valorización Stock a Costo Neto</td>
                    <td class="text-end font-mono">${{ number_format($valorInventarioCosto, 0, ',', '.') }}</td>
                </tr>
                <tr>
                    <td>Recaudación Efectivo / Débito / Crédito</td>
                    <td class="text-end font-mono">${{ number_format($efectivo, 0, ',', '.') }} / ${{ number_format($debito, 0, ',', '.') }} / ${{ number_format($credito, 0, ',', '.') }}</td>
                    <td>Capital en Riesgo FEFO Crítico (≤30d)</td>
                    <td class="text-end font-mono text-danger fw-bold">${{ number_format($valorRiesgoFefo30, 0, ',', '.') }}</td>
                </tr>
                <tr>
                    <td>Costo Estimado Mercadería Vendida</td>
                    <td class="text-end font-mono">${{ number_format($costoVendido, 0, ',', '.') }}</td>
                    <td>Stock Total (Vitrina / Bodega)</td>
                    <td class="text-end font-mono">{{ number_format($stockVitrina, 0, ',', '.') }} v. / {{ number_format($stockBodega, 0, ',', '.') }} b.</td>
                </tr>
            </tbody>
        </table>

        <h6 class="fw-bold text-uppercase text-secondary mb-2">2. Inventario Valorizado y Control de Vencimientos FEFO</h6>
        <table class="table table-sm table-striped table-bordered small mb-4">
            <thead class="table-light">
                <tr>
                    <th>Lote</th>
                    <th>Medicamento / Producto</th>
                    <th>Vencimiento</th>
                    <th class="text-center">Vitrina / Bodega</th>
                    <th class="text-end">Precio Unit.</th>
                    <th class="text-end">Valorización Venta</th>
                </tr>
            </thead>
            <tbody>
                @foreach($lotes as $l)
                    @php
                        $u = $l->stock_vitrina + $l->stock_bodega;
                        $pv = (float) ($l->medicamento->precio_unitario ?? 0);
                        $dias = (int) now()->startOfDay()->diffInDays($l->fecha_vencimiento, false);
                    @endphp
                    <tr>
                        <td class="font-mono fw-bold">{{ $l->numero_lote }}</td>
                        <td>{{ $l->medicamento->nombre_comercial ?? 'N/A' }}</td>
                        <td class="font-mono {{ $dias <= 30 ? 'text-danger fw-bold' : '' }}">{{ $l->fecha_vencimiento->format('d/m/Y') }} ({{ $dias }}d)</td>
                        <td class="text-center font-mono">{{ $l->stock_vitrina }} / {{ $l->stock_bodega }}</td>
                        <td class="text-end font-mono">${{ number_format($pv, 0, ',', '.') }}</td>
                        <td class="text-end font-mono fw-bold">${{ number_format($u * $pv, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="text-center text-muted small border-top pt-2">
            PharmaCore ERP — Reporte Oficial Generado Automáticamente • Cumplimiento DS 466 MINSAL & SII Chile
        </div>
    </div>
</body>
</html>
