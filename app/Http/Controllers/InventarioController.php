<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Medicamento;
use App\Models\Lote;
use App\Models\LibroControlado;
use App\Models\AuditoriaSistema;
use App\Models\CategoriaProducto;
use App\Models\SolicitudBodega;
use App\Support\ExcelWorkbookBuilder;
use Illuminate\Support\Facades\DB;

class InventarioController extends Controller
{
    public const LABORATORIOS_CHILE = [
        'Laboratorio Chile',
        'Laboratorio Saval',
        'Mintlab',
        'Bagó / CENABAST',
        'Laboratorio Bagó',
        'Laboratorios Andrómaco',
        'CFR / Recalcine',
        'Laboratorio Pasteur',
        'Tecnofarma',
        'Laboratorio Silesia',
        'Opko Chile',
        'MSD Internacional',
        'Pfizer',
        'Roche',
        'Bayer',
        'Novartis',
        'Sanofi',
        'Abbott',
        'GlaxoSmithKline (GSK)',
        'AstraZeneca',
        'Eurofarma',
        'Laboratorio Sanderson',
    ];

    public const CATEGORIAS_NO_MEDICAMENTOS = [
        'Dermocosmética',
        'Higiene Personal',
        'Insumos Médicos',
        'Bebé y Maternidad',
        'Suplementos y Vitaminas',
        'Perfumería',
        'Ortopedia y Rehabilitación',
        'Otros Productos',
    ];

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        $medicamentos = Medicamento::with('lotes')->orderBy('nombre_comercial')->get();
        $soloMedicamentos = $medicamentos->where('es_medicamento', true)->values();
        $productosNoMed = $medicamentos->where('es_medicamento', false)->values();

        $lotesQuery = Lote::with('medicamento')->orderBy('fecha_vencimiento', 'asc');
        if ($q !== '') {
            $lotesQuery->where(function ($builder) use ($q) {
                $builder->where('numero_lote', 'like', "%{$q}%")
                    ->orWhereHas('medicamento', function ($m) use ($q) {
                        $m->where('nombre_comercial', 'like', "%{$q}%")
                            ->orWhere('codigo_barra', 'like', "%{$q}%")
                            ->orWhere('principio_activo', 'like', "%{$q}%")
                            ->orWhere('laboratorio', 'like', "%{$q}%")
                            ->orWhere('categoria_producto', 'like', "%{$q}%");
                    });
            });
        }

        $lotes = $lotesQuery->get();
        $controlados = LibroControlado::with(['medicamento', 'lote', 'venta'])->latest()->take(20)->get();
        $laboratorios = self::LABORATORIOS_CHILE;
        $categoriasDb = CategoriaProducto::where('activo', true)->orderBy('nombre')->pluck('nombre')->toArray();
        $categoriasNoMed = count($categoriasDb) > 0 ? $categoriasDb : self::CATEGORIAS_NO_MEDICAMENTOS;

        $solicitudesBodega = SolicitudBodega::with(['vendedor', 'bodeguero', 'medicamento', 'lote'])
            ->latest('id')
            ->take(20)
            ->get();

        $filtroInicial = trim((string) $request->query('filtro', ''));

