<?php

namespace App\Modules\Seguridad\Commands;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Modules\Seguridad\Actions\GuardarUsuario;
use App\Modules\Seguridad\Actions\SincronizarPermisos;
use App\Modules\Seguridad\Enums\RolBase;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Signature('seguridad:crear-admin')]
#[Description('Crea un administrador. Sirve para el primer acceso')]
class CrearAdministradorCommand extends Command
{
    use PasswordValidationRules, ProfileValidationRules;

    public function handle(SincronizarPermisos $sincronizar, GuardarUsuario $guardar): int
    {
        $datos = [
            'name' => (string) $this->ask('Nombre'),
            'email' => Str::lower((string) $this->ask('Correo')),
            'password' => (string) $this->secret('Contraseña'),
            'password_confirmation' => (string) $this->secret('Repite la contraseña'),
        ];

        $validador = Validator::make($datos, [...$this->profileRules(), 'password' => $this->passwordRules()]);

        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $sincronizar->ejecutar();
        $guardar->ejecutar(null, [
            'name' => $datos['name'],
            'email' => $datos['email'],
            'password' => $datos['password'],
            'rol' => RolBase::Administrador->value,
            'activo' => true,
            'sucursales' => [],
        ]);

        $this->info('Administrador creado.');

        return self::SUCCESS;
    }
}
