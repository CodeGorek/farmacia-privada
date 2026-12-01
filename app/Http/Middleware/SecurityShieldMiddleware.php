<?php

namespace App\Http\Middleware;

use App\Models\AuditoriaSistema;
use App\Models\AusenciaReemplazo;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SecurityShieldMiddleware
{
    /**
     * Tiempo máximo de inactividad humana en terminales clínicos/POS (minutos).
     */
    private const IDLE_TIMEOUT_MINUTES = 30;

    public function handle(Request $request, Closure $next): Response
    {
        // 1. Control continuo de sesión activa, revocación en vivo e inactividad
        if (Auth::check()) {
            $user = Auth::user();

            // Si la cuenta fue deshabilitada mientras tenía sesión abierta, revocar de inmediato
            if (!$user->activo) {
                AuditoriaSistema::registrar(
                    'SESION_REVOCADA',
                    'Seguridad / Sesiones',
                    "Sesión cerrada automáticamente: la cuenta de {$user->name} fue deshabilitada.",
                    $user
                );
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors([
                    'identificador' => 'Tu sesión fue cerrada porque la cuenta ha sido deshabilitada por Administración.',
                ]);
            }

            // Verificar licencia médica vigente sobrevenida
            $licenciaHoy = AusenciaReemplazo::where('user_id', $user->id)
                ->where('estado', 'VIGENTE')
                ->where('tipo', 'LICENCIA_MEDICA')
                ->whereDate('fecha_inicio', '<=', today())
                ->whereDate('fecha_fin', '>=', today())
                ->exists();

            if ($licenciaHoy) {
                AuditoriaSistema::registrar(
                    'SESION_REVOCADA',
                    'Seguridad / Normativa Laboral',
                    "Sesión revocada por Licencia Médica vigente para {$user->name}.",
                    $user
                );
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors([
                    'identificador' => 'Acceso suspendido automáticamente por Licencia Médica vigente.',
                ]);
            }

            // Control de inactividad humana (no contar endpoints de polling automático)
            $esPollingAutomatico = $request->is('dashboard/realtime', 'admin/personal/auditoria-json', 'visacion-qf/pendientes-json', 'pos/solicitud-visacion/*');
            $lastActivity = (int) $request->session()->get('pharmacore_last_activity', 0);

            if ($lastActivity > 0 && (time() - $lastActivity) > (self::IDLE_TIMEOUT_MINUTES * 60)) {
                AuditoriaSistema::registrar(
                    'EXPIRACION_INACTIVIDAD',
                    'Seguridad / Sesiones',
                    "Cierre automático de terminal por inactividad (> " . self::IDLE_TIMEOUT_MINUTES . " min) de {$user->name}.",
                    $user
                );
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json(['status' => 'session_expired', 'message' => 'Sesión expirada por inactividad.'], 401);
                }

                return redirect()->route('login')->withErrors([
                    'identificador' => 'Por seguridad sanitaria, tu sesión se cerró tras ' . self::IDLE_TIMEOUT_MINUTES . ' minutos de inactividad.',
                ]);
            }

            if (!$esPollingAutomatico) {
                $request->session()->put('pharmacore_last_activity', time());
            }
        }

        /** @var Response $response */
        $response = $next($request);

        // 2. Cabeceras de Seguridad OWASP ASVS / Hardening HTTP
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $response->headers->set(
            'Content-Security-Policy',
            "default-src 'self'; " .
            "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; " .
            "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; " .
            "font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com data:; " .
            "img-src 'self' data: blob: https:; " .
            "connect-src 'self'; " .
            "object-src 'none'; " .
            "base-uri 'self'; " .
            "frame-ancestors 'self';"
        );

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // 3. Evitar caché de datos clínicos/financieros en navegador tras cerrar sesión (solo vistas autenticadas, no descargas binarias)
        $contentDisposition = (string) $response->headers->get('Content-Disposition', '');
        if (Auth::check() && !str_contains($contentDisposition, 'attachment')) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }
}
