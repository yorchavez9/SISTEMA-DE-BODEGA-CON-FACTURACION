<?php

namespace App\Modules\Inventario\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

#[Signature('inventario:verificar')]
#[Description('Compara las existencias con la suma del kardex y con sus lotes')]
class VerificarStockCommand extends Command
{
    public function handle(): int
    {
        $kardex = DB::table('movimientos_stock')
            ->select('producto_id', 'sucursal_id')
            ->selectRaw('SUM(cantidad) as total')
            ->groupBy('producto_id', 'sucursal_id');

        $diferencias = DB::table('existencias')
            ->leftJoinSub($kardex, 'kardex', fn ($union) => $union
                ->on('kardex.producto_id', 'existencias.producto_id')
                ->on('kardex.sucursal_id', 'existencias.sucursal_id'))
            ->whereRaw('existencias.cantidad <> COALESCE(kardex.total, 0)')
            ->get(['existencias.producto_id', 'existencias.sucursal_id', 'existencias.cantidad', 'kardex.total']);

        // Los lotes son parte del stock: nunca pueden sumar más que él.
        $lotes = DB::table('lotes')
            ->leftJoin('existencias', fn ($union) => $union
                ->on('existencias.producto_id', 'lotes.producto_id')
                ->on('existencias.sucursal_id', 'lotes.sucursal_id'))
            ->groupBy('lotes.producto_id', 'lotes.sucursal_id', 'existencias.cantidad')
            ->havingRaw('SUM(lotes.cantidad) > COALESCE(existencias.cantidad, 0)')
            ->get(['lotes.producto_id', 'lotes.sucursal_id', 'existencias.cantidad', DB::raw('SUM(lotes.cantidad) as en_lotes')]);

        if ($diferencias->isEmpty() && $lotes->isEmpty()) {
            $this->info('El stock coincide con el kardex.');

            return self::SUCCESS;
        }

        if ($diferencias->isNotEmpty()) {
            Log::critical('El stock no coincide con el kardex.', ['diferencias' => $diferencias->all()]);
            $this->error("Hay {$diferencias->count()} existencias que no coinciden con el kardex. El detalle está en el registro.");
        }

        if ($lotes->isNotEmpty()) {
            Log::critical('Los lotes suman más que el stock.', ['lotes' => $lotes->all()]);
            $this->error("Hay {$lotes->count()} productos cuyos lotes suman más que su stock. El detalle está en el registro.");
        }

        return self::FAILURE;
    }
}
