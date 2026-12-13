<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\TurnoPersonal;
use App\Models\AusenciaReemplazo;
use App\Models\AuditoriaSistema;
use App\Support\ExcelWorkbookBuilder;
use App\Support\RutChileno;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AdminPersonalController extends Controller
{
    /**
     * Verifica que únicamente cuentas 'admin' o 'superadmin' puedan acceder al módulo de administración.
     */
    private function verificarSoloAdmin()
    {
        $user = auth()->user();
        if (!$user) {
            return redirect()->route('login')->withErrors([
                'identificador' => 'Inicia sesión con una cuenta de Administrador o Super Administrador.',
            ]);
        }

        if (!$user->isAdminOrSuper()) {
            $rutaDestino = match ($user->rol) {
                'qf' => 'visacion.index',
                'bodeguero' => 'bodega.index',
                default => 'pos.index',
            };
            return redirect()->route($rutaDestino)->with(
                'rbac_warning',
                "Acceso Restringido (Rol actual: {$user->rol_nombre}): Únicamente el Administrador General o Super Administrador tiene permisos para gestionar personal, turnos, licencias y auditoría."
            );
        }

        return null;
    }

    public function index(Request $request)
    {
        if ($redirect = $this->verificarSoloAdmin()) {
            return $redirect;
        }

        $seccion = $request->query('seccion', 'cuentas');
        if (!in_array($seccion, ['cuentas', 'turnos', 'licencias', 'auditoria'], true)) {
            $seccion = 'cuentas';
        }

        $usuarios = User::with(['turnos', 'ausencias.reemplazante'])
            ->orderByRaw("CASE rol WHEN 'superadmin' THEN 1 WHEN 'admin' THEN 2 WHEN 'qf' THEN 3 WHEN 'vendedor' THEN 4 ELSE 5 END")
            ->orderBy('name')
            ->get();

        $turnos = TurnoPersonal::with('user')->orderBy('fecha_inicio', 'desc')->get();
        $ausencias = AusenciaReemplazo::with(['titular', 'reemplazante'])->orderBy('fecha_inicio', 'desc')->get();

        $auditoriaQuery = AuditoriaSistema::latest();
        if ($qAudit = trim((string) $request->query('q_auditoria', ''))) {
            $auditoriaQuery->where(function ($q) use ($qAudit) {
                $q->where('usuario_nombre', 'like', "%{$qAudit}%")
                    ->orWhere('accion', 'like', "%{$qAudit}%")
                    ->orWhere('modulo', 'like', "%{$qAudit}%")
                    ->orWhere('detalle', 'like', "%{$qAudit}%")
                    ->orWhere('ip', 'like', "%{$qAudit}%")
                    ->orWhere('navegador', 'like', "%{$qAudit}%")
                    ->orWhere('sistema_operativo', 'like', "%{$qAudit}%");
            });
        }
        $auditorias = $auditoriaQuery->take(100)->get();

        return view('admin.personal', compact('seccion', 'usuarios', 'turnos', 'ausencias', 'auditorias'));
    }

    /**
     * Endpoint JSON en tiempo real para la bitácora de Auditoría del Sistema
     */
    public function auditoriaJson(Request $request)
    {
        $user = auth()->user();
        if (!$user || !$user->isAdminOrSuper()) {
            return response()->json(['status' => 'forbidden'], 403);
        }

        $query = AuditoriaSistema::latest('id');
        if ($qAudit = trim((string) $request->query('q_auditoria', ''))) {
            $query->where(function ($q) use ($qAudit) {
                $q->where('usuario_nombre', 'like', "%{$qAudit}%")
                    ->orWhere('accion', 'like', "%{$qAudit}%")
                    ->orWhere('modulo', 'like', "%{$qAudit}%")
                    ->orWhere('detalle', 'like', "%{$qAudit}%")
                    ->orWhere('ip', 'like', "%{$qAudit}%")
                    ->orWhere('navegador', 'like', "%{$qAudit}%")
                    ->orWhere('sistema_operativo', 'like', "%{$qAudit}%");
            });
        }

        $rows = $query->take(100)->get()->map(fn($a) => [
            'id' => $a->id,
            'fecha' => $a->created_at ? $a->created_at->format('d/m/Y H:i:s') : '',
            'usuario_nombre' => $a->usuario_nombre,
            'usuario_rol' => strtoupper($a->usuario_rol ?? 'N/A'),
            'accion' => $a->accion,
            'modulo' => $a->modulo,
            'detalle' => $a->detalle,
            'ip' => $a->ip,
            'navegador' => $a->navegador,
            'sistema_operativo' => $a->sistema_operativo,
            'dispositivo' => $a->tipo_dispositivo,
        ]);

        return response()->json([
            'status' => 'ok',
            'hora_servidor' => now()->format('d/m/Y H:i:s'),
            'count' => $rows->count(),
            'auditorias' => $rows,
        ]);
    }

    public function storeUsuario(Request $request)
    {
        if ($redirect = $this->verificarSoloAdmin()) {
            return $redirect;
        }

        $actor = auth()->user();
        $rolesPermitidos = $actor->isSuperAdmin()
            ? 'vendedor,qf,bodeguero,admin,superadmin'
            : 'vendedor,qf,bodeguero';

        $validated = $request->validate([
            'rut' => ['required', 'string', 'max:20', 'unique:users,rut', function ($attr, $val, $fail) {
                if (!RutChileno::esValido($val)) {
                    $fail('El RUT ingresado no es válido según algoritmo chileno Módulo 11.');
                }
            }],
            'name' => 'required|string|max:150',
            'email' => 'required|email|max:150|unique:users,email',
            'rol' => "required|in:{$rolesPermitidos}",
            'registro_isp' => 'nullable|string|max:40',
            'telefono' => 'nullable|string|max:30',
            'horario_habitual' => 'required|string|max:100',
            'password' => ['required', 'string', Password::min(10)->mixedCase()->numbers()->symbols()],
        ], [
            'password.min' => 'La contraseña debe tener al menos 10 caracteres.',
            'password.mixed' => 'La contraseña debe incluir letras mayúsculas y minúsculas.',
            'password.numbers' => 'La contraseña debe incluir al menos un número.',
            'password.symbols' => 'La contraseña debe incluir al menos un símbolo (ej. !@#$%).',
        ]);

        $nuevo = User::create([
            'rut' => $validated['rut'],
            'name' => $validated['name'],
            'email' => $validated['email'],
            'rol' => $validated['rol'],
            'registro_isp' => $validated['registro_isp'] ?? null,
            'telefono' => $validated['telefono'] ?? null,
            'horario_habitual' => $validated['horario_habitual'],
            'activo' => true,
            'password' => Hash::make($validated['password']),
        ]);

        AuditoriaSistema::registrar(
            'CREAR_USUARIO',
            'Administración Personal',
            "Creó la cuenta {$nuevo->name} ({$nuevo->email}) con rol {$nuevo->rol_nombre}."
        );

        return redirect()->route('admin.personal.index', ['seccion' => 'cuentas'])
            ->with('success', "Cuenta creada exitosamente para {$validated['name']} ({$nuevo->rol_nombre}).");
    }

    public function toggleEstadoUsuario(User $user)
    {
        if ($redirect = $this->verificarSoloAdmin()) {
            return $redirect;
        }

        $actor = auth()->user();

        if ($user->id === $actor->id) {
            return redirect()->route('admin.personal.index', ['seccion' => 'cuentas'])
                ->with('rbac_warning', 'No puedes deshabilitar tu propia cuenta activa.');
        }

        if ($user->isAdminOrSuper() && !$actor->isSuperAdmin()) {
            return redirect()->route('admin.personal.index', ['seccion' => 'cuentas'])
                ->with('rbac_warning', 'Solo el Super Administrador puede habilitar o deshabilitar cuentas de Administradores.');
        }

        $user->activo = !$user->activo;
        $user->save();

        $estadoTxt = $user->activo ? 'HABILITADA' : 'DESHABILITADA';
        AuditoriaSistema::registrar(
            'CAMBIO_ESTADO_USUARIO',
            'Administración Personal',
            "Cuenta {$user->name} ({$user->email}) fue marcada como {$estadoTxt}."
        );

        return redirect()->route('admin.personal.index', ['seccion' => 'cuentas'])
            ->with('success', "La cuenta de {$user->name} ha sido {$estadoTxt}.");
    }

    public function resetPasswordUsuario(Request $request, User $user)
    {
        if ($redirect = $this->verificarSoloAdmin()) {
            return $redirect;
        }

        $actor = auth()->user();

        if ($user->isAdminOrSuper() && !$actor->isSuperAdmin() && $user->id !== $actor->id) {
            return redirect()->route('admin.personal.index', ['seccion' => 'cuentas'])
                ->with('rbac_warning', 'Solo el Super Administrador puede restablecer contraseñas de otros Administradores.');
        }

        $validated = $request->validate([
            'nueva_password' => ['required', 'string', 'max:64', Password::min(10)->mixedCase()->numbers()->symbols()],
        ], [
            'nueva_password.min' => 'La nueva contraseña debe tener al menos 10 caracteres.',
            'nueva_password.mixed' => 'La nueva contraseña debe incluir letras mayúsculas y minúsculas.',
            'nueva_password.numbers' => 'La nueva contraseña debe incluir al menos un número.',
            'nueva_password.symbols' => 'La nueva contraseña debe incluir al menos un símbolo (ej. !@#$%).',
        ]);

        $user->password = Hash::make($validated['nueva_password']);
        $user->save();

        AuditoriaSistema::registrar(
            'RESTABLECER_PASSWORD',
            'Administración Personal',
            "Restableció la contraseña de la cuenta {$user->name} ({$user->email})."
        );

        return redirect()->route('admin.personal.index', ['seccion' => 'cuentas'])
            ->with('success', "Contraseña restablecida correctamente para {$user->name}.");
    }

    public function storeTurno(Request $request)
    {
        if ($redirect = $this->verificarSoloAdmin()) {
            return $redirect;
        }

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'tipo_turno' => 'required|string|max:40',
            'numero_caja' => 'required|integer|in:1,2,3,4',
            'fecha_inicio' => 'required|date',
            'fecha_fin' => 'required|date|after_or_equal:fecha_inicio',
            'hora_entrada' => 'required|string|max:10',
            'hora_salida' => 'required|string|max:10',
            'observaciones' => 'nullable|string|max:200',
        ]);

        $validated['es_nocturno'] = $validated['tipo_turno'] === 'NOCTURNO_GUARDIA' || $request->boolean('es_nocturno');

        $turno = TurnoPersonal::create($validated);
        $emp = User::find($validated['user_id']);

        AuditoriaSistema::registrar(
            'ASIGNAR_TURNO',
            'Turnos y Guardias',
            "Asignó turno {$validated['tipo_turno']} en Caja #{$validated['numero_caja']} ({$validated['fecha_inicio']} al {$validated['fecha_fin']}) a " . ($emp->name ?? 'Funcionario') . "."
        );

        return redirect()->route('admin.personal.index', ['seccion' => 'turnos'])
            ->with('success', "Turno asignado correctamente en Caja #{$validated['numero_caja']}.");
    }

    public function storeAusenciaReemplazo(Request $request)
    {
        if ($redirect = $this->verificarSoloAdmin()) {
            return $redirect;
        }

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'reemplazante_id' => 'nullable|exists:users,id|different:user_id',
            'tipo' => 'required|in:LICENCIA_MEDICA,DIA_LIBRE,VACACIONES,PERMISO_ADMINISTRATIVO',
            'fecha_inicio' => 'required|date',
            'fecha_fin' => 'required|date|after_or_equal:fecha_inicio',
            'motivo_folio' => 'nullable|string|max:150',
        ]);

        $validated['estado'] = 'VIGENTE';

        AusenciaReemplazo::create($validated);
        $emp = User::find($validated['user_id']);

        AuditoriaSistema::registrar(
            'REGISTRAR_AUSENCIA',
            'Licencias y Reemplazos',
            "Registró {$validated['tipo']} ({$validated['fecha_inicio']} al {$validated['fecha_fin']}) para " . ($emp->name ?? 'Funcionario') . "."
        );

        return redirect()->route('admin.personal.index', ['seccion' => 'licencias'])
            ->with('success', 'Ausencia / Licencia y asignación de reemplazo registrados con éxito.');
    }

    /**
     * Exportar Libro Corporativo RRHH, Turnos, Licencias y Auditoría SOC en Excel (.xlsx)
     */
    public function exportarExcel()
    {
        if ($redirect = $this->verificarSoloAdmin()) {
            return $redirect;
        }

        $usuarios = User::orderBy('rol')->orderBy('name')->get();
        $turnos = TurnoPersonal::with('user')->orderBy('fecha_inicio', 'desc')->get();
        $ausencias = AusenciaReemplazo::with(['titular', 'reemplazante'])->orderBy('fecha_inicio', 'desc')->get();
        $auditorias = AuditoriaSistema::latest('id')->take(250)->get();

        AuditoriaSistema::registrar(
            'EXPORTAR_EXCEL',
            'Administración / SOC',
            'Exportó libro corporativo de RRHH, Turnos, Licencias y Auditoría SOC en Excel (.xlsx).'
        );

        $wb = new ExcelWorkbookBuilder('RRHH, Turnos y Auditoría SOC — PharmaCore ERP');

        // Hoja 1: Nómina de Personal
        $userRows = [];
        foreach ($usuarios as $u) {
            $rolBadge = match ($u->rol) {
                'superadmin' => ExcelWorkbookBuilder::badge('SUPER ADMIN', 'danger'),
                'admin'      => ExcelWorkbookBuilder::badge('ADMINISTRADOR', 'warning'),
                'qf'         => ExcelWorkbookBuilder::badge('Q.F. DIRECTOR TÉCNICO', 'success'),
                'bodeguero'  => ExcelWorkbookBuilder::badge('BODEGUERO FEFO', 'info'),
                default      => ExcelWorkbookBuilder::badge('VENDEDOR POS', 'info'),
            };
            $userRows[] = [
                ExcelWorkbookBuilder::code($u->rut ?: '—'),
                ['value' => $u->name, 'type' => 'bold'],
                $u->email,
                $rolBadge,
                ExcelWorkbookBuilder::code($u->registro_isp ?: 'N/A'),
                $u->telefono ?: '—',
                $u->jornada_laboral ?: 'Jornada Completa',
                $u->activo ? ExcelWorkbookBuilder::badge('ACTIVO', 'success') : ExcelWorkbookBuilder::badge('SUSPENDIDO', 'danger'),
            ];
        }

        $wb->addCorporateSheet('1. Nomina Personal', [
            'title'    => 'NÓMINA OFICIAL DE PERSONAL FARMACÉUTICO Y CONTROL DE ACCESOS RBAC',
            'subtitle' => 'Dotación DS 466 MINSAL • Registros Individuales ISP / SIS • Segregación de Roles y Estado de Cuentas',
            'kpis'     => [
                ['label' => 'Dotación Total', 'value' => $usuarios->count(), 'type' => 'integer'],
                ['label' => 'Cuentas Activas', 'value' => $usuarios->where('activo', true)->count(), 'type' => 'integer'],
                ['label' => 'Turnos Programados', 'value' => $turnos->count(), 'type' => 'integer'],
                ['label' => 'Eventos Auditados SOC', 'value' => $auditorias->count(), 'type' => 'integer'],
            ],
            'tables'   => [
                [
                    'headers' => [
                        ['label' => 'RUT Funcionario', 'align' => 'center'],
                        'Nombre Completo',
                        'Correo Institucional',
                        ['label' => 'Rol RBAC', 'align' => 'center'],
                        ['label' => 'Registro ISP / SIS', 'align' => 'center'],
                        'Teléfono',
                        'Jornada Asignada',
                        ['label' => 'Estado Cuenta', 'align' => 'center'],
                    ],
                    'rows'    => $userRows,
                ],
            ],
        ]);

        // Hoja 2: Turnos y Guardias
        $turnoRows = [];
        foreach ($turnos as $t) {
            $turnoRows[] = [
                ['value' => $t->user->name ?? 'Funcionario', 'type' => 'bold'],
                ExcelWorkbookBuilder::code(strtoupper($t->user->rol ?? '')),
                ExcelWorkbookBuilder::badge(str_replace('_', ' ', $t->tipo_turno), $t->es_guardia_nocturna ? 'warning' : 'info'),
                ExcelWorkbookBuilder::code('CAJA #' . ($t->numero_caja ?? 1)),
                ExcelWorkbookBuilder::code((string) $t->fecha_inicio),
                ExcelWorkbookBuilder::code((string) $t->fecha_fin),
                ExcelWorkbookBuilder::code($t->hora_entrada . ' - ' . $t->hora_salida),
                $t->es_guardia_nocturna ? ExcelWorkbookBuilder::badge('GUARDIA SEREMI 24H', 'warning') : ExcelWorkbookBuilder::badge('TURNO REGULAR', 'success'),
                $t->observaciones ?: '—',
            ];
        }

        $wb->addCorporateSheet('2. Turnos y Guardias', [
            'title'    => 'PLANIFICACIÓN DE TURNOS ROTATIVOS, CAJAS POS Y GUARDIAS SEREMI 24/7',
            'subtitle' => 'Asignación de Terminales de Caja #1 a #4 y Cobertura de Dirección Técnica Q.F.',
            'tables'   => [
                [
                    'headers' => [
                        'Funcionario',
                        ['label' => 'Rol', 'align' => 'center'],
                        ['label' => 'Modalidad Turno', 'align' => 'center'],
                        ['label' => 'Caja Asignada', 'align' => 'center'],
                        ['label' => 'Fecha Inicio', 'align' => 'center'],
                        ['label' => 'Fecha Término', 'align' => 'center'],
                        ['label' => 'Horario', 'align' => 'center'],
                        ['label' => 'Régimen Guardia', 'align' => 'center'],
                        'Observaciones',
                    ],
                    'rows'    => $turnoRows,
                ],
            ],
        ]);

        // Hoja 3: Licencias y Reemplazos
        $ausRows = [];
        foreach ($ausencias as $a) {
            $ausRows[] = [
                ['value' => $a->titular->name ?? 'Titular', 'type' => 'bold'],
                ExcelWorkbookBuilder::badge(str_replace('_', ' ', $a->tipo), 'warning'),
                ExcelWorkbookBuilder::code((string) $a->fecha_inicio),
                ExcelWorkbookBuilder::code((string) $a->fecha_fin),
                $a->reemplazante->name ?? 'Sin reemplazo asignado',
                $a->motivo_folio ?: '—',
                ExcelWorkbookBuilder::badge($a->estado ?: 'VIGENTE', 'success'),
            ];
        }

        $wb->addCorporateSheet('3. Licencias y Reemplazos', [
            'title'    => 'CONTROL DE LICENCIAS MÉDICAS, VACACIONES Y CONTINUIDAD OPERATIVA',
            'subtitle' => 'Trazabilidad de Subrogancia Sanitaria y Reemplazos de Personal',
            'tables'   => [
                [
                    'headers' => [
                        'Funcionario Titular',
                        ['label' => 'Tipo Ausencia', 'align' => 'center'],
                        ['label' => 'Desde', 'align' => 'center'],
                        ['label' => 'Hasta', 'align' => 'center'],
                        'Reemplazante Designado',
                        'Folio Licencia / Motivo',
                        ['label' => 'Estado', 'align' => 'center'],
                    ],
                    'rows'    => $ausRows,
                ],
            ],
        ]);

        // Hoja 4: Bitácora de Auditoría SOC
        $audRows = [];
        foreach ($auditorias as $ev) {
            $esRiesgo = in_array($ev->accion, ['LOGIN_FALLIDO', 'LOGIN_BLOQUEADO', 'URL_ALTERADA_404', 'ACCESO_DENEGADO_RBAC'], true);
            $audRows[] = [
                ExcelWorkbookBuilder::code($ev->created_at ? $ev->created_at->format('d/m/Y H:i:s') : ''),
                $ev->usuario_nombre ?: 'Anónimo',
                ExcelWorkbookBuilder::code(strtoupper($ev->usuario_rol ?? 'N/A')),
                ExcelWorkbookBuilder::badge($ev->accion, $esRiesgo ? 'danger' : 'info'),
                $ev->modulo,
                $ev->detalle,
                ExcelWorkbookBuilder::code($ev->ip ?: '127.0.0.1'),
                trim(($ev->tipo_dispositivo ?? '') . ' / ' . ($ev->navegador ?? '') . ' / ' . ($ev->sistema_operativo ?? ''), ' /'),
            ];
        }

        $wb->addCorporateSheet('4. Auditoria y SOC', [
            'title'    => 'BITÁCORA FORENSE INMUTABLE DE AUDITORÍA Y SEGURIDAD SOC (OWASP)',
            'subtitle' => 'Registro de Accesos, Operaciones Críticas, Bloqueos Anti-IDOR y Telemetría de Dispositivos',
            'tables'   => [
                [
                    'headers' => [
                        ['label' => 'Fecha / Hora Exacta', 'align' => 'center'],
                        'Usuario',
                        ['label' => 'Rol', 'align' => 'center'],
                        ['label' => 'Evento / Acción', 'align' => 'center'],
                        'Módulo',
                        'Detalle Técnico del Evento',
                        ['label' => 'Dirección IP', 'align' => 'center'],
                        'Huella de Dispositivo / Navegador / SO',
                    ],
                    'rows'    => $audRows,
                ],
            ],
        ]);

        return $wb->download('RRHH_Turnos_Auditoria_SOC_' . now()->format('Ymd_His') . '.xlsx');
    }
}
