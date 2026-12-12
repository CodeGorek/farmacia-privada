<?php

namespace App\Http\Controllers;

use App\Models\AuditoriaSistema;
use App\Models\BitacoraTemperatura;
use App\Models\Lote;
use App\Models\Medicamento;
use App\Models\SolicitudBodega;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class SeguridadController extends Controller
{
    private function verificarSoloAdmin()
    {
        $user = auth()->user();
        if (!$user || !$user->isAdminOrSuper()) {
            $ruta = match ($user->rol ?? '') {
                'qf' => 'visacion.index',
                'bodeguero' => 'bodega.index',
                default => 'pos.index',
            };
            return redirect()->route($ruta)->with(
                'rbac_warning',
                'Acceso Restringido: El Dashboard de Ciberseguridad y Respaldos de Base de Datos es exclusivo de Administradores.'
            );
        }
        return null;
    }

    /**
     * Feed en tiempo real de alertas de riesgo SOC, alertas FEFO/FIFO, stock crítico y Bodega (Solo Admin / SuperAdmin)
     */
    public function alertasJson()
    {
        $user = auth()->user();
        if (!$user || !$user->isAdminOrSuper()) {
            return response()->json(['status' => 'forbidden'], 403);
        }

        $alertas = [];

        // 1. Alertas FEFO / Vencimiento próximo (<= 60 días) con enlace directo a descuentos/promociones
        $lotesFefo = Lote::with('medicamento')
            ->where('bloqueado_recall_isp', false)
            ->where(function ($q) {
                $q->where('stock_vitrina', '>', 0)->orWhere('stock_bodega', '>', 0);
            })
            ->whereDate('fecha_vencimiento', '>=', today())
            ->whereDate('fecha_vencimiento', '<=', now()->addDays(60))
            ->orderBy('fecha_vencimiento', 'asc')
            ->take(8)
            ->get();

        foreach ($lotesFefo as $lote) {
            $dias = (int) now()->startOfDay()->diffInDays($lote->fecha_vencimiento, false);
            $esCritico = $dias <= 30;
            $dctoActual = (float) ($lote->descuento_porcentaje ?? 0);
            $tienePromo = $dctoActual > 0 || (bool) $lote->promo_2x1;
            $medNombre = $lote->medicamento->nombre_comercial ?? 'Producto';

            $alertas[] = [
                'id' => 'fefo-' . $lote->id . '-' . ($tienePromo ? 'promo' : 'sin'),
                'tipo' => 'FEFO',
                'severidad' => $esCritico ? 'critica' : 'advertencia',
                'titulo' => ($esCritico ? 'FEFO Crítico' : 'FEFO Próximo') . " ({$dias}d): {$medNombre}",
                'mensaje' => "Lote {$lote->numero_lote} vence el {$lote->fecha_vencimiento->format('d/m/Y')} (Vitrina: {$lote->stock_vitrina} u., Bodega: {$lote->stock_bodega} u.). " .
                    ($tienePromo ? 'Ya posee descuento/promo activa.' : 'Sin descuento activo: aplica liquidación o 2×1.'),
                'cta_label' => $tienePromo ? 'Ver / Ajustar Promo' : 'Aplicar Descuento / Promo',
                'cta_url' => route('inventario.index', ['filtro' => 'fefo']) . '#seccion-descuentos-fefo',
                'hora' => now()->format('H:i'),
            ];
        }

        // 2. Riesgos de Ciberseguridad (SOC) en las últimas 24 horas
        $accionesRiesgo = ['LOGIN_FALLIDO', 'LOGIN_BLOQUEADO', 'BLOQUEO_FUERZA_BRUTA_429', 'ACCESO_DENEGADO_RBAC', 'SESION_REVOCADA', 'URL_ALTERADA_404'];
        $eventosSoc = AuditoriaSistema::whereIn('accion', $accionesRiesgo)
            ->where('created_at', '>=', now()->subHours(24))
            ->latest('id')
            ->take(5)
            ->get();

        foreach ($eventosSoc as $ev) {
            $crit = in_array($ev->accion, ['BLOQUEO_FUERZA_BRUTA_429', 'ACCESO_DENEGADO_RBAC', 'SESION_REVOCADA'], true);
            $alertas[] = [
                'id' => 'soc-' . $ev->id,
                'tipo' => 'SEGURIDAD',
                'severidad' => $crit ? 'critica' : 'advertencia',
                'titulo' => "Riesgo SOC: {$ev->accion}",
                'mensaje' => "{$ev->detalle} (IP: {$ev->ip})",
                'cta_label' => 'Abrir Radar SOC',
                'cta_url' => route('admin.seguridad.index'),
                'hora' => $ev->created_at ? $ev->created_at->format('H:i') : '',
            ];
        }

        // 3. Solicitudes de Bodega pendientes de firma o en tránsito
        $pendBodega = SolicitudBodega::where('estado', 'PENDIENTE_BODEGA')->count();
        $transitoBodega = SolicitudBodega::where('estado', 'DESPACHADA_BODEGA')->count();
        if ($pendBodega > 0 || $transitoBodega > 0) {
            $alertas[] = [
                'id' => "bodega-{$pendBodega}-{$transitoBodega}",
                'tipo' => 'BODEGA',
                'severidad' => $pendBodega > 0 ? 'info' : 'info',
                'titulo' => "Flujo de Bodega: {$pendBodega} pendiente(s) · {$transitoBodega} en tránsito",
                'mensaje' => 'Revisa solicitudes de reposición enviadas por vendedores y firmas digitales del bodeguero.',
                'cta_label' => 'Ver Control Bodega',
                'cta_url' => route('bodega.index'),
                'hora' => now()->format('H:i'),
            ];
        }

        // 4. Stock bajo mínimo en vitrina
        $medsBajoStock = Medicamento::with('lotes')->get()->filter(function ($m) {
            $vitrina = (int) $m->lotes->where('bloqueado_recall_isp', false)->sum('stock_vitrina');
            return $vitrina < (int) $m->stock_minimo;
        })->take(3);

        foreach ($medsBajoStock as $m) {
            $vitrina = (int) $m->lotes->where('bloqueado_recall_isp', false)->sum('stock_vitrina');
            $alertas[] = [
                'id' => 'stock-' . $m->id . '-' . $vitrina,
                'tipo' => 'STOCK',
                'severidad' => 'advertencia',
                'titulo' => "Stock Bajo en Vitrina: {$m->nombre_comercial}",
                'mensaje' => "Quedan {$vitrina} u. en vitrina (mínimo configurado: {$m->stock_minimo} u.).",
                'cta_label' => 'Revisar Inventario',
                'cta_url' => route('inventario.index', ['q' => $m->codigo_barra]) . '#seccion-descuentos-fefo',
                'hora' => now()->format('H:i'),
            ];
        }

        // 5. Alerta Cadena de Frío DS 466 no conforme
        $tempNoConforme = BitacoraTemperatura::where('conforme_isp', false)->latest('id')->first();
        if ($tempNoConforme && $tempNoConforme->created_at && $tempNoConforme->created_at->gte(now()->subHours(24))) {
            $alertas[] = [
                'id' => 'temp-' . $tempNoConforme->id,
                'tipo' => 'SANITARIO',
                'severidad' => 'critica',
                'titulo' => 'Alerta Cadena de Frío DS 466',
                'mensaje' => "Registro fuera de rango ISP: Refrigerador {$tempNoConforme->temp_refrigerador}°C / Sala {$tempNoConforme->temp_sala}°C.",
                'cta_label' => 'Ir a Bitácora DS 466',
                'cta_url' => route('operaciones.index'),
                'hora' => $tempNoConforme->created_at->format('H:i'),
            ];
        }

        return response()->json([
            'status' => 'ok',
            'total' => count($alertas),
            'criticas' => count(array_filter($alertas, fn($a) => $a['severidad'] === 'critica')),
            'fefo_count' => $lotesFefo->count(),
            'alertas' => $alertas,
            'timestamp' => now()->format('H:i:s'),
        ]);
    }

    public function index()
    {
        if ($redirect = $this->verificarSoloAdmin()) {
            return $redirect;
        }

        $accionesAlerta = ['LOGIN_FALLIDO', 'LOGIN_BLOQUEADO', 'BLOQUEO_FUERZA_BRUTA_429', 'ACCESO_DENEGADO_RBAC', 'SESION_REVOCADA'];
        $totalLoginsExitosos = AuditoriaSistema::where('accion', 'LOGIN')->count();
        $totalIntentosFallidos = AuditoriaSistema::whereIn('accion', $accionesAlerta)->count();
        $totalUrlsAlteradas = AuditoriaSistema::where('accion', 'URL_ALTERADA_404')->count();

        // Ranking: Quién se ha logueado más veces
        $rankingLogins = AuditoriaSistema::select(
            'usuario_nombre',
            'usuario_rol',
            DB::raw('COUNT(*) as total_logins'),
            DB::raw('MAX(created_at) as ultimo_acceso'),
            DB::raw('MAX(ip) as ultima_ip')
        )
            ->where('accion', 'LOGIN')
            ->groupBy('usuario_nombre', 'usuario_rol')
            ->orderByDesc('total_logins')
            ->get();

        // Monitor de intentos fallidos, bloqueos 429, accesos RBAC denegados y URLs manipuladas
        $intentosSospechosos = AuditoriaSistema::whereIn('accion', array_merge($accionesAlerta, ['URL_ALTERADA_404']))
            ->latest('id')
            ->take(60)
            ->get();

        // Agrupación por IP con conteo de fallos / alertas (detección de fuerza bruta / escaneo)
        $ipsSospechosas = AuditoriaSistema::select(
            'ip',
            DB::raw("SUM(CASE WHEN accion IN ('LOGIN_FALLIDO','LOGIN_BLOQUEADO','BLOQUEO_FUERZA_BRUTA_429','ACCESO_DENEGADO_RBAC') THEN 1 ELSE 0 END) as fallos_login"),
            DB::raw("SUM(CASE WHEN accion = 'URL_ALTERADA_404' THEN 1 ELSE 0 END) as urls_alteradas"),
            DB::raw("SUM(CASE WHEN accion = 'LOGIN' THEN 1 ELSE 0 END) as logins_ok"),
            DB::raw('MAX(created_at) as ultima_actividad'),
            DB::raw('MAX(navegador) as ultimo_navegador'),
            DB::raw('MAX(sistema_operativo) as ultimo_so')
        )
            ->groupBy('ip')
            ->orderByDesc('fallos_login')
            ->orderByDesc('urls_alteradas')
            ->take(15)
            ->get();

        $ipsEnAlerta = $ipsSospechosas->filter(fn($r) => ($r->fallos_login >= 3 || $r->urls_alteradas >= 2))->count();

        // Listar respaldos (backups) existentes en storage/app/backups
        $backupDir = storage_path('app/backups');
        $backups = [];
        if (File::exists($backupDir)) {
            foreach (File::files($backupDir) as $f) {
                $backups[] = [
                    'nombre' => $f->getFilename(),
                    'tamano_kb' => round($f->getSize() / 1024, 1),
                    'fecha' => date('d/m/Y H:i:s', $f->getMTime()),
                    'mtime' => $f->getMTime(),
                ];
            }
            usort($backups, fn($a, $b) => $b['mtime'] <=> $a['mtime']);
        }

        return view('admin.seguridad', compact(
            'totalLoginsExitosos',
            'totalIntentosFallidos',
            'totalUrlsAlteradas',
            'ipsEnAlerta',
            'rankingLogins',
            'intentosSospechosos',
            'ipsSospechosas',
            'backups'
        ));
    }

    /**
     * Genera un respaldo completo de la base de datos SQLite en storage/app/backups
     */
    public function crearBackup()
    {
        if ($redirect = $this->verificarSoloAdmin()) {
            return $redirect;
        }

        $backupDir = storage_path('app/backups');
        if (!File::exists($backupDir)) {
            File::makeDirectory($backupDir, 0755, true);
        }

        $timestamp = now()->format('Ymd_His');
        $dbPath = database_path('database.sqlite');

        if (config('database.default') === 'sqlite' && File::exists($dbPath)) {
            $filename = "backup_pharmacore_{$timestamp}.sqlite";
            $destPath = $backupDir . DIRECTORY_SEPARATOR . $filename;
            File::copy($dbPath, $destPath);
        } else {
            // Respaldo JSON portable si se usa otro motor relacional
            $filename = "backup_pharmacore_{$timestamp}.json";
            $destPath = $backupDir . DIRECTORY_SEPARATOR . $filename;
            $tablas = ['users', 'medicamentos', 'lotes', 'ventas', 'detalle_ventas', 'clientes', 'solicitudes_visacion', 'auditorias_sistema', 'categorias_productos'];
            $dump = [];
            foreach ($tablas as $t) {
                try {
                    $dump[$t] = DB::table($t)->get();
                } catch (\Throwable $e) {
                }
            }
            File::put($destPath, json_encode($dump, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        AuditoriaSistema::registrar(
            'BACKUP_BD',
            'Seguridad & Respaldos',
            "Generó respaldo completo de base de datos: {$filename}."
        );

        return redirect()->route('admin.seguridad.index')
            ->with('success', "Backup de base de datos generado exitosamente: {$filename}. Ya puedes descargarlo.");
    }

    /**
     * Descarga segura de un archivo de respaldo (protegido contra Path Traversal)
     */
    public function descargarBackup(string $archivo)
    {
        if ($redirect = $this->verificarSoloAdmin()) {
            return $redirect;
        }

        $safeName = basename($archivo);
        $fullPath = storage_path('app/backups/' . $safeName);

        if (!File::exists($fullPath) || !preg_match('/^backup_pharmacore_[0-9_]+\.(sqlite|json|sql)$/', $safeName)) {
            abort(404);
        }

        AuditoriaSistema::registrar(
            'DESCARGAR_BACKUP',
            'Seguridad & Respaldos',
            "Descargó el respaldo de base de datos: {$safeName}."
        );

        return response()->download($fullPath, $safeName);
    }
}
