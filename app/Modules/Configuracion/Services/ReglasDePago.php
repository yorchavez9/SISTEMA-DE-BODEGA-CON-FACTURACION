<?php

namespace App\Modules\Configuracion\Services;

use App\Modules\Configuracion\Models\MetodoPago;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Método y número de operación, igual al pagar a un proveedor que al cobrar una deuda. */
class ReglasDePago
{
    /** @return array<string, mixed> */
    public static function reglas(Request $request): array
    {
        $exigeReferencia = fn (): bool => MetodoPago::query()
            ->whereKey($request->integer('metodo_pago_id'))->where('requiere_referencia', true)->exists();

        return [
            'metodo_pago_id' => ['required', 'integer', Rule::exists('metodos_pago', 'id')->where('activo', true)],
            'referencia' => ['nullable', Rule::requiredIf($exigeReferencia), 'string', 'max:50'],
        ];
    }
}
