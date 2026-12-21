<?php

namespace App\Modules\Facturacion\Console;

use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Facturacion\Enums\EstadoTramite;
use App\Modules\Facturacion\Enums\TramiteDevolucion;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Jobs\ProcesarAnulacion;
use App\Modules\Facturacion\Jobs\ProcesarComprobante;
use App\Modules\Facturacion\Jobs\ProcesarResumen;
use App\Modules\Facturacion\Jobs\TramitarDevolucion;
use App\Modules\Facturacion\Models\AnulacionElectronica;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Models\ResumenDiario;
use App\Modules\Facturacion\Services\Tramites;
use App\Modules\Ventas\Models\Devolucion;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Queue;

/** Retoma lo que quedó a medias y genera el resumen del día a la hora elegida. */
class ProcesarFacturacionCommand extends Command
{
    private const int POR_VEZ = 100;

    protected $signature = 'facturacion:procesar';

    protected $description = 'Continúa los envíos pendientes a SUNAT y genera el resumen diario';

    public function handle(Tramites $tramites): int
    {
        $conexion = ConexionFacturacion::actual();

        // Con la cola atrasada, agregar más trabajos solo la alargaría.
        if (! $conexion?->puedeEnviar() || Queue::size() > self::POR_VEZ) {
            return self::SUCCESS;
        }

        foreach ([
            ProcesarComprobante::class => Comprobante::query()->where('entorno', $conexion->entorno)->porProcesar()->orderBy('proximo_intento_at'),
            ProcesarResumen::class => ResumenDiario::query()->where('entorno', $conexion->entorno)->porProcesar(),
            ProcesarAnulacion::class => AnulacionElectronica::query()->porProcesar(),
            TramitarDevolucion::class => Devolucion::query()->where('tramite', TramiteDevolucion::Pendiente)
                ->whereHas('venta.comprobante', fn ($comprobante) => $comprobante->where('estado', 'aceptado')),
        ] as $trabajo => $consulta) {
            foreach ($consulta->limit(self::POR_VEZ)->pluck('id') as $id) {
                $trabajo::dispatch((int) $id);
            }
        }

        if (now()->format('H:i') >= Empresa::actual()->hora_resumen) {
            $this->resumir($tramites, $conexion);
        }

        return self::SUCCESS;
    }

    /** Un resumen automático por fecha y por día; los anteriores que faltaron entran también. */
    private function resumir(Tramites $tramites, ConexionFacturacion $conexion): void
    {
        $fechas = Comprobante::query()->esperanResumen()
            ->where('entorno', $conexion->entorno)
            ->whereDate('fecha_emision', '>=', today()->subDays(Tramites::DIAS_DE_PLAZO))
            ->distinct()
            ->orderBy('fecha_emision')
            ->pluck('fecha_emision');

        foreach ($fechas as $fecha) {
            $hecho = ResumenDiario::query()
                ->where('entorno', $conexion->entorno)
                ->whereNull('user_id')
                ->whereDate('fecha_resumen', $fecha)
                ->where(fn ($consulta) => $consulta
                    ->whereDate('created_at', today())
                    ->orWhereIn('estado', EstadoTramite::abiertos()))
                ->exists();

            if ($hecho) {
                continue;
            }

            try {
                $tramites->generarResumen(CarbonImmutable::parse($fecha));
            } catch (FallaDeFacturacion $falla) {
                $this->warn($falla->getMessage());
            }
        }
    }
}
