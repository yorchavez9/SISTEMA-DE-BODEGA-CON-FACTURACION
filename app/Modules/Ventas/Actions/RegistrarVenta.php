<?php

namespace App\Modules\Ventas\Actions;

use App\Models\User;
use App\Modules\Caja\Enums\TipoMovimientoCaja;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Actions\ReservarComprobante;
use App\Modules\Inventario\Enums\TipoMovimiento;
use App\Modules\Inventario\Services\LineaStock;
use App\Modules\Inventario\Services\StockService;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Ventas\Enums\EstadoCotizacion;
use App\Modules\Ventas\Exceptions\OperacionDeVentaInvalida;
use App\Modules\Ventas\Models\Cotizacion;
use App\Modules\Ventas\Models\Venta;
use App\Modules\Ventas\Services\Cobro;
use App\Modules\Ventas\Services\DatosVenta;
use App\Modules\Ventas\Services\LineaVenta;
use App\Support\Dinero;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Cobra un carrito: guarda la venta, descuenta el stock, registra el dinero y
 * reserva el número del comprobante, todo o nada. Repetir el mismo `uuid` devuelve la venta ya hecha.
 */
class RegistrarVenta
{
    public function __construct(
        private readonly CajaService $cajas,
        private readonly StockService $stock,
        private readonly Auditor $auditor,
        private readonly ReservarComprobante $comprobantes,
    ) {}

    public function ejecutar(User $usuario, Sucursal $sucursal, DatosVenta $datos): Venta
    {
        $sesion = $this->cajas->exigir($usuario, $sucursal);

        try {
            return DB::transaction(fn (): Venta => $this->registrar($usuario, $sucursal, $sesion, $datos), attempts: 3);
        } catch (UniqueConstraintViolationException $error) {
            return $this->repetida($usuario, $sucursal, $datos->uuid) ?? throw $error;
        }
    }

    /**
     * La venta ya registrada con ese uuid, solo si es de quien reintenta: un uuid
     * ajeno no debe devolver la venta (y el cobro) de otra persona.
     */
    private function repetida(User $usuario, Sucursal $sucursal, string $uuid): ?Venta
    {
        $venta = Venta::query()->where('uuid', $uuid)->first();

        if ($venta !== null && ($venta->user_id !== $usuario->id || $venta->sucursal_id !== $sucursal->id)) {
            throw new OperacionDeVentaInvalida('No se pudo registrar la venta. Recarga la página y vuelve a intentarlo.');
        }

        return $venta;
    }

    private function registrar(User $usuario, Sucursal $sucursal, SesionCaja $sesion, DatosVenta $datos): Venta
    {
        // El orden de los bloqueos es siempre caja, cliente, ventas, stock y serie.
        $sesion = $this->cajas->bloquear($sesion);
        $repetida = $this->repetida($usuario, $sucursal, $datos->uuid);

        if ($repetida !== null) {
            return $repetida;
        }

        $total = $datos->suma('total');
        $cobro = new Cobro($total, $datos->entregas, $datos->venceEl !== null, config()->string('bodega.moneda_minima'));

        if (! $cobro->saldo->esCero()) {
            $this->comprobarCredito($datos->cliente, $cobro->saldo);
        }

        $venta = Venta::create([
            'uuid' => $datos->uuid,
            'sucursal_id' => $sucursal->id,
            'sesion_caja_id' => $sesion->id,
            'cliente_id' => $datos->cliente?->id,
            'user_id' => $usuario->id,
            'tipo_documento' => $datos->documento,
            'modo_envio' => $datos->modoEnvio,
            'igv_tasa' => $datos->igvTasa,
            'subtotal' => (string) $datos->suma('base'),
            'descuento' => (string) $datos->suma('descuento'),
            'impuestos' => (string) $datos->suma('impuesto'),
            'icbper' => (string) $datos->suma('icbper'),
            'total' => (string) $total,
            'redondeo' => (string) $cobro->redondeo,
            'saldo' => (string) $cobro->saldo,
            'vence_el' => $datos->venceEl,
            'detraccion' => $datos->detraccion,
        ]);

        if ($datos->cotizacionId !== null) {
            $this->cerrarCotizacion($datos->cotizacionId, $sucursal, $venta);
        }

        $costos = $this->descontarStock($usuario, $sucursal, $venta, $datos->lineas);

        foreach ($datos->lineas as $indice => $linea) {
            $venta->detalles()->create([
                'producto_id' => $linea->producto->id,
                'descripcion' => $linea->producto->nombre,
                'presentacion' => $linea->presentacion->nombre ?? $linea->producto->unidad->nombre,
                'unidad_sunat' => ($linea->presentacion->unidad ?? $linea->producto->unidad)->codigo_sunat,
                'cantidad' => (string) $linea->cantidad,
                'factor' => $linea->factor,
                'precio_unitario' => $linea->precio,
                'descuento' => (string) $linea->descuento,
                'tip_afe_igv' => $linea->producto->tip_afe_igv,
                'base' => (string) $linea->base,
                'impuesto' => (string) $linea->impuesto,
                'icbper' => (string) $linea->icbper,
                'total' => (string) $linea->total,
                'costo_unitario' => $costos[$indice] ?? null,
            ]);
        }

        foreach ($cobro->pagos as $pago) {
            $venta->pagos()->create([
                'metodo_pago_id' => $pago['metodo']->id,
                'monto' => (string) $pago['monto'],
                'recibido' => (string) $pago['recibido'],
                'vuelto' => (string) $pago['vuelto'],
                'referencia' => $pago['referencia'],
            ]);
            $this->cajas->registrar($sesion, $pago['metodo'], TipoMovimientoCaja::Venta, $pago['monto'], $usuario, $venta, $venta->nombre());
        }

        if (! $datos->suma('descuento')->esCero()) {
            $this->auditor->registrar(AccionAuditada::DescuentoAplicado, $usuario, $venta, $venta->nombre(), despues: [
                'descuento' => $venta->descuento,
                'total' => $venta->total,
            ]);
        }

        // Al final: así la serie queda bloqueada el menor tiempo posible.
        $this->comprobantes->venta($venta);

        return $venta;
    }

