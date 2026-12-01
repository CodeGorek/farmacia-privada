<?php

namespace App\Http\Controllers;

use App\Models\AuditoriaSistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class SeguridadController extends Controller
{
    private function verificarSoloAdmin()
    {
        $user = auth()->user();
        if (!$user || !$user->isAdminOrSuper()) {
            $ruta = $user && $user->rol === 'qf' ? 'visacion.index' : 'pos.index';
            return redirect()->route($ruta)->with(
                'rbac_warning',
                'Acceso Restringido: El Dashboard de Ciberseguridad y Respaldos de Base de Datos es exclusivo de Administradores.'
            );
        }
        return null;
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
