<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * El orden que pide una tabla de datos: `?orden=nombre` de menor a mayor,
 * `?orden=-nombre` de mayor a menor.
 *
 * Solo se ordena por las columnas de la lista: lo que llega en la dirección
 * nunca se usa como nombre de columna. Lo desconocido se ignora y queda el
 * orden por omisión de la consulta.
 */
final class Orden
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $consulta
     * @param  array<string, string|Expression|Closure|Builder<*>>  $columnas  clave de la tabla => columna o subconsulta (como la deuda total de un cliente)
     * @return Builder<TModel>
     */
    public static function aplicar(Builder $consulta, Request $request, array $columnas): Builder
    {
        $pedido = $request->string('orden')->toString();
        $clave = ltrim($pedido, '-');

        if ($clave === '' || ! array_key_exists($clave, $columnas)) {
            return $consulta;
        }

        $direccion = str_starts_with($pedido, '-') ? 'desc' : 'asc';

        // El id desempata: sin él, filas iguales saltan de una página a otra.
        return $consulta->reorder()
            ->orderBy($columnas[$clave], $direccion)
            ->orderBy($consulta->getModel()->getQualifiedKeyName(), $direccion);
    }
}
