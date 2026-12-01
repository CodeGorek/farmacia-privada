<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte Z #{{ str_pad($caja->id, 4, '0', STR_PAD_LEFT) }} — Caja #{{ $caja->numero_caja ?? 1 }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body { background: #F1F5F9; font-family: 'Segoe UI', system-ui, sans-serif; }
        .ticket-z { max-width: 420px; margin: 28px auto; background: #fff; border-radius: 14px; padding: 24px; box-shadow: 0 12px 30px rgba(15,23,42,0.12); font-family: Consolas, monospace; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .ticket-z { margin: 0 auto; box-shadow: none; border-radius: 0; max-width: 80mm; padding: 6mm; }
        }
    </style>
</head>
<body>
    <div class="bg-dark text-white py-2 px-4 d-flex justify-content-between align-items-center no-print">
        <a href="{{ route('operaciones.index', ['caja' => $caja->numero_caja ?? 1]) }}" class="btn btn-sm btn-outline-light rounded-pill px-3">
            <i class="bi bi-arrow-left me-1"></i>Volver a Operaciones
        </a>
        <button onclick="window.print()" class="btn btn-sm btn-success fw-bold rounded-pill px-4">
            <i class="bi bi-printer-fill me-1"></i>Imprimir / Guardar PDF
        </button>
    </div>

    @php
        $esperado = (float) $caja->fondo_fijo_inicial + (float) $caja->ventas_efectivo_sistema;
        $totalVentas = (float) $caja->ventas_efectivo_sistema + (float) $caja->ventas_tbk_debito + (float) $caja->ventas_tbk_credito;
    @endphp

    <div class="ticket-z">
        <div class="text-center border-bottom pb-2 mb-3">
            <div class="fw-bold fs-5">PHARMACORE ERP</div>
            <div class="small text-muted">COMPROBANTE OFICIAL REPORTE Z</div>
            <div class="fw-bold mt-1">CAJA #{{ $caja->numero_caja ?? 1 }} • FOLIO Z-{{ str_pad($caja->id, 4, '0', STR_PAD_LEFT) }}</div>
        </div>

        <div class="small mb-3">
            <div><strong>Cajero(a):</strong> {{ $caja->user->name ?? 'N/A' }}</div>
            <div><strong>Estado:</strong> {{ $caja->estado }}</div>
            <div><strong>Apertura:</strong> {{ $caja->apertura_at?->format('d/m/Y H:i:s') ?? '—' }}</div>
            <div><strong>Cierre Z:</strong> {{ $caja->cierre_at?->format('d/m/Y H:i:s') ?? 'En curso' }}</div>
        </div>

        <table class="table table-sm small mb-3">
            <tbody>
                <tr><td>Fondo Fijo Inicial</td><td class="text-end">${{ number_format($caja->fondo_fijo_inicial, 0, ',', '.') }}</td></tr>
                <tr><td>Ventas Efectivo</td><td class="text-end">${{ number_format($caja->ventas_efectivo_sistema, 0, ',', '.') }}</td></tr>
                <tr><td>Ventas TBK Débito/Prepago</td><td class="text-end">${{ number_format($caja->ventas_tbk_debito, 0, ',', '.') }}</td></tr>
                <tr><td>Ventas TBK Crédito</td><td class="text-end">${{ number_format($caja->ventas_tbk_credito, 0, ',', '.') }}</td></tr>
                <tr><td>Total Descuentos Aplicados</td><td class="text-end text-danger">-${{ number_format($caja->total_descuentos_convenio, 0, ',', '.') }}</td></tr>
                <tr class="table-light fw-bold"><td>TOTAL VENTAS TURNO</td><td class="text-end">${{ number_format($totalVentas, 0, ',', '.') }}</td></tr>
            </tbody>
        </table>

        <div class="p-2 rounded bg-light border small mb-3">
            <div class="d-flex justify-content-between"><span>Esperado en Gaveta:</span><strong>${{ number_format($esperado, 0, ',', '.') }}</strong></div>
            <div class="d-flex justify-content-between"><span>Efectivo Contado:</span><strong>${{ number_format($caja->efectivo_fisico_declarado, 0, ',', '.') }}</strong></div>
            <div class="d-flex justify-content-between border-top pt-1 mt-1">
                <span>Diferencia Arqueo:</span>
                <strong class="{{ (float) $caja->diferencia_arqueo == 0 ? 'text-success' : 'text-danger' }}">
                    ${{ number_format($caja->diferencia_arqueo, 0, ',', '.') }}
                </strong>
            </div>
        </div>

        <div class="small text-muted mb-3">
            <strong>Observaciones:</strong> {{ $caja->observaciones ?: 'Sin observaciones.' }}
        </div>

        <div class="text-center small text-muted border-top pt-2">
            Emitido el {{ now()->format('d/m/Y H:i:s') }} (Hora Chile)
        </div>
    </div>
</body>
</html>
