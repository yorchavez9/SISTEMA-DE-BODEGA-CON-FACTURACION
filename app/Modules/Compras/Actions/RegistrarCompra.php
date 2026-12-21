<?php

namespace App\Modules\Compras\Actions;

use App\Models\User;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Compras\Enums\CondicionPago;
use App\Modules\Compras\Exceptions\OperacionDeCompraInvalida;
use App\Modules\Compras\Models\Compra;
use App\Modules\Compras\Services\CalculoCompra;
use App\Modules\Compras\Services\LineaCompra;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Enums\TipoMovimiento;
use App\Modules\Inventario\Services\EntradaLote;
use App\Modules\Inventario\Services\LineaStock;
use App\Modules\Inventario\Services\StockService;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Ingresa la mercadería con su costo y deja la deuda o el pago registrado. */
class RegistrarCompra
{
    public function __construct(
        private readonly StockService $stock,
        private readonly PagarCompra $pagos,
        private readonly CajaService $cajas,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @param  array<string, mixed>  $cabecera  Validada por `RegistrarCompraRequest`.
     * @param  list<LineaCompra>  $lineas
     * @param  array{metodo: MetodoPago, referencia: string|null, sesion: SesionCaja|null}|null  $pago  Obligatorio al contado.
     */
    public function ejecutar(User $usuario, Sucursal $sucursal, array $cabecera, array $lineas, ?array $pago): Compra
    {
        try {
            return DB::transaction(fn (): Compra => $this->registrar($usuario, $sucursal, $cabecera, $lineas, $pago), attempts: 3);
        } catch (UniqueConstraintViolationException) {
            // Dos envíos a la vez pasan la validación; el índice único detiene al segundo.
            throw new OperacionDeCompraInvalida('Ya registraste este documento de este proveedor.');
        }
    }

    /**
     * @param  array<string, mixed>  $cabecera
     * @param  list<LineaCompra>  $lineas
     * @param  array{metodo: MetodoPago, referencia: string|null, sesion: SesionCaja|null}|null  $pago
     */
    private function registrar(User $usuario, Sucursal $sucursal, array $cabecera, array $lineas, ?array $pago): Compra
    {
        // La caja se bloquea antes que el stock, como en las ventas.
        if (($pago['sesion'] ?? null) !== null) {
            $this->cajas->bloquear($pago['sesion']);
        }

        $calculo = new CalculoCompra($lineas, $cabecera['igv_tasa'], $cabecera['importes_con_igv'], $cabecera['credito_fiscal']);

        $compra = Compra::create([
            ...$cabecera,
            'sucursal_id' => $sucursal->id,
            'user_id' => $usuario->id,
            'subtotal' => (string) $calculo->subtotal,
            'impuestos' => (string) $calculo->impuestos,
            'total' => (string) $calculo->total,
            'saldo' => (string) $calculo->total,
        ]);
        $compra->load('proveedor');

        $entradas = [];

        foreach ($lineas as $linea) {
            $costo = $calculo->costoUnitario($linea);

            $compra->detalles()->create([
                'producto_id' => $linea->producto->id,
                'presentacion' => $linea->presentacion,
                'cantidad' => (string) $linea->cantidad,
                'factor' => $linea->factor,
                'importe' => (string) $linea->importe,
                'costo_unitario' => $costo,
                'vence_el' => $linea->venceEl,
                'lote' => $linea->lote,
            ]);
            $entradas[] = new LineaStock($linea->producto, $linea->unidades(), $costo, $linea->venceEl === null ? [] : [
                new EntradaLote($linea->venceEl, $linea->lote, $linea->unidades()),
            ]);
        }

        $motivo = "{$compra->documento()} de {$compra->proveedor->nombre}";
        $this->stock->mover($sucursal, TipoMovimiento::Compra, $usuario, $entradas, $compra, $motivo);

        if ($compra->condicion === CondicionPago::Contado && $pago !== null) {
            $this->pagos->pagar($usuario, $compra, $calculo->total, $pago['metodo'], $pago['referencia'], $pago['sesion']);
        }

        $this->auditor->registrar(AccionAuditada::CompraRegistrada, $usuario, $compra, $motivo, despues: [
            'total' => $compra->total,
            'condicion' => $compra->condicion->etiqueta(),
        ]);

        return $compra;
    }
}
