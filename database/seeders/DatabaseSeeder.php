<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // Contraseña conocida ("password"): solo para desarrollo.
        if (app()->isLocal()) {
            User::factory()->create([
                'name' => 'Administrador',
                'email' => 'admin@bodega.test',
            ]);
        }
    }
}
