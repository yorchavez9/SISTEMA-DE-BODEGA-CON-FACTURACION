<?php

namespace App\Modules\Inventario\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

#[Signature('inventario:verificar')]
#[Description('Compara las existencias con la suma del kardex')]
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

        if ($diferencias->isEmpty()) {
            $this->info('El stock coincide con el kardex.');

            return self::SUCCESS;
        }

        Log::critical('El stock no coincide con el kardex.', ['diferencias' => $diferencias->all()]);
        $this->error("Hay {$diferencias->count()} existencias que no coinciden con el kardex. El detalle está en el registro.");

        return self::FAILURE;
    }
}
