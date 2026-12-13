<?php

namespace App\Http\Controllers;

use App\Models\AuditoriaSistema;
use App\Models\LibroControlado;
use App\Models\Lote;
use App\Models\Medicamento;
use App\Models\SolicitudBodega;
use App\Models\Venta;
use App\Support\ExcelWorkbookBuilder;

class ReporteDashboardController extends Controller
{
    private function verificarPermisoFinanciero()
    {
        $u = auth()->user();
        if (!$u || !in_array($u->rol, ['admin', 'superadmin', 'qf'], true)) {
            AuditoriaSistema::registrar(
                'ACCESO_DENEGADO_RBAC',
                'Reportes Financieros',
                'Intento no autorizado de exportar reportes financieros del Dashboard por rol: ' . ($u->rol ?? 'invitado')
            );
            return redirect()->route('pos.index')->with(
                'rbac_warning',
                'Acceso Restringido: La exportación de reportes financieros y márgenes contables es exclusiva de Administración y Dirección Técnica.'
            );
        }
        return null;
    }

    private function recopilarMetricas(): array
    {
        $ventas = Venta::with(['detalles.medicamento', 'convenio', 'user'])
            ->where('anulada', false)
            ->orderByDesc('id')
            ->get();

        $ventasBrutas = (float) $ventas->sum('subtotal');
        $totalDescuentos = (float) $ventas->sum('descuento');
        $totalRecaudado = (float) $ventas->sum('total');
        $ventasNetasSinIva = round($totalRecaudado / 1.19);
        $ivaDebitoFiscal = $totalRecaudado - $ventasNetasSinIva;

        $comisionTbk = (float) $ventas->sum('comision_transbank');
        $ivaComisionTbk = (float) $ventas->sum('iva_comision');
        $abonoLiquidoBanco = (float) $ventas->sum('abono_liquido');

        $efectivo = (float) $ventas->where('metodo_pago', 'efectivo')->sum('total');
        $debito = (float) $ventas->whereIn('metodo_pago', ['debito', 'prepago'])->sum('total');
        $credito = (float) $ventas->where('metodo_pago', 'credito')->sum('total');

        $costoVendido = 0.0;
        foreach ($ventas as $v) {
            foreach ($v->detalles as $d) {
                $costoUnit = (float) ($d->medicamento->costo_neto_referencia ?? (($d->precio_unitario ?? 0) * 0.55));
                $costoVendido += ($costoUnit * $d->cantidad);
            }
        }
        $utilidadBruta = max(0, $ventasNetasSinIva - $costoVendido);
        $margenBrutoPct = $ventasNetasSinIva > 0 ? round(($utilidadBruta / $ventasNetasSinIva) * 100, 1) : 0;

        $lotes = Lote::with('medicamento')->orderBy('fecha_vencimiento', 'asc')->get();
        $stockVitrina = (int) $lotes->sum('stock_vitrina');
        $stockBodega = (int) $lotes->sum('stock_bodega');
        $valorInventarioVenta = 0.0;
        $valorInventarioCosto = 0.0;
        $valorRiesgoFefo30 = 0.0;
        $valorRiesgoFefo60 = 0.0;

        foreach ($lotes as $l) {
            $u = $l->stock_vitrina + $l->stock_bodega;
            $pVenta = (float) ($l->medicamento->precio_unitario ?? 0);
            $pCosto = (float) ($l->costo_unitario_compra ?? ($l->medicamento->costo_neto_referencia ?? ($pVenta * 0.55)));
            $valorInventarioVenta += ($u * $pVenta);
            $valorInventarioCosto += ($u * $pCosto);
            $dias = (int) now()->startOfDay()->diffInDays($l->fecha_vencimiento, false);
            if ($dias <= 30) {
                $valorRiesgoFefo30 += ($u * $pCosto);
            } elseif ($dias <= 60) {
                $valorRiesgoFefo60 += ($u * $pCosto);
            }
        }

        $totalControlados = LibroControlado::count();
        $totalSkus = Medicamento::count();

        return compact(
            'ventas',
            'ventasBrutas',
            'totalDescuentos',
            'totalRecaudado',
            'ventasNetasSinIva',
            'ivaDebitoFiscal',
            'comisionTbk',
            'ivaComisionTbk',
            'abonoLiquidoBanco',
            'efectivo',
            'debito',
            'credito',
            'costoVendido',
            'utilidadBruta',
            'margenBrutoPct',
            'lotes',
            'stockVitrina',
            'stockBodega',
            'valorInventarioVenta',
            'valorInventarioCosto',
            'valorRiesgoFefo30',
            'valorRiesgoFefo60',
            'totalControlados',
            'totalSkus'
        );
    }

