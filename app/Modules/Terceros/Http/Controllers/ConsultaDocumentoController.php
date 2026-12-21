<?php

namespace App\Modules\Terceros\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Documentos\Services\ConsultarDocumento;
use App\Modules\Terceros\Enums\TipoDocumento;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Terceros\Models\Proveedor;
use App\Modules\Terceros\Services\ReglasDeDocumento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Completa los formularios con los datos de un DNI o RUC. */
class ConsultaDocumentoController extends Controller
{
    public function __invoke(Request $request, ConsultarDocumento $consulta, string $registro): JsonResponse
    {
        $tipo = TipoDocumento::tryFrom($request->string('tipo_doc')->toString());

        $datos = $request->validate([
            'tipo_doc' => ['required', Rule::in([TipoDocumento::Dni->value, TipoDocumento::Ruc->value])],
            'num_doc' => ['required', 'string', ...ReglasDeDocumento::formato($tipo)],
        ], ['num_doc.regex' => 'El DNI tiene 8 dígitos.']);

        // Primero lo propio: cada consulta externa gasta cupo del plan.
        $tercero = ($registro === 'clientes' ? Cliente::query() : Proveedor::query())
            ->where('tipo_doc', $datos['tipo_doc'])
            ->where('num_doc', $datos['num_doc'])
            ->first();

        if ($tercero !== null) {
            return response()->json(['registrado' => $tercero->nombre.($tercero->activo ? '' : ' (inactivo)')]);
        }

        return response()->json([
            'registrado' => null,
            ...$tipo === TipoDocumento::Ruc ? $consulta->ruc($datos['num_doc']) : $consulta->dni($datos['num_doc']),
        ]);
    }
}
