<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orden de Compra {{ $folio }} — PharmaCore ERP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        @page { size: A4; margin: 12mm; }
        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: #F1F5F9;
            color: #0F172A;
        }
        .sheet {
            max-width: 940px;
            margin: 24px auto;
            background: #ffffff;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.14);
            border: 1px solid #CBD5E1;
        }
        .oc-top-ribbon {
            height: 8px;
            background: linear-gradient(90deg, #0F172A 0%, #1E40AF 50%, #059669 100%);
        }
        .sheet-inner {
            padding: 36px;
        }
        .font-mono { font-family: Consolas, 'Courier New', monospace; }
        .oc-badge-box {
            border: 2px solid #1E40AF;
            border-radius: 12px;
            padding: 12px 18px;
            text-align: center;
            background: #F8FAFC;
        }
        .info-card {
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 14px 16px;
            background: #F8FAFC;
            height: 100%;
        }
        .sign-box {
            border-top: 1.5px dashed #64748B;
            padding-top: 10px;
            margin-top: 42px;
            text-align: center;
        }
        @media print {
            body { background: #ffffff !important; }
            .no-print { display: none !important; }
            .sheet { margin: 0; padding: 0; box-shadow: none; border-radius: 0; max-width: 100%; }
        }
    </style>
</head>
<body>
    <div class="bg-dark text-white py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2 no-print">
        <div class="d-flex align-items-center gap-3">
            <a href="{{ route('operaciones.index', ['tab' => 'oc']) }}" class="btn btn-sm btn-outline-light rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i>Volver a Órdenes de Compra
            </a>
            <span class="fw-bold"><i class="bi bi-file-earmark-pdf-fill text-danger me-1"></i>Vista Oficial Orden de Compra ({{ $folio }})</span>
        </div>
        <button onclick="window.print()" class="btn btn-sm btn-success fw-bold px-4 rounded-pill">
            <i class="bi bi-printer-fill me-1"></i>Guardar como PDF / Imprimir
        </button>
    </div>

    <div class="sheet">
        <div class="oc-top-ribbon"></div>
        <div class="sheet-inner">
        <!-- Encabezado Tributario y Sanitario -->
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 border-bottom pb-4 mb-4">
            <div>
                <div class="badge bg-primary-subtle text-primary border border-primary-subtle mb-2 px-3 py-1">
                    ABASTECIMIENTO FARMACÉUTICO • DS 466 MINSAL
                </div>
                <h3 class="fw-bold text-dark mb-1">Farmacia Privada PharmaCore SpA</h3>
                <div class="small text-muted">RUT: <strong class="font-mono text-dark">76.543.210-K</strong> • Giro: Farmacia Privada, Perfumería y Artículos de Salud</div>
                <div class="small text-muted">Casa Matriz: Av. Providencia 1450, Santiago • Teléfono: +56 2 2345 6789</div>
                <div class="small text-muted">Dirección Técnica DS 466: <strong>Dr. Sebastián Morales (Q.F. Titular • Reg. ISP SIS-QF-48291)</strong></div>
            </div>

            <div class="oc-badge-box">
                <div class="small fw-bold text-primary text-uppercase">{{ $tipoDocumento }}</div>
                <div class="fs-4 fw-bold font-mono text-dark my-1">{{ $folio }}</div>
                <span class="badge bg-dark text-uppercase">{{ $estado }}</span>
                <div class="small text-muted mt-1 font-mono">{{ $fechaEmision->format('d/m/Y H:i') }} hrs</div>
            </div>
        </div>

        <!-- Datos del Proveedor y Condiciones -->
        <div class="row g-3 mb-4">
            <div class="col-md-7">
                <div class="info-card">
                    <div class="small text-uppercase fw-bold text-secondary mb-1">Proveedor / Droguería Destinataria</div>
                    <div class="fs-5 fw-bold text-dark">{{ $proveedor }}</div>
                    @if($esCenabast)
                        <div class="mt-2 p-2 rounded-3 bg-success-subtle border border-success-subtle small text-success-emphasis">
                            <strong><i class="bi bi-patch-check-fill me-1"></i>Convenio Ley N° 21.198 (Ley CENABAST):</strong>
                            Adquisición por intermediación para farmacia privada con sujeción obligatoria a Precio Máximo de Venta al Público (PMVP) fijado por CENABAST.
                        </div>
                    @else
                        <div class="small text-muted mt-1">Modalidad: Abastecimiento directo a droguería / laboratorio nacional autorizado por ISP.</div>
                    @endif
                </div>
            </div>
            <div class="col-md-5">
                <div class="info-card small">
                    <div class="text-uppercase fw-bold text-secondary mb-1">Condiciones de Recepción Sanitaria</div>
                    <div><strong>Lugar de Entrega:</strong> Bodega Recepción FEFO — Sucursal Providencia</div>
                    <div><strong>Cadena de Frío:</strong> 2°C a 8°C (refrigerados) / 18°C a 25°C (sala)</div>
                    <div><strong>Total Unidades:</strong> <span class="font-mono fw-bold">{{ number_format($totalUnidades, 0, ',', '.') }} u.</span></div>
                    <div><strong>Moneda:</strong> Pesos Chilenos ($ CLP)</div>
                </div>
            </div>
        </div>

        <!-- Detalle de Productos Solicitados -->
        <h6 class="fw-bold text-uppercase text-secondary small mb-2">Detalle de Productos y Lotes Solicitados</h6>
        <div class="table-responsive mb-4">
            <table class="table table-sm table-bordered align-middle small mb-0">
                <thead class="table-light text-uppercase">
                    <tr>
                        <th>#</th>
                        <th>Código EAN-13</th>
                        <th>Descripción / Principio Activo</th>
                        <th>Lote / Vencimiento</th>
                        <th class="text-center">Cantidad</th>
                        <th class="text-end">Costo Neto Unit.</th>
                        <th class="text-end">Subtotal Neto</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($lineas as $idx => $ln)
                        <tr>
                            <td class="text-muted font-mono">{{ $idx + 1 }}</td>
                            <td class="font-mono fw-bold">{{ $ln['codigo_barra'] }}</td>
                            <td>
                                <div class="fw-bold">{{ $ln['nombre_comercial'] }}</div>
                                <div class="text-muted" style="font-size: 0.75rem;">{{ $ln['principio_activo'] }} • {{ $ln['laboratorio'] }}</div>
                            </td>
                            <td class="font-mono">
                                <div>{{ $ln['numero_lote'] }}</div>
                                <div class="text-muted" style="font-size: 0.74rem;">Vence: {{ $ln['fecha_vencimiento'] }}</div>
                            </td>
                            <td class="text-center font-mono fw-bold">{{ number_format($ln['cantidad'], 0, ',', '.') }} u.</td>
                            <td class="text-end font-mono">${{ number_format($ln['costo_unitario'], 0, ',', '.') }}</td>
                            <td class="text-end font-mono fw-bold">${{ number_format($ln['subtotal_neto'], 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <!-- Observaciones y Totales Tributarios -->
        <div class="row g-4 align-items-start mb-4">
            <div class="col-md-7">
                <div class="info-card small">
                    <div class="fw-bold text-uppercase text-secondary mb-1">Observaciones y Trazabilidad</div>
                    <p class="mb-0 text-muted">{{ $observaciones }}</p>
                </div>
            </div>
            <div class="col-md-5">
                <table class="table table-sm table-bordered mb-0 small">
                    <tbody>
                        <tr>
                            <td class="fw-semibold bg-light">Subtotal Neto Afecto</td>
                            <td class="text-end font-mono fw-bold">${{ number_format($subtotalNeto, 0, ',', '.') }}</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold bg-light">IVA Crédito Fiscal (19% SII)</td>
                            <td class="text-end font-mono">${{ number_format($iva, 0, ',', '.') }}</td>
                        </tr>
                        <tr class="table-primary">
                            <td class="fw-bold fs-6">TOTAL ORDEN DE COMPRA</td>
                            <td class="text-end font-mono fw-bold fs-6">${{ number_format($totalBruto, 0, ',', '.') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Firmas de Segregación de Funciones -->
        <div class="row g-4 mt-2">
            <div class="col-6">
                <div class="sign-box small">
                    <div class="fw-bold text-dark">{{ $operadorNombre }}</div>
                    <div class="text-muted">Recepción / Validación Operador</div>
                    <div class="text-muted font-mono" style="font-size: 0.74rem;">{{ $operadorFecha }}</div>
                </div>
            </div>
            <div class="col-6">
                <div class="sign-box small">
                    <div class="fw-bold text-dark">{{ $supervisorNombre }}</div>
                    <div class="text-muted">Autorización Supervisor / D.T. Q.F.</div>
                    <div class="text-muted font-mono" style="font-size: 0.74rem;">{{ $supervisorFecha }}</div>
                </div>
            </div>
        </div>
        </div>
    </div>
</body>
</html>
