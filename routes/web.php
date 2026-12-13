<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\InventarioController;
use App\Http\Controllers\VisacionQfController;
use App\Http\Controllers\AdminPersonalController;
use App\Http\Controllers\OperacionesSanitariasController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\SeguridadController;
use App\Http\Controllers\ReporteDashboardController;
use App\Http\Controllers\BodegaController;
use App\Models\AuditoriaSistema;

// Portal de Login Público (Sin menús ni vistas internas)
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Todas las rutas internas requieren sesión iniciada (middleware auth)
Route::middleware('auth')->group(function () {
    // Autoservicio: Cambio seguro de contraseña propia
    Route::post('/mi-perfil/cambiar-password', [AuthController::class, 'cambiarMiPassword'])->name('perfil.cambiar-password');

    // Dashboard BI + Reportes Excel / PDF
    Route::get('/', [PosController::class, 'dashboard'])->name('dashboard');
    Route::get('/dashboard/realtime', [PosController::class, 'dashboardRealtime'])->name('dashboard.realtime');
    Route::get('/dashboard/exportar-excel', [ReporteDashboardController::class, 'exportarExcel'])->name('dashboard.exportar-excel');
    Route::get('/dashboard/exportar-pdf', [ReporteDashboardController::class, 'exportarPdf'])->name('dashboard.exportar-pdf');

    // Módulo Punto de Venta (POS) — Exclusivo Vendedor (y supervisable por Admin)
    Route::prefix('pos')->name('pos.')->group(function () {
        Route::get('/', [PosController::class, 'index'])->name('index');
        Route::post('/validar-rut-convenio', [PosController::class, 'validarRutConvenio'])->name('validar-rut');
        Route::post('/solicitar-visacion-qf', [VisacionQfController::class, 'crearSolicitudDesdePos'])->name('solicitar-visacion');
        Route::get('/solicitud-visacion/{solicitud}', [VisacionQfController::class, 'estadoSolicitudPos'])->name('estado-visacion');
        Route::post('/procesar-venta', [PosController::class, 'procesarVenta'])->name('procesar');
        Route::post('/webpay/iniciar', [PosController::class, 'iniciarWebpay'])->name('webpay.iniciar');
        Route::match(['get', 'post'], '/webpay/retorno', [PosController::class, 'retornoWebpay'])->name('webpay.retorno');
    });

    // Módulo de Clientes (Registro y padrón de clientes con convenio opcional)
    Route::prefix('clientes')->name('clientes.')->group(function () {
        Route::get('/', [ClienteController::class, 'index'])->name('index');
        Route::get('/exportar-excel', [ClienteController::class, 'exportarExcel'])->name('exportar-excel');
        Route::post('/', [ClienteController::class, 'store'])->name('store');
    });

    // Módulo de Visación de Recetas & Historial de Recetas Aprobadas — Químico Farmacéutico / Admin / SuperAdmin
    Route::prefix('visacion-qf')->name('visacion.')->group(function () {
        Route::get('/', [VisacionQfController::class, 'index'])->name('index');
        Route::get('/historial', [VisacionQfController::class, 'historial'])->name('historial');
        Route::get('/historial/exportar-excel', [VisacionQfController::class, 'exportarExcel'])->name('exportar-excel');
        Route::get('/pendientes-json', [VisacionQfController::class, 'pendientesJson'])->name('pendientes.json');
        Route::post('/{solicitud}/aprobar', [VisacionQfController::class, 'aprobar'])->name('aprobar');
        Route::post('/{solicitud}/rechazar', [VisacionQfController::class, 'rechazar'])->name('rechazar');
    });

    // Módulo de Operaciones Sanitarias, Caja Z, Boleta SII, Cadena de Frío, Recall ISP e Importación CSV OC
    Route::prefix('operaciones')->name('operaciones.')->group(function () {
        Route::get('/', [OperacionesSanitariasController::class, 'index'])->name('index');
        Route::get('/exportar-excel', [OperacionesSanitariasController::class, 'exportarExcel'])->name('exportar-excel');
        Route::get('/boleta-sii/{venta}', [OperacionesSanitariasController::class, 'verBoletaSii'])->name('boleta');
        Route::post('/venta/{venta}/anular-nc61', [OperacionesSanitariasController::class, 'anularVentaConNotaCredito'])->name('venta.anular');
        Route::post('/caja/abrir', [OperacionesSanitariasController::class, 'abrirCaja'])->name('caja.abrir');
        Route::post('/caja/{caja}/cerrar-z', [OperacionesSanitariasController::class, 'cerrarCajaZ'])->name('caja.cerrar');
        Route::get('/caja/{caja}/reporte-z', [OperacionesSanitariasController::class, 'verReporteZ'])->name('caja.reporte-z');
        Route::post('/temperatura', [OperacionesSanitariasController::class, 'storeTemperatura'])->name('temperatura.store');
        Route::post('/lote/{lote}/recall-isp', [OperacionesSanitariasController::class, 'toggleRecallCuarentena'])->name('lote.recall');
        Route::post('/ordenes-compra', [OperacionesSanitariasController::class, 'storeOrdenCompra'])->name('oc.store');
        Route::get('/ordenes-compra/plantilla-csv', [OperacionesSanitariasController::class, 'descargarPlantillaOcCsv'])->name('oc.plantilla-csv');
        Route::get('/ordenes-compra/{ordenCompra}/pdf', [OperacionesSanitariasController::class, 'verOrdenCompraPdf'])->name('oc.pdf');
        Route::get('/ordenes-compra/{ordenCompra}/excel', [OperacionesSanitariasController::class, 'exportarOcExcel'])->name('oc.excel');
        Route::get('/ordenes-compra/{ordenCompra}/csv', [OperacionesSanitariasController::class, 'descargarOcIndividualCsv'])->name('oc.csv-individual');
        Route::post('/ordenes-compra/importar-csv', [OperacionesSanitariasController::class, 'importarOcCsv'])->name('oc.importar-csv');
        Route::get('/ordenes-compra/csv/{importacion}/pdf', [OperacionesSanitariasController::class, 'verImportacionOcPdf'])->name('oc.csv-pdf');
        Route::post('/ordenes-compra/csv/{importacion}/revision-operador', [OperacionesSanitariasController::class, 'revisarOperadorOc'])->name('oc.rev-operador');
        Route::post('/ordenes-compra/csv/{importacion}/revision-supervisor', [OperacionesSanitariasController::class, 'aprobarSupervisorOc'])->name('oc.rev-supervisor');
        Route::post('/ordenes-compra/csv/{importacion}/rechazar', [OperacionesSanitariasController::class, 'rechazarOcCsv'])->name('oc.rechazar');
        Route::post('/farmacovigilancia', [OperacionesSanitariasController::class, 'storeFarmacovigilancia'])->name('ram.store');
    });

    // Módulo de Administración de Personal, Turnos, Licencias, Reemplazos y Auditoría — Admin / SuperAdmin
    Route::prefix('admin/personal')->name('admin.personal.')->group(function () {
        Route::get('/', [AdminPersonalController::class, 'index'])->name('index');
        Route::get('/exportar-excel', [AdminPersonalController::class, 'exportarExcel'])->name('exportar-excel');
        Route::get('/auditoria-json', [AdminPersonalController::class, 'auditoriaJson'])->name('auditoria.json');
        Route::post('/usuarios', [AdminPersonalController::class, 'storeUsuario'])->name('usuarios.store');
        Route::post('/usuarios/{user}/toggle', [AdminPersonalController::class, 'toggleEstadoUsuario'])->name('usuarios.toggle');
        Route::post('/usuarios/{user}/reset-password', [AdminPersonalController::class, 'resetPasswordUsuario'])->name('usuarios.reset-password');
        Route::post('/turnos', [AdminPersonalController::class, 'storeTurno'])->name('turnos.store');
        Route::post('/ausencias', [AdminPersonalController::class, 'storeAusenciaReemplazo'])->name('ausencias.store');
    });

    // Dashboard de Ciberseguridad (SOC), Alertas en Vivo y Backups de Base de Datos — Exclusivo Admin / SuperAdmin
    Route::prefix('admin/seguridad')->name('admin.seguridad.')->group(function () {
        Route::get('/', [SeguridadController::class, 'index'])->name('index');
        Route::get('/alertas-json', [SeguridadController::class, 'alertasJson'])->name('alertas.json');
        Route::post('/backup', [SeguridadController::class, 'crearBackup'])->name('backup');
        Route::get('/backup/descargar/{archivo}', [SeguridadController::class, 'descargarBackup'])->name('backup.descargar');
    });

    // Módulo de Bodega FEFO y Solicitudes de Reposición Vendedor -> Bodeguero (Firma Digital) -> Vitrina
    Route::prefix('bodega')->name('bodega.')->group(function () {
        Route::get('/', [BodegaController::class, 'index'])->name('index');
        Route::get('/exportar-excel', [BodegaController::class, 'exportarExcel'])->name('exportar-excel');
        Route::get('/pendientes-json', [BodegaController::class, 'pendientesJson'])->name('pendientes.json');
        Route::post('/solicitar', [BodegaController::class, 'solicitarDesdeVendedor'])->name('solicitar');
        Route::post('/{solicitud}/aprobar', [BodegaController::class, 'aprobarYFirmar'])->name('aprobar');
        Route::post('/{solicitud}/rechazar', [BodegaController::class, 'rechazar'])->name('rechazar');
        Route::post('/{solicitud}/recibir-vitrina', [BodegaController::class, 'confirmarRecepcionVitrina'])->name('recibir-vitrina');
    });

    // Módulo de Inventario, Productos No Farmacéuticos, Categorías, Lotes FEFO, Descuentos, 2x1 y Etiquetas 50x30
    Route::prefix('inventario')->name('inventario.')->group(function () {
        Route::get('/', [InventarioController::class, 'index'])->name('index');
        Route::get('/exportar-excel', [InventarioController::class, 'exportarExcel'])->name('exportar-excel');
        Route::post('/medicamentos', [InventarioController::class, 'storeMedicamento'])->name('medicamentos.store');
        Route::post('/productos-no-medicamentos', [InventarioController::class, 'storeProductoNoMedicamento'])->name('productos.store');
        Route::post('/categorias-productos', [InventarioController::class, 'storeCategoriaProducto'])->name('categorias.store');
        Route::post('/lotes', [InventarioController::class, 'storeLote'])->name('lotes.store');
        Route::post('/lotes/{lote}/traspasar', [InventarioController::class, 'traspasarBodegaAVitrina'])->name('lotes.traspasar');
        Route::post('/lotes/{lote}/descuento', [InventarioController::class, 'aplicarDescuentoLote'])->name('lotes.descuento');
        Route::post('/lotes/{lote}/promo-2x1', [InventarioController::class, 'togglePromo2x1'])->name('lotes.promo-2x1');
        Route::post('/lotes/descuento-fefo-auto', [InventarioController::class, 'aplicarDescuentoFefoAuto'])->name('lotes.descuento-fefo-auto');
        Route::get('/etiqueta-50x30/{medicamento}', [InventarioController::class, 'etiqueta50x30'])->name('etiqueta');
    });
});

// Fallback 404 personalizado con registro en auditoría de rutas inexistentes / escaneos
Route::fallback(function () {
    AuditoriaSistema::registrar(
        'URL_ALTERADA_404',
        'Seguridad / Rutas',
        'Acceso a ruta inexistente (404): ' . request()->fullUrl()
    );
    return response()->view('errors.404', [], 404);
});
