<?php

namespace App\Modules\Caja\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Caja\Enums\TipoMovimientoCaja;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Models\MovimientoCaja;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Configuracion\Actions\GuardarAuditado;
use App\Modules\Configuracion\Enums\TipoMetodoPago;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Services\Auditor;
use App\Support\Dinero;
use App\Support\Orden;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Turnos de caja de la sucursal activa. Sin permiso para supervisar, solo los propios. */
class CajaController extends Controller
{
    public function __construct(private readonly SucursalActiva $activa, private readonly CajaService $cajas) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $sucursal = $this->activa->exigir($usuario);
        $propia = $this->cajas->abierta($usuario, $sucursal);

        return Inertia::render('caja/index', [
            'propia' => $propia === null ? null : $this->fila($propia, $usuario),
            'cajas' => $propia === null ? $this->cajas->disponibles($sucursal) : [],
            'denominaciones' => CajaService::DENOMINACIONES,
            'sesiones' => SesionCaja::query()
                ->with(['caja', 'usuario'])
                ->whereRelation('caja', 'sucursal_id', $sucursal->id)
                ->when($usuario->cannot(Permiso::CajaSupervisar->value), fn ($consulta) => $consulta->where('user_id', $usuario->id))
                ->orderByRaw('cerrada_at is null desc')->latest('id')
                ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, ['caja' => 'id', 'horario' => 'abierta_at']))
                ->paginate(15)->withQueryString()
                ->through(fn (SesionCaja $sesion): array => $this->fila($sesion, $usuario)),
        ]);
    }

    public function show(Request $request, SesionCaja $sesion): Response
    {
        $usuario = $request->user();
        $this->exigirVisible($request, $sesion);
        $visible = $this->muestraEsperado($sesion, $usuario);

        return Inertia::render('caja/sesion', [
            'sesion' => [
                ...$this->fila($sesion, $usuario),
                'arqueo' => $sesion->arqueo,
                'motivo_diferencia' => $sesion->motivo_diferencia,
                'cerrada_por' => $sesion->cerradaPor?->name,
            ],
            'denominaciones' => CajaService::DENOMINACIONES,
            // Con una caja abierta, estos totales revelarían cuánto debe contar el cajero.
            'totales' => $visible ? $this->totales($sesion) : null,
            'movimientos' => $sesion->movimientos()
                ->with(['metodo', 'usuario'])->latest('id')
                ->tap(fn ($consulta) => Orden::aplicar($consulta, $request, $visible ? ['concepto' => 'id', 'monto' => 'monto'] : ['concepto' => 'id']))
                ->paginate(30)->withQueryString()
                ->through(fn (MovimientoCaja $movimiento): array => [
                    ...$movimiento->only(['id', 'concepto']),
                    // Sumando los montos se sabría cuánto debe haber: se ven al cerrar.
                    'monto' => $visible ? $movimiento->monto : null,
                    'tipo' => $movimiento->tipo->etiqueta(),
                    'metodo' => $movimiento->metodo->nombre,
                    'usuario' => $movimiento->usuario->name,
                    'fecha' => $movimiento->created_at->toIso8601String(),
                ]),
        ]);
    }

    public function mover(Request $request, SesionCaja $sesion): RedirectResponse
    {
        // En su caja, el cajero; en cualquiera de la sucursal, quien supervisa (un egreso grande, por ejemplo).
        abort_unless($sesion->user_id === $request->user()->id || $request->user()->can(Permiso::CajaSupervisar->value), 403);
        $this->exigirVisible($request, $sesion);
        $datos = $request->validate([
            'tipo' => ['required', Rule::in([TipoMovimientoCaja::Ingreso->value, TipoMovimientoCaja::Egreso->value])],
            'monto' => ['required', 'decimal:0,2', 'min:0.01', 'max:999999'],
            'concepto' => ['required', 'string', 'max:200'],
        ]);

        $tipo = TipoMovimientoCaja::from($datos['tipo']);
        $monto = Dinero::de((string) $datos['monto']);
        $tope = (string) Dinero::de(Configuracion::egresoMaximo());

        // Un egreso grande lo registra quien supervisa cajas, no el cajero solo.
        if ($tipo === TipoMovimientoCaja::Egreso && $monto->esMayorQue(Dinero::de($tope)) && $request->user()->cannot(Permiso::CajaSupervisar->value)) {
            throw ValidationException::withMessages(['monto' => "Un egreso de más de S/ {$tope} lo registra el administrador o un supervisor desde esta caja."]);
        }

        $this->cajas->mover($request->user(), $sesion, $tipo, $monto, $datos['concepto']);

        return $this->listo('Movimiento registrado.');
    }

    public function cerrar(Request $request, SesionCaja $sesion, Auditor $auditor): RedirectResponse
    {
        $this->exigirVisible($request, $sesion);
        $datos = $request->validate([
            'conteo' => ['present', 'array', 'list'],
            'conteo.*.denominacion' => ['required', 'string', 'distinct', Rule::in(CajaService::DENOMINACIONES)],
            'conteo.*.cantidad' => ['required', 'integer', 'min:0', 'max:99999'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $cerrada = $this->cajas->cerrar(
                $request->user(),
                $sesion,
                array_map(intval(...), array_column($datos['conteo'], 'cantidad', 'denominacion')),
                $datos['motivo'] ?? null,
            );
        } catch (ValidationException $error) {
            // Queda constancia de cada intento: muchos seguidos indican que se busca la cifra esperada.
            $auditor->registrar(AccionAuditada::CierreRechazado, $request->user(), $sesion, $sesion->caja->nombre);

            throw $error;
        }
        $diferencia = Dinero::de((string) $cerrada->diferencia);

        $this->listo(match (true) {
            $diferencia->esCero() => 'Caja cerrada. El efectivo cuadra.',
            $diferencia->esNegativo() => 'Caja cerrada. Faltan S/ '.Dinero::cero()->restar($diferencia).'.',
            default => "Caja cerrada. Sobran S/ {$diferencia}.",
        });

        return to_route('caja.show', $sesion);
    }

    public function abrir(Request $request): RedirectResponse
    {
        $sucursal = $this->activa->exigir($request->user());
        $datos = $request->validate([
            'caja_id' => ['required', 'integer', Rule::exists('cajas', 'id')->where('sucursal_id', $sucursal->id)],
            'monto_apertura' => ['required', 'decimal:0,2', 'min:0', 'max:999999'],
            'motivo' => ['nullable', 'string', 'max:200'],
        ]);

        $this->cajas->abrir($request->user(), Caja::query()->findOrFail($request->integer('caja_id')), Dinero::de((string) $datos['monto_apertura']), $datos['motivo'] ?? null);

        return $this->listo('Caja abierta. Ya puedes vender.');
    }

    public function store(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardar($request, new Caja, $guardar);
    }

    public function update(Request $request, Caja $caja, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardar($request, $caja, $guardar);
    }

    private function guardar(Request $request, Caja $caja, GuardarAuditado $guardar): RedirectResponse
    {
        // La sucursal no cambia: las ventas de la caja quedarían en la equivocada.
        $sucursal = $caja->sucursal_id ?? $request->integer('sucursal_id');
        $datos = $request->validate([
            'sucursal_id' => $caja->exists ? ['exclude'] : ['required', 'integer', Rule::exists('sucursales', 'id')],
            'nombre' => ['required', 'string', 'max:50', Rule::unique('cajas')->where('sucursal_id', $sucursal)->ignore($caja)],
            'activa' => ['required', 'boolean'],
        ]);

        $guardar->ejecutar($request->user(), $caja, $datos, AccionAuditada::CajaGuardada, $datos['nombre']);

        return $this->listo('Caja guardada.');
    }

    private function exigirVisible(Request $request, SesionCaja $sesion): void
    {
        $usuario = $request->user();

        abort_unless(
            $this->activa->exigir($usuario)->id === $sesion->caja->sucursal_id
                && ($sesion->user_id === $usuario->id || $usuario->can(Permiso::CajaSupervisar->value)),
            403,
        );
    }

    private function muestraEsperado(SesionCaja $sesion, User $usuario): bool
    {
        return $sesion->cerrada_at !== null || $usuario->can(Permiso::CajaSupervisar->value);
    }

    /** @return array<string, mixed> */
    private function fila(SesionCaja $sesion, User $usuario): array
    {
        return [
            ...$sesion->only(['id', 'monto_apertura', 'efectivo_contado', 'diferencia']),
            'caja' => $sesion->caja->nombre,
            'usuario' => $sesion->usuario->name,
            'propia' => $sesion->user_id === $usuario->id,
            'abierta_at' => $sesion->abierta_at->toIso8601String(),
            'cerrada_at' => $sesion->cerrada_at?->toIso8601String(),
            'esperado' => match (true) {
                $sesion->efectivo_esperado !== null => $sesion->efectivo_esperado,
                $this->muestraEsperado($sesion, $usuario) => (string) $this->cajas->efectivo($sesion),
                default => null,
            },
        ];
    }

    /** @return array{efectivo: list<array{nombre: string, monto: string}>, otros: list<array{nombre: string, monto: string}>} */
    private function totales(SesionCaja $sesion): array
    {
        [$efectivo, $otros] = $sesion->movimientos()->with('metodo')->orderBy('id')->get()
            ->partition(fn (MovimientoCaja $movimiento): bool => $movimiento->metodo->tipo === TipoMetodoPago::Efectivo);

        return [
            'efectivo' => $this->sumarPor($efectivo, fn (MovimientoCaja $movimiento): string => $movimiento->tipo->etiqueta()),
            'otros' => $this->sumarPor($otros, fn (MovimientoCaja $movimiento): string => $movimiento->metodo->nombre),
        ];
    }

    /**
     * @param  Collection<int, MovimientoCaja>  $movimientos
     * @param  Closure(MovimientoCaja): string  $nombre
     * @return list<array{nombre: string, monto: string}>
     */
    private function sumarPor(Collection $movimientos, Closure $nombre): array
    {
        $sumas = [];

        foreach ($movimientos as $movimiento) {
            $clave = $nombre($movimiento);
            $sumas[$clave] = ($sumas[$clave] ?? Dinero::cero())->sumar(Dinero::de($movimiento->monto));
        }

        return array_map(
            fn (string $clave, Dinero $monto): array => ['nombre' => $clave, 'monto' => (string) $monto],
            array_keys($sumas),
            array_values($sumas),
        );
    }

    private function listo(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back();
    }
}
