<?php

namespace App\Modules\Configuracion\Services;

use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Ventas\Models\Venta;

/**
 * Lo que falta para que una bodega recién instalada empiece a vender, en el
 * orden en que conviene hacerlo. Deja de mostrarse cuando lo necesario está
 * hecho; la facturación electrónica es opcional (se puede vender con notas de venta).
 */
class PrimerosPasos
{
    /**
     * @return list<array{clave: string, titulo: string, descripcion: string, ruta: string, hecho: bool, opcional: bool}>|null
     */
    public function pendientes(): ?array
    {
        $empresa = Empresa::principal();

        $pasos = [
            $this->paso('empresa', 'Datos de tu empresa', 'RUC y razón social, como figuran en tu ficha RUC.', route('configuracion.empresas.index', absolute: false), filled($empresa->ruc) && filled($empresa->razon_social)),
            $this->paso('regimen', 'Régimen tributario', 'Define cómo se calculan los impuestos. Sin él no se puede cobrar.', route('configuracion.empresas.index', absolute: false), $empresa->regimen !== null),
            $this->paso('productos', 'Tus productos', 'Créalos uno a uno o impórtalos desde Excel.', route('productos.index', absolute: false), Producto::query()->exists()),
            $this->paso('stock', 'Stock inicial', 'Registra una compra o un ingreso para tener qué vender.', route('inventario.index', absolute: false), Existencia::query()->where('cantidad', '>', 0)->exists()),
            $this->paso('caja', 'Abrir la caja', 'Cuenta el efectivo con que empiezas el día.', route('caja.index', absolute: false), SesionCaja::query()->exists()),
            $this->paso('venta', 'Primera venta', 'Escanea o busca un producto y cobra.', route('pos.index', absolute: false), Venta::query()->exists()),
            $this->paso('facturacion', 'Boletas y facturas electrónicas', 'Conecta tu cuenta de facturación para emitir ante SUNAT.', route('configuracion.empresas.index', absolute: false), ConexionFacturacion::query()->exists(), opcional: true),
        ];

        $necesarios = array_filter($pasos, fn (array $paso): bool => ! $paso['opcional']);

        return collect($necesarios)->every('hecho') ? null : $pasos;
    }

    /** @return array{clave: string, titulo: string, descripcion: string, ruta: string, hecho: bool, opcional: bool} */
    private function paso(string $clave, string $titulo, string $descripcion, string $ruta, bool $hecho, bool $opcional = false): array
    {
        return compact('clave', 'titulo', 'descripcion', 'ruta', 'hecho', 'opcional');
    }
}
