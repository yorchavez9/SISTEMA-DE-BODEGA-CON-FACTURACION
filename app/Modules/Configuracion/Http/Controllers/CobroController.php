<?php

namespace App\Modules\Configuracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Caja\Models\Caja;
use App\Modules\Configuracion\Actions\GuardarAuditado;
use App\Modules\Configuracion\Enums\TipoMetodoPago;
use App\Modules\Configuracion\Exceptions\ConfiguracionInvalida;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Support\Dinero;
use App\Support\Opciones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Cobro y caja, impresión del ticket, y fiados y vencimientos: cada uno en su página. */
class CobroController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('configuracion/cobro', [
            'metodos' => MetodoPago::query()->orderByDesc('activo')->orderBy('id')->get()
                ->map(fn (MetodoPago $metodo): array => [
                    ...$metodo->only(['id', 'nombre', 'requiere_referencia', 'activo']),
                    'tipo' => $metodo->tipo->value,
                    'tipo_nombre' => $metodo->tipo->etiqueta(),
                ]),
            'tipos' => Opciones::de(TipoMetodoPago::class),
            'descuento_maximo' => Configuracion::descuentoMaximo(),
            'descuento_predeterminado' => Configuracion::DESCUENTO_MAXIMO_PREDETERMINADO,
            'egreso_maximo' => Configuracion::egresoMaximo(),
            'egreso_predeterminado' => Configuracion::EGRESO_MAXIMO_PREDETERMINADO,
            'balanza' => Configuracion::balanza(),
            'balanza_predeterminada' => Configuracion::BALANZA_PREDETERMINADA,
            'sucursales' => Sucursal::query()->where('activa', true)->orderBy('id')->get()
                ->map(fn (Sucursal $sucursal): array => ['valor' => (string) $sucursal->id, 'etiqueta' => $sucursal->nombre]),
            'cajas' => Caja::query()->with('sucursal')->orderBy('sucursal_id')->orderBy('id')->get()
                ->map(fn (Caja $caja): array => [
                    ...$caja->only(['id', 'nombre', 'activa']),
                    'sucursal' => $caja->sucursal->nombre,
                ]),
        ]);
    }

    public function tickets(): Response
    {
        return Inertia::render('configuracion/tickets', [
            'impresion' => Configuracion::impresion(),
            'predeterminada' => Configuracion::IMPRESION_PREDETERMINADA,
        ]);
    }

    public function fiados(): Response
    {
        return Inertia::render('configuracion/fiados', [
            'avisos' => Configuracion::avisos(),
            'predeterminados' => Configuracion::AVISOS_PREDETERMINADOS,
        ]);
    }

    public function crearMetodo(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardarMetodo($request, new MetodoPago, $guardar, AccionAuditada::MetodoPagoCreado);
    }

    public function actualizarMetodo(Request $request, MetodoPago $metodo, GuardarAuditado $guardar): RedirectResponse
    {
        return $this->guardarMetodo($request, $metodo, $guardar, AccionAuditada::MetodoPagoActualizado);
    }

    public function impresion(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        $valor = $request->validate([
            'ancho_mm' => ['required', 'integer', Rule::in([58, 80])],
            'mensaje' => ['nullable', 'string', 'max:200'],
            'automatica' => ['required', 'boolean'],
        ]);

        $guardar->ejecutar(
            $request->user(),
            Configuracion::query()->firstOrNew(['clave' => Configuracion::IMPRESION]),
            ['valor' => [
                'ancho_mm' => (int) $valor['ancho_mm'],
                'mensaje' => $valor['mensaje'] ?? '',
                'automatica' => (bool) $valor['automatica'],
            ]],
            AccionAuditada::PreferenciasActualizadas,
            'Impresión',
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Impresión guardada.']);

        return back();
    }

    public function avisos(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        $datos = $request->validate([
            'dias_fiado' => ['required', 'integer', 'min:1', 'max:365'],
            'dias_por_vencer' => ['required', 'integer', 'min:1', 'max:365'],
            // Sin el monto, el mensaje no le dice al cliente cuánto debe.
            'mensaje_cobro' => ['required', 'string', 'max:1000', 'regex:/\{deuda\}/'],
        ], ['mensaje_cobro.regex' => 'Incluye {deuda} para que el cliente sepa cuánto debe.']);

        $guardar->ejecutar(
            $request->user(),
            Configuracion::query()->firstOrNew(['clave' => Configuracion::AVISOS]),
            ['valor' => [
                'dias_fiado' => (int) $datos['dias_fiado'],
                'dias_por_vencer' => (int) $datos['dias_por_vencer'],
                'mensaje_cobro' => str_replace("\r\n", "\n", trim($datos['mensaje_cobro'])),
            ]],
            AccionAuditada::PreferenciasActualizadas,
            'Fiados y vencimientos',
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fiados y vencimientos guardados.']);

        return back();
    }

    public function descuentos(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        $datos = $request->validate([
            'descuento_maximo' => ['required', 'decimal:0,2', 'min:0', 'max:100'],
            'egreso_maximo' => ['required', 'decimal:0,2', 'min:0', 'max:999999'],
        ]);

        $guardar->ejecutar(
            $request->user(),
            Configuracion::query()->firstOrNew(['clave' => Configuracion::VENTAS]),
            ['valor' => [
                'descuento_maximo' => (string) $datos['descuento_maximo'],
                'egreso_maximo' => (string) Dinero::de((string) $datos['egreso_maximo']),
            ]],
            AccionAuditada::PreferenciasActualizadas,
            'Topes',
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Topes guardados.']);

        return back();
    }

    public function balanza(Request $request, GuardarAuditado $guardar): RedirectResponse
    {
        $datos = $request->validate([
            'activa' => ['required', 'boolean'],
            'prefijo' => ['required', 'regex:/^2\d$/'],
            'digitos_plu' => ['required', 'integer', 'between:4,6'],
            'valor' => ['required', Rule::in(['peso', 'precio'])],
        ], ['prefijo.regex' => 'El prefijo son dos dígitos del 20 al 29: los códigos que empiezan con 2 son de uso interno.']);

        $guardar->ejecutar(
            $request->user(),
            Configuracion::query()->firstOrNew(['clave' => Configuracion::BALANZA]),
            ['valor' => [...$datos, 'activa' => (bool) $datos['activa'], 'digitos_plu' => (int) $datos['digitos_plu']]],
            AccionAuditada::PreferenciasActualizadas,
            'Balanza',
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Balanza guardada.']);

        return back();
    }

    private function guardarMetodo(Request $request, MetodoPago $metodo, GuardarAuditado $guardar, AccionAuditada $accion): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:50', Rule::unique('metodos_pago')->ignore($metodo)],
            'tipo' => ['required', Rule::enum(TipoMetodoPago::class)],
            'requiere_referencia' => ['required', 'boolean'],
            'activo' => ['required', 'boolean'],
        ]);

        $guardar->ejecutar($request->user(), $metodo, $datos, $accion, $datos['nombre'], function (): void {
            if (MetodoPago::query()->where('activo', true)->doesntExist()) {
                throw new ConfiguracionInvalida('Debe quedar al menos un método de pago activo.');
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Método de pago guardado.']);

        return back();
    }
}
