<?php

namespace Tests\Soporte;

use App\Modules\Catalogo\Enums\AfectacionIgv;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\UnidadMedida;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Inventario\Models\Existencia;

trait CreaProductos
{
    /** @param  array<string, mixed>  $datos */
    protected function producto(string $nombre = 'Arroz', string $unidad = 'NIU', array $datos = []): Producto
    {
        return Producto::query()->create([
            'codigo_interno' => 'T'.uniqid(),
            'nombre' => $nombre,
            'unidad_id' => UnidadMedida::query()->where('codigo_sunat', $unidad)->value('id'),
            'tip_afe_igv' => AfectacionIgv::Gravado,
            'precio_venta' => '5.00',
            ...$datos,
        ])->refresh();
    }

    protected function principal(): Sucursal
    {
        return Sucursal::query()->where('empresa_id', Empresa::principal()->id)->where('cod_local', Sucursal::COD_PRINCIPAL)->firstOrFail();
    }

    protected function sucursal(string $nombre = 'Norte', string $codigo = '0001'): Sucursal
    {
        return Sucursal::query()->create(['empresa_id' => Empresa::principal()->id, 'nombre' => $nombre, 'cod_local' => $codigo])->refresh();
    }

    protected function existencia(Producto $producto, Sucursal $sucursal): Existencia
    {
        return Existencia::query()->where('producto_id', $producto->id)->where('sucursal_id', $sucursal->id)->firstOrFail();
    }
}
