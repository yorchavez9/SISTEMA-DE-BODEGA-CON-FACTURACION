<?php

namespace Database\Seeders;

use Database\Seeders\Demo\CatalogoDemoSeeder;
use Database\Seeders\Demo\InventarioDemoSeeder;
use Database\Seeders\Demo\TercerosDemoSeeder;
use Illuminate\Database\Seeder;

/**
 * Datos de demostración para probar ventas: catálogo, stock y clientes.
 *
 *     php artisan db:seed --class=DemoSeeder
 *
 * No se ejecuta con `db:seed` a secas ni en producción. Se puede correr varias
 * veces: no duplica productos, clientes ni stock.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command->error('Los datos de demostración no se cargan en producción.');

            return;
        }

        $this->call([CatalogoDemoSeeder::class, InventarioDemoSeeder::class, TercerosDemoSeeder::class]);

        $this->command->newLine();
        $this->command->info('Listo. Para vender: abre la caja en Caja y entra a Vender.');
    }
}
