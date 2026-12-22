<?php

namespace App\Modules\Facturacion\Exceptions;

use App\Exceptions\ErrorDeNegocio;
use App\Modules\Facturacion\Enums\TipoFalla;

class FallaDeFacturacion extends ErrorDeNegocio
{
    /**
     * @param  list<string>  $campos  Campos que la API señaló.
     * @param  int|null  $espera  Segundos que pide esperar.
     * @param  int|null  $http  Código HTTP de la respuesta, si la hubo.
     */
    public function __construct(
        string $mensaje,
        public readonly TipoFalla $tipo = TipoFalla::Otra,
        public readonly array $campos = [],
        public readonly ?int $espera = null,
        public readonly ?int $http = null,
    ) {
        parent::__construct($mensaje);
    }
}
