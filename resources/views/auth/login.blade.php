<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión — PharmaCore ERP Farmacia Privada</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            min-height: 100vh;
            background:
                radial-gradient(circle at 12% 18%, rgba(16, 185, 129, 0.22) 0%, transparent 42%),
                radial-gradient(circle at 85% 80%, rgba(37, 99, 235, 0.28) 0%, transparent 45%),
                linear-gradient(135deg, #070B14 0%, #0F172A 55%, #0B192C 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            color: #0F172A;
        }
        .font-mono { font-family: 'JetBrains Mono', monospace; }
        .portal-shell {
            width: 100%;
            max-width: 960px;
            background: #ffffff;
            border-radius: 28px;
            box-shadow: 0 32px 80px -16px rgba(0, 0, 0, 0.65);
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.14);
        }
        .portal-showcase {
            background: linear-gradient(145deg, #090E1A 0%, #1E3A8A 55%, #047857 100%);
            color: #ffffff;
            padding: 44px 40px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
        }
        .feature-chip {
            background: rgba(255, 255, 255, 0.09);
            border: 1px solid rgba(255, 255, 255, 0.16);
            border-radius: 14px;
            padding: 12px 14px;
            display: flex;
            align-items: flex-start;
            gap: 12px;
        }
        .btn-verde-medico {
            background: linear-gradient(135deg, #10B981 0%, #059669 100%);
            color: white;
            border: none;
            box-shadow: 0 8px 22px rgba(5, 150, 105, 0.34);
            transition: all 0.2s ease;
        }
        .btn-verde-medico:hover {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            color: white;
            transform: translateY(-1px);
            box-shadow: 0 10px 26px rgba(5, 150, 105, 0.44);
        }
        .form-control:focus {
            border-color: #10B981;
            box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.18);
        }
    </style>
</head>
<body>
    @include('partials.svg-icons')

    <div class="portal-shell">
        <div class="row g-0">
            <!-- Panel Izquierdo Institucional (Desktop / Tablet) -->
            <div class="col-lg-6 portal-showcase">
                <div>
                    <div class="d-flex align-items-center gap-3 mb-4">
                        <div class="p-2 rounded-4" style="background: rgba(255, 255, 255, 0.12); border: 1px solid rgba(255,255,255,0.2);">
                            <svg width="50" height="50"><use href="#icon-pharmacore-logo"></use></svg>
                        </div>
                        <div>
                            <span class="badge bg-warning text-dark fw-bold rounded-pill px-2.5 py-1 mb-1" style="font-size: 0.68rem;">
                                PLATAFORMA CLÍNICA & TRIBUTARIA
                            </span>
                            <h4 class="fw-extrabold mb-0">PharmaCore ERP</h4>
                        </div>
                    </div>

                    <h3 class="fw-extrabold lh-sm mb-3">
                        Gestión Integral para Farmacia Privada bajo Norma Chilena
                    </h3>
                    <p class="text-white-50 small mb-4">
                        Control unificado de dispensación FEFO, visación electrónica Q.F., firmas digitales de Bodega, facturación SII DTE 39/61 y monitoreo cibernético SOC.
                    </p>

                    <div class="d-flex flex-column gap-2.5" style="gap: 10px;">
                        <div class="feature-chip">
                            <i class="bi bi-shield-check text-warning fs-5 mt-0.5"></i>
                            <div class="small">
                                <div class="fw-bold">Cumplimiento Sanitario DS 466 / ISP</div>
                                <div class="text-white-50" style="font-size: 0.76rem;">Visación de psicotrópicos en vivo, cadena de frío 2°C–8°C y trazabilidad por lote FEFO.</div>
                            </div>
                        </div>
                        <div class="feature-chip">
                            <i class="bi bi-box-seam-fill text-info fs-5 mt-0.5"></i>
                            <div class="small">
                                <div class="fw-bold">Bodega con Firma Digital SHA-256</div>
                                <div class="text-white-50" style="font-size: 0.76rem;">Segregación estricta de roles entre Caja POS, Bodega Central, Dirección Técnica y Gerencia.</div>
                            </div>
                        </div>
                        <div class="feature-chip">
                            <i class="bi bi-lock-fill text-success fs-5 mt-0.5"></i>
                            <div class="small">
                                <div class="fw-bold">Perímetro Cibernético OWASP Activo</div>
                                <div class="text-white-50" style="font-size: 0.76rem;">Protección anti-IDOR, bloqueo de fuerza bruta, sesión única y reportes ejecutivos Excel/PDF.</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pt-4 mt-4 border-top border-white border-opacity-15 d-flex justify-content-between align-items-center small text-white-50">
                    <span><i class="bi bi-building-check me-1"></i>DS 466 MINSAL • Ley 21.198</span>
                    <span class="font-mono" style="font-size: 0.72rem;">TLS / HSTS • SII DTE</span>
                </div>
            </div>

            <!-- Panel Derecho: Autenticación Institucional -->
            <div class="col-lg-6 bg-white p-4 p-sm-5 d-flex flex-column justify-content-center">
                <div class="mb-4">
                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-1 fw-bold mb-2">
                        <i class="bi bi-key-fill me-1"></i>ACCESO AUTENTICADO POR ROL
                    </span>
                    <h4 class="fw-extrabold text-dark mb-1">Iniciar Sesión de Turno</h4>
                    <p class="text-muted small mb-0">Ingresa tus credenciales corporativas asignadas por Administración.</p>
                </div>

                @if($errors->any())
                    <div class="alert alert-danger border-0 shadow-sm rounded-4 small d-flex align-items-center gap-2 mb-4">
                        <i class="bi bi-shield-exclamation fs-5"></i>
                        <div>{{ $errors->first() }}</div>
                    </div>
                @endif

                <form action="{{ route('login.post') }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label for="loginEmail" class="form-label fw-bold small text-secondary">Correo Electrónico Institucional</label>
                        <div class="input-group input-group-lg">
                            <span class="input-group-text bg-light"><i class="bi bi-envelope-fill text-primary"></i></span>
                            <input type="email"
                                   id="loginEmail"
                                   name="identificador"
                                   class="form-control bg-light fs-6 fw-semibold"
                                   value="{{ old('identificador') }}"
                                   placeholder="usuario@farmacia.cl"
                                   autofocus
                                   required>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="loginPassword" class="form-label fw-bold small text-secondary">Contraseña de Acceso</label>
                        <div class="input-group input-group-lg">
                            <span class="input-group-text bg-light"><i class="bi bi-lock-fill text-primary"></i></span>
                            <input type="password"
                                   id="loginPassword"
                                   name="password"
                                   class="form-control bg-light fs-6 font-mono"
                                   placeholder="••••••••••"
                                   required>
                            <button type="button" class="btn btn-light border" id="btnToggleVerPwd" title="Mostrar / ocultar contraseña" aria-label="Mostrar u ocultar contraseña">
                                <i class="bi bi-eye" id="iconVerPwd"></i>
                            </button>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="remember" id="remember">
                            <label class="form-check-label small text-muted" for="remember">Mantener sesión de turno</label>
                        </div>
                        <span class="badge bg-light text-secondary border small font-mono">RBAC 5 ROLES</span>
                    </div>

                    <button type="submit" class="btn btn-verde-medico w-100 py-3 rounded-3 fw-bold fs-6">
                        <i class="bi bi-box-arrow-in-right me-2"></i>Ingresar a PharmaCore ERP
                    </button>
                </form>

                <div class="mt-4 pt-3 border-top text-center text-muted" style="font-size: 0.74rem;">
                    <i class="bi bi-shield-lock me-1 text-success"></i>Todas las sesiones e intentos de acceso son auditados en tiempo real por el Monitor SOC.
                </div>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const btn = document.getElementById('btnToggleVerPwd');
            const inp = document.getElementById('loginPassword');
            const ico = document.getElementById('iconVerPwd');
            if (btn && inp && ico) {
                btn.addEventListener('click', function () {
                    const show = inp.type === 'password';
                    inp.type = show ? 'text' : 'password';
                    ico.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
                });
            }
        })();
    </script>
</body>
</html>
