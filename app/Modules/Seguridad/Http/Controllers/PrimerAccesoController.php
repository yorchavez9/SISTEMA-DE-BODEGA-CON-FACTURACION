<?php

namespace App\Modules\Seguridad\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Seguridad\Actions\GuardarUsuario;
use App\Modules\Seguridad\Actions\SincronizarPermisos;
use App\Modules\Seguridad\Enums\RolBase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

/**
 * El registro existe una sola vez: cuando el sistema todavía no tiene ningún
 * usuario. Quien se registra es el administrador principal; desde ahí, las
 * cuentas las crea un administrador en Usuarios.
 */
class PrimerAccesoController extends Controller
{
    use PasswordValidationRules, ProfileValidationRules;

    public function create(): Response|RedirectResponse
    {
        if (User::query()->exists()) {
            return to_route('login');
        }

        return Inertia::render('auth/registro', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            // Lo mismo que exige Password::defaults(), dicho antes de escribir.
            'requisitos' => app()->isProduction()
                ? '12 caracteres o más, con mayúsculas, minúsculas, números y símbolos.'
                : '8 caracteres o más.',
        ]);
    }

    public function store(Request $request, SincronizarPermisos $sincronizar, GuardarUsuario $guardar): RedirectResponse
    {
        abort_if(User::query()->exists(), 403, 'El sistema ya tiene un administrador. Pídele una cuenta.');

        $request->merge(['email' => Str::lower($request->string('email')->trim()->toString())]);
        $datos = $request->validate([...$this->profileRules(), 'password' => $this->passwordRules()]);

        $sincronizar->ejecutar();

        $usuario = DB::transaction(function () use ($guardar, $datos): User {
            // GuardarUsuario bloquea este rol al crear: dos registros a la vez
            // quedan en fila y el segundo encuentra al primero ya creado.
            Role::query()->where('name', RolBase::Administrador->value)->lockForUpdate()->first();
            abort_if(User::query()->exists(), 403, 'El sistema ya tiene un administrador. Pídele una cuenta.');

            return $guardar->ejecutar(null, [
                'name' => $datos['name'],
                'email' => $datos['email'],
                'password' => $datos['password'],
                'rol' => RolBase::Administrador->value,
                'activo' => true,
                'sucursales' => [],
            ]);
        });

        Auth::login($usuario);
        $request->session()->regenerate();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Bienvenido, {$usuario->name}. Empieza registrando tu empresa en Configuración."]);

        return to_route('dashboard');
    }
}
