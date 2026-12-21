<?php

namespace App\Modules\Seguridad\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Seguridad\Actions\EliminarRol;
use App\Modules\Seguridad\Actions\GuardarRol;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Enums\RolBase;
use App\Modules\Seguridad\Http\Requests\GuardarRolRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class RolController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('seguridad/roles/index', [
            'roles' => Role::query()->with('permissions')->withCount('users')->orderBy('id')->get()
                ->map(fn (Role $rol): array => [
                    'id' => $rol->id,
                    'nombre' => $rol->name,
                    'usuarios' => $rol->getAttribute('users_count'),
                    'permisos' => $this->esAdministrador($rol) ? count(Permiso::cases()) : $rol->permissions->count(),
                    'editable' => ! $this->esAdministrador($rol) && Gate::allows('update', $rol),
                    'eliminable' => RolBase::tryFrom($rol->name) === null && Gate::allows('delete', $rol),
                ]),
            'totalPermisos' => count(Permiso::cases()),
        ]);
    }

    public function create(): Response
    {
        return $this->formulario();
    }

    public function store(GuardarRolRequest $request, GuardarRol $accion): RedirectResponse
    {
        $accion->ejecutar($request->user(), $request->string('nombre')->toString(), $request->permisos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rol creado.']);

        return to_route('roles.index');
    }

    public function edit(Role $rol): Response
    {
        abort_if($this->esAdministrador($rol), 403);
        Gate::authorize('update', $rol);

        return $this->formulario($rol);
    }

    public function update(GuardarRolRequest $request, Role $rol, GuardarRol $accion): RedirectResponse
    {
        $accion->ejecutar($request->user(), $request->string('nombre')->toString(), $request->permisos(), $rol);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rol actualizado.']);

        return to_route('roles.index');
    }

    public function destroy(Request $request, Role $rol, EliminarRol $accion): RedirectResponse
    {
        Gate::authorize('delete', $rol);

        $accion->ejecutar($request->user(), $rol);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rol eliminado.']);

        return to_route('roles.index');
    }

    private function formulario(?Role $rol = null): Response
    {
        $grupos = [];

        foreach (Permiso::cases() as $permiso) {
            if (Gate::allows($permiso->value)) {
                $grupos[$permiso->grupo()][] = ['clave' => $permiso->value, 'etiqueta' => $permiso->etiqueta()];
            }
        }

        return Inertia::render('seguridad/roles/formulario', [
            'rol' => $rol ? [
                'id' => $rol->id,
                'nombre' => $rol->name,
                'permisos' => $rol->permissions->pluck('name'),
                'esBase' => RolBase::tryFrom($rol->name) !== null,
            ] : null,
            'grupos' => $grupos,
        ]);
    }

    private function esAdministrador(Role $rol): bool
    {
        return $rol->name === RolBase::Administrador->value;
    }
}
