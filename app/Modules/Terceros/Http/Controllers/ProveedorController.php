<?php

namespace App\Modules\Terceros\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Actions\GuardarAuditado;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Terceros\Enums\TipoDocumento;
use App\Modules\Terceros\Models\Proveedor;
use App\Modules\Terceros\Services\ReglasDeDocumento;
use App\Support\Opciones;
use App\Support\Orden;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProveedorController extends Controller
{
    public function index(Request $request): Response
    {
        $buscar = $request->string('buscar')->trim()->toString();
        $estado = $request->string('estado')->toString() === 'inactivos' ? 'inactivos' : 'activos';

        return Inertia::render('terceros/proveedores', [
            'filtros' => ['buscar' => $buscar, 'estado' => $estado],
            'tipos' => Opciones::de(TipoDocumento::class),
            'proveedores' => Orden::aplicar(Proveedor::query()
                ->buscar($buscar)
                ->where('activo', $estado === 'activos')
                ->orderBy('nombre')->orderBy('id'), $request, ['nombre' => 'nombre', 'contacto' => 'contacto'])
                ->paginate(20)
                ->withQueryString()
                ->through(fn (Proveedor $proveedor): array => [
                    ...$proveedor->only(['id', 'num_doc', 'nombre', 'contacto', 'telefono', 'activo']),
                    'tipo_doc' => $proveedor->tipo_doc?->value,
                    'tipo_nombre' => $proveedor->tipo_doc?->etiqueta(),
                ]),
        ]);
    }

    public function store(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardar($request, new Proveedor, $guardar, AccionAuditada::ProveedorCreado, 'Proveedor creado.');
    }

    public function update(Request $request, Proveedor $proveedor, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardar($request, $proveedor, $guardar, AccionAuditada::ProveedorActualizado, 'Proveedor actualizado.');
    }

    private function guardar(Request $request, Proveedor $proveedor, GuardarAuditado $guardar, AccionAuditada $accion, string $mensaje): RedirectResponse
    {
        $datos = ReglasDeDocumento::validar($request, $proveedor, ['contacto' => ['nullable', 'string', 'max:100']]);

        $guardar->ejecutar($request->user(), $proveedor, $datos, $accion, $datos['nombre']);

        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back(fallback: route('proveedores.index'));
    }
}
