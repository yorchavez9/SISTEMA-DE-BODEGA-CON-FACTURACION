<?php

namespace App\Modules\Terceros\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Actions\GuardarAuditado;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Terceros\Enums\TipoDocumento;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Terceros\Services\ReglasDeDocumento;
use App\Support\Opciones;
use App\Support\Orden;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClienteController extends Controller
{
    public function index(Request $request): Response
    {
        $buscar = $request->string('buscar')->trim()->toString();
        $estado = $request->string('estado')->toString() === 'inactivos' ? 'inactivos' : 'activos';

        return Inertia::render('terceros/clientes', [
            'filtros' => ['buscar' => $buscar, 'estado' => $estado],
            'tipos' => Opciones::de(TipoDocumento::class),
            'clientes' => Orden::aplicar(Cliente::query()
                ->buscar($buscar)
                ->where('activo', $estado === 'activos')
                ->orderBy('nombre')->orderBy('id'), $request, ['nombre' => 'nombre', 'credito' => 'limite_credito'])
                ->paginate(20)
                ->withQueryString()
                ->through(fn (Cliente $cliente): array => [
                    ...$cliente->only(['id', 'num_doc', 'nombre', 'direccion', 'telefono', 'email', 'limite_credito', 'activo']),
                    'tipo_doc' => $cliente->tipo_doc?->value,
                    'tipo_nombre' => $cliente->tipo_doc?->etiqueta(),
                ]),
        ]);
    }

    public function store(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardar($request, new Cliente, $guardar, AccionAuditada::ClienteCreado, 'Cliente creado.');
    }

    public function update(Request $request, Cliente $cliente, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardar($request, $cliente, $guardar, AccionAuditada::ClienteActualizado, 'Cliente actualizado.');
    }

    private function guardar(Request $request, Cliente $cliente, GuardarAuditado $guardar, AccionAuditada $accion, string $mensaje): RedirectResponse
    {
        $datos = ReglasDeDocumento::validar($request, $cliente, [
            'direccion' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            // Registrar clientes no da derecho a decidir cuánto se les fía.
            ...$request->user()->can(Permiso::CreditoAutorizar->value)
                ? ['limite_credito' => ['required', 'decimal:0,2', 'min:0', 'max:999999.99']]
                : [],
        ]);

        $guardar->ejecutar($request->user(), $cliente, $datos, $accion, $datos['nombre']);

        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);
        // El punto de venta lo elige apenas se crea.
        Inertia::flash('cliente_id', $cliente->id);

        return back(fallback: route('clientes.index'));
    }
}
