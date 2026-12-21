<?php

namespace App\Modules\Ventas\Services;

use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Models\Venta;
use App\Support\Dinero;
use Illuminate\Support\Collection;

/** Datos del cliente que el cajero necesita al vender. */
class ResumenCliente
{
    /**
     * @param  Collection<int, Cliente>  $clientes
     * @return list<array<string, mixed>>
     */
    public static function de(Collection $clientes): array
    {
        $deudas = Venta::query()->whereIn('cliente_id', $clientes->pluck('id'))->where('saldo', '>', 0)
            ->groupBy('cliente_id')->selectRaw('cliente_id, sum(saldo) as deuda')->pluck('deuda', 'cliente_id');

        return array_values($clientes->map(function (Cliente $cliente) use ($deudas): array {
            $credito = Dinero::de($cliente->limite_credito)->restar(Dinero::de((string) ($deudas[$cliente->id] ?? 0)));

            return [
                ...$cliente->only(['id', 'nombre', 'num_doc']),
                'tipo_doc' => $cliente->tipo_doc?->value,
                'tipo_nombre' => $cliente->tipo_doc?->etiqueta(),
                'credito' => (string) ($credito->esNegativo() ? Dinero::cero() : $credito),
            ];
        })->all());
    }
}
