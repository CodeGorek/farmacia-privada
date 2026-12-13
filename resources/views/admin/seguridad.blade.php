@extends('layouts.app')

@section('content')
<div class="container-fluid px-0">
    <!-- Banner SOC & Ciberseguridad -->
    <div class="p-4 mb-4 rounded-4 text-white d-flex flex-wrap justify-content-between align-items-center gap-3"
         style="background: linear-gradient(125deg, #090E1A 0%, #1E293B 55%, #7F1D1D 100%); box-shadow: 0 12px 28px -8px rgba(15, 23, 42, 0.4);">
        <div>
            <span class="badge bg-danger text-white fw-bold px-3 py-1 rounded-pill mb-2">
                <i class="bi bi-shield-lock-fill me-1"></i>MONITOREO SOC • ANTI-IDOR • BACKUPS BD
            </span>
            <h2 class="fw-extrabold mb-1">Dashboard de Ciberseguridad, Accesos y Respaldos</h2>
            <p class="mb-0 text-white-50 small">
                Control de sesiones activas, ranking de ingresos por usuario, detección de intentos fallidos / fuerza bruta, URLs alteradas (404) y respaldo completo de la base de datos.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.personal.exportar-excel') }}" class="btn btn-excel-pro px-4 py-2 rounded-pill">
                <i class="bi bi-file-earmark-excel-fill me-1"></i>Exportar Auditoría (.xlsx)
            </a>
            <form action="{{ route('admin.seguridad.backup') }}" method="POST" class="m-0">
                @csrf
                <button type="submit" class="btn btn-verde-medico fw-bold px-4 py-2 rounded-pill">
                    <i class="bi bi-database-fill-down me-1"></i>Generar Backup BD Ahora
                </button>
            </form>
            <a href="{{ route('admin.personal.index', ['seccion' => 'auditoria']) }}" class="btn btn-outline-light fw-bold px-3 py-2 rounded-pill">
                <i class="bi bi-list-ul me-1"></i>Ver Bitácora Completa
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 shadow-sm d-flex align-items-center gap-2 rounded-3 mb-4">
            <i class="bi bi-check-circle-fill fs-5"></i>
            <span class="fw-semibold">{{ session('success') }}</span>
        </div>
    @endif

    <!-- KPIs de Seguridad -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-muted small fw-bold text-uppercase">Logins Exitosos</span>
                    <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-person-check-fill"></i></div>
                </div>
                <h3 class="fw-extrabold text-success font-mono mb-0">{{ $totalLoginsExitosos }}</h3>
                <div class="small text-muted">Accesos autenticados válidos</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-muted small fw-bold text-uppercase">Intentos Fallidos / Bloqueados</span>
                    <div class="kpi-icon bg-danger-subtle text-danger"><i class="bi bi-exclamation-octagon-fill"></i></div>
                </div>
                <h3 class="fw-extrabold text-danger font-mono mb-0">{{ $totalIntentosFallidos }}</h3>
                <div class="small text-muted">Posibles ataques de fuerza bruta</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-muted small fw-bold text-uppercase">URLs Alteradas / 404</span>
                    <div class="kpi-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-link-45deg"></i></div>
                </div>
                <h3 class="fw-extrabold text-warning-emphasis font-mono mb-0">{{ $totalUrlsAlteradas }}</h3>
                <div class="small text-muted">Bloqueados por Hash Anti-IDOR</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-muted small fw-bold text-uppercase">IPs en Alerta</span>
                    <div class="kpi-icon bg-dark text-white"><i class="bi bi-radar"></i></div>
                </div>
                <h3 class="fw-extrabold text-dark font-mono mb-0">{{ $ipsEnAlerta }}</h3>
                <div class="small text-muted">≥3 fallos de login o ≥2 URLs alteradas</div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <!-- Ranking: Quién se ha logueado más veces -->
        <div class="col-lg-6">
            <div class="card-pro h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-bar-chart-steps text-primary me-2"></i>Ranking: Usuarios con Más Inicios de Sesión</span>
                    <span class="badge bg-primary-subtle text-primary rounded-pill">{{ $rankingLogins->count() }} {{ $rankingLogins->count() === 1 ? 'usuario' : 'usuarios' }}</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0 align-middle">
                            <thead class="table-light text-muted small text-uppercase">
                                <tr>
                                    <th>Usuario & Rol</th>
                                    <th style="min-width: 120px;">Frecuencia</th>
                                    <th class="text-nowrap">Último Acceso</th>
                                    <th class="text-nowrap">Última IP</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    $maxLogins = max(1, (int) ($rankingLogins->max('total_logins') ?? 1));
                                    $rolesLegibles = [
                                        'superadmin' => 'Super Admin',
                                        'admin' => 'Administrador',
                                        'qf' => 'Químico Farmacéutico',
                                        'vendedor' => 'Vendedor POS',
                                        'bodeguero' => 'Bodega',
                                    ];
                                @endphp
                                @forelse($rankingLogins as $rank)
                                    @php
                                        $pct = round(($rank->total_logins / $maxLogins) * 100);
                                        $rolTxt = $rolesLegibles[strtolower($rank->usuario_rol ?? '')] ?? ($rank->usuario_rol ?? 'N/A');
                                    @endphp
                                    <tr>
                                        <td class="small py-2">
                                            <div class="fw-bold">{{ $rank->usuario_nombre }}</div>
                                            <span class="badge bg-light text-dark border">{{ $rolTxt }}</span>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="progress flex-grow-1" style="height: 8px;">
                                                    <div class="progress-bar bg-primary" style="width: {{ $pct }}%"></div>
                                                </div>
                                                <span class="badge bg-dark font-mono">{{ $rank->total_logins }}</span>
                                            </div>
                                        </td>
                                        <td class="small font-mono text-muted text-nowrap">{{ \Carbon\Carbon::parse($rank->ultimo_acceso)->format('d/m/Y H:i') }}</td>
                                        <td class="small font-mono fw-bold text-nowrap">{{ $rank->ultima_ip }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-center text-muted py-4">Sin inicios de sesión registrados aún.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Actividad y Riesgo por Dirección IP -->
        <div class="col-lg-6">
            <div class="card-pro h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-hdd-network-fill text-danger me-2"></i>Monitoreo de Direcciones IP y Nivel de Riesgo</span>
                    <span class="badge bg-dark rounded-pill">{{ $ipsSospechosas->count() }} {{ $ipsSospechosas->count() === 1 ? 'IP' : 'IPs' }}</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0 align-middle">
                            <thead class="table-light text-muted small text-uppercase">
                                <tr>
                                    <th>Dirección IP</th>
                                    <th class="text-center">OK</th>
                                    <th class="text-center">Fallos</th>
                                    <th class="text-center text-nowrap">404 / IDOR</th>
                                    <th>Nivel Alerta</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($ipsSospechosas as $ipRow)
                                    @php
                                        $critico = $ipRow->fallos_login >= 5 || $ipRow->urls_alteradas >= 4;
                                        $sospechoso = !$critico && ($ipRow->fallos_login >= 2 || $ipRow->urls_alteradas >= 1);
                                    @endphp
                                    <tr>
                                        <td class="small py-2">
                                            <div class="font-mono fw-bold text-nowrap">{{ $ipRow->ip }}</div>
                                            <div class="text-muted" style="font-size: 0.72rem;">{{ $ipRow->ultimo_navegador }} • {{ $ipRow->ultimo_so }}</div>
                                        </td>
                                        <td class="text-center"><span class="badge bg-success-subtle text-success border border-success-subtle font-mono">{{ $ipRow->logins_ok }}</span></td>
                                        <td class="text-center"><span class="badge {{ $ipRow->fallos_login > 0 ? 'bg-danger text-white' : 'bg-secondary-subtle text-secondary border' }} font-mono">{{ $ipRow->fallos_login }}</span></td>
                                        <td class="text-center"><span class="badge {{ $ipRow->urls_alteradas > 0 ? 'bg-warning text-dark' : 'bg-secondary-subtle text-secondary border' }} font-mono">{{ $ipRow->urls_alteradas }}</span></td>
                                        <td class="text-nowrap">
                                            @if($critico)
                                                <span class="badge bg-danger"><i class="bi bi-shield-x me-1"></i>Crítico</span>
                                            @elseif($sospechoso)
                                                <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle me-1"></i>Sospechoso</span>
                                            @else
                                                <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-shield-check me-1"></i>Normal</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted py-4">Sin actividad de red registrada.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Monitor de Intentos Fallidos y Posibles Vulneraciones -->
    <div class="card-pro mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-bug-fill text-danger me-2"></i>Alertas de Seguridad: Intentos de Login Fallidos, Bloqueos y URLs Manipuladas</span>
            <span class="badge bg-danger rounded-pill">{{ $intentosSospechosos->count() }} {{ $intentosSospechosos->count() === 1 ? 'evento' : 'eventos' }}</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light text-muted small text-uppercase">
                        <tr>
                            <th>Fecha / Hora (Chile)</th>
                            <th>Tipo Evento</th>
                            <th>Detalle del Intento</th>
                            <th>IP Origen</th>
                            <th>Dispositivo / Navegador / SO</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($intentosSospechosos as $ev)
                            <tr>
                                <td class="small font-mono text-nowrap">{{ $ev->created_at->format('d/m/Y H:i:s') }}</td>
                                <td class="text-nowrap">
                                    @if($ev->accion === 'LOGIN_FALLIDO')
                                        <span class="badge bg-danger">Login Fallido</span>
                                    @elseif($ev->accion === 'LOGIN_BLOQUEADO')
                                        <span class="badge bg-dark text-warning">Cuenta / Fuerza Bruta Bloqueada</span>
                                    @elseif($ev->accion === 'URL_ALTERADA_404')
                                        <span class="badge bg-warning text-dark">URL Alterada (Anti-IDOR)</span>
                                    @elseif($ev->accion === 'ACCESO_DENEGADO_RBAC')
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Acceso Denegado RBAC</span>
                                    @else
                                        <span class="badge bg-warning text-dark font-mono">{{ str_replace('_', ' ', $ev->accion) }}</span>
                                    @endif
                                </td>
                                <td class="small">{{ $ev->detalle }}</td>
                                <td class="font-mono small fw-bold text-danger">{{ $ev->ip }}</td>
                                <td class="small text-muted">{{ $ev->tipo_dispositivo }} • {{ $ev->navegador }} • {{ $ev->sistema_operativo }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-success py-4 fw-semibold">
                                    <i class="bi bi-shield-check fs-5 me-1"></i>No se registran intentos fallidos ni manipulaciones de URL hasta el momento.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Módulo de Respaldo (Backup) de Base de Datos -->
    <div class="card-pro">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <i class="bi bi-database-fill-check text-success me-2"></i>
                <span>Respaldos (Backups) de Base de Datos</span>
            </div>
            <form action="{{ route('admin.seguridad.backup') }}" method="POST" class="m-0">
                @csrf
                <button type="submit" class="btn btn-sm btn-verde-medico fw-bold rounded-pill px-3">
                    <i class="bi bi-plus-circle me-1"></i>Crear Nuevo Backup
                </button>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light text-muted small text-uppercase">
                        <tr>
                            <th>Archivo de Respaldo</th>
                            <th>Fecha de Creación</th>
                            <th class="text-center">Tamaño</th>
                            <th class="text-end">Descargar</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($backups as $b)
                            <tr>
                                <td class="font-mono fw-bold small"><i class="bi bi-file-earmark-lock2-fill text-success me-2"></i>{{ $b['nombre'] }}</td>
                                <td class="small font-mono text-muted">{{ $b['fecha'] }}</td>
                                <td class="text-center"><span class="badge bg-secondary-subtle text-secondary font-mono">{{ $b['tamano_kb'] }} KB</span></td>
                                <td class="text-end">
                                    <a href="{{ route('admin.seguridad.backup.descargar', $b['nombre']) }}" class="btn btn-sm btn-outline-primary rounded-pill fw-bold">
                                        <i class="bi bi-download me-1"></i>Descargar
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">
                                    Aún no se han generado respaldos. Haz clic en <strong>"Generar Backup BD Ahora"</strong> para crear el primero.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
