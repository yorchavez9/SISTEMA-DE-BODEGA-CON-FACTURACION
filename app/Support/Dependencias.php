<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Qué tablas guardan registros que apuntan a una fila. Se lee del esquema de
 * la base, así una tabla nueva queda protegida sin tocar este código.
 */
class Dependencias
{
    /**
     * @param  list<string>  $ignorar  Tablas cuyos registros se borran junto con la fila.
     * @return list<string> Tablas con al menos un registro que la usa.
     */
    public static function de(string $tabla, int $id, array $ignorar = []): array
    {
        $referencias = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::raw('DATABASE()'))
            ->where('REFERENCED_TABLE_NAME', $tabla)
            ->whereNotIn('TABLE_NAME', $ignorar)
            ->get(['TABLE_NAME', 'COLUMN_NAME']);

        $usadas = [];

        foreach ($referencias as $referencia) {
            $nombre = (string) $referencia->TABLE_NAME;

            if (! in_array($nombre, $usadas, true) && DB::table($nombre)->where((string) $referencia->COLUMN_NAME, $id)->exists()) {
                $usadas[] = $nombre;
            }
        }

        return $usadas;
    }
}
