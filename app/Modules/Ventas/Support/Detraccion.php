<?php

namespace App\Modules\Ventas\Support;

use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Ventas\Enums\DocumentoVenta;
use App\Modules\Ventas\Exceptions\OperacionDeVentaInvalida;
use App\Modules\Ventas\Services\LineaVenta;
use App\Support\Dinero;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Sistema de detracciones (SPOT). La factura de un bien sujeto que supera el
 * umbral lo indica, con el código del bien, el porcentaje, el monto y la cuenta
 * del Banco de la Nación del vendedor. Qué bienes y qué porcentaje lo confirma
 * el contador: aquí solo se propone el del catálogo 54 de SUNAT.
 */
final class Detraccion
{
    /** No se aplica si el importe de la operación es igual o menor. */
    public const string UMBRAL = '700.00';

    /**
     * Catálogo 54 (bienes y servicios sujetos), con el porcentaje de la tabla
     * de SUNAT. Nulo cuando no está confirmado: lo escribe el contador.
     *
     * @var array<string, array{0: string, 1: string|null}>
     */
    public const array CATALOGO = [
        '001' => ['Azúcar y melaza de caña', '10'],
        '003' => ['Alcohol etílico', '10'],
        '004' => ['Recursos hidrobiológicos', '4'],
        '005' => ['Maíz amarillo duro', '4'],
        '007' => ['Caña de azúcar', '10'],
        '008' => ['Madera', '4'],
        '009' => ['Arena y piedra', '10'],
        '010' => ['Residuos, subproductos, desechos', '15'],
        '011' => ['Bienes gravados con el IGV por renuncia a la exoneración', '10'],
        '014' => ['Carnes y despojos comestibles', '4'],
        '016' => ['Aceite de pescado', '10'],
        '017' => ['Harina, polvo y pellets de pescado', '4'],
        '019' => ['Arrendamiento de bienes muebles', '10'],
        '020' => ['Mantenimiento y reparación de bienes muebles', '12'],
        '021' => ['Movimiento de carga', '10'],
        '022' => ['Otros servicios empresariales', '12'],
        '023' => ['Leche', '4'],
        '024' => ['Comisión mercantil', '10'],
        '025' => ['Fabricación de bienes por encargo', '10'],
        '026' => ['Servicio de transporte de personas', '10'],
        '027' => ['Servicio de transporte de carga', '4'],
        '031' => ['Oro gravado con el IGV', '10'],
        '032' => ['Páprika y otros frutos de los géneros capsicum o pimienta', '10'],
        '034' => ['Minerales metálicos no auríferos', '10'],
        '035' => ['Bienes exonerados del IGV', '1.5'],
        '037' => ['Demás servicios gravados con el IGV', '12'],
        '039' => ['Minerales no metálicos', '10'],
        '041' => ['Plomo', '15'],
    ];

    /**
     * Lo que va en la factura, o nulo si no corresponde.
     *
     * @param  list<LineaVenta>  $lineas
     * @return array{codigo: string, porcentaje: string, monto: string, cuenta: string}|null
     */
    public static function calcular(DocumentoVenta $documento, Empresa $empresa, array $lineas, Dinero $total): ?array
    {
        if ($documento !== DocumentoVenta::Factura || ! $total->esMayorQue(Dinero::de(self::UMBRAL))) {
            return null;
        }

        $sujetos = [];

        foreach ($lineas as $linea) {
            $producto = $linea->producto;

            if ($producto->detraccion_codigo !== null && $producto->detraccion_porcentaje !== null) {
                $sujetos[$producto->detraccion_codigo.'|'.BigDecimal::of($producto->detraccion_porcentaje)->toScale(2)] = [$producto->detraccion_codigo, $producto->detraccion_porcentaje];
            }
        }

        if ($sujetos === []) {
            return null;
        }

        // Una factura declara un solo bien sujeto.
        if (count($sujetos) > 1) {
            throw new OperacionDeVentaInvalida('Esta factura junta productos con distinta detracción. Emite una factura por cada uno.');
        }

        if (blank($empresa->cuenta_detracciones)) {
            throw new OperacionDeVentaInvalida('Esta factura está sujeta a detracción: registra la cuenta del Banco de la Nación en Configuración, Empresa, Régimen y boletas.');
        }

        [$codigo, $porcentaje] = array_values($sujetos)[0];

        return [
            'codigo' => $codigo,
            'porcentaje' => (string) BigDecimal::of($porcentaje)->toScale(2),
            'monto' => (string) $total->decimal()->multipliedBy($porcentaje)->dividedBy(100, 2, RoundingMode::HalfUp),
            'cuenta' => (string) $empresa->cuenta_detracciones,
        ];
    }
}
