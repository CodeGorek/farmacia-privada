<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\AusenciaReemplazo;
use App\Models\AuditoriaSistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin()
    {
        $usuariosDemo = User::orderBy('id')->get();
        return view('auth.login', compact('usuariosDemo'));
    }

    public function login(Request $request)
    {
        $request->validate([
            'identificador' => 'required|email',
            'password' => 'required|string',
        ], [
            'identificador.email' => 'Ingresa un correo electrónico institucional válido.',
        ]);

        $identificador = strtolower(trim($request->identificador));

        $user = User::where('email', $identificador)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            AuditoriaSistema::registrar(
                'LOGIN_FALLIDO',
                'Seguridad / Autenticación',
                "Intento de inicio de sesión FALLIDO para correo: \"{$identificador}\"" . ($user ? " (Cuenta existente: {$user->name}, contraseña incorrecta)" : ' (Cuenta inexistente)'),
                $user
            );
            return back()->withErrors([
                'identificador' => 'Credenciales inválidas. Verifica tu correo electrónico y contraseña.',
            ])->withInput();
        }

        if (!$user->activo) {
            AuditoriaSistema::registrar(
                'LOGIN_BLOQUEADO',
                'Seguridad / Autenticación',
                "Intento de acceso con cuenta DESHABILITADA: {$user->name} ({$user->email}).",
                $user
            );
            return back()->withErrors([
                'identificador' => "La cuenta de {$user->name} se encuentra DESHABILITADA por el Administrador.",
            ])->withInput();
        }

        // Verificar si tiene licencia médica vigente hoy
        $licenciaActiva = AusenciaReemplazo::with('reemplazante')
            ->where('user_id', $user->id)
            ->where('estado', 'VIGENTE')
            ->whereDate('fecha_inicio', '<=', today())
            ->whereDate('fecha_fin', '>=', today())
            ->first();

        if ($licenciaActiva && $licenciaActiva->tipo === 'LICENCIA_MEDICA') {
            $reemp = $licenciaActiva->reemplazante ? $licenciaActiva->reemplazante->name : 'Sin asignar';
            return back()->withErrors([
                'identificador' => "Acceso bloqueado por normativa laboral: {$user->name} registra Licencia Médica vigente hasta el " . $licenciaActiva->fecha_fin->format('d/m/Y') . ". Reemplazo activo: {$reemp}.",
            ])->withInput();
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        AuditoriaSistema::registrar(
            'LOGIN',
            'Autenticación',
            "Inicio de sesión exitoso de {$user->name} ({$user->rol_nombre}).",
            $user
        );

        return match ($user->rol) {
            'qf' => redirect()->route('visacion.index')->with('success', "Bienvenido(a) D.T. {$user->name} (Químico Farmacéutico)."),
            'bodeguero' => redirect()->route('bodega.index')->with('success', "Bienvenido(a) {$user->name} (Encargado de Bodega FEFO)."),
            'superadmin' => redirect()->route('admin.personal.index')->with('success', "Bienvenido(a) {$user->name} (Super Administrador)."),
            'admin' => redirect()->route('admin.personal.index')->with('success', "Bienvenido(a) {$user->name} (Administrador General)."),
            default => redirect()->route('pos.index')->with('success', "Turno iniciado en Caja POS: {$user->name}."),
        };
    }

    /**
     * Cambio rápido de usuario en 1 clic desde la barra superior para facilitar las pruebas de roles (Vendedor <-> QF <-> Admin)
     */
    public function quickSwitch(User $user)
    {
        if (!$user->activo) {
            return back()->with('webpay_error', "No se puede cambiar a {$user->name}: la cuenta está deshabilitada.");
        }

        Auth::login($user);

        return match ($user->rol) {
            'qf' => redirect()->route('visacion.index'),
            'bodeguero' => redirect()->route('bodega.index'),
            'admin', 'superadmin' => redirect()->route('admin.personal.index'),
            default => redirect()->route('pos.index'),
        };
    }

    public function logout(Request $request)
    {
        if (auth()->check()) {
            $u = auth()->user();
            AuditoriaSistema::registrar('LOGOUT', 'Autenticación', "Cierre de sesión de {$u->name}.", $u);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Autoservicio seguro: permite a cualquier funcionario cambiar su propia contraseña verificando su clave actual.
     */
    public function cambiarMiPassword(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            return redirect()->route('login');
        }

        $validated = $request->validate([
            'password_actual' => ['required', 'string'],
            'nueva_password' => ['required', 'string', 'max:64', 'confirmed', Password::min(10)->mixedCase()->numbers()->symbols()],
        ], [
            'nueva_password.confirmed' => 'La confirmación de la nueva contraseña no coincide.',
            'nueva_password.min' => 'La nueva contraseña debe tener al menos 10 caracteres.',
            'nueva_password.mixed' => 'Debe incluir letras mayúsculas y minúsculas.',
            'nueva_password.numbers' => 'Debe incluir al menos un número.',
            'nueva_password.symbols' => 'Debe incluir al menos un símbolo (ej. !@#$%).',
        ]);

        if (!Hash::check($validated['password_actual'], $user->password)) {
            AuditoriaSistema::registrar(
                'LOGIN_FALLIDO',
                'Mi Perfil / Clave',
                "Intento fallido de cambio de contraseña propia para {$user->name} (clave actual incorrecta).",
                $user
            );
            return back()->with('webpay_error', 'La contraseña actual ingresada es incorrecta.');
        }

        $user->password = Hash::make($validated['nueva_password']);
        $user->save();
        $request->session()->regenerate();

        AuditoriaSistema::registrar(
            'CAMBIO_PASSWORD_PROPIO',
            'Mi Perfil / Seguridad',
            "El funcionario {$user->name} actualizó su contraseña personal cumpliendo política OWASP.",
            $user
        );

        return back()->with('success', 'Tu contraseña ha sido actualizada exitosamente bajo política de seguridad OWASP.');
    }
}
