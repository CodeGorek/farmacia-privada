<?php

use App\Http\Middleware\SecurityShieldMiddleware;
use App\Models\AuditoriaSistema;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Confiar en cabeceras X-Forwarded-For de Nginx / AWS Load Balancer para capturar IP real del cliente
        $middleware->trustProxies(at: '*');

        // Aplicar escudo OWASP (cabeceras HTTP, control de sesión revocada e inactividad) a todas las rutas web
        $middleware->web(append: [
            SecurityShieldMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Registrar bloqueos por fuerza bruta (HTTP 429) en la bitácora SOC en tiempo real
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            AuditoriaSistema::registrar(
                'BLOQUEO_FUERZA_BRUTA_429',
                'Seguridad / Anti-BruteForce',
                'Bloqueo automático HTTP 429 por exceso de intentos en ruta: ' . $request->path()
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Demasiados intentos. Espera 60 segundos antes de reintentar.',
                ], 429);
            }

            return response()->view('errors.429', [], 429);
        });

        // Evitar pantalla cruda "419 Page Expired" cuando expira la sesión por seguridad o al pulsar Salir
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Tu sesión expiró por seguridad. Recarga la página e inicia sesión nuevamente.',
                ], 419);
            }

            if ($request->is('logout')) {
                return redirect()->route('login');
            }

            return redirect()->route('login')->withErrors([
                'identificador' => 'Tu sesión expiró por inactividad o cambio de seguridad. Por favor ingresa nuevamente.',
            ]);
        });
    })->create();
