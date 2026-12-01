<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 — Ruta No Encontrada | PharmaCore ERP</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@600;800&family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            min-height: 100vh;
            background: radial-gradient(circle at 20% 20%, #1E3A8A 0%, #0F172A 48%, #090E1A 100%);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card-404 {
            max-width: 560px;
            width: 100%;
            background: rgba(15, 23, 42, 0.85);
            backdrop-filter: blur(18px);
            border: 1px solid rgba(52, 211, 153, 0.35);
            border-radius: 24px;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.55);
            overflow: hidden;
        }
        .code-404 {
            font-family: 'JetBrains Mono', monospace;
            font-size: 5.5rem;
            font-weight: 800;
            line-height: 1;
            background: linear-gradient(135deg, #34D399 0%, #38BDF8 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .btn-verde-medico {
            background: linear-gradient(135deg, #10B981 0%, #059669 100%);
            color: #fff;
            border: none;
            box-shadow: 0 6px 20px rgba(5, 150, 105, 0.35);
        }
        .btn-verde-medico:hover {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            color: #fff;
        }
    </style>
</head>
<body>
    <div class="card-404 text-center">
        <div class="p-4 border-bottom border-white border-opacity-10" style="background: linear-gradient(135deg, rgba(16,185,129,0.18) 0%, rgba(30,64,175,0.22) 100%);">
            <span class="badge bg-danger bg-opacity-25 text-danger border border-danger border-opacity-50 rounded-pill px-3 py-1 mb-2 fw-bold">
                <i class="bi bi-shield-exclamation me-1"></i>PROTECCIÓN ANTI-IDOR & RUTAS SEGURAS
            </span>
            <div class="code-404">404</div>
            <h4 class="fw-extrabold mt-2 mb-0">Página No Encontrada o Enlace Inválido</h4>
        </div>

        <div class="p-4 p-md-5">
            <p class="text-white-50 mb-4">
                La dirección solicitada no existe en <strong class="text-white">PharmaCore ERP</strong> o el identificador de la URL fue alterado manualmente. Por seguridad, este evento ha sido registrado en la bitácora de auditoría.
            </p>

            <div class="p-3 rounded-3 mb-4 text-start small" style="background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1);">
                <div class="text-white-50 mb-1"><i class="bi bi-link-45deg me-1 text-info"></i>Ruta consultada:</div>
                <code class="text-warning text-break">{{ request()->path() }}</code>
            </div>

            <div class="d-flex flex-wrap justify-content-center gap-2">
                @auth
                    <a href="{{ url('/') }}" class="btn btn-verde-medico fw-bold px-4 py-2 rounded-pill">
                        <i class="bi bi-house-door-fill me-1"></i>Volver al Panel Principal
                    </a>
                @else
                    <a href="{{ route('login') }}" class="btn btn-verde-medico fw-bold px-4 py-2 rounded-pill">
                        <i class="bi bi-box-arrow-in-right me-1"></i>Ir al Inicio de Sesión
                    </a>
                @endauth
                <button onclick="history.back()" class="btn btn-outline-light fw-semibold px-4 py-2 rounded-pill">
                    <i class="bi bi-arrow-left me-1"></i>Regresar
                </button>
            </div>
        </div>
    </div>
</body>
</html>
