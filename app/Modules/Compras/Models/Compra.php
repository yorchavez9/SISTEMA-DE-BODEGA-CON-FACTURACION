<?php

namespace App\Modules\Compras\Models;

use App\Models\User;
use App\Modules\Compras\Enums\ComprobanteCompra;
use App\Modules\Compras\Enums\CondicionPago;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Terceros\Enums\TipoDocumento;
use App\Modules\Terceros\Models\Proveedor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $proveedor_id
 * @property int $sucursal_id
 * @property int $user_id
 * @property ComprobanteCompra $tipo_comprobante
 * @property string|null $serie
 * @property string|null $numero
 * @property CarbonImmutable $fecha
 * @property CondicionPago $condicion
 * @property CarbonImmutable|null $vence_el
 * @property string $igv_tasa
 * @property bool $importes_con_igv
 * @property bool $credito_fiscal El IGV se recupera y no forma parte del costo.
 * @property string $subtotal
 * @property string $impuestos
 * @property string $total
 * @property string $saldo Lo que falta pagar.
 * @property bool|null $vigente Nulo si está anulada.
 * @property CarbonImmutable|null $anulada_at
 * @property string|null $motivo_anulacion
 * @property array<string, mixed>|null $sunat Lo que respondió SUNAT por medio de la API.
 * @property CarbonImmutable|null $sunat_consultada_at
 * @property-read Proveedor $proveedor
 * @property-read Sucursal $sucursal
 * @property-read User $usuario
 */
#[Fillable([
    'proveedor_id', 'sucursal_id', 'user_id', 'tipo_comprobante', 'serie', 'numero', 'fecha', 'condicion', 'vence_el',
    'igv_tasa', 'importes_con_igv', 'credito_fiscal', 'subtotal', 'impuestos', 'total', 'saldo',
])]
class Compra extends Model
{
    protected $table = 'compras';

    /** @return BelongsTo<Proveedor, $this> */
    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    /** @return BelongsTo<Sucursal, $this> */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<CompraDetalle, $this> */
    public function detalles(): HasMany
    {
        return $this->hasMany(CompraDetalle::class);
    }

    /** @return HasMany<PagoProveedor, $this> */
    public function pagos(): HasMany
    {
        return $this->hasMany(PagoProveedor::class);
    }

    public function documento(): string
    {
        return $this->tipo_comprobante === ComprobanteCompra::Ninguno
            ? "Compra N.º {$this->id}"
            : "{$this->tipo_comprobante->etiqueta()} {$this->serie}-{$this->numero}";
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo_comprobante' => ComprobanteCompra::class,
            'condicion' => CondicionPago::class,
            'fecha' => 'immutable_date',
            'vence_el' => 'immutable_date',
            'igv_tasa' => 'decimal:2',
            'importes_con_igv' => 'boolean',
            'credito_fiscal' => 'boolean',
            'subtotal' => 'decimal:2',
            'impuestos' => 'decimal:2',
            'total' => 'decimal:2',
            'saldo' => 'decimal:2',
            'vigente' => 'boolean',
            'anulada_at' => 'immutable_datetime',
            'sunat' => 'array',
            'sunat_consultada_at' => 'immutable_datetime',
        ];
    }

    /** Por qué no se puede consultar en SUNAT, o nulo si se puede. */
    public function motivoParaNoValidar(): ?string
    {
        return match (true) {
            ! in_array($this->tipo_comprobante, [ComprobanteCompra::Factura, ComprobanteCompra::Boleta], true) => 'Solo se validan facturas y boletas.',
            $this->proveedor->tipo_doc !== TipoDocumento::Ruc || preg_match('/^\d{11}$/', (string) $this->proveedor->num_doc) !== 1 => 'El proveedor necesita su RUC para validar el comprobante.',
            preg_match('/^[A-Z0-9]{1,4}$/', (string) $this->serie) !== 1 => 'La serie debe tener hasta 4 letras o números, como F001.',
            ! ctype_digit((string) $this->numero) || (int) $this->numero < 1 => 'El número del comprobante no es válido.',
            default => null,
        };
    }

    /**
     * Lo que respondió SUNAT, en palabras. Solo se dice «válido» si SUNAT lo
     * dio por aceptado (electrónico) o autorizado (impreso).
     *
     * @return array{resultado: 'valido'|'anulado'|'no_existe'|'no_autorizado'|'no_encontrado'|'desconocido', texto: string, avisos: list<string>, fecha: string}|null
     */
    public function validacionSunat(): ?array
    {
        if ($this->sunat === null || $this->sunat_consultada_at === null) {
            return null;
        }

        $sunat = $this->sunat;
        $fecha = $this->sunat_consultada_at->toIso8601String();

        if (($sunat['encontrado'] ?? false) !== true) {
            $mensaje = is_string($sunat['mensaje'] ?? null) ? $sunat['mensaje'] : '';

            return ['resultado' => 'no_encontrado', 'texto' => 'SUNAT no dio información de este comprobante.', 'avisos' => $mensaje === '' ? [] : [$mensaje], 'fecha' => $fecha];
        }

        [$resultado, $texto] = match ((string) ($sunat['estado_cp'] ?? '')) {
            '1' => ['valido', 'Aceptado por SUNAT.'],
            '3' => ['valido', 'Autorizado por SUNAT (comprobante impreso).'],
            '2' => ['anulado', 'SUNAT lo tiene como anulado por el proveedor.'],
            '0' => ['no_existe', 'No existe en SUNAT con estos datos. Revisa la serie, el número, la fecha y el total.'],
            '4' => ['no_autorizado', 'SUNAT lo tiene como no autorizado.'],
            default => ['desconocido', 'SUNAT respondió un estado que el sistema no reconoce.'],
        };

        $avisos = [];

        if (($sunat['estado_ruc'] ?? '00') !== '00') {
            $avisos[] = 'El RUC del proveedor figura como '.($sunat['estado_ruc_descripcion'] ?? 'no activo').'.';
        }

        if (in_array($sunat['cond_domi_ruc'] ?? null, ['12', '20'], true)) {
            $avisos[] = 'El proveedor figura como '.($sunat['cond_domi_ruc_descripcion'] ?? 'no habido').'. Consulta con tu contador si el IGV de esta compra da crédito fiscal.';
        }

        foreach (is_array($sunat['observaciones'] ?? null) ? $sunat['observaciones'] : [] as $observacion) {
            if (is_string($observacion) && $observacion !== '') {
                $avisos[] = $observacion;
            }
        }

        return ['resultado' => $resultado, 'texto' => $texto, 'avisos' => $avisos, 'fecha' => $fecha];
    }
}
