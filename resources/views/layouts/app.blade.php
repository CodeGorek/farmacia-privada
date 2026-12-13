<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>PharmaCore ERP — Sistema de Farmacia Privada</title>
    <!-- Google Fonts: Plus Jakarta Sans & JetBrains Mono -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Bootstrap 5.3 & Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <style>
        :root {
            --azul-sanitario: #1E40AF;
            --azul-oscuro: #0F172A;
            --azul-medio: #1D4ED8;
            --verde-medico: #059669;
            --verde-medico-hover: #047857;
            --verde-claro: #D1FAE5;
            --gris-fondo: #F1F5F9;
        }

        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            background-color: var(--gris-fondo);
            color: #0F172A;
            overflow-x: hidden;
        }

        .font-mono {
            font-family: 'JetBrains Mono', monospace;
        }

        .bg-azul-sanitario {
            background: linear-gradient(180deg, #090E1A 0%, #0F172A 40%, #1E3A8A 100%);
        }

        .sidebar {
            width: 260px;
            min-width: 260px;
            max-height: 100vh;
            overflow-y: auto;
            box-shadow: 6px 0 28px rgba(15, 23, 42, 0.22);
            z-index: 1050;
            border-right: 1px solid rgba(255, 255, 255, 0.08);
            transition: left 0.22s ease;
        }

        /* Eliminar glifo nativo ::picker-icon (▼) en selectores modernos de Chromium */
        select.form-select,
        select.form-select-sm,
        select.form-select-lg {
            -webkit-appearance: none !important;
            -moz-appearance: none !important;
            appearance: none !important;
        }
        select::picker-icon {
            display: none !important;
            content: none !important;
        }

        .app-shell {
            display: flex;
            min-height: 100vh;
            width: 100%;
            max-width: 100vw;
            overflow-x: clip;
        }

        .app-main-col {
            flex: 1 1 auto;
            min-width: 0;
            max-width: 100%;
            display: flex;
            flex-direction: column;
        }

        .table-responsive {
            width: 100%;
            max-width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .sidebar-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.6);
            backdrop-filter: blur(2px);
            z-index: 1045;
        }

        @media (min-width: 992px) {
            .sidebar {
                position: sticky;
                top: 0;
                height: 100vh;
            }
        }

        @media (max-width: 991.98px) {
            .sidebar {
                position: fixed !important;
                top: 0 !important;
                bottom: 0 !important;
                left: -280px !important;
                height: 100dvh !important;
                width: 265px !important;
                min-width: 265px !important;
                transform: none !important;
                overflow-y: auto !important;
            }
            .sidebar.sidebar-open {
                left: 0 !important;
            }
            .sidebar-backdrop.show {
                display: block;
            }
            .topbar {
                padding: 8px 12px !important;
            }
            main.p-4 {
                padding: 1rem !important;
            }
        }

        .brand-box {
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.09) 0%, rgba(255, 255, 255, 0.03) 100%);
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 16px;
            padding: 13px 15px;
            box-shadow: inset 0 1px 1px rgba(255, 255, 255, 0.15);
        }

        .nav-sidebar .nav-link {
            color: rgba(255, 255, 255, 0.78);
            border-radius: 12px;
            padding: 10px 14px;
            font-weight: 600;
            font-size: 0.89rem;
            display: flex;
            align-items: center;
            gap: 11px;
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
            margin-bottom: 6px;
            border: 1px solid transparent;
        }

        .nav-sidebar .nav-link:hover {
            color: #ffffff;
            background: rgba(255, 255, 255, 0.09);
            border-color: rgba(255, 255, 255, 0.12);
            transform: translateX(3px);
        }

        .nav-sidebar .nav-link.active {
            color: #ffffff;
            background: linear-gradient(90deg, rgba(16, 185, 129, 0.28) 0%, rgba(5, 150, 105, 0.12) 100%);
            border: 1px solid rgba(52, 211, 153, 0.55);
            box-shadow: 0 6px 20px rgba(5, 150, 105, 0.25);
        }

        .nav-svg-icon {
            width: 22px;
            height: 22px;
            flex-shrink: 0;
            filter: drop-shadow(0 2px 4px rgba(0, 0, 0, 0.25));
        }

        .sidebar-status {
            background: rgba(15, 23, 42, 0.6);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 14px;
            padding: 12px 14px;
        }

        .btn-verde-medico {
            background: linear-gradient(135deg, #10B981 0%, #059669 100%);
            color: white;
            border: none;
            box-shadow: 0 4px 14px rgba(5, 150, 105, 0.28);
            transition: all 0.2s ease;
        }

        .btn-verde-medico:hover {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            color: white;
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(5, 150, 105, 0.38);
        }

        .btn-excel-pro {
            background: linear-gradient(135deg, #107C41 0%, #0B5C2E 100%);
            color: #ffffff !important;
            border: 1px solid rgba(255, 255, 255, 0.22);
            box-shadow: 0 6px 16px rgba(16, 124, 65, 0.28);
            font-weight: 700;
            transition: all 0.2s ease;
        }

        .btn-excel-pro:hover {
            background: linear-gradient(135deg, #0D6B37 0%, #074722 100%);
            color: #ffffff !important;
            transform: translateY(-1px);
            box-shadow: 0 8px 22px rgba(16, 124, 65, 0.4);
        }

        .avatar-initials {
            width: 38px;
            height: 38px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 0.85rem;
            letter-spacing: 0.5px;
            flex-shrink: 0;
        }

        .card-pro {
            background: #ffffff;
            border: 1px solid rgba(226, 232, 240, 0.95);
            border-radius: 18px;
            box-shadow: 0 8px 26px -6px rgba(15, 23, 42, 0.065);
            overflow: hidden;
        }

        .card-pro .card-header {
            background: linear-gradient(180deg, #FFFFFF 0%, #F8FAFC 100%);
            border-bottom: 1px solid #E2E8F0;
            padding: 15px 20px;
            font-weight: 700;
            color: #0F172A;
        }

        .card-pro .table > thead > tr > th {
            background-color: #F8FAFC;
            color: #475569;
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.55px;
            text-transform: uppercase;
            border-bottom: 1px solid #E2E8F0;
            padding-top: 11px;
            padding-bottom: 11px;
        }

        .card-pro .table-hover > tbody > tr:hover > * {
            background-color: #F8FAFC;
        }

        .form-control:focus, .form-select:focus {
            border-color: #10B981;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.16);
        }

        .kpi-card {
            border-radius: 18px;
            border: 1px solid rgba(226, 232, 240, 0.95);
            background: #ffffff;
            box-shadow: 0 6px 24px -4px rgba(15, 23, 42, 0.05);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .kpi-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 14px 28px -4px rgba(15, 23, 42, 0.1);
        }

        .kpi-icon {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
            flex-shrink: 0;
        }

        @keyframes pulse-scanner {
            0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.6); }
            70% { box-shadow: 0 0 0 10px rgba(16, 185, 129, 0); }
            100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }

        .scanner-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background-color: #10B981;
            display: inline-block;
            animation: pulse-scanner 1.8s infinite;
        }

        .scanner-box {
            background: linear-gradient(135deg, #0F172A 0%, #1E293B 100%);
            border: 2px solid #10B981;
            border-radius: 18px;
            color: #fff;
            box-shadow: 0 12px 28px -6px rgba(16, 185, 129, 0.22);
        }

        .scanner-input {
            background: rgba(255, 255, 255, 0.96);
            border: 2px solid transparent;
            border-radius: 12px;
            font-family: 'JetBrains Mono', monospace;
            font-size: 1.05rem;
            font-weight: 700;
            letter-spacing: 0.5px;
            color: #0F172A;
        }

        .scanner-input:focus {
            background: #ffffff;
            border-color: #10B981;
            box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.25);
        }

        .topbar {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid #E2E8F0;
            padding: 8px 20px;
        }

        .table > :not(caption) > * > * {
            padding: 0.62rem 0.72rem;
        }

        .input-cant-fila::-webkit-outer-spin-button,
        .input-cant-fila::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        .input-cant-fila {
            -moz-appearance: textfield;
            padding-left: 4px !important;
            padding-right: 4px !important;
        }

        /* Campanita de alertas y Ventanitas Emergentes (Admin / SuperAdmin) */
        @keyframes bellRing {
            0%, 100% { transform: rotate(0deg); }
            15% { transform: rotate(14deg); }
            30% { transform: rotate(-12deg); }
            45% { transform: rotate(8deg); }
            60% { transform: rotate(-6deg); }
        }
        .bell-has-alerts i {
            animation: bellRing 2.6s ease-in-out infinite;
            transform-origin: top center;
        }
        .admin-toast-stack {
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1090;
            width: 370px;
            max-width: calc(100vw - 24px);
            display: flex;
            flex-direction: column;
            gap: 10px;
            pointer-events: none;
        }
        .admin-toast-card {
            pointer-events: auto;
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 18px 40px -10px rgba(15, 23, 42, 0.32);
            border: 1px solid #E2E8F0;
            overflow: hidden;
            animation: toastSlideIn 0.32s cubic-bezier(0.16, 1, 0.3, 1);
        }
        @keyframes toastSlideIn {
            from { opacity: 0; transform: translateY(18px) scale(0.96); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
    </style>
</head>
<body>
    @include('partials.svg-icons')

    @php
        $visacionesPendientesCount = \App\Models\SolicitudVisacion::where('estado', 'PENDIENTE')->count();
        $bodegaPendientesCount = \App\Models\SolicitudBodega::where('estado', 'PENDIENTE_BODEGA')->count();
        $bodegaListasVitrinaCount = \App\Models\SolicitudBodega::where('estado', 'DESPACHADA_BODEGA')->count();
        $qfEnTurno = \App\Models\User::where('rol', 'qf')->where('activo', true)->first();
        $usuarioActual = auth()->user();
        $rolActual = $usuarioActual ? $usuarioActual->rol : 'vendedor';
        $svgRolId = match($rolActual) {
            'vendedor' => '#icon-role-vendedor',
            'qf' => '#icon-role-qf',
            'bodeguero' => '#icon-nav-inventario',
            'admin', 'superadmin' => '#icon-role-admin',
            default => '#icon-role-vendedor'
        };
        $colorBadgeRol = match($rolActual) {
            'vendedor' => 'bg-primary text-white',
            'qf' => 'bg-success text-white',
            'bodeguero' => 'bg-info text-dark',
            'superadmin' => 'bg-danger text-white',
            'admin' => 'bg-warning text-dark',
            default => 'bg-info text-dark'
        };
    @endphp

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
    <div class="app-shell">
        <!-- Sidebar de Navegación Exclusivo del Rol Autenticado -->
        <nav id="appSidebar" class="bg-azul-sanitario text-white p-3 d-flex flex-column justify-content-between sidebar">
            <div>
                <!-- Marca Oficial con Escudo Vectorial 3D -->
                <div class="brand-box d-flex align-items-center justify-content-between gap-2 mb-3">
                    <div class="d-flex align-items-center gap-3">
                        <svg width="42" height="42" class="flex-shrink-0">
                            <use href="#icon-pharmacore-logo"></use>
                        </svg>
                        <div>
                            <h6 class="fw-extrabold mb-0 text-white tracking-tight">PharmaCore ERP</h6>
                            <span class="badge bg-success-subtle text-success border border-success-subtle small mt-1" style="font-size: 0.66rem;">
                                DS 466 MINSAL • SII • FEFO
                            </span>
                        </div>
                    </div>
                    <button type="button" id="btnCloseSidebar" class="btn btn-sm btn-outline-light d-lg-none rounded-3 px-2 py-1" aria-label="Cerrar menú">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>

                <!-- Tarjeta de Identidad del Funcionario Autenticado -->
                @if($usuarioActual)
                    <div class="rounded-4 mb-3 border border-light border-opacity-15 p-2.5 p-2" style="background: rgba(15, 23, 42, 0.55);">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <svg width="36" height="36" class="flex-shrink-0">
                                <use href="{{ $svgRolId }}"></use>
                            </svg>
                            <div class="flex-grow-1 overflow-hidden" style="min-width: 0;">
                                <div class="fw-bold small text-white text-truncate" title="{{ $usuarioActual->name }}">{{ $usuarioActual->name }}</div>
                                <span class="badge {{ $colorBadgeRol }} text-wrap text-start mt-1" style="font-size: 0.62rem; line-height: 1.2;">
                                    {{ mb_strtoupper($usuarioActual->rol_nombre, 'UTF-8') }}
                                </span>
                            </div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center pt-1 mt-1 border-top border-secondary border-opacity-25" style="font-size: 0.7rem;">
                            <span class="text-white-50 font-mono">RUT: {{ $usuarioActual->rut }}</span>
                            <span class="text-success fw-semibold">● En Turno</span>
                        </div>
                    </div>
                @endif

                <!-- Menú Estricto Según el Rol de la Cuenta -->
                <div class="text-uppercase text-white-50 small fw-bold px-2 mb-2" style="font-size: 0.67rem; letter-spacing: 1px;">
                    @if($rolActual === 'vendedor')
                        Módulos de Caja y Ventas
                    @elseif($rolActual === 'qf')
                        Módulos Dirección Técnica Q.F.
                    @elseif($rolActual === 'bodeguero')
                        Módulos de Bodega FEFO
                    @elseif($rolActual === 'superadmin')
                        Módulos Super Administración
                    @elseif($rolActual === 'admin')
                        Módulos Administración General
                    @endif
                </div>

                <ul class="nav flex-column nav-sidebar">
                    {{-- 1. VENDEDOR: Terminal POS, Clientes, Caja Z/Boletas y Consulta de Stock --}}
                    @if($rolActual === 'vendedor')
                        <li class="nav-item">
                            <a href="{{ route('pos.index') }}" class="nav-link {{ request()->routeIs('pos.*') ? 'active' : '' }}">
                                <svg class="nav-svg-icon"><use href="#icon-nav-pos"></use></svg>
                                <span>Terminal Caja POS</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('clientes.index') }}" class="nav-link {{ request()->routeIs('clientes.*') ? 'active' : '' }}">
                                <i class="bi bi-person-vcard-fill fs-5 text-info"></i>
                                <span>Registrar Clientes</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('operaciones.index') }}" class="nav-link {{ request()->routeIs('operaciones.*') ? 'active' : '' }}">
                                <svg class="nav-svg-icon"><use href="#icon-nav-operaciones"></use></svg>
                                <span>Mi Caja Z y Boletas SII</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('inventario.index') }}" class="nav-link {{ request()->routeIs('inventario.*') ? 'active' : '' }}">
                                <svg class="nav-svg-icon"><use href="#icon-nav-inventario"></use></svg>
                                <span>Stock y Pedidos Bodega</span>
                                @if($bodegaListasVitrinaCount > 0)
                                    <span class="ms-auto badge bg-success rounded-pill" title="Despachos firmados listos para agregar a vitrina">{{ $bodegaListasVitrinaCount }}</span>
                                @endif
                            </a>
                        </li>

                    {{-- 1.5 BODEGUERO: Central de Bodega (Firma Digital) e Inventario/Lotes --}}
                    @elseif($rolActual === 'bodeguero')
                        <li class="nav-item">
                            <a href="{{ route('bodega.index') }}" class="nav-link {{ request()->routeIs('bodega.*') ? 'active' : '' }}">
                                <i class="bi bi-box-seam-fill fs-5 text-info"></i>
                                <span>Solicitudes y Firmas</span>
                                <span id="sidebarBadgeBodega" class="ms-auto badge {{ $bodegaPendientesCount > 0 ? 'bg-warning text-dark' : 'bg-secondary' }} rounded-pill">
                                    {{ $bodegaPendientesCount }}
                                </span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('inventario.index') }}" class="nav-link {{ request()->routeIs('inventario.*') ? 'active' : '' }}">
                                <svg class="nav-svg-icon"><use href="#icon-nav-inventario"></use></svg>
                                <span>Lotes, Recepción y 50×30</span>
                            </a>
                        </li>

                    {{-- 2. QUÍMICO FARMACÉUTICO: Visación, Historial Recetas Aprobadas, Cadena de Frío, Inventario y BI --}}
                    @elseif($rolActual === 'qf')
                        <li class="nav-item">
                            <a href="{{ route('visacion.index') }}" class="nav-link {{ request()->routeIs('visacion.index') ? 'active' : '' }}">
                                <svg class="nav-svg-icon"><use href="#icon-nav-visacion"></use></svg>
                                <span>Visación Recetas ISP</span>
                                <span id="sidebarBadgeVisaciones" class="ms-auto badge {{ $visacionesPendientesCount > 0 ? 'bg-danger' : 'bg-secondary' }} rounded-pill">
                                    {{ $visacionesPendientesCount }}
                                </span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('visacion.historial') }}" class="nav-link {{ request()->routeIs('visacion.historial') ? 'active' : '' }}">
                                <i class="bi bi-clipboard2-check-fill fs-5 text-success"></i>
                                <span>Recetas Aprobadas</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('operaciones.index') }}" class="nav-link {{ request()->routeIs('operaciones.*') ? 'active' : '' }}">
                                <svg class="nav-svg-icon"><use href="#icon-nav-operaciones"></use></svg>
                                <span>Cadena Frío, Recall & RAM</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('inventario.index') }}" class="nav-link {{ request()->routeIs('inventario.*') ? 'active' : '' }}">
                                <svg class="nav-svg-icon"><use href="#icon-nav-inventario"></use></svg>
                                <span>Lotes y Libro Controlados</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('clientes.index') }}" class="nav-link {{ request()->routeIs('clientes.*') ? 'active' : '' }}">
                                <i class="bi bi-person-vcard-fill fs-5 text-info"></i>
                                <span>Clientes Registrados</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                                <svg class="nav-svg-icon"><use href="#icon-nav-dashboard"></use></svg>
                                <span>Monitor Clínico BI</span>
                            </a>
                        </li>

                    {{-- 3. ADMINISTRADOR & SUPER ADMINISTRADOR --}}
                    @elseif(in_array($rolActual, ['admin', 'superadmin'], true))
                        <li class="nav-item">
                            <a href="{{ route('admin.personal.index', ['seccion' => 'cuentas']) }}" class="nav-link {{ request()->routeIs('admin.personal.*') && request()->query('seccion', 'cuentas') !== 'auditoria' ? 'active' : '' }}">
                                <svg class="nav-svg-icon"><use href="#icon-nav-personal"></use></svg>
                                <span>Personal, Turnos y RRHH</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('admin.seguridad.index') }}" class="nav-link {{ request()->routeIs('admin.seguridad.*') ? 'active' : '' }}">
                                <i class="bi bi-radar fs-5 text-danger"></i>
                                <span>Seguridad SOC & Backups</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('admin.personal.index', ['seccion' => 'auditoria']) }}" class="nav-link {{ request()->routeIs('admin.personal.*') && request()->query('seccion') === 'auditoria' ? 'active' : '' }}">
                                <i class="bi bi-shield-lock-fill fs-5 text-warning"></i>
                                <span>Auditoría del Sistema</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                                <svg class="nav-svg-icon"><use href="#icon-nav-dashboard"></use></svg>
                                <span>Dashboard Ejecutivo BI</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('bodega.index') }}" class="nav-link {{ request()->routeIs('bodega.*') ? 'active' : '' }}">
                                <i class="bi bi-box-seam-fill fs-5 text-info"></i>
                                <span>Control Bodega y Firmas</span>
                                @if($bodegaPendientesCount > 0)
                                    <span class="ms-auto badge bg-warning text-dark rounded-pill">{{ $bodegaPendientesCount }}</span>
                                @endif
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('inventario.index') }}" class="nav-link {{ request()->routeIs('inventario.*') ? 'active' : '' }}">
                                <svg class="nav-svg-icon"><use href="#icon-nav-inventario"></use></svg>
                                <span>Inventario y Promociones</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('visacion.historial') }}" class="nav-link {{ request()->routeIs('visacion.historial') ? 'active' : '' }}">
                                <i class="bi bi-clipboard2-check-fill fs-5 text-success"></i>
                                <span>Recetas Aprobadas</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('clientes.index') }}" class="nav-link {{ request()->routeIs('clientes.*') ? 'active' : '' }}">
                                <i class="bi bi-person-vcard-fill fs-5 text-info"></i>
                                <span>Registrar Clientes</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('operaciones.index') }}" class="nav-link {{ request()->routeIs('operaciones.*') ? 'active' : '' }}">
                                <svg class="nav-svg-icon"><use href="#icon-nav-operaciones"></use></svg>
                                <span>Auditoría Caja Z, SII & OC</span>
                            </a>
                        </li>
                    @endif
                </ul>
            </div>

            <!-- Pie de Sidebar: Presencia Obligatoria del Químico Farmacéutico (DS 466 MINSAL) -->
            <div class="sidebar-status text-white">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="scanner-dot"></span>
                    <span class="small fw-bold" style="font-size: 0.76rem;">D.T. en Ejercicio (DS 466):</span>
                </div>
                <div class="text-white fw-semibold" style="font-size: 0.74rem;">
                    {{ $qfEnTurno ? $qfEnTurno->name : 'Dr. Sebastián Morales (Q.F.)' }}
                </div>
                <div class="text-white-50 font-mono" style="font-size: 0.69rem;">
                    Reg. ISP: {{ $qfEnTurno->registro_isp ?? 'SIS-QF-48291' }}
                </div>
            </div>
        </nav>

        <!-- Área Principal -->
        <div class="app-main-col">
            <!-- Barra Superior Limpia con Datos de la Sesión Actual y Botón Cerrar Sesión -->
            <header class="topbar d-flex flex-wrap justify-content-between align-items-center sticky-top gap-2">
                <div class="d-flex flex-wrap align-items-center gap-1.5 gap-2">
                    <button type="button" id="btnToggleSidebar" class="btn btn-sm btn-outline-dark d-lg-none rounded-3 px-2 py-1" aria-label="Abrir menú">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle px-2 py-1.5 rounded-pill small">
                        <i class="bi bi-snow2 me-1 text-primary"></i>Frío: <strong>4.2°C</strong> <span class="d-none d-xl-inline">(2°–8°C)</span>
                    </span>
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1.5 rounded-pill small d-none d-md-inline-block">
                        <i class="bi bi-thermometer-half me-1"></i>Sala: <strong>21.4°C</strong> • 48% HR
                    </span>
                    @if($usuarioActual)
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1.5 rounded-pill small d-none d-sm-inline-block">
                            <i class="bi bi-pc-display-horizontal me-1"></i>Caja #{{ $usuarioActual->cajaAsignada() }}
                        </span>
                    @endif
                </div>

                @if($usuarioActual)
                    <div class="d-flex align-items-center gap-2">
                        @if($usuarioActual->isAdminOrSuper())
                            <!-- Campanita de Alertas de Riesgos SOC, FEFO y Bodega (Solo Admin / SuperAdmin) -->
                            <div class="dropdown" id="adminAlertsBellDropdown">
                                <button type="button"
                                        id="btnAdminAlertsBell"
                                        class="btn btn-sm btn-outline-dark rounded-pill position-relative px-2.5 py-1.5 d-inline-flex align-items-center gap-1"
                                        data-bs-toggle="dropdown"
                                        data-bs-auto-close="outside"
                                        aria-expanded="false"
                                        title="Centro de Alertas: Riesgos SOC, FEFO/FIFO y Bodega">
                                    <i class="bi bi-bell-fill fs-6 text-warning"></i>
                                    <span class="d-none d-xl-inline small fw-bold">Alertas</span>
                                    <span id="adminBellBadge"
                                          class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger d-none"
                                          style="font-size: 0.66rem;">0</span>
                                </button>
                                <div class="dropdown-menu dropdown-menu-end shadow-lg border-0 rounded-4 p-0 mt-2" style="width: 390px; max-width: 92vw;">
                                    <div class="p-3 bg-dark text-white rounded-top-4 d-flex justify-content-between align-items-center">
                                        <div>
                                            <div class="fw-extrabold small"><i class="bi bi-shield-exclamation text-warning me-1"></i>Centro de Alertas y Riesgos</div>
                                            <div class="text-white-50" style="font-size: 0.7rem;" id="adminBellSubtitulo">Monitoreo FEFO, SOC y Bodega en vivo</div>
                                        </div>
                                        <button type="button" id="btnReplayToasts" class="btn btn-xs btn-outline-light rounded-pill px-2 py-0.5" style="font-size: 0.7rem;" title="Mostrar alertas emergentes nuevamente">
                                            <i class="bi bi-window-stack me-1"></i>Emergentes
                                        </button>
                                    </div>
                                    <div id="adminBellList" class="p-2" style="max-height: 360px; overflow-y: auto;">
                                        <div class="text-center text-muted small py-3">Consultando alertas activas...</div>
                                    </div>
                                    <div class="p-2.5 bg-light border-top rounded-bottom-4 d-flex justify-content-between gap-2">
                                        <a href="{{ route('inventario.index', ['filtro' => 'fefo']) }}#seccion-descuentos-fefo" class="btn btn-warning btn-sm fw-bold text-dark flex-grow-1 rounded-3" style="font-size: 0.76rem;">
                                            <i class="bi bi-percent me-1"></i>Descuentos FEFO
                                        </a>
                                        <a href="{{ route('admin.seguridad.index') }}" class="btn btn-outline-danger btn-sm fw-bold flex-grow-1 rounded-3" style="font-size: 0.76rem;">
                                            <i class="bi bi-radar me-1"></i>Radar SOC
                                        </a>
                                    </div>
                                </div>
                            </div>
                        @endif
                        <div class="d-none d-sm-flex align-items-center gap-2">
                            <svg width="24" height="24"><use href="{{ $svgRolId }}"></use></svg>
                            <div class="text-end leading-tight">
                                <div class="fw-bold small text-dark text-truncate" style="max-width: 200px;">{{ $usuarioActual->name }}</div>
                                <div class="text-muted d-none d-xl-block" style="font-size: 0.68rem;">{{ $usuarioActual->rol_nombre }}</div>
                            </div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalCambiarMiPassword" title="Cambiar mi contraseña">
                            <i class="bi bi-key-fill text-warning"></i><span class="d-none d-md-inline ms-1">Mi Clave</span>
                        </button>
                        <form action="{{ route('logout') }}" method="POST" class="m-0">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-bold">
                                <i class="bi bi-box-arrow-right me-1"></i>Salir
                            </button>
                        </form>
                    </div>
                @endif
            </header>

            <main class="flex-grow-1 p-4">
                @if(session('rbac_warning'))
                    <div class="alert alert-warning border-warning border-2 shadow-sm rounded-4 d-flex align-items-center gap-3 mb-4">
                        <svg width="38" height="38" class="flex-shrink-0"><use href="#icon-role-admin"></use></svg>
                        <div>
                            <div class="fw-extrabold text-dark">Control de Permisos por Rol (RBAC)</div>
                            <div class="small text-dark">{{ session('rbac_warning') }}</div>
                        </div>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    @if($usuarioActual)
    <!-- Modal Autoservicio: Cambiar Mi Contraseña (OWASP) -->
    <div class="modal fade" id="modalCambiarMiPassword" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow-lg">
                <div class="modal-header bg-dark text-white rounded-top-4">
                    <h6 class="modal-title fw-bold"><i class="bi bi-shield-lock-fill text-success me-2"></i>Actualizar Mi Contraseña Personal</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form action="{{ route('perfil.cambiar-password') }}" method="POST">
                    @csrf
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label small fw-bold" for="miPwdActual">Contraseña Actual *</label>
                            <input type="password" name="password_actual" id="miPwdActual" class="form-control form-control-sm" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold" for="miPwdNueva">Nueva Contraseña Segura *</label>
                            <input type="password" name="nueva_password" id="miPwdNueva" class="form-control form-control-sm font-mono" minlength="10" placeholder="Mín. 10 caracteres, Mayús, minús, núm, símbolo" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-bold" for="miPwdConfirm">Confirmar Nueva Contraseña *</label>
                            <input type="password" name="nueva_password_confirmation" id="miPwdConfirm" class="form-control form-control-sm font-mono" minlength="10" required>
                        </div>
                        <div class="form-text small">Política OWASP: mínimo 10 caracteres, incluyendo mayúsculas, minúsculas, números y símbolos.</div>
                    </div>
                    <div class="modal-footer border-0 pt-0 px-4 pb-4">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-verde-medico btn-sm fw-bold px-4">
                            <i class="bi bi-check2-circle me-1"></i>Actualizar Contraseña
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    @if($usuarioActual && $usuarioActual->isAdminOrSuper())
        <!-- Contenedor de Ventanitas Emergentes (Toasts de Riesgo y FEFO) -->
        <div id="adminToastContainer" class="admin-toast-stack" aria-live="polite" aria-atomic="true"></div>
    @endif

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        window.playScannerBeep = function(success = true) {
            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.connect(gain);
                gain.connect(ctx.destination);
                if (success) {
                    osc.type = 'sine';
                    osc.frequency.setValueAtTime(1480, ctx.currentTime);
                    gain.gain.setValueAtTime(0.12, ctx.currentTime);
                    osc.start();
                    osc.stop(ctx.currentTime + 0.09);
                } else {
                    osc.type = 'sawtooth';
                    osc.frequency.setValueAtTime(280, ctx.currentTime);
                    gain.gain.setValueAtTime(0.15, ctx.currentTime);
                    osc.start();
                    osc.stop(ctx.currentTime + 0.22);
                }
            } catch (e) {}
        };
        (function() {
            const btn = document.getElementById('btnToggleSidebar');
            const btnClose = document.getElementById('btnCloseSidebar');
            const sidebar = document.getElementById('appSidebar');
            const backdrop = document.getElementById('sidebarBackdrop');
            if (btn && sidebar && backdrop) {
                const close = () => {
                    sidebar.classList.remove('sidebar-open');
                    backdrop.classList.remove('show');
                };
                btn.addEventListener('click', () => {
                    sidebar.classList.toggle('sidebar-open');
                    backdrop.classList.toggle('show');
                });
                if (btnClose) {
                    btnClose.addEventListener('click', close);
                }
                backdrop.addEventListener('click', close);
                document.addEventListener('keydown', (e) => {
                    if (e.key === 'Escape') close();
                });
            }
        })();
    </script>
    @if($usuarioActual && $usuarioActual->isAdminOrSuper())
    <script>
        (function() {
            const bellBtn = document.getElementById('btnAdminAlertsBell');
            const bellBadge = document.getElementById('adminBellBadge');
            const bellList = document.getElementById('adminBellList');
            const bellSub = document.getElementById('adminBellSubtitulo');
            const toastStack = document.getElementById('adminToastContainer');
            const btnReplay = document.getElementById('btnReplayToasts');
            const STORAGE_KEY = 'pharmacore_admin_seen_alerts_v1';

            let ultimasAlertas = [];

            function getSeenIds() {
                try {
                    return new Set(JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '[]'));
                } catch (e) {
                    return new Set();
                }
            }

            function markSeen(id) {
                const seen = getSeenIds();
                seen.add(id);
                try {
                    sessionStorage.setItem(STORAGE_KEY, JSON.stringify(Array.from(seen).slice(-60)));
                } catch (e) {}
            }

            function esc(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            function metaByTipo(alerta) {
                if (alerta.tipo === 'FEFO') {
                    return {
                        badge: alerta.severidad === 'critica' ? 'bg-danger text-white' : 'bg-warning text-dark',
                        border: alerta.severidad === 'critica' ? '#DC2626' : '#F59E0B',
                        icon: 'bi-hourglass-split text-danger',
                        btn: 'btn-warning text-dark',
                    };
                }
                if (alerta.tipo === 'SEGURIDAD' || alerta.tipo === 'SANITARIO') {
                    return {
                        badge: 'bg-danger text-white',
                        border: '#DC2626',
                        icon: 'bi-shield-exclamation text-danger',
                        btn: 'btn-danger text-white',
                    };
                }
                if (alerta.tipo === 'BODEGA') {
                    return {
                        badge: 'bg-info text-dark',
                        border: '#0284C7',
                        icon: 'bi-box-seam-fill text-info',
                        btn: 'btn-primary text-white',
                    };
                }
                return {
                    badge: 'bg-warning text-dark',
                    border: '#D97706',
                    icon: 'bi-exclamation-triangle-fill text-warning',
                    btn: 'btn-outline-dark',
                };
            }

            function mostrarToastEmergente(alerta) {
                if (!toastStack) return;
                if (toastStack.children.length >= 3) return;
                const m = metaByTipo(alerta);
                const card = document.createElement('div');
                card.className = 'admin-toast-card';
                card.style.borderLeft = `5px solid ${m.border}`;
                card.innerHTML = `
                    <div class="p-3">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <div class="d-flex align-items-center gap-1.5">
                                <i class="bi ${m.icon} fs-6"></i>
                                <span class="badge ${m.badge} rounded-pill" style="font-size: 0.65rem;">${esc(alerta.tipo)}</span>
                                <span class="text-muted font-mono" style="font-size: 0.68rem;">${esc(alerta.hora)}</span>
                            </div>
                            <button type="button" class="btn-close btn-close-sm" aria-label="Cerrar"></button>
                        </div>
                        <div class="fw-extrabold small text-dark mb-1">${esc(alerta.titulo)}</div>
                        <div class="text-muted mb-2" style="font-size: 0.76rem; line-height: 1.35;">${esc(alerta.mensaje)}</div>
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <a href="${esc(alerta.cta_url)}" class="btn btn-sm ${m.btn} fw-bold rounded-pill px-3 py-1" style="font-size: 0.74rem;">
                                ${esc(alerta.cta_label)} <i class="bi bi-arrow-right-short"></i>
                            </a>
                            <button type="button" class="btn btn-link btn-sm text-muted text-decoration-none p-0 btn-dismiss-toast" style="font-size: 0.72rem;">Descartar</button>
                        </div>
                    </div>
                `;
                const closeFn = () => {
                    markSeen(alerta.id);
                    card.style.opacity = '0';
                    card.style.transform = 'translateX(20px)';
                    card.style.transition = 'all 0.2s ease';
                    setTimeout(() => card.remove(), 200);
                };
                card.querySelector('.btn-close').addEventListener('click', closeFn);
                card.querySelector('.btn-dismiss-toast').addEventListener('click', closeFn);
                toastStack.appendChild(card);
                markSeen(alerta.id);
            }

            function renderCampanita(data, forcePopups = false) {
                ultimasAlertas = data.alertas || [];
                const total = data.total || 0;
                if (bellBadge) {
                    if (total > 0) {
                        bellBadge.textContent = total > 99 ? '99+' : String(total);
                        bellBadge.classList.remove('d-none');
                        bellBtn?.classList.add('bell-has-alerts');
                    } else {
                        bellBadge.classList.add('d-none');
                        bellBtn?.classList.remove('bell-has-alerts');
                    }
                }
                if (bellSub) {
                    bellSub.textContent = `${total} alerta(s) activa(s) · ${data.criticas || 0} crítica(s) · ${data.timestamp || ''}`;
                }
                if (bellList) {
                    if (ultimasAlertas.length === 0) {
                        bellList.innerHTML = `
                            <div class="text-center py-4 text-muted small">
                                <i class="bi bi-shield-check fs-2 text-success d-block mb-1"></i>
                                Todo en orden. Sin riesgos críticos ni lotes FEFO pendientes.
                            </div>
                        `;
                    } else {
                        bellList.innerHTML = ultimasAlertas.map(a => {
                            const m = metaByTipo(a);
                            return `
                                <div class="p-2.5 mb-2 rounded-3 border bg-white" style="border-left: 4px solid ${m.border} !important;">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="badge ${m.badge}" style="font-size: 0.64rem;">${esc(a.tipo)}</span>
                                        <span class="text-muted font-mono" style="font-size: 0.68rem;">${esc(a.hora)}</span>
                                    </div>
                                    <div class="fw-bold text-dark" style="font-size: 0.8rem;">${esc(a.titulo)}</div>
                                    <div class="text-muted mb-2" style="font-size: 0.74rem; line-height: 1.3;">${esc(a.mensaje)}</div>
                                    <a href="${esc(a.cta_url)}" class="btn btn-sm ${m.btn} fw-bold rounded-pill px-2.5 py-0.5" style="font-size: 0.72rem;">
                                        ${esc(a.cta_label)} <i class="bi bi-arrow-right-short"></i>
                                    </a>
                                </div>
                            `;
                        }).join('');
                    }
                }

                // Mostrar ventanitas emergentes para alertas nuevas (priorizando FEFO y Riesgos SOC)
                const seen = forcePopups ? new Set() : getSeenIds();
                const candidatas = ultimasAlertas.filter(a => !seen.has(a.id) && (a.tipo === 'FEFO' || a.tipo === 'SEGURIDAD' || a.tipo === 'SANITARIO' || a.tipo === 'BODEGA'));
                candidatas.slice(0, 3).forEach((alerta, idx) => {
                    setTimeout(() => mostrarToastEmergente(alerta), idx * 450);
                });
            }

            async function pollAlertasAdmin(forcePopups = false) {
                try {
                    const res = await fetch("{{ route('admin.seguridad.alertas.json') }}", { headers: { 'Accept': 'application/json' } });
                    if (!res.ok) return;
                    const data = await res.json();
                    renderCampanita(data, forcePopups);
                } catch (e) {}
            }

            if (btnReplay) {
                btnReplay.addEventListener('click', () => {
                    if (toastStack) toastStack.innerHTML = '';
                    renderCampanita({ total: ultimasAlertas.length, criticas: ultimasAlertas.filter(x => x.severidad === 'critica').length, alertas: ultimasAlertas, timestamp: '' }, true);
                });
            }

            pollAlertasAdmin(false);
            setInterval(() => pollAlertasAdmin(false), 12000);
        })();
    </script>
    @endif
    @stack('scripts')
</body>
</html>
