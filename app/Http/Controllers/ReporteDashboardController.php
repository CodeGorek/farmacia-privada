<?php

namespace App\Http\Controllers;

use App\Models\AuditoriaSistema;
use App\Models\LibroControlado;
use App\Models\Lote;
use App\Models\Medicamento;
use App\Models\Venta;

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

    /**
     * Neutraliza inyección de fórmulas en Excel / CSV (OWASP CSV Formula Injection: =, +, -, @, Tab, CR)
     */
    private static function sanitizeCsvRow(array $row): array
    {
        return array_map(function ($cell) {
            if (is_string($cell) && $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return "'" . $cell;
            }
            return $cell;
        }, $row);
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
     * Exportar Reporte Ejecutivo Financiero y Operativo en Excel (CSV UTF-8 con BOM compatible Excel Chile)
     */
    public function exportarExcel()
    {
        if ($redirect = $this->verificarPermisoFinanciero()) {
            return $redirect;
        }

        $m = $this->recopilarMetricas();

        AuditoriaSistema::registrar(
            'EXPORTAR_EXCEL',
            'Dashboard BI',
            'Exportó reporte financiero y operativo del Dashboard en formato Excel (.csv).'
        );

        $rows = [];
        $rows[] = ['REPORTE EJECUTIVO FINANCIERO Y OPERATIVO — PHARMACORE ERP'];
        $rows[] = ['Generado el', now()->format('d/m/Y H:i:s'), 'Usuario', auth()->user()->name ?? 'Sistema'];
        $rows[] = [];
        $rows[] = ['1. RESUMEN FINANCIERO Y TRIBUTARIO (CLP)', 'VALOR'];
        $rows[] = ['Ventas Brutas (Antes de Descuentos)', round($m['ventasBrutas'])];
        $rows[] = ['Total Descuentos Aplicados (Convenios / FEFO / 2x1)', round($m['totalDescuentos'])];
        $rows[] = ['Total Ventas Recaudadas (IVA Incluido)', round($m['totalRecaudado'])];
        $rows[] = ['Ventas Netas (Sin IVA 19%)', round($m['ventasNetasSinIva'])];
        $rows[] = ['IVA Débito Fiscal (19% SII)', round($m['ivaDebitoFiscal'])];
        $rows[] = ['Comisión Transbank Neta', round($m['comisionTbk'])];
        $rows[] = ['IVA Comisión Transbank (19%)', round($m['ivaComisionTbk'])];
        $rows[] = ['Abono Líquido Real en Cuenta Bancaria', round($m['abonoLiquidoBanco'])];
        $rows[] = ['Recaudación Efectivo', round($m['efectivo'])];
        $rows[] = ['Recaudación Débito / Prepago', round($m['debito'])];
        $rows[] = ['Recaudación Crédito', round($m['credito'])];
        $rows[] = ['Costo Directo Estimado de Mercadería Vendida', round($m['costoVendido'])];
        $rows[] = ['Utilidad Bruta Estimada (Neto - Costo)', round($m['utilidadBruta'])];
        $rows[] = ['Margen Bruto (%)', $m['margenBrutoPct'] . '%'];
        $rows[] = [];
        $rows[] = ['2. VALORIZACIÓN DE INVENTARIO Y RIESGO SANITARIO FEFO', 'VALOR'];
        $rows[] = ['Total SKUs Activos', $m['totalSkus']];
        $rows[] = ['Stock Total en Vitrina (u.)', $m['stockVitrina']];
        $rows[] = ['Stock Total en Bodega (u.)', $m['stockBodega']];
        $rows[] = ['Valorización Inventario a Precio Venta (CLP)', round($m['valorInventarioVenta'])];
        $rows[] = ['Valorización Inventario a Costo Neto (CLP)', round($m['valorInventarioCosto'])];
        $rows[] = ['Capital en Riesgo FEFO Crítico <=30 días (Costo CLP)', round($m['valorRiesgoFefo30'])];
        $rows[] = ['Capital en Riesgo FEFO Prioritario 31-60 días (Costo CLP)', round($m['valorRiesgoFefo60'])];
        $rows[] = ['Total Dispensaciones Libro de Controlados ISP', $m['totalControlados']];
        $rows[] = [];
        $rows[] = ['3. DETALLE DE INVENTARIO POR LOTE FEFO'];
        $rows[] = ['Lote', 'Código Barra', 'Producto', 'Laboratorio', 'Vencimiento', 'Días Rest.', 'Vitrina', 'Bodega', 'Costo Unit.', 'Precio Venta', 'Valor Total Venta'];
        foreach ($m['lotes'] as $l) {
            $dias = (int) now()->startOfDay()->diffInDays($l->fecha_vencimiento, false);
            $u = $l->stock_vitrina + $l->stock_bodega;
            $pv = (float) ($l->medicamento->precio_unitario ?? 0);
            $pc = (float) ($l->costo_unitario_compra ?? ($l->medicamento->costo_neto_referencia ?? 0));
            $rows[] = [
                $l->numero_lote,
                $l->medicamento->codigo_barra ?? '',
                $l->medicamento->nombre_comercial ?? '',
                $l->medicamento->laboratorio ?? '',
                $l->fecha_vencimiento->format('d/m/Y'),
                $dias,
                $l->stock_vitrina,
                $l->stock_bodega,
                round($pc),
                round($pv),
                round($u * $pv),
            ];
        }

        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($rows as $r) {
            fputcsv($out, self::sanitizeCsvRow($r), ';');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        $filename = 'Reporte_Ejecutivo_PharmaCore_' . now()->format('Ymd_His') . '.csv';
        return response($csv, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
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
