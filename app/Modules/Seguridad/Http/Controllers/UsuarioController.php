<?php

namespace App\Modules\Seguridad\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Seguridad\Actions\GuardarUsuario;
use App\Modules\Seguridad\Http\Requests\GuardarUsuarioRequest;
use App\Support\Orden;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UsuarioController extends Controller
{
    public function index(Request $request): Response
    {
        $buscar = $request->string('buscar')->trim()->toString();

        return Inertia::render('seguridad/usuarios/index', [
            'filtros' => ['buscar' => $buscar],
            'usuarios' => User::query()
                ->with(['roles.permissions', 'sucursales'])
                ->when($buscar !== '', fn ($consulta) => $consulta->whereAny(['name', 'email'], 'like', '%'.addcslashes($buscar, '%_\\').'%'))
                ->orderByDesc('activo')
                ->orderBy('name')
                ->orderBy('id')
                ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, ['nombre' => 'name', 'correo' => 'email']))
                ->paginate(20)
                ->withQueryString()
                ->through(fn (User $usuario): array => [
                    'id' => $usuario->id,
                    'nombre' => $usuario->name,
                    'correo' => $usuario->email,
                    'rol' => $usuario->rol(),
                    'activo' => $usuario->activo,
                    'sucursales' => $usuario->sucursales->modelKeys(),
                    'editable' => Gate::allows('update', $usuario),
                ]),
            'roles' => Role::query()->with('permissions')->orderBy('id')->get()
                ->filter(fn (Role $rol): bool => Gate::allows('asignar', $rol))
                ->pluck('name')
                ->values(),
            'sucursales' => $request->user()?->sucursalesDisponibles()->map(fn (Sucursal $sucursal): array => $sucursal->only(['id', 'nombre'])),
            'reglasContrasena' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(GuardarUsuarioRequest $request, GuardarUsuario $accion): RedirectResponse
    {
        $accion->ejecutar($request->user(), $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Usuario creado.']);

        return back(fallback: route('usuarios.index'));
    }

    public function update(GuardarUsuarioRequest $request, User $usuario, GuardarUsuario $accion): RedirectResponse
    {
        $accion->ejecutar($request->user(), $request->datos(), $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Usuario actualizado.']);

        return back(fallback: route('usuarios.index'));
    }
}
