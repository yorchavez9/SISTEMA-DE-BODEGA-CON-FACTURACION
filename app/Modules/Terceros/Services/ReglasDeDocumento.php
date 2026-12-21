<?php

namespace App\Modules\Terceros\Services;

use App\Modules\Terceros\Enums\TipoDocumento;
use App\Modules\Terceros\Models\Tercero;
use App\Rules\Ruc;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Validación del documento, igual para clientes y proveedores. */
class ReglasDeDocumento
{
    /** @return list<ValidationRule|string> */
    public static function formato(?TipoDocumento $tipo): array
    {
        return match ($tipo) {
            TipoDocumento::Dni => ['regex:/^\d{8}$/D'],
            TipoDocumento::Ruc => [new Ruc],
            default => ['regex:/^[A-Z0-9]{5,15}$/D'],
        };
    }

    /**
     * @param  array<string, mixed>  $reglas  Las propias de cada tercero.
     * @return array<string, mixed>
     */
    public static function validar(Request $request, Tercero $tercero, array $reglas): array
    {
        $tipo = TipoDocumento::tryFrom($request->string('tipo_doc')->toString());

        $request->merge(['num_doc' => $request->filled('tipo_doc') ? Str::upper($request->string('num_doc')->trim()->toString()) : null]);

        return $request->validate([
            'tipo_doc' => ['nullable', Rule::enum(TipoDocumento::class)],
            'num_doc' => [
                'nullable', 'required_with:tipo_doc', 'string', 'bail', ...self::formato($tipo),
                Rule::unique($tercero->getTable())->where('tipo_doc', $tipo?->value)->ignore($tercero),
            ],
            'nombre' => ['required', 'string', 'max:200'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'activo' => ['required', 'boolean'],
            ...$reglas,
        ], [
            'num_doc.regex' => $tipo === TipoDocumento::Dni ? 'El DNI tiene 8 dígitos.' : 'Usa de 5 a 15 letras o números, sin espacios.',
            'num_doc.unique' => 'Ya está registrado con ese documento.',
        ]);
    }
}
