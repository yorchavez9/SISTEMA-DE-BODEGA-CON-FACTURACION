<?php

namespace App\Modules\Catalogo\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalogo\Exceptions\CatalogoInvalido;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Marca;
use App\Modules\Configuracion\Actions\GuardarAuditado;
use App\Modules\Seguridad\Enums\AccionAuditada;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Categorías, con un nivel de subcategorías, y marcas. */
class CategoriaController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('catalogo/categorias', [
            'categorias' => Categoria::query()->with('padre')->get()
                ->map(fn (Categoria $categoria): array => [
                    ...$categoria->only(['id', 'parent_id', 'nombre', 'activo']),
                    'completo' => $categoria->nombreCompleto(),
                ])
                ->sortBy('completo')->values(),
            'marcas' => Marca::query()->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function store(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardar($request, new Categoria, $guardar, AccionAuditada::CategoriaCreada);
    }

    public function update(Request $request, Categoria $categoria, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardar($request, $categoria, $guardar, AccionAuditada::CategoriaActualizada);
    }

    public function crearMarca(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardarMarca($request, new Marca, $guardar, AccionAuditada::MarcaCreada);
    }

    public function actualizarMarca(Request $request, Marca $marca, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardarMarca($request, $marca, $guardar, AccionAuditada::MarcaActualizada);
    }

    private function guardar(Request $request, Categoria $categoria, GuardarAuditado $guardar, AccionAuditada $accion): RedirectResponse
    {
        $padre = $request->filled('parent_id') ? $request->integer('parent_id') : null;

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100', Rule::unique('categorias')->where('parent_id', $padre)->ignore($categoria)],
            'parent_id' => ['nullable', 'integer', Rule::exists('categorias', 'id')->whereNull('parent_id'), Rule::notIn([$categoria->id ?? 0])],
            'activo' => ['required', 'boolean'],
        ]);

        if ($padre !== null && $categoria->exists && $categoria->hijas()->exists()) {
            throw new CatalogoInvalido('Esta categoría tiene subcategorías: no puede estar dentro de otra.');
        }

        $guardar->ejecutar($request->user(), $categoria, $datos, $accion, $datos['nombre']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Categoría guardada.']);

        return back();
    }

    private function guardarMarca(Request $request, Marca $marca, GuardarAuditado $guardar, AccionAuditada $accion): RedirectResponse
    {
        $datos = $request->validate(['nombre' => ['required', 'string', 'max:100', Rule::unique('marcas')->ignore($marca)]]);

        $guardar->ejecutar($request->user(), $marca, $datos, $accion, $datos['nombre']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Marca guardada.']);

        return back();
    }
}
