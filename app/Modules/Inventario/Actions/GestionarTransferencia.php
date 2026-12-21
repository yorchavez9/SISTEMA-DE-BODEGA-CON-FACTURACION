<?php

namespace App\Modules\Inventario\Actions;

use App\Models\User;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Enums\EstadoTransferencia;
use App\Modules\Inventario\Enums\TipoMovimiento;
use App\Modules\Inventario\Exceptions\OperacionDeInventarioInvalida;
use App\Modules\Inventario\Models\Transferencia;
use App\Modules\Inventario\Models\TransferenciaDetalle;
use App\Modules\Inventario\Services\ControlLotes;
use App\Modules\Inventario\Services\EntradaLote;
use App\Modules\Inventario\Services\LineaStock;
use App\Modules\Inventario\Services\StockService;
use App\Support\Cantidad;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * El stock sale del origen al enviar y entra al destino al recibir. Mientras
 * tanto no está en ninguna sucursal.
 */
class GestionarTransferencia
{
    public function __construct(private readonly StockService $stock, private readonly ControlLotes $lotes) {}

    /** @param  array<int, string>  $cantidades  Por ID de producto. */
    public function enviar(User $usuario, Sucursal $origen, Sucursal $destino, array $cantidades, ?string $nota): Transferencia
    {
        if ($origen->is($destino)) {
            throw new OperacionDeInventarioInvalida('Elige una sucursal de destino distinta.');
        }

        return DB::transaction(function () use ($usuario, $origen, $destino, $cantidades, $nota): Transferencia {
            $transferencia = Transferencia::create([
                'sucursal_origen_id' => $origen->id,
                'sucursal_destino_id' => $destino->id,
                'estado' => EstadoTransferencia::Enviada,
                'nota' => $nota,
                'user_envia_id' => $usuario->id,
            ]);

            $lineas = [];

            foreach (Producto::query()->with('unidad')->findMany(array_keys($cantidades)) as $producto) {
                $lineas[] = new LineaStock($producto, Cantidad::de($cantidades[$producto->id])->negada());
            }

            foreach ($this->stock->mover($origen, TipoMovimiento::TransferenciaEnviada, $usuario, $lineas, $transferencia, "Hacia {$destino->nombre}") as $movimiento) {
                $transferencia->detalles()->create([
                    'producto_id' => $movimiento->producto_id,
                    'cantidad_enviada' => (string) Cantidad::de($movimiento->cantidad)->negada(),
                    'costo_unitario' => $movimiento->costo_unitario,
                ]);
            }

            return $transferencia;
        }, attempts: 3);
    }

    /** @param  array<int, array{cantidad: string, motivo: string|null}>  $recibido  Por ID de detalle. */
    public function recibir(User $usuario, Transferencia $transferencia, array $recibido): void
    {
        $this->cerrar($usuario, $transferencia, EstadoTransferencia::Recibida, function (Transferencia $transferencia, Collection $detalles) use ($usuario, $recibido): void {
            $lineas = [];

            foreach ($detalles as $detalle) {
                $dato = $recibido[$detalle->id] ?? throw new OperacionDeInventarioInvalida("Falta indicar cuánto llegó de {$detalle->producto->nombre}.");
                $cantidad = Cantidad::de($dato['cantidad']);
                $enviada = Cantidad::de($detalle->cantidad_enviada);

                if ($cantidad->esNegativa() || $cantidad->esMayorQue($enviada)) {
                    throw new OperacionDeInventarioInvalida("De {$detalle->producto->nombre} se enviaron {$enviada->legible()}: no puede llegar más.");
                }

                $completa = $cantidad->esIgualA($enviada);

                if (! $completa && blank($dato['motivo'])) {
                    throw new OperacionDeInventarioInvalida("Explica por qué llegó menos de {$detalle->producto->nombre}.");
                }

                $detalle->update(['cantidad_recibida' => (string) $cantidad, 'motivo_diferencia' => $completa ? null : $dato['motivo']]);

                if (! $cantidad->esCero()) {
                    // Llega con las mismas fechas con que salió.
                    $lineas[] = new LineaStock($detalle->producto, $cantidad, $detalle->costo_unitario, $this->devueltos($transferencia, $detalle, $cantidad));
                }
            }

            $this->stock->mover($transferencia->destino, TipoMovimiento::TransferenciaRecibida, $usuario, $lineas, $transferencia, "Desde {$transferencia->origen->nombre}");
        });
    }

    public function anular(User $usuario, Transferencia $transferencia): void
    {
        $this->cerrar($usuario, $transferencia, EstadoTransferencia::Anulada, function (Transferencia $transferencia, Collection $detalles) use ($usuario): void {
            $lineas = [];

            foreach ($detalles as $detalle) {
                $cantidad = Cantidad::de($detalle->cantidad_enviada);
                $lineas[] = new LineaStock($detalle->producto, $cantidad, $detalle->costo_unitario, $this->devueltos($transferencia, $detalle, $cantidad));
            }

            $this->stock->mover($transferencia->origen, TipoMovimiento::TransferenciaAnulada, $usuario, $lineas, $transferencia);
        });
    }

    /** @return list<EntradaLote> */
    private function devueltos(Transferencia $transferencia, TransferenciaDetalle $detalle, Cantidad $cantidad): array
    {
        return $this->lotes->porDevolver($transferencia, $detalle->producto, TipoMovimiento::TransferenciaEnviada, [TipoMovimiento::TransferenciaRecibida, TipoMovimiento::TransferenciaAnulada], $cantidad);
    }

    /** @param  Closure(Transferencia, Collection<int, TransferenciaDetalle>): void  $operacion */
    private function cerrar(User $usuario, Transferencia $transferencia, EstadoTransferencia $estado, Closure $operacion): void
    {
        DB::transaction(function () use ($usuario, $transferencia, $estado, $operacion): void {
            // El bloqueo impide que se reciba y se anule a la vez.
            $transferencia = Transferencia::query()->lockForUpdate()->findOrFail($transferencia->id);

            if ($transferencia->estado !== EstadoTransferencia::Enviada) {
                throw new OperacionDeInventarioInvalida('Esta transferencia ya fue recibida o anulada.');
            }

            $operacion($transferencia, $transferencia->detalles()->with('producto.unidad')->get());

            $transferencia->forceFill(['estado' => $estado, 'user_cierra_id' => $usuario->id, 'cerrada_at' => now()])->save();
        }, attempts: 3);
    }
}
