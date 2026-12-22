<?php

namespace App\Modules\Facturacion\Actions;

use App\Models\User;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Services\ApiSunatClient;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use Illuminate\Support\Facades\DB;

/**
 * Trae las series activas que la API ya tiene en el entorno de la conexión.
 * Cada una va a la sucursal con el mismo código de local y sigue desde el
 * último número que la API usó. No cambia nada en la API.
 */
class ImportarSeries
{
    public function __construct(
        private readonly ApiSunatClient $api,
        private readonly Auditor $auditor,
    ) {}

    /** @return array{importadas: list<string>, avisos: list<string>} */
    public function ejecutar(User $actor, Empresa $empresa): array
    {
        $conexion = $empresa->conexion;

        if ($conexion?->verificada_at === null) {
            throw new FallaDeFacturacion("Primero verifica la conexión de {$empresa->nombre()} con la API de facturación.");
        }

        $locales = $empresa->sucursales()->pluck('id', 'cod_local');
        $propias = Serie::query()->where('empresa_id', $empresa->id)->where('entorno', $conexion->entorno)
            ->get()->keyBy(fn (Serie $serie): string => $serie->tipo_comprobante->value.$serie->serie);
        $importadas = [];
        $avisos = [];

        DB::transaction(function () use ($conexion, $locales, $propias, &$importadas, &$avisos): void {
            foreach ($this->api->series($conexion) as $fila) {
                $tipo = TipoComprobante::tryFrom((string) data_get($fila, 'tipo_documento'));
                $numero = strtoupper((string) data_get($fila, 'serie'));
                $local = data_get($fila, 'sucursal.cod_local');
                $ultimo = data_get($fila, 'correlativo');

                // Guías, retenciones y otros que este sistema no emite; y las desactivadas.
                if ($tipo === null || data_get($fila, 'activo') === false || $propias->has($tipo->value.$numero)) {
                    continue;
                }

                if (preg_match($tipo->patronSerie(), $numero) !== 1 || ! is_numeric($ultimo)) {
                    $avisos[] = "La serie {$numero} de la API no tiene un formato válido.";

                    continue;
                }

                $sucursal = $locales->get((string) $local);

                if ($sucursal === null) {
                    $avisos[] = "La serie {$numero} es del local {$local} de la API, que no corresponde a ninguna sucursal de esta empresa.";

                    continue;
                }

                (new Serie)->forceFill([
                    'sucursal_id' => $sucursal,
                    'tipo_comprobante' => $tipo,
                    'serie' => $numero,
                    'ultimo_correlativo' => (int) $ultimo,
                    'entorno' => $conexion->entorno,
                    'activa' => true,
                    'sincronizada_at' => now(),
                ])->save();
                $importadas[] = $numero;
            }
        });

        if ($importadas !== []) {
            $this->auditor->registrar(AccionAuditada::SeriesImportadas, $actor, despues: ['series' => $importadas]);
        }

        return ['importadas' => $importadas, 'avisos' => $avisos];
    }
}
