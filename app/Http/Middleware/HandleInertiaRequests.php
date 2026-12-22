<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Seguridad\Enums\Permiso;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => Configuracion::marca()['nombre'],
            'marca' => ['logo' => Configuracion::urlMarca('logo'), 'icono' => Configuracion::urlMarca('icono')],
            'auth' => [
                'user' => $request->user()?->only(['id', 'name', 'email']),
                'rol' => $request->user()?->rol(),
                'permisos' => $request->user() ? $this->permisos($request->user()) : [],
            ],
            'multiempresa' => (bool) config('bodega.multiempresa'),
            'acceso_sucursales' => $request->user() ? $this->sucursales($request->user()) : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** @return array{activa: int|null, disponibles: array<int, array<string, mixed>>} */
    private function sucursales(User $usuario): array
    {
        return [
            'activa' => app(SucursalActiva::class)->obtener($usuario)?->id,
            'disponibles' => $usuario->sucursalesDisponibles()
                ->map(fn (Sucursal $sucursal): array => $sucursal->only(['id', 'nombre']))
                ->all(),
        ];
    }

    /** @return list<string> */
    private function permisos(User $usuario): array
    {
        return $usuario->esAdministrador()
            ? array_column(Permiso::cases(), 'value')
            : $usuario->permisos();
    }
}