        return view('inventario.index', compact(
            'medicamentos',
            'soloMedicamentos',
            'productosNoMed',
            'lotes',
            'controlados',
            'laboratorios',
            'categoriasNoMed',
            'solicitudesBodega',
            'filtroInicial',
            'q'
        ));
    }

    public function storeMedicamento(Request $request)
    {
        if (auth()->check() && auth()->user()->rol === 'vendedor') {
            return redirect()->route('inventario.index')->with(
                'rbac_warning',
                'Acceso Restringido: El rol Vendedor solo tiene permisos de consulta de stock y traspaso a vitrina. Solo el Administrador o Químico Farmacéutico pueden registrar nuevos medicamentos o lotes.'
            );
        }

        $validated = $request->validate([
            'codigo_barra' => 'required|string|max:50|unique:medicamentos,codigo_barra',
            'nombre_comercial' => 'required|string|max:150',
            'principio_activo' => 'required|string|max:150',
            'laboratorio' => 'required|string|max:100',
            'laboratorio_otro' => 'nullable|string|max:100',
            'precio_unitario' => 'required|numeric|min:0',
            'stock_minimo' => 'required|integer|min:1',
            'requiere_receta' => 'nullable|boolean',
            'es_controlado' => 'nullable|boolean',
        ]);

        if ($validated['laboratorio'] === '__OTRO__' && !empty($validated['laboratorio_otro'])) {
            $validated['laboratorio'] = trim($validated['laboratorio_otro']);
        } elseif ($validated['laboratorio'] === '__OTRO__') {
            $validated['laboratorio'] = 'Otro Laboratorio';
        }
        unset($validated['laboratorio_otro']);

        $validated['es_medicamento'] = true;
        $validated['categoria_producto'] = 'Medicamento';
        $validated['requiere_receta'] = $request->boolean('requiere_receta');
        $validated['es_controlado'] = $request->boolean('es_controlado');

        $med = Medicamento::create($validated);

        AuditoriaSistema::registrar(
            'CREAR_MEDICAMENTO',
            'Inventario',
            "Registró medicamento {$med->nombre_comercial} (EAN: {$med->codigo_barra}, Lab: {$med->laboratorio})."
        );

        return redirect()->route('inventario.index')->with('success', 'Medicamento registrado exitosamente en el catálogo.');
    }

    /**
     * Sección aparte para ingresar productos que NO son medicamentos (Perfumería, Dermocosmética, Insumos, etc.)
     */
    public function storeProductoNoMedicamento(Request $request)
    {
        if (auth()->check() && auth()->user()->rol === 'vendedor') {
            return redirect()->route('inventario.index')->with(
                'rbac_warning',
                'Acceso Restringido: Solo el Administrador o Químico Farmacéutico pueden registrar productos en el catálogo.'
            );
        }

        $validated = $request->validate([
            'codigo_barra' => 'required|string|max:50|unique:medicamentos,codigo_barra',
            'nombre_comercial' => 'required|string|max:150',
            'categoria_producto' => 'required|string|max:60',
            'marca_fabricante' => 'nullable|string|max:100',
            'precio_unitario' => 'required|numeric|min:0',
            'stock_minimo' => 'required|integer|min:1',
            'stock_inicial_vitrina' => 'nullable|integer|min:0',
            'stock_inicial_bodega' => 'nullable|integer|min:0',
        ]);

        $prod = Medicamento::create([
            'codigo_barra' => $validated['codigo_barra'],
            'nombre_comercial' => $validated['nombre_comercial'],
            'principio_activo' => $validated['categoria_producto'],
            'laboratorio' => $validated['marca_fabricante'] ?: 'Marca General',
            'es_medicamento' => false,
            'categoria_producto' => $validated['categoria_producto'],
            'precio_unitario' => $validated['precio_unitario'],
            'stock_minimo' => $validated['stock_minimo'],
            'requiere_receta' => false,
            'es_controlado' => false,
            'es_bioequivalente' => false,
            'es_cenabast' => false,
            'requiere_cadena_frio' => false,
        ]);

        $stockVitrina = (int) ($validated['stock_inicial_vitrina'] ?? 0);
        $stockBodega = (int) ($validated['stock_inicial_bodega'] ?? 0);
        if ($stockVitrina > 0 || $stockBodega > 0) {
            Lote::create([
                'medicamento_id' => $prod->id,
                'numero_lote' => 'PROD-' . date('Ym') . '-' . str_pad((string) $prod->id, 3, '0', STR_PAD_LEFT),
                'fecha_elaboracion' => today()->format('Y-m-d'),
                'fecha_vencimiento' => today()->addYears(2)->format('Y-m-d'),
                'stock_vitrina' => $stockVitrina,
                'stock_bodega' => $stockBodega,
            ]);
        }

        AuditoriaSistema::registrar(
            'CREAR_PRODUCTO',
            'Inventario No Farmacéutico',
            "Registró producto no farmacéutico {$prod->nombre_comercial} (Cat: {$prod->categoria_producto}, EAN: {$prod->codigo_barra})."
        );

        return redirect()->route('inventario.index')->with('success', "Producto no farmacéutico \"{$prod->nombre_comercial}\" registrado exitosamente.");
    }

    /**
     * Crear una nueva categoría para productos no farmacéuticos
     */
    public function storeCategoriaProducto(Request $request)
    {
        if (auth()->check() && auth()->user()->rol === 'vendedor') {
            return redirect()->route('inventario.index')->with(
                'rbac_warning',
                'Acceso Restringido: Solo el Administrador o Químico Farmacéutico pueden crear nuevas categorías.'
            );
        }

        $validated = $request->validate([
            'nombre_categoria' => 'required|string|max:80|unique:categorias_productos,nombre',
        ], [
            'nombre_categoria.unique' => 'Esa categoría ya existe en el catálogo.',
        ]);

        $cat = CategoriaProducto::create([
            'nombre' => trim($validated['nombre_categoria']),
            'activo' => true,
        ]);

        AuditoriaSistema::registrar(
            'CREAR_CATEGORIA',
            'Inventario No Farmacéutico',
            "Creó la nueva categoría de productos no médicos: {$cat->nombre}."
        );

        return redirect()->route('inventario.index')->with('success', "Categoría \"{$cat->nombre}\" creada exitosamente y disponible para nuevos productos.");
    }

    public function storeLote(Request $request)
    {
        if (auth()->check() && auth()->user()->rol === 'vendedor') {
            return redirect()->route('inventario.index')->with(
                'rbac_warning',
                'Acceso Restringido: El rol Vendedor solo tiene permisos de consulta de stock y traspaso a vitrina. Solo el Administrador o Químico Farmacéutico pueden registrar nuevos medicamentos o lotes.'
            );
        }

        $validated = $request->validate([
            'medicamento_id' => 'required|exists:medicamentos,id',
            'numero_lote' => 'required|string|max:30',
            'fecha_elaboracion' => 'required|date',
            'fecha_vencimiento' => 'required|date|after:fecha_elaboracion',
            'stock_vitrina' => 'required|integer|min:0',
            'stock_bodega' => 'required|integer|min:0',
        ]);

        $lote = Lote::create($validated);
        $med = Medicamento::find($validated['medicamento_id']);

        AuditoriaSistema::registrar(
            'RECEPCIONAR_LOTE',
            'Inventario',
            "Recepcionó lote {$lote->numero_lote} de " . ($med->nombre_comercial ?? 'Producto') . " (Vitrina: {$lote->stock_vitrina}, Bodega: {$lote->stock_bodega})."
        );

        return redirect()->route('inventario.index')->with('success', 'Lote ingresado correctamente al inventario FEFO.');
    }

    public function traspasarBodegaAVitrina(Request $request, Lote $lote)
    {
        if (auth()->check() && auth()->user()->rol === 'vendedor') {
            AuditoriaSistema::registrar(
                'ACCESO_DENEGADO_RBAC',
                'Bodega FEFO',
                "Vendedor intentó traspaso directo desde bodega sin aprobación del Bodeguero (Lote {$lote->numero_lote})."
            );
            return redirect()->route('inventario.index')->with(
                'rbac_warning',
                'Segregación de Deberes (RBAC): Como Vendedor no puedes descontar stock directo de bodega. Envía una Solicitud a Bodega para que el Bodeguero la apruebe con su Firma Digital.'
            );
        }

        $request->validate([
            'cantidad' => 'required|integer|min:1',
        ]);

        DB::transaction(function () use ($request, $lote) {
            $loteBloqueado = Lote::lockForUpdate()->findOrFail($lote->id);
            $mover = min($loteBloqueado->stock_bodega, (int) $request->cantidad);

            if ($mover <= 0) {
                throw new \Exception('El lote no dispone de stock en bodega.');
            }

            $loteBloqueado->stock_bodega -= $mover;
            $loteBloqueado->stock_vitrina += $mover;
            $loteBloqueado->save();
        });

        AuditoriaSistema::registrar(
            'TRASPASO_VITRINA',
            'Bodega FEFO',
            "Traspasó {$request->cantidad} u. del lote {$lote->numero_lote} desde bodega hacia vitrina."
        );

        return redirect()->route('inventario.index')->with('success', 'Traspaso de bodega a vitrina realizado.');
    }

    /**
     * Aplicar descuento individual por lote (Liquidación FEFO o Descuento Diario) — Solo Admin / SuperAdmin
     */
    public function aplicarDescuentoLote(Request $request, Lote $lote)
    {
        if (!auth()->check() || !auth()->user()->isAdminOrSuper()) {
            return redirect()->route('inventario.index')->with(
                'rbac_warning',
                'Acceso Restringido: Solo el Administrador o Super Administrador puede aplicar descuentos FEFO o descuentos diarios.'
            );
        }

        $validated = $request->validate([
            'descuento_porcentaje' => 'required|numeric|min:0|max:90',
            'motivo_descuento' => 'nullable|string|max:80',
        ]);

        $pct = round((float) $validated['descuento_porcentaje'], 2);
        $motivo = $pct > 0
            ? ($validated['motivo_descuento'] ?: 'Descuento Diario')
            : null;

        $lote->update([
            'descuento_porcentaje' => $pct,
            'motivo_descuento' => $motivo,
        ]);

        $medNombre = $lote->medicamento->nombre_comercial ?? 'Producto';
        AuditoriaSistema::registrar(
            'DESCUENTO_LOTE',
            'Inventario / Precios',
            $pct > 0
                ? "Aplicó descuento de {$pct}% ({$motivo}) al lote {$lote->numero_lote} ({$medNombre})."
                : "Quitó el descuento del lote {$lote->numero_lote} ({$medNombre})."
        );

        $msg = $pct > 0
            ? "Descuento de {$pct}% ({$motivo}) aplicado al lote {$lote->numero_lote}. Ya está activo en el POS."
            : "Descuento eliminado del lote {$lote->numero_lote}.";

        return redirect()->route('inventario.index')->with('success', $msg);
    }

    /**
     * Activar o desactivar promoción real 2x1 en un lote — Solo Admin / SuperAdmin
     */
    public function togglePromo2x1(Lote $lote)
    {
        if (!auth()->check() || !auth()->user()->isAdminOrSuper()) {
            return redirect()->route('inventario.index')->with(
                'rbac_warning',
                'Acceso Restringido: Solo el Administrador o Super Administrador puede activar o desactivar promociones 2x1.'
            );
        }

        $lote->promo_2x1 = !$lote->promo_2x1;
        $lote->save();

        $medNombre = $lote->medicamento->nombre_comercial ?? 'Producto';
        $estado = $lote->promo_2x1 ? 'ACTIVADA' : 'DESACTIVADA';

        AuditoriaSistema::registrar(
            'PROMO_2X1',
            'Inventario / Precios',
            "Promoción 2x1 {$estado} en lote {$lote->numero_lote} ({$medNombre})."
        );

        return redirect()->route('inventario.index')->with(
            'success',
            "Promoción 2x1 {$estado} en el lote {$lote->numero_lote} ({$medNombre})."
        );
    }

    /**
     * Liquidación automática por prioridad FEFO (<= 30 días: 30% dcto, 31-60 días: 15% dcto) — Solo Admin / SuperAdmin
     */
    public function aplicarDescuentoFefoAuto()
    {
        if (!auth()->check() || !auth()->user()->isAdminOrSuper()) {
            return redirect()->route('inventario.index')->with(
                'rbac_warning',
                'Acceso Restringido: Solo el Administrador o Super Administrador puede activar la liquidación FEFO.'
            );
        }

        $actualizados = 0;
        $lotes = Lote::where('bloqueado_recall_isp', false)
            ->whereDate('fecha_vencimiento', '>=', today())
            ->get();

        foreach ($lotes as $lote) {
            $dias = (int) now()->startOfDay()->diffInDays($lote->fecha_vencimiento, false);
            if ($dias <= 30) {
                $lote->update([
                    'descuento_porcentaje' => 30,
                    'motivo_descuento' => 'Liquidación FEFO Crítico (≤30d)',
                ]);
                $actualizados++;
            } elseif ($dias <= 60) {
                $lote->update([
                    'descuento_porcentaje' => 15,
                    'motivo_descuento' => 'Liquidación FEFO Prioritario (≤60d)',
                ]);
                $actualizados++;
            }
        }

        AuditoriaSistema::registrar(
            'LIQUIDACION_FEFO_AUTO',
            'Inventario / Precios',
            "Aplicó liquidación FEFO automática por prioridad de vencimiento a {$actualizados} lotes próximos a vencer."
        );

        return redirect()->route('inventario.index')->with(
            'success',
            "Liquidación FEFO aplicada automáticamente a {$actualizados} lote(s) próximos a vencer (≤30d: 30% dcto, 31–60d: 15% dcto). Ya rige en Caja POS."
        );
    }

    /**
     * Etiqueta térmica imprimible formato 50mm x 30mm
     */
    public function etiqueta50x30(Request $request, Medicamento $medicamento)
    {
        $medicamento->load('lotes');
        $lote = $request->query('lote_id')
            ? Lote::find($request->query('lote_id'))
            : $medicamento->lotes->first();
        $copias = max(1, min(30, (int) $request->query('copias', 1)));

        return view('inventario.etiqueta_50x30', compact('medicamento', 'lote', 'copias'));
    }

    /**
     * Exportar Inventario Maestro, Matriz de Lotes FEFO y Libro de Controlados ISP en Excel (.xlsx)
     */
    public function exportarExcel()
    {
        $user = auth()->user();
        if (!$user || !in_array($user->rol, ['superadmin', 'admin', 'qf', 'bodeguero'], true)) {
            AuditoriaSistema::registrar(
                'ACCESO_DENEGADO_RBAC',
                'Inventario FEFO',
                'Intento no autorizado de exportar maestro de inventario (.xlsx) por rol: ' . ($user->rol ?? 'invitado')
            );
            return redirect()->route('inventario.index')->with(
                'rbac_warning',
                'Acceso Restringido: La exportación maestra de inventario y costos corresponde a Bodega, Dirección Técnica y Administración.'
            );
        }

        $lotes = Lote::with('medicamento')->orderBy('fecha_vencimiento', 'asc')->get();
        $medicamentos = Medicamento::with('lotes')->orderBy('nombre_comercial')->get();
        $controlados = LibroControlado::with(['medicamento', 'lote', 'venta'])->latest()->get();

        AuditoriaSistema::registrar(
            'EXPORTAR_EXCEL',
            'Inventario FEFO',
            'Exportó libro maestro de Inventario, Lotes FEFO y Controlados ISP en Excel (.xlsx).'
        );

        $wb = new ExcelWorkbookBuilder('Inventario Maestro y Matriz FEFO — PharmaCore ERP');

        // Hoja 1: Matriz Lotes FEFO
        $loteRows = [];
        $totVit = 0;
        $totBod = 0;
        $totValVenta = 0.0;
        $criticos = 0;

        foreach ($lotes as $l) {
            $dias = (int) now()->startOfDay()->diffInDays($l->fecha_vencimiento, false);
            $u = (int) $l->stock_vitrina + (int) $l->stock_bodega;
            $pv = (float) ($l->medicamento->precio_unitario ?? 0);
            $valPv = $u * $pv;

            $totVit += (int) $l->stock_vitrina;
            $totBod += (int) $l->stock_bodega;
            $totValVenta += $valPv;

            if ($l->bloqueado_recall_isp) {
                $badge = ExcelWorkbookBuilder::badge('RECALL ISP', 'danger');
                $criticos++;
            } elseif ($dias < 0) {
                $badge = ExcelWorkbookBuilder::badge('VENCIDO', 'danger');
                $criticos++;
            } elseif ($dias <= 30) {
                $badge = ExcelWorkbookBuilder::badge('CRÍTICO ≤30d', 'danger');
                $criticos++;
            } elseif ($dias <= 90) {
                $badge = ExcelWorkbookBuilder::badge('PRÓXIMO ≤90d', 'warning');
            } else {
                $badge = ExcelWorkbookBuilder::badge('ÓPTIMO', 'success');
            }

            $promo = [];
            if ((int) $l->descuento_porcentaje > 0) {
                $promo[] = '-' . (int) $l->descuento_porcentaje . '% (' . ($l->motivo_descuento ?: 'FEFO') . ')';
            }
            if ($l->promo_2x1) {
                $promo[] = '2×1 Activo';
            }

            $loteRows[] = [
                ExcelWorkbookBuilder::code($l->numero_lote),
                ExcelWorkbookBuilder::code($l->medicamento->codigo_barra ?? ''),
                ['value' => $l->medicamento->nombre_comercial ?? 'Producto', 'type' => 'bold'],
                $l->medicamento->es_medicamento ? ($l->medicamento->principio_activo ?? '—') : ($l->medicamento->categoria_producto ?? 'Retail'),
                $l->medicamento->laboratorio ?? '—',
                ExcelWorkbookBuilder::code($l->fecha_vencimiento->format('d/m/Y')),
                ExcelWorkbookBuilder::integer($dias),
                $badge,
                empty($promo) ? 'Tarifa Normal' : implode(' | ', $promo),
                ExcelWorkbookBuilder::integer($l->stock_vitrina),
                ExcelWorkbookBuilder::integer($l->stock_bodega),
                ExcelWorkbookBuilder::integer($u, null, true),
                ExcelWorkbookBuilder::currency($pv),
                ExcelWorkbookBuilder::currency($valPv, null, true),
            ];
        }

        $wb->addCorporateSheet('1. Matriz Lotes FEFO', [
            'title'    => 'MATRIZ DE LOTES FEFO, CONTROL DE CADUCIDAD Y CAMPAÑAS COMERCIALES',
            'subtitle' => 'Control Sanitario DS 466 MINSAL • Trazabilidad por Lote, Semáforo de Vencimiento y Stock Vitrina vs Bodega',
            'kpis'     => [
                ['label' => 'Total Lotes Activos', 'value' => count($loteRows), 'type' => 'integer'],
                ['label' => 'Unidades en Vitrina', 'value' => $totVit, 'type' => 'integer'],
                ['label' => 'Unidades en Bodega', 'value' => $totBod, 'type' => 'integer'],
                ['label' => 'Valorización Total PVP', 'value' => $totValVenta, 'type' => 'currency'],
            ],
            'tables'   => [
                [
                    'headers' => [
                        ['label' => 'N° Lote', 'align' => 'center'],
                        ['label' => 'Código EAN-13', 'align' => 'center'],
                        'Nombre Comercial',
                        'DCI / Categoría',
                        'Laboratorio / Marca',
                        ['label' => 'Vencimiento', 'align' => 'center'],
                        ['label' => 'Días Rest.', 'align' => 'right'],
                        ['label' => 'Estado FEFO', 'align' => 'center'],
                        'Promoción / Descuento',
                        ['label' => 'Vitrina', 'align' => 'right'],
                        ['label' => 'Bodega', 'align' => 'right'],
                        ['label' => 'Total u.', 'align' => 'right'],
                        ['label' => 'Precio Unit.', 'align' => 'right'],
                        ['label' => 'Valorizado PVP', 'align' => 'right'],
                    ],
                    'rows'    => $loteRows,
                    'totals'  => [
                        'TOTAL GENERAL',
                        $criticos . ' críticos/recall',
                        count($loteRows) . ' lotes',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        ['value' => $totVit, 'type' => 'integer'],
                        ['value' => $totBod, 'type' => 'integer'],
                        ['value' => $totVit + $totBod, 'type' => 'integer'],
                        '',
                        ['value' => $totValVenta, 'type' => 'currency'],
                    ],
                ],
            ],
        ]);

        // Hoja 2: Catálogo Maestro de SKUs
        $catRows = [];
        foreach ($medicamentos as $med) {
            $stkVit = (int) $med->lotes->sum('stock_vitrina');
            $stkBod = (int) $med->lotes->sum('stock_bodega');
            $stkTot = $stkVit + $stkBod;
            $min = (int) ($med->stock_minimo ?? 10);

            $condicion = $med->es_controlado
                ? ExcelWorkbookBuilder::badge('CONTROLADO ISP', 'danger')
                : ($med->requiere_receta ? ExcelWorkbookBuilder::badge('BAJO RECETA', 'warning') : ExcelWorkbookBuilder::badge('VENTA DIRECTA', 'success'));

            $alertaStock = $stkTot <= 0
                ? ExcelWorkbookBuilder::badge('SIN STOCK', 'danger')
                : ($stkTot <= $min ? ExcelWorkbookBuilder::badge('BAJO MÍNIMO', 'warning') : ExcelWorkbookBuilder::badge('ABASTECIDO', 'success'));

            $catRows[] = [
                ExcelWorkbookBuilder::code($med->codigo_barra),
                ['value' => $med->nombre_comercial, 'type' => 'bold'],
                $med->es_medicamento ? 'Medicamento' : 'Retail / Salud',
                $med->es_medicamento ? ($med->principio_activo ?? '—') : ($med->categoria_producto ?? 'General'),
                $med->laboratorio ?? '—',
                $condicion,
                ExcelWorkbookBuilder::integer($min),
                ExcelWorkbookBuilder::integer($stkVit),
                ExcelWorkbookBuilder::integer($stkBod),
                ExcelWorkbookBuilder::integer($stkTot, null, true),
                $alertaStock,
                ExcelWorkbookBuilder::currency($med->precio_unitario),
            ];
        }

        $wb->addCorporateSheet('2. Catalogo Productos', [
            'title'    => 'CATÁLOGO MAESTRO DE MEDICAMENTOS Y PRODUCTOS DE SALUD / RETAIL',
            'subtitle' => 'Clasificación Sanitaria • Condición de Venta • Alertas de Stock Crítico Mínimo y Precios Vigentes',
            'tables'   => [
                [
                    'headers' => [
                        ['label' => 'Código EAN-13', 'align' => 'center'],
                        'Producto / Medicamento',
                        'Tipo Catálogo',
                        'Principio Activo / Categoría',
                        'Laboratorio / Marca',
                        ['label' => 'Condición Venta', 'align' => 'center'],
                        ['label' => 'Stock Mín.', 'align' => 'right'],
                        ['label' => 'Vitrina', 'align' => 'right'],
                        ['label' => 'Bodega', 'align' => 'right'],
                        ['label' => 'Stock Total', 'align' => 'right'],
                        ['label' => 'Nivel Abastecimiento', 'align' => 'center'],
                        ['label' => 'Precio PVP', 'align' => 'right'],
                    ],
                    'rows'    => $catRows,
                ],
            ],
        ]);

        // Hoja 3: Libro Oficial de Controlados ISP (DS 404 / DS 405)
        $ctrlRows = [];
        foreach ($controlados as $c) {
            $ctrlRows[] = [
                ExcelWorkbookBuilder::code($c->created_at ? $c->created_at->format('d/m/Y H:i') : ''),
                ['value' => $c->medicamento->nombre_comercial ?? 'Psicotrópico', 'type' => 'bold'],
                ExcelWorkbookBuilder::code($c->lote->numero_lote ?? '—'),
                ExcelWorkbookBuilder::code($c->numero_receta),
                ExcelWorkbookBuilder::badge($c->tipo_receta ?: 'RETENIDA', 'danger'),
                ExcelWorkbookBuilder::code($c->rut_paciente),
                $c->nombre_paciente,
                ExcelWorkbookBuilder::code($c->rut_medico),
                ExcelWorkbookBuilder::integer($c->cantidad_dispensada, null, true),
                ExcelWorkbookBuilder::code($c->venta->folio_boleta_sii ?? '—'),
            ];
        }

        $wb->addCorporateSheet('3. Libro Controlados ISP', [
            'title'    => 'LIBRO OFICIAL DE PSICOTRÓPICOS Y ESTUPEFACIENTES (DS 404 / DS 405 MINSAL)',
            'subtitle' => 'Registro Sanitario Inmutable Fiscalizable por Instituto de Salud Pública (ISP) y SEREMI de Salud',
            'tables'   => [
                [
                    'headers' => [
                        ['label' => 'Fecha / Hora', 'align' => 'center'],
                        'Medicamento Controlado',
                        ['label' => 'Lote', 'align' => 'center'],
                        ['label' => 'Folio Receta', 'align' => 'center'],
                        ['label' => 'Tipo Receta', 'align' => 'center'],
                        ['label' => 'RUT Paciente', 'align' => 'center'],
                        'Nombre Paciente',
                        ['label' => 'RUT Médico', 'align' => 'center'],
                        ['label' => 'Cant. Dispensada', 'align' => 'right'],
                        ['label' => 'Boleta SII', 'align' => 'center'],
                    ],
                    'rows'    => $ctrlRows,
                ],
            ],
        ]);

        return $wb->download('Inventario_FEFO_PharmaCore_' . now()->format('Ymd_His') . '.xlsx');
    }
}
