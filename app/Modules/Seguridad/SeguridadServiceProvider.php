<?php

namespace App\Modules\Seguridad;

use App\Models\User;
use App\Modules\Seguridad\Commands\CrearAdministradorCommand;
use App\Modules\Seguridad\Commands\SincronizarPermisosCommand;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Policies\RolePolicy;
use App\Modules\Seguridad\Policies\UserPolicy;
use App\Modules\Seguridad\Services\Auditor;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Role;

class SeguridadServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::before(fn (User $usuario): ?bool => $usuario->esAdministrador() ? true : null);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);

        $this->commands([SincronizarPermisosCommand::class, CrearAdministradorCommand::class]);

        $this->auditarSesiones();
    }

    private function auditarSesiones(): void
    {
        Event::listen(fn (Login $evento) => $this->registrar(AccionAuditada::SesionIniciada, $evento->user));
        Event::listen(fn (Logout $evento) => $this->registrar(AccionAuditada::SesionCerrada, $evento->user));
        Event::listen(fn (PasswordReset $evento) => $this->registrar(AccionAuditada::ContrasenaCambiada, $evento->user));
        Event::listen(function (Failed $evento): void {
            $correo = $evento->credentials['email'] ?? null;

            $this->auditor()->registrar(
                AccionAuditada::SesionFallida,
                null,
                $evento->user instanceof User ? $evento->user : null,
                is_string($correo) ? $correo : null,
            );
        });
    }

    private function registrar(AccionAuditada $accion, ?Authenticatable $usuario): void
    {
        if ($usuario instanceof User) {
            $this->auditor()->registrar($accion, $usuario, $usuario, $usuario->name);
        }
    }

    private function auditor(): Auditor
    {
        return $this->app->make(Auditor::class);
    }
}
