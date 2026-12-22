<?php

namespace App\Modules\Seguridad\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Models\Auditoria;
use App\Support\Orden;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ActividadController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $filtros = $request->validate([
            'usuario' => ['nullable', 'integer'],
            'accion' => ['nullable', Rule::enum(AccionAuditada::class)],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return Inertia::render('seguridad/actividad/index', [
            'filtros' => (object) array_filter($filtros),
            'registros' => Auditoria::query()
                ->with('usuario:id,name')
                ->when($filtros['usuario'] ?? null, fn ($consulta, $valor) => $consulta->where('user_id', $valor))
                ->when($filtros['accion'] ?? null, fn ($consulta, $valor) => $consulta->where('accion', $valor))
                ->when($filtros['desde'] ?? null, fn ($consulta, $valor) => $consulta->where('created_at', '>=', $valor))
                ->when($filtros['hasta'] ?? null, fn ($consulta, $valor) => $consulta->where('created_at', '<', CarbonImmutable::parse($valor)->addDay()))
                ->orderByDesc('id')
                ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, ['fecha' => 'id']))
                ->paginate(30)
                ->withQueryString()
                ->through(fn (Auditoria $registro): array => [
                    'id' => $registro->id,
                    'fecha' => $registro->created_at->toIso8601String(),
                    'usuario' => $registro->usuario?->name,
                    'accion' => $registro->accion->etiqueta(),
                    'sobre' => $registro->entidad_nombre,
                    'antes' => $registro->antes,
                    'despues' => $registro->despues,
                    'ip' => $registro->ip,
                ]),
            'usuarios' => User::query()->orderBy('name')->get(['id', 'name']),
            'acciones' => array_map(
                fn (AccionAuditada $accion): array => ['valor' => $accion->value, 'etiqueta' => $accion->etiqueta()],
                AccionAuditada::cases(),
            ),
        ]);
    }
}
