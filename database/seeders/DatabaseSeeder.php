<?php

namespace Database\Seeders;

use App\Modules\Seguridad\Actions\SincronizarPermisos;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Solo roles y permisos: ningún usuario. Al abrir el sistema por primera vez
 * aparece el registro del administrador principal, que se cierra en cuanto
 * existe una cuenta. Usuarios de prueba: UsuariosDePruebaSeeder.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(SincronizarPermisos $sincronizar): void
    {
        $sincronizar->ejecutar();
    }
}
