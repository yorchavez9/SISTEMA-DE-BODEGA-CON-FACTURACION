<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Seguridad\Actions\SincronizarPermisos;
use App\Modules\Seguridad\Enums\RolBase;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Cuentas con contraseña conocida ("password"), solo para desarrollo:
 *
 *     php artisan db:seed --class=UsuariosDePruebaSeeder
 *
 * Con ellas ya no aparece el registro del administrador principal.
 */
class UsuariosDePruebaSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(SincronizarPermisos $sincronizar): void
    {
        if (! app()->isLocal()) {
            $this->command->error('Los usuarios de prueba solo se crean con APP_ENV=local.');

            return;
        }

        $sincronizar->ejecutar();
        $this->usuario('Administrador', 'admin@bodega.test', RolBase::Administrador);
        $this->usuario('Cajero de prueba', 'cajero@bodega.test', RolBase::Cajero);
    }

    private function usuario(string $nombre, string $correo, RolBase $rol): void
    {
        $usuario = User::query()->where('email', $correo)->first()
            ?? User::factory()->create(['name' => $nombre, 'email' => $correo]);

        $usuario->syncRoles([$rol->value]);
        $usuario->sucursales()->syncWithoutDetaching(Sucursal::query()->where('cod_local', Sucursal::COD_PRINCIPAL)->pluck('id'));
    }
}
