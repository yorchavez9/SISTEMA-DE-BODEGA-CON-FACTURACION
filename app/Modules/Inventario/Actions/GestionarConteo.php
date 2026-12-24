<?php

namespace App\Modules\Inventario\Actions;

use App\Models\User;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Enums\EstadoConteo;
use App\Modules\Inventario\Enums\TipoMovimiento;
use App\Modules\Inventario\Exceptions\OperacionDeInventarioInvalida;
use App\Modules\Inventario\Exceptions\StockInsuficiente;
use App\Modules\Inventario\Models\Conteo;
use App\Modules\Inventario\Models\ConteoDetalle;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Services\LineaStock;
use App\Modules\Inventario\Services\StockService;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use App\Support\Cantidad;
use Illuminate\Support\Facades\DB;

class GestionarConteo
{
    public function __construct(private readonly StockService $stock, private readonly Auditor $auditor) {}

    public function abrir(User $usuario, Sucursal $sucursal, ?int $categoria, ?string $nota): Conteo
    {
        return DB::transaction(function () use ($usuario, $sucursal, $categoria, $nota): Conteo {
            // Dos conteos a la vez ajustarían dos veces el mismo producto.
            Sucursal::query()->lockForUpdate()->findOrFail($sucursal->id);

            if (Conteo::query()->where('sucursal_id', $sucursal->id)->where('estado', EstadoConteo::Abierto)->exists()) {
                throw new OperacionDeInventarioInvalida("Ya hay un conteo en curso en {$sucursal->nombre}. Termínalo o cancélalo antes de empezar otro.");
            }

            $conteo = Conteo::query()->create([
                'sucursal_id' => $sucursal->id,
                'categoria_id' => $categoria,
                'estado' => EstadoConteo::Abierto,
                'nota' => $nota,
                'user_id' => $usuario->id,
            ]);
            $this->auditor->registrar(AccionAuditada::ConteoAbierto, $usuario, $conteo, $conteo->nombre(), despues: ['alcance' => $conteo->alcance()]);

            return $conteo;
        });
    }

    /** Anota lo contado junto con el stock de ese momento. Sin cantidad, el producto vuelve a quedar sin contar. */
    public function anotar(User $usuario, Conteo $conteo, Producto $producto, ?Cantidad $contada): ?ConteoDetalle
    {
        // Con el conteo bloqueado, una anotación no se cruza con su aplicación.
        return DB::transaction(function () use ($usuario, $conteo, $producto, $contada): ?ConteoDetalle {
            $conteo = Conteo::query()->lockForUpdate()->findOrFail($conteo->id);

            return $this->anotarBloqueado($usuario, $conteo, $producto, $contada);
        });
    }

    private function anotarBloqueado(User $usuario, Conteo $conteo, Producto $producto, ?Cantidad $contada): ?ConteoDetalle
    {
        $this->exigirAbierto($conteo);

        if (! $conteo->productos()->whereKey($producto->id)->exists()) {
            throw new OperacionDeInventarioInvalida("{$producto->nombre} no entra en este conteo.");
        }

        if ($contada === null) {
            $conteo->detalles()->where('producto_id', $producto->id)->delete();

            return null;
        }

        if ($contada->esNegativa()) {
            throw new OperacionDeInventarioInvalida('La cantidad contada no puede ser negativa.');
        }

        if (! $producto->unidad->permite_decimales && ! $contada->esEntera()) {
            throw new OperacionDeInventarioInvalida("{$producto->nombre} se cuenta en unidades enteras.");
        }

        $esperada = Existencia::query()->where('producto_id', $producto->id)->where('sucursal_id', $conteo->sucursal_id)->value('cantidad') ?? '0';

        return $conteo->detalles()->updateOrCreate(
            ['producto_id' => $producto->id],
            ['contada' => (string) $contada, 'esperada' => (string) Cantidad::de((string) $esperada), 'user_id' => $usuario->id],
        );
    }

    /** Ajusta solo la diferencia de cada producto contado: lo vendido mientras se contaba se respeta. */
    public function aplicar(User $usuario, Conteo $conteo): int
    {
        return DB::transaction(function () use ($usuario, $conteo): int {
            $conteo = Conteo::query()->lockForUpdate()->findOrFail($conteo->id);
            $this->exigirAbierto($conteo);

            $lineas = array_values($conteo->detalles()->with('producto.unidad')->orderBy('producto_id')->get()
                ->reject(fn (ConteoDetalle $detalle): bool => $detalle->diferencia()->esCero())
                ->map(fn (ConteoDetalle $detalle): LineaStock => new LineaStock($detalle->producto, $detalle->diferencia()))
                ->all());

            if ($lineas !== []) {
                try {
                    $this->stock->mover($conteo->sucursal, TipoMovimiento::Ajuste, $usuario, $lineas, $conteo, $conteo->nombre());
                } catch (StockInsuficiente $error) {
                    throw new OperacionDeInventarioInvalida($error->getMessage().' Se vendió después de contarlo: vuelve a contarlo.');
                }
            }

            $conteo->forceFill(['estado' => EstadoConteo::Aplicado, 'user_cierra_id' => $usuario->id, 'cerrado_at' => now()])->save();
            $this->auditor->registrar(AccionAuditada::ConteoAplicado, $usuario, $conteo, $conteo->nombre(), despues: ['ajustes' => count($lineas)]);

            return count($lineas);
        }, attempts: 3);
    }

    public function cancelar(User $usuario, Conteo $conteo): void
    {
        DB::transaction(function () use ($usuario, $conteo): void {
            $conteo = Conteo::query()->lockForUpdate()->findOrFail($conteo->id);
            $this->exigirAbierto($conteo);
            $conteo->forceFill(['estado' => EstadoConteo::Cancelado, 'user_cierra_id' => $usuario->id, 'cerrado_at' => now()])->save();
            $this->auditor->registrar(AccionAuditada::ConteoCancelado, $usuario, $conteo, $conteo->nombre());
        });
    }

    private function exigirAbierto(Conteo $conteo): void
    {
        if ($conteo->estado !== EstadoConteo::Abierto) {
            throw new OperacionDeInventarioInvalida("{$conteo->nombre()} ya está {$conteo->estado->etiqueta()}.");
        }
    }
}