    /**
     * Exportar Libro Ejecutivo Financiero, Tributario y Sanitario en Excel Nativo Multi-Hoja (.xlsx)
     */
    public function exportarExcel()
    {
        if ($redirect = $this->verificarPermisoFinanciero()) {
            return $redirect;
        }

        $m = $this->recopilarMetricas();
        $solicitudesBodega = SolicitudBodega::with(['vendedor', 'bodeguero', 'medicamento', 'lote'])
            ->latest('id')
            ->take(120)
            ->get();

        AuditoriaSistema::registrar(
            'EXPORTAR_EXCEL',
            'Dashboard BI',
            'Exportó libro ejecutivo financiero y operativo multi-hoja en formato Excel (.xlsx).'
        );

        $wb = new ExcelWorkbookBuilder('Libro Ejecutivo Financiero y Sanitario — PharmaCore ERP');

        // ==================== HOJA 1: RESUMEN EJECUTIVO & ESTADO DE RESULTADOS ====================
        $wb->addCorporateSheet('1. Resumen Ejecutivo', [
            'title'         => 'ESTADO DE RESULTADOS, TRIBUTACIÓN SII Y VALORIZACIÓN SANITARIA',
            'subtitle'      => 'Consolidado Financiero en Pesos Chilenos ($ CLP) • IVA Débito Fiscal 19% SII • Conciliación Transbank • Capital FEFO',
            'freeze_row'    => null,
            'columns'       => [48, 22, 18, 36],
            'kpis'          => [
                ['label' => 'Total Ventas Recaudadas', 'value' => $m['totalRecaudado'], 'type' => 'currency'],
                ['label' => 'Abono Líquido Bancario', 'value' => $m['abonoLiquidoBanco'], 'type' => 'currency'],
                ['label' => 'Utilidad Bruta Estimada', 'value' => $m['utilidadBruta'], 'type' => 'currency'],
                ['label' => 'Valorización Inventario PVP', 'value' => $m['valorInventarioVenta'], 'type' => 'currency'],
            ],
            'tables'        => [
                [
                    'section'    => '1. ESTADO DE RESULTADOS, RECAUDACIÓN Y TRIBUTACIÓN SII (DTE 39 / 61)',
                    'autofilter' => false,
                    'headers'    => [
                        'Concepto Financiero / Tributario',
                        ['label' => 'Monto ($ CLP)', 'align' => 'right'],
                        ['label' => 'Participación', 'align' => 'right'],
                        'Normativa / Observación Contable',
                    ],
                    'rows'       => [
                        ['Ventas Brutas (Antes de Bonificaciones)', ExcelWorkbookBuilder::currency($m['ventasBrutas']), ExcelWorkbookBuilder::percent(100), 'Total tarifario de lista en mostrador POS'],
                        ['(-) Descuentos Convenios, Liquidación FEFO y 2×1', ExcelWorkbookBuilder::currency(-$m['totalDescuentos'], 'warning'), ExcelWorkbookBuilder::percent($m['ventasBrutas'] > 0 ? ($m['totalDescuentos'] / $m['ventasBrutas']) * 100 : 0), 'Isapres, FONASA, Adulto Mayor y ofertas FEFO'],
                        [['value' => '(=) Total Ventas Recaudadas (IVA Incluido)', 'type' => 'bold'], ExcelWorkbookBuilder::currency($m['totalRecaudado'], 'success', true), ExcelWorkbookBuilder::percent(100), 'Ingresos efectivos percibidos en cajas'],
                        ['Ventas Netas Afectas (Sin IVA 19%)', ExcelWorkbookBuilder::currency($m['ventasNetasSinIva']), ExcelWorkbookBuilder::percent(84.03), 'Base imponible neta afecta SII'],
                        ['IVA Débito Fiscal Retenido (19% SII)', ExcelWorkbookBuilder::currency($m['ivaDebitoFiscal'], 'warning'), ExcelWorkbookBuilder::percent(15.97), 'Impuesto F29 Servicio de Impuestos Internos'],
                        ['(-) Costo Directo Estimado de Mercadería Vendida', ExcelWorkbookBuilder::currency(-$m['costoVendido']), ExcelWorkbookBuilder::percent($m['ventasNetasSinIva'] > 0 ? ($m['costoVendido'] / $m['ventasNetasSinIva']) * 100 : 0), 'Costo neto reposición laboratorio / CENABAST'],
                        [['value' => '(=) Utilidad Bruta Operacional (Neto - Costo)', 'type' => 'bold'], ExcelWorkbookBuilder::currency($m['utilidadBruta'], 'success', true), ExcelWorkbookBuilder::percent($m['margenBrutoPct']), 'Margen comercial neto antes de gastos fijos'],
                    ],
                ],
                [
                    'section'    => '2. CONCILIACIÓN BANCARIA Y DESGLOSE POR MEDIO DE PAGO (TRANSBANK WEBPAY)',
                    'autofilter' => false,
                    'headers'    => [
                        'Canal de Recaudación / Retención',
                        ['label' => 'Monto ($ CLP)', 'align' => 'right'],
                        ['label' => '% Sobre Total', 'align' => 'right'],
                        'Detalle de Liquidación Tesorería',
                    ],
                    'rows'       => [
                        ['Efectivo en Gavetas (Cajas #1 a #4)', ExcelWorkbookBuilder::currency($m['efectivo']), ExcelWorkbookBuilder::percent($m['totalRecaudado'] > 0 ? ($m['efectivo'] / $m['totalRecaudado']) * 100 : 0), 'Sin comisión de adquirencia (0,0%)'],
                        ['Tarjetas Débito / Redcompra / Prepago', ExcelWorkbookBuilder::currency($m['debito']), ExcelWorkbookBuilder::percent($m['totalRecaudado'] > 0 ? ($m['debito'] / $m['totalRecaudado']) * 100 : 0), 'Tasa preferencial Transbank Débito'],
                        ['Tarjetas de Crédito Bancarias', ExcelWorkbookBuilder::currency($m['credito']), ExcelWorkbookBuilder::percent($m['totalRecaudado'] > 0 ? ($m['credito'] / $m['totalRecaudado']) * 100 : 0), 'Liquidación Transbank Crédito'],
                        ['(-) Comisión Transbank Neta + IVA Comisión', ExcelWorkbookBuilder::currency(-($m['comisionTbk'] + $m['ivaComisionTbk']), 'danger'), ExcelWorkbookBuilder::percent($m['totalRecaudado'] > 0 ? (($m['comisionTbk'] + $m['ivaComisionTbk']) / $m['totalRecaudado']) * 100 : 0), 'Retención adquirente facturada con IVA crédito'],
                        [['value' => '(=) Abono Líquido Real en Cuenta Corriente', 'type' => 'bold'], ExcelWorkbookBuilder::currency($m['abonoLiquidoBanco'], 'success', true), ExcelWorkbookBuilder::percent($m['totalRecaudado'] > 0 ? ($m['abonoLiquidoBanco'] / $m['totalRecaudado']) * 100 : 0), 'Flujo neto conciliado en tesorería'],
                    ],
                ],
                [
                    'section'    => '3. VALORIZACIÓN DE INVENTARIO Y EXPOSICIÓN DE CAPITAL FEFO (DS 466 MINSAL)',
                    'autofilter' => false,
                    'headers'    => [
                        'Indicador Logístico y Sanitario',
                        ['label' => 'Valor / Cantidad', 'align' => 'right'],
                        ['label' => 'Estado Control', 'align' => 'center'],
                        'Criterio Técnico ISP / DS 466',
                    ],
                    'rows'       => [
                        ['SKUs Activos en Catálogo Farmacéutico y Retail', ExcelWorkbookBuilder::integer($m['totalSkus']), ExcelWorkbookBuilder::badge('ACTIVO', 'info'), 'Medicamentos y productos de salud/dermocosmética'],
                        ['Unidades Disponibles en Vitrina (Sala de Ventas)', ExcelWorkbookBuilder::integer($m['stockVitrina']), ExcelWorkbookBuilder::badge('SALA POS', 'success'), 'Stock inmediato para dispensación FEFO'],
                        ['Unidades Resguardadas en Bodega Central', ExcelWorkbookBuilder::integer($m['stockBodega']), ExcelWorkbookBuilder::badge('BODEGA', 'info'), 'Requiere firma digital de Bodeguero para traspaso'],
                        ['Valorización Total a Precio Venta Público (PVP)', ExcelWorkbookBuilder::currency($m['valorInventarioVenta'], null, true), ExcelWorkbookBuilder::badge('COMERCIAL', 'success'), 'Potencial bruto de realización en sala'],
                        ['Valorización Total a Costo Neto de Adquisición', ExcelWorkbookBuilder::currency($m['valorInventarioCosto']), ExcelWorkbookBuilder::badge('CONTABLE', 'info'), 'Activo circulante inmovilizado en existencias'],
                        ['Capital en Riesgo FEFO Crítico (Vence ≤ 30 días)', ExcelWorkbookBuilder::currency($m['valorRiesgoFefo30'], $m['valorRiesgoFefo30'] > 0 ? 'danger' : 'success'), ExcelWorkbookBuilder::badge($m['valorRiesgoFefo30'] > 0 ? 'ACCIÓN URGENTE' : 'SIN RIESGO', $m['valorRiesgoFefo30'] > 0 ? 'danger' : 'success'), 'Aplicar liquidación FEFO / retiro preventivo'],
                        ['Capital en Riesgo FEFO Prioritario (31 a 60 días)', ExcelWorkbookBuilder::currency($m['valorRiesgoFefo60'], $m['valorRiesgoFefo60'] > 0 ? 'warning' : 'success'), ExcelWorkbookBuilder::badge($m['valorRiesgoFefo60'] > 0 ? 'MONITOREAR' : 'ÓPTIMO', $m['valorRiesgoFefo60'] > 0 ? 'warning' : 'success'), 'Prioridad de salida automática en algoritmo POS'],
                        ['Folios Registrados en Libro de Controlados ISP', ExcelWorkbookBuilder::integer($m['totalControlados']), ExcelWorkbookBuilder::badge('AUDITADO QF', 'info'), 'Psicotrópicos y estupefacientes visados por D.T.'],
                    ],
                ],
            ],
        ]);

        // ==================== HOJA 2: MATRIZ DE INVENTARIO Y LOTES FEFO ====================
        $loteRows = [];
        $sumVit = 0;
        $sumBod = 0;
        $sumCostoTotal = 0.0;
        $sumVentaTotal = 0.0;

        foreach ($m['lotes'] as $l) {
            $dias = (int) now()->startOfDay()->diffInDays($l->fecha_vencimiento, false);
            $u = (int) $l->stock_vitrina + (int) $l->stock_bodega;
            $pv = (float) ($l->medicamento->precio_unitario ?? 0);
            $pc = (float) ($l->costo_unitario_compra ?? ($l->medicamento->costo_neto_referencia ?? ($pv * 0.55)));
            $valCosto = $u * $pc;
            $valVenta = $u * $pv;

            $sumVit += (int) $l->stock_vitrina;
            $sumBod += (int) $l->stock_bodega;
            $sumCostoTotal += $valCosto;
            $sumVentaTotal += $valVenta;

            if ($l->bloqueado_recall_isp) {
                $semaforo = ExcelWorkbookBuilder::badge('BLOQUEADO RECALL ISP', 'danger');
            } elseif ($dias < 0) {
                $semaforo = ExcelWorkbookBuilder::badge('VENCIDO (' . $dias . 'd)', 'danger');
            } elseif ($dias <= 30) {
                $semaforo = ExcelWorkbookBuilder::badge('CRÍTICO (' . $dias . 'd)', 'danger');
            } elseif ($dias <= 90) {
                $semaforo = ExcelWorkbookBuilder::badge('PRÓXIMO (' . $dias . 'd)', 'warning');
            } else {
                $semaforo = ExcelWorkbookBuilder::badge('ÓPTIMO (' . $dias . 'd)', 'success');
            }

            $promoTxt = [];
            if ((int) $l->descuento_porcentaje > 0) {
                $promoTxt[] = '-' . (int) $l->descuento_porcentaje . '% FEFO';
            }
            if ($l->promo_2x1) {
                $promoTxt[] = '2×1 Activo';
            }

            $loteRows[] = [
                ExcelWorkbookBuilder::code($l->numero_lote),
                ExcelWorkbookBuilder::code($l->medicamento->codigo_barra ?? ''),
                ['value' => $l->medicamento->nombre_comercial ?? 'Producto', 'type' => 'bold'],
                $l->medicamento->laboratorio ?? '—',
                ExcelWorkbookBuilder::code($l->fecha_vencimiento->format('d/m/Y')),
                ExcelWorkbookBuilder::integer($dias),
                $semaforo,
                empty($promoTxt) ? 'Precio Normal' : implode(' + ', $promoTxt),
                ExcelWorkbookBuilder::integer($l->stock_vitrina),
                ExcelWorkbookBuilder::integer($l->stock_bodega),
                ExcelWorkbookBuilder::integer($u, null, true),
                ExcelWorkbookBuilder::currency($pc),
                ExcelWorkbookBuilder::currency($pv),
                ExcelWorkbookBuilder::currency($valVenta, null, true),
            ];
        }

        $wb->addCorporateSheet('2. Inventario y Lotes FEFO', [
            'title'    => 'MATRIZ MAESTRA DE LOTES FEFO, VENCIMIENTOS Y VALORIZACIÓN',
            'subtitle' => 'Ordenamiento Estricto First-Expired, First-Out (FEFO) • Semáforo Sanitario DS 466 • Promociones y Stock por Ubicación',
            'tables'   => [
                [
                    'headers' => [
                        ['label' => 'N° Lote', 'align' => 'center'],
                        ['label' => 'Código EAN-13', 'align' => 'center'],
                        'Medicamento / Producto',
                        'Laboratorio',
                        ['label' => 'Vencimiento', 'align' => 'center'],
                        ['label' => 'Días Rest.', 'align' => 'right'],
                        ['label' => 'Semáforo FEFO', 'align' => 'center'],
                        'Estrategia Comercial',
                        ['label' => 'Vitrina', 'align' => 'right'],
                        ['label' => 'Bodega', 'align' => 'right'],
                        ['label' => 'Stock Total', 'align' => 'right'],
                        ['label' => 'Costo Neto', 'align' => 'right'],
                        ['label' => 'Precio PVP', 'align' => 'right'],
                        ['label' => 'Valor Total PVP', 'align' => 'right'],
                    ],
                    'rows'    => $loteRows,
                    'totals'  => [
                        'TOTAL CONSOLIDADO',
                        '',
                        count($loteRows) . ' lotes registrados',
                        '',
                        '',
                        '',
                        '',
                        '',
                        ['value' => $sumVit, 'type' => 'integer'],
                        ['value' => $sumBod, 'type' => 'integer'],
                        ['value' => $sumVit + $sumBod, 'type' => 'integer'],
                        ['value' => $sumCostoTotal, 'type' => 'currency'],
                        '',
                        ['value' => $sumVentaTotal, 'type' => 'currency'],
                    ],
                ],
            ],
        ]);

        // ==================== HOJA 3: LIBRO DE VENTAS SII & TRANSBANK ====================
        $ventaRows = [];
        foreach ($m['ventas'] as $v) {
            $canal = strtoupper((string) $v->metodo_pago);
            $canalBadge = match ($v->metodo_pago) {
                'efectivo' => ExcelWorkbookBuilder::badge('EFECTIVO', 'success'),
                'credito'  => ExcelWorkbookBuilder::badge('TBK CRÉDITO', 'info'),
                default    => ExcelWorkbookBuilder::badge('TBK ' . $canal, 'info'),
            };

            $ventaRows[] = [
                ExcelWorkbookBuilder::code($v->folio_boleta_sii ?: ('BOL-' . $v->id)),
                ExcelWorkbookBuilder::code($v->created_at ? $v->created_at->format('d/m/Y H:i') : ''),
                ExcelWorkbookBuilder::code('CAJA #' . ($v->numero_caja ?? 1)),
                $v->user->name ?? 'Cajero POS',
                ExcelWorkbookBuilder::code($v->rut_paciente ?: 'VENTA DIRECTA'),
                $v->convenio->nombre ?? 'Tarifa Particular',
                $canalBadge,
                ExcelWorkbookBuilder::currency($v->subtotal),
                ExcelWorkbookBuilder::currency($v->descuento),
                ExcelWorkbookBuilder::currency($v->total, null, true),
                ExcelWorkbookBuilder::currency(($v->comision_transbank ?? 0) + ($v->iva_comision ?? 0)),
                ExcelWorkbookBuilder::currency($v->abono_liquido ?? $v->total, 'success', true),
            ];
        }

        $wb->addCorporateSheet('3. Ventas SII y Transbank', [
            'title'    => 'LIBRO DE VENTAS DTE 39 SII Y LIQUIDACIÓN TRANSBANK WEBPAY',
            'subtitle' => 'Detalle de Boletas Electrónicas Vigentes • Bonificaciones por Convenio • Comisiones y Abono Bancario Neto',
            'tables'   => [
                [
                    'headers' => [
                        ['label' => 'Folio DTE 39', 'align' => 'center'],
                        ['label' => 'Fecha / Hora', 'align' => 'center'],
                        ['label' => 'Caja', 'align' => 'center'],
                        'Cajero Responsable',
                        ['label' => 'RUT Cliente', 'align' => 'center'],
                        'Convenio Aplicado',
                        ['label' => 'Medio Pago', 'align' => 'center'],
                        ['label' => 'Subtotal Bruto', 'align' => 'right'],
                        ['label' => 'Descuento', 'align' => 'right'],
                        ['label' => 'Total Cobrado', 'align' => 'right'],
                        ['label' => 'Comisión TBK', 'align' => 'right'],
                        ['label' => 'Abono Líquido', 'align' => 'right'],
                    ],
                    'rows'    => $ventaRows,
                    'totals'  => [
                        'TOTAL VENTAS VIGENTES',
                        count($ventaRows) . ' boletas',
                        '',
                        '',
                        '',
                        '',
                        '',
                        ['value' => $m['ventasBrutas'], 'type' => 'currency'],
                        ['value' => $m['totalDescuentos'], 'type' => 'currency'],
                        ['value' => $m['totalRecaudado'], 'type' => 'currency'],
                        ['value' => $m['comisionTbk'] + $m['ivaComisionTbk'], 'type' => 'currency'],
                        ['value' => $m['abonoLiquidoBanco'], 'type' => 'currency'],
                    ],
                ],
            ],
        ]);

        // ==================== HOJA 4: TRAZABILIDAD DE BODEGA Y FIRMAS DIGITALES ====================
        $bodRows = [];
        $sumSol = 0;
        $sumDesp = 0;
        foreach ($solicitudesBodega as $sb) {
            $sumSol += (int) $sb->cantidad_solicitada;
            $sumDesp += (int) $sb->cantidad_despachada;
            $estBadge = match ($sb->estado) {
                'RECIBIDA_VITRINA'  => ExcelWorkbookBuilder::badge('RECIBIDA EN VITRINA', 'success'),
                'DESPACHADA_BODEGA' => ExcelWorkbookBuilder::badge('FIRMADA / EN TRÁNSITO', 'info'),
                'RECHAZADA'         => ExcelWorkbookBuilder::badge('RECHAZADA', 'danger'),
                default             => ExcelWorkbookBuilder::badge('PENDIENTE FIRMA', 'warning'),
            };
            $bodRows[] = [
                ExcelWorkbookBuilder::code($sb->folio),
                ExcelWorkbookBuilder::code($sb->created_at ? $sb->created_at->format('d/m/Y H:i') : ''),
                ['value' => $sb->medicamento->nombre_comercial ?? 'Producto', 'type' => 'bold'],
                ExcelWorkbookBuilder::code($sb->lote->numero_lote ?? '—'),
                ExcelWorkbookBuilder::integer($sb->cantidad_solicitada),
                ExcelWorkbookBuilder::integer($sb->cantidad_despachada, null, true),
                $sb->vendedor->name ?? 'Vendedor',
                $sb->bodeguero->name ?? 'Pendiente',
                ExcelWorkbookBuilder::code($sb->firma_digital_bodeguero ?: 'SIN FIRMA'),
                ExcelWorkbookBuilder::code($sb->hash_firma ? strtoupper(substr($sb->hash_firma, 0, 16)) : '—'),
                $estBadge,
            ];
        }

        $wb->addCorporateSheet('4. Bodega y Firmas', [
            'title'    => 'TRAZABILIDAD DE REPOSICIÓN BODEGA → VITRINA Y FIRMAS DIGITALES',
            'subtitle' => 'Control Cruzado Vendedor ↔ Bodeguero • Sello Criptográfico SHA-256 • Auditoría Anti-Pérdida de Stock',
            'tables'   => [
                [
                    'headers' => [
                        ['label' => 'Folio Solicitud', 'align' => 'center'],
                        ['label' => 'Fecha Solicitud', 'align' => 'center'],
                        'Medicamento / Producto',
                        ['label' => 'Lote FEFO', 'align' => 'center'],
                        ['label' => 'Solicitado', 'align' => 'right'],
                        ['label' => 'Despachado', 'align' => 'right'],
                        'Solicitante (Sala)',
                        'Bodeguero Firmante',
                        ['label' => 'Código Firma Digital', 'align' => 'center'],
                        ['label' => 'Sello SHA-256', 'align' => 'center'],
                        ['label' => 'Estado Flujo', 'align' => 'center'],
                    ],
                    'rows'    => $bodRows,
                    'totals'  => [
                        'TOTAL MOVIMIENTOS',
                        count($bodRows) . ' registros',
                        '',
                        '',
                        ['value' => $sumSol, 'type' => 'integer'],
                        ['value' => $sumDesp, 'type' => 'integer'],
                        '',
                        '',
                        '',
                        '',
                        '',
                    ],
                ],
            ],
        ]);

        return $wb->download('Reporte_Ejecutivo_PharmaCore_' . now()->format('Ymd_His') . '.xlsx');
    }

    /**
     * Exportar Reporte Ejecutivo Financiero y Operativo en formato PDF imprimible (A4)
     */
    public function exportarPdf()
    {
        if ($redirect = $this->verificarPermisoFinanciero()) {
            return $redirect;
        }

        $m = $this->recopilarMetricas();

        AuditoriaSistema::registrar(
            'EXPORTAR_PDF',
            'Dashboard BI',
            'Generó reporte ejecutivo financiero y operativo del Dashboard en formato PDF.'
        );

        return view('dashboard_reporte_pdf', $m);
    }
}
