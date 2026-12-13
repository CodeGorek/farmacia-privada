@extends('layouts.app')

@section('content')
@php
    $totalClientes = $clientes->count();
    $conConvenio = $clientes->whereNotNull('convenio_id')->count();
    $particulares = $totalClientes - $conConvenio;
@endphp
<div class="container-fluid px-0">
    <!-- Hero Banner Corporativo de Padrón de Clientes y Convenios -->
    <div class="p-4 mb-4 rounded-4 text-white position-relative overflow-hidden"
         style="background: linear-gradient(125deg, #0F172A 0%, #1E3A8A 55%, #059669 100%); box-shadow: 0 14px 32px -8px rgba(15, 23, 42, 0.35);">
        <div class="row align-items-center g-3">
            <div class="col-lg-8">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="badge bg-warning text-dark fw-bold px-3 py-1 rounded-pill">
                        <i class="bi bi-person-vcard-fill me-1"></i>PADRÓN DE PACIENTES Y CONVENIOS DE SALUD
                    </span>
                    <span class="badge text-white px-3 py-1 rounded-pill border border-white border-opacity-25" style="background: rgba(255, 255, 255, 0.14);">
                        <i class="bi bi-lightning-charge-fill text-warning me-1"></i>Sincronizado con Switch RUT Caja POS
                    </span>
                </div>
                <h2 class="fw-extrabold mb-1">Registro Maestro de Clientes y Beneficiarios</h2>
                <p class="mb-0 text-white-50 small">
                    Inscripción validada con algoritmo Módulo 11 de RUT chileno y activación inmediata de descuentos por convenio (Isapres, FONASA, Municipalidades y Adulto Mayor) en terminales de venta.
                </p>
            </div>
            <div class="col-lg-4 text-lg-end">
                <div class="d-flex flex-wrap justify-content-lg-end gap-2">
                    <a href="{{ route('clientes.exportar-excel') }}" class="btn btn-excel-pro rounded-pill px-4 py-2">
                        <i class="bi bi-file-earmark-excel-fill me-1"></i>Exportar Padrón Excel (.xlsx)
                    </a>
                </div>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 shadow-sm d-flex align-items-center gap-2 rounded-4 mb-4">
            <i class="bi bi-check-circle-fill fs-5"></i>
            <span class="fw-semibold">{{ session('success') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger border-0 shadow-sm rounded-4 mb-4">
            <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Revisa los datos ingresados:</div>
            <ul class="mb-0 small">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- 3 Tarjetas KPI del Padrón -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-bold text-uppercase" style="font-size: 0.72rem;">Total Clientes Registrados</div>
                        <h3 class="fw-extrabold font-mono text-dark mb-0 mt-1">{{ number_format($totalClientes, 0, ',', '.') }}</h3>
                        <div class="small text-muted mt-1">Padrón histórico validado por RUT</div>
                    </div>
                    <div class="kpi-icon bg-primary-subtle text-primary">
                        <i class="bi bi-people-fill"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-bold text-uppercase" style="font-size: 0.72rem;">Afiliados con Convenio Activo</div>
                        <h3 class="fw-extrabold font-mono text-success mb-0 mt-1">{{ number_format($conConvenio, 0, ',', '.') }}</h3>
                        <div class="small text-success fw-semibold mt-1">Bonificación automática en POS</div>
                    </div>
                    <div class="kpi-icon bg-success-subtle text-success">
                        <i class="bi bi-heart-pulse-fill"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="kpi-card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-bold text-uppercase" style="font-size: 0.72rem;">Clientes Tarifa Particular</div>
                        <h3 class="fw-extrabold font-mono text-secondary mb-0 mt-1">{{ number_format($particulares, 0, ',', '.') }}</h3>
                        <div class="small text-muted mt-1">Elegibles para promos FEFO y 2×1</div>
                    </div>
                    <div class="kpi-icon bg-secondary-subtle text-secondary">
                        <i class="bi bi-person-badge-fill"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Formulario Registrar Cliente -->
        <div class="col-lg-4">
            <div class="card-pro h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-person-plus-fill text-success me-2"></i>Inscribir Nuevo Paciente / Cliente</span>
                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">Módulo 11</span>
                </div>
                <div class="card-body p-4">
                    <form action="{{ route('clientes.store') }}" method="POST">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-secondary">RUT del Cliente *</label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-dark text-white"><i class="bi bi-person-vcard"></i></span>
                                <input type="text" name="rut" value="{{ old('rut') }}" class="form-control font-mono fw-bold" placeholder="Ej. 18.450.123-K" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-secondary">Nombre Completo *</label>
                            <input type="text" name="nombre_completo" value="{{ old('nombre_completo') }}" class="form-control form-control-sm fw-semibold" placeholder="Ej. Patricia Soto Vega" required>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-bold text-secondary">Teléfono Móvil</label>
                                <input type="text" name="telefono" value="{{ old('telefono') }}" class="form-control form-control-sm" placeholder="+56 9 ...">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold text-secondary">Correo Electrónico</label>
                                <input type="email" name="email" value="{{ old('email') }}" class="form-control form-control-sm" placeholder="paciente@correo.cl">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-secondary">Dirección / Comuna</label>
                            <input type="text" name="direccion" value="{{ old('direccion') }}" class="form-control form-control-sm" placeholder="Av. Providencia 1450, Santiago">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-secondary">Convenio de Salud Asociado</label>
                            <select name="convenio_id" class="form-select form-select-sm fw-semibold">
                                <option value="">-- Cliente Particular (Sin convenio) --</option>
                                @foreach($convenios as $conv)
                                    <option value="{{ $conv->id }}" {{ old('convenio_id') == $conv->id ? 'selected' : '' }}>
                                        {{ $conv->nombre }} (-{{ number_format($conv->porcentaje_descuento, 0) }}% Dcto.)
                                    </option>
                                @endforeach
                            </select>
                            <div class="form-text" style="font-size: 0.74rem;">
                                <i class="bi bi-check2-circle text-success me-1"></i>Al asignar convenio, su RUT aplicará descuento automático en Caja POS.
                            </div>
                        </div>
                        <div class="mb-4">
                            <label class="form-label small fw-bold text-secondary">Notas Clínicas / Observaciones</label>
                            <input type="text" name="observaciones" value="{{ old('observaciones') }}" class="form-control form-control-sm" placeholder="Ej. Tratamiento crónico HTA, adulto mayor...">
                        </div>
                        <button type="submit" class="btn btn-verde-medico w-100 py-2.5 rounded-3 fw-bold">
                            <i class="bi bi-check2-circle me-1"></i>Guardar en Padrón Oficial
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Tabla de Clientes Registrados -->
        <div class="col-lg-8">
            <div class="card-pro h-100">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-journal-medical text-primary"></i>
                        <span>Directorio Activo de Clientes y Beneficiarios</span>
                        <span class="badge bg-dark rounded-pill font-mono">{{ $totalClientes }}</span>
                    </div>
                    <form method="GET" action="{{ route('clientes.index') }}" class="d-flex flex-wrap gap-2">
                        <div class="input-group input-group-sm" style="min-width: 240px;">
                            <span class="input-group-text bg-light"><i class="bi bi-search text-secondary"></i></span>
                            <input type="text" id="inputFiltroRapidoClientes" name="q" value="{{ $q }}" class="form-control" placeholder="Filtrar por RUT, nombre, convenio...">
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm fw-bold px-3">Buscar</button>
                        @if($q !== '')
                            <a href="{{ route('clientes.index') }}" class="btn btn-outline-secondary btn-sm">Limpiar</a>
                        @endif
                    </form>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle" id="tablaPadronClientes">
                            <thead>
                                <tr>
                                    <th class="ps-3">Paciente / Cliente</th>
                                    <th>RUT Validado</th>
                                    <th>Contacto Directo</th>
                                    <th class="pe-3">Cobertura / Convenio</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($clientes as $cli)
                                    @php
                                        $partes = preg_split('/\s+/', trim($cli->nombre_completo)) ?: [];
                                        $iniciales = mb_strtoupper(mb_substr($partes[0] ?? 'C', 0, 1) . mb_substr($partes[1] ?? '', 0, 1));
                                        $tieneConv = $cli->convenio !== null;
                                    @endphp
                                    <tr class="fila-cliente-padron">
                                        <td class="ps-3 py-2.5">
                                            <div class="d-flex align-items-center gap-2.5">
                                                <div class="avatar-initials {{ $tieneConv ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle' }} me-2">
                                                    {{ $iniciales }}
                                                </div>
                                                <div>
                                                    <div class="fw-bold text-dark">{{ $cli->nombre_completo }}</div>
                                                    <div class="text-muted" style="font-size: 0.76rem;">
                                                        <i class="bi bi-geo-alt me-1"></i>{{ $cli->direccion ?: 'Dirección no informada' }}
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark border font-mono fw-bold px-2.5 py-1.5">
                                                {{ \App\Models\Cliente::formatearRut($cli->rut) }}
                                            </span>
                                        </td>
                                        <td class="small">
                                            <div class="d-flex align-items-center gap-1.5 text-nowrap fw-semibold text-secondary">
                                                <i class="bi bi-telephone-fill text-success me-1" style="font-size: 0.72rem;"></i>
                                                <span>{{ $cli->telefono ?: '—' }}</span>
                                            </div>
                                            <div class="d-flex align-items-center gap-1.5 text-muted text-nowrap" style="font-size: 0.76rem;">
                                                <i class="bi bi-envelope me-1"></i>
                                                <span>{{ $cli->email ?: 'Sin correo' }}</span>
                                            </div>
                                        </td>
                                        <td class="pe-3">
                                            @if($cli->convenio)
                                                <span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1 fw-bold">
                                                    <i class="bi bi-patch-check-fill me-1"></i>{{ $cli->convenio->nombre }}
                                                    (-{{ number_format($cli->convenio->porcentaje_descuento, 0) }}%)
                                                </span>
                                            @else
                                                <span class="badge bg-secondary-subtle text-secondary border px-2.5 py-1">
                                                    Tarifa Particular
                                                </span>
                                            @endif
                                            @if($cli->observaciones)
                                                <div class="text-muted mt-1" style="font-size: 0.74rem;">
                                                    <i class="bi bi-info-circle me-1"></i>{{ $cli->observaciones }}
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center text-muted py-5">
                                            <i class="bi bi-people fs-2 d-block mb-2 opacity-50"></i>
                                            No se encontraron clientes registrados para el criterio consultado.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const inp = document.getElementById('inputFiltroRapidoClientes');
    const filas = document.querySelectorAll('.fila-cliente-padron');
    if (!inp || !filas.length) return;
    inp.addEventListener('input', function () {
        const term = this.value.trim().toLowerCase();
        filas.forEach(tr => {
            tr.style.display = term === '' || tr.textContent.toLowerCase().includes(term) ? '' : 'none';
        });
    });
})();
</script>
@endpush