    /**
     * @param  list<LineaVenta>  $lineas
     * @return array<int, string> Costo por unidad base, por índice de línea. Los servicios no tienen.
     */
    private function descontarStock(User $usuario, Sucursal $sucursal, Venta $venta, array $lineas): array
    {
        $conStock = array_filter($lineas, fn (LineaVenta $linea): bool => ! $linea->producto->es_servicio);

        if ($conStock === []) {
            return [];
        }

        $movimientos = $this->stock->mover(
            $sucursal,
            TipoMovimiento::Venta,
            $usuario,
            array_map(fn (LineaVenta $linea): LineaStock => new LineaStock($linea->producto, $linea->unidades->negada()), array_values($conStock)),
            $venta,
            $venta->nombre(),
        );

        return array_combine(array_keys($conStock), array_column($movimientos, 'costo_unitario'));
    }

    /** El límite es por cliente en toda la empresa, no por sucursal. */
    /** Una cotización se vende una sola vez, en su sucursal y mientras está vigente. */
    private function cerrarCotizacion(int $id, Sucursal $sucursal, Venta $venta): void
    {
        $cotizacion = Cotizacion::query()->where('sucursal_id', $sucursal->id)->lockForUpdate()->find($id)
            ?? throw new OperacionDeVentaInvalida('La cotización no es de esta sucursal.');

        if (! $cotizacion->abierta()) {
            throw new OperacionDeVentaInvalida("{$cotizacion->numero()} ya está ".mb_strtolower($cotizacion->situacion()['etiqueta']).'. Quítala del carrito para cobrar.');
        }

        $cotizacion->update(['estado' => EstadoCotizacion::Aceptada, 'venta_id' => $venta->id]);
    }

    private function comprobarCredito(?Cliente $cliente, Dinero $nuevo): void
    {
        if ($cliente === null) {
            throw new OperacionDeVentaInvalida('Elige un cliente para fiar.');
        }

        $cliente = Cliente::query()->lockForUpdate()->findOrFail($cliente->id);
        // Lectura con bloqueo: otra caja pudo fiarle después de empezar esta transacción.
        $deuda = Dinero::de((string) Venta::query()->where('cliente_id', $cliente->id)->where('saldo', '>', 0)->sharedLock()->sum('saldo'));
        $disponible = Dinero::de($cliente->limite_credito)->restar($deuda);

        if ($nuevo->esMayorQue($disponible)) {
            throw new OperacionDeVentaInvalida(Dinero::de($cliente->limite_credito)->esCero()
                ? "{$cliente->nombre} no tiene crédito autorizado."
                : 'No alcanza el crédito de '.$cliente->nombre.'. Le quedan S/ '.($disponible->esNegativo() ? Dinero::cero() : $disponible).'.');
        }
    }
}
