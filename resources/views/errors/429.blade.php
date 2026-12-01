<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>429 — Protección Anti-Fuerza Bruta | PharmaCore ERP</title>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@600;800&family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            min-height: 100vh;
            background: radial-gradient(circle at 20% 20%, #7F1D1D 0%, #0F172A 50%, #090E1A 100%);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card-429 {
            max-width: 540px;
            width: 100%;
            background: rgba(15, 23, 42, 0.88);
            backdrop-filter: blur(18px);
            border: 1px solid rgba(248, 113, 113, 0.45);
            border-radius: 24px;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.6);
            overflow: hidden;
        }
        .code-429 {
            font-family: 'JetBrains Mono', monospace;
            font-size: 4.8rem;
            font-weight: 800;
            line-height: 1;
            color: #F87171;
        }
    </style>
</head>
<body>
    <div class="card-429 text-center">
        <div class="p-4 border-bottom border-white border-opacity-10" style="background: rgba(127, 29, 29, 0.35);">
            <span class="badge bg-danger text-white rounded-pill px-3 py-1 mb-2 fw-bold">
                <i class="bi bi-shield-fill-exclamation me-1"></i>ESCUDO ANTI-FUERZA BRUTA ACTIVADO
            </span>
            <div class="code-429">429</div>
            <h4 class="fw-extrabold mt-2 mb-0">Demasiados Intentos Detectados</h4>
        </div>
        <div class="p-4 p-md-5">
            <p class="text-white-50 mb-4">
                Por seguridad cibernética, <strong class="text-white">PharmaCore ERP</strong> ha bloqueado temporalmente las solicitudes desde tu dirección IP tras superar el límite de intentos por minuto. Este incidente fue registrado en el <strong class="text-warning">Monitor SOC</strong>.
            </p>
            <a href="{{ route('login') }}" class="btn btn-outline-light fw-bold px-4 py-2 rounded-pill">
                <i class="bi bi-arrow-clockwise me-1"></i>Esperar 60 segundos y volver al Login
            </a>
        </div>
    </div>
</body>
</html>
