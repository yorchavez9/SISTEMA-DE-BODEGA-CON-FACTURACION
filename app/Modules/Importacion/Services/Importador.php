<?php

namespace App\Modules\Importacion\Services;

use App\Models\User;
use App\Modules\Configuracion\Models\Sucursal;

interface Importador
{
    /**
     * Columnas del archivo, en el orden de la plantilla.
     *
     * @return array<string, array{titulo: string, obligatoria?: bool, codigo?: bool, ayuda: string, ejemplo: string}>
     */
    public function columnas(): array;

    /** @param  list<Fila>  $filas */
    public function revisar(array $filas, User $usuario, Sucursal $sucursal): Revision;

    /** Se llama dentro de una transacción y solo si la revisión no tiene errores. */
    public function guardar(Revision $revision, User $usuario, Sucursal $sucursal): string;
}
