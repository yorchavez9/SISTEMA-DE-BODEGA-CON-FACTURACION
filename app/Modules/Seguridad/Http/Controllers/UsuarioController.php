<?php

namespace App\Modules\Seguridad\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Seguridad\Actions\GuardarUsuario;
use App\Modules\Seguridad\Http\Requests\GuardarUsuarioRequest;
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
                ->with('roles.permissions')
                ->when($buscar !== '', fn ($consulta) => $consulta->whereAny(['name', 'email'], 'like', '%'.addcslashes($buscar, '%_\\').'%'))
                ->orderByDesc('activo')
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (User $usuario): array => [
                    ...$this->datos($usuario),
                    'editable' => Gate::allows('update', $usuario),
                ]),
        ]);
    }

    public function create(): Response
    {
        return $this->formulario();
    }

    public function store(GuardarUsuarioRequest $request, GuardarUsuario $accion): RedirectResponse
    {
        $accion->ejecutar($request->user(), $request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Usuario creado.']);

        return to_route('usuarios.index');
    }

    public function edit(User $usuario): Response
    {
        Gate::authorize('update', $usuario);

        return $this->formulario($usuario);
    }

    public function update(GuardarUsuarioRequest $request, User $usuario, GuardarUsuario $accion): RedirectResponse
    {
        $accion->ejecutar($request->user(), $request->datos(), $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Usuario actualizado.']);

        return to_route('usuarios.index');
    }

    private function formulario(?User $usuario = null): Response
    {
        return Inertia::render('seguridad/usuarios/formulario', [
            'usuario' => $usuario ? $this->datos($usuario) : null,
            'roles' => Role::query()->with('permissions')->orderBy('id')->get()
                ->filter(fn (Role $rol): bool => Gate::allows('asignar', $rol))
                ->pluck('name')
                ->values(),
            'reglasContrasena' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    /** @return array{id: int, nombre: string, correo: string, rol: string|null, activo: bool} */
    private function datos(User $usuario): array
    {
        return [
            'id' => $usuario->id,
            'nombre' => $usuario->name,
            'correo' => $usuario->email,
            'rol' => $usuario->rol(),
            'activo' => $usuario->activo,
        ];
    }
}
