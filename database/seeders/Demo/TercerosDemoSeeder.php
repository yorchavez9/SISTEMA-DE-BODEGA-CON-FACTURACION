<?php

namespace Database\Seeders\Demo;

use App\Modules\Terceros\Enums\TipoDocumento;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Terceros\Models\Proveedor;
use Illuminate\Database\Seeder;

/**
 * Clientes y proveedores de ejemplo. Los nombres y números son inventados: los
 * RUC tienen un dígito verificador válido para pasar la validación, pero no
 * corresponden a contribuyentes reales. Se puede correr de nuevo.
 */
class TercerosDemoSeeder extends Seeder
{
    /** @var list<array{0: TipoDocumento, 1: string, 2: string, 3: string|null, 4: string|null, 5: string}> tipo, número (sin dígito si es RUC), nombre, dirección, teléfono, límite de crédito */
    private const array CLIENTES = [
        [TipoDocumento::Dni, '45781236', 'María Elena Quispe Huamán', 'Jr. Los Olivos 245', '987654321', '150.00'],
        [TipoDocumento::Dni, '40125896', 'José Luis Ramírez Torres', 'Av. Primavera 1020', '956321478', '100.00'],
        [TipoDocumento::Dni, '72458963', 'Rosa Angélica Mendoza Flores', 'Calle Las Begonias 118', null, '80.00'],
        [TipoDocumento::Dni, '46985231', 'Carlos Alberto Vargas Ccama', null, '945612378', '0'],
        [TipoDocumento::Dni, '70321458', 'Lucía Fernanda Salazar Ríos', 'Pasaje San Martín 33', '912345678', '0'],
        [TipoDocumento::Ruc, '1045781236', 'Quispe Huamán María Elena', 'Jr. Los Olivos 245', '987654321', '300.00'],
        [TipoDocumento::Ruc, '2060123456', 'Restaurante El Buen Sabor S.A.C.', 'Av. Grau 560', '014567890', '500.00'],
        [TipoDocumento::Ruc, '2060987654', 'Comercial Los Andes E.I.R.L.', 'Jr. Ayacucho 1340', '016547893', '0'],
    ];

    /** @var list<array{0: string, 1: string, 2: string, 3: string}> RUC sin dígito, nombre, contacto, teléfono */
    private const array PROVEEDORES = [
        ['2060456789', 'Distribuidora Mayorista del Centro S.A.C.', 'Jorge Paredes', '998877665'],
        ['2060654321', 'Lácteos y Derivados del Sur S.A.', 'Ana Gutiérrez', '987123456'],
        ['2060789123', 'Panificadora La Espiga E.I.R.L.', 'Pedro Castillo', '976543210'],
        ['2060321987', 'Bebidas y Refrescos Lima S.A.C.', 'Carmen Rojas', '965478123'],
    ];

    public function run(): void
    {
        foreach (self::CLIENTES as [$tipo, $numero, $nombre, $direccion, $telefono, $limite]) {
            Cliente::query()->firstOrCreate(
                ['tipo_doc' => $tipo, 'num_doc' => $tipo === TipoDocumento::Ruc ? self::ruc($numero) : $numero],
                ['nombre' => $nombre, 'direccion' => $direccion, 'telefono' => $telefono, 'limite_credito' => $limite, 'activo' => true],
            );
        }

        foreach (self::PROVEEDORES as [$numero, $nombre, $contacto, $telefono]) {
            Proveedor::query()->firstOrCreate(
                ['tipo_doc' => TipoDocumento::Ruc, 'num_doc' => self::ruc($numero)],
                ['nombre' => $nombre, 'contacto' => $contacto, 'telefono' => $telefono, 'activo' => true],
            );
        }

        $this->command->info('Terceros: '.count(self::CLIENTES).' clientes y '.count(self::PROVEEDORES).' proveedores.');
    }

    /** Completa un RUC con su dígito verificador (módulo 11 de SUNAT). */
    public static function ruc(string $diez): string
    {
        $suma = 0;

        foreach ([5, 4, 3, 2, 7, 6, 5, 4, 3, 2] as $posicion => $peso) {
            $suma += (int) $diez[$posicion] * $peso;
        }

        return $diez.((11 - $suma % 11) % 10);
    }
}
