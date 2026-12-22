<?php

namespace App\Modules\Facturacion\Console;

use App\Modules\Facturacion\Enums\EstadoGuia;
use App\Modules\Facturacion\Enums\EstadoTramite;
use App\Modules\Facturacion\Enums\TramiteDevolucion;
use App\Modules\Facturacion\Exceptions\FallaDeFacturacion;
use App\Modules\Facturacion\Jobs\ProcesarAnulacion;
use App\Modules\Facturacion\Jobs\ProcesarComprobante;
use App\Modules\Facturacion\Jobs\ProcesarGuia;
use App\Modules\Facturacion\Jobs\ProcesarResumen;
use App\Modules\Facturacion\Jobs\TramitarDevolucion;
use App\Modules\Facturacion\Models\AnulacionElectronica;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Facturacion\Models\GuiaRemision;
use App\Modules\Facturacion\Models\ResumenDiario;
use App\Modules\Facturacion\Services\Tramites;
use App\Modules\Ventas\Models\Devolucion;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Queue;

/**
 * Retoma lo que quedó a medias y genera el resumen del día a la hora elegida.
 * Cada empresa va con su propia conexión: si una está pausada, las demás siguen.
 */
class ProcesarFacturacionCommand extends Command
{
    private const int POR_VEZ = 100;

    protected $signature = 'facturacion:procesar';

    protected $description = 'Continúa los envíos pendientes a SUNAT y genera el resumen diario';

    public function handle(Tramites $tramites): int
    {
        $conexiones = ConexionFacturacion::query()->with('empresa')->orderBy('id')->get()
            ->filter(fn (ConexionFacturacion $conexion): bool => $conexion->puedeEnviar());

        foreach ($conexiones as $conexion) {
            // Con la cola atrasada, agregar más trabajos solo la alargaría.
            if (Queue::size() > self::POR_VEZ) {
                return self::SUCCESS;
            }

            $this->despachar($conexion);

            if (now()->format('H:i') >= $conexion->empresa->hora_resumen) {
                $this->resumir($tramites, $conexion);
            }
        }

        return self::SUCCESS;
    }

    private function despachar(ConexionFacturacion $conexion): void
    {
        foreach ([
            ProcesarComprobante::class => Comprobante::query()->deConexion($conexion)->porProcesar()->orderBy('proximo_intento_at'),
            ProcesarResumen::class => ResumenDiario::query()->deConexion($conexion)->porProcesar(),
            ProcesarAnulacion::class => AnulacionElectronica::query()->porProcesar()
                ->whereHas('comprobante', fn ($comprobante) => $comprobante->deConexion($conexion)),
            ProcesarGuia::class => GuiaRemision::query()
                ->where('empresa_id', $conexion->empresa_id)->where('entorno', $conexion->entorno)
                ->whereIn('estado', [EstadoGuia::PorEmitir, EstadoGuia::Enviada])
                ->where('proximo_intento_at', '<=', now())->orderBy('proximo_intento_at'),
            TramitarDevolucion::class => Devolucion::query()->where('tramite', TramiteDevolucion::Pendiente)
                ->whereHas('venta.comprobante', fn ($comprobante) => $comprobante->deConexion($conexion)->where('estado', 'aceptado')),
        ] as $trabajo => $consulta) {
            foreach ($consulta->limit(self::POR_VEZ)->pluck('id') as $id) {
                $trabajo::dispatch((int) $id);
            }
        }
    }

    /** Un resumen automático por fecha y por día; los anteriores que faltaron entran también. */
    private function resumir(Tramites $tramites, ConexionFacturacion $conexion): void
    {
        $fechas = Comprobante::query()->esperanResumen()
            ->deConexion($conexion)
            ->whereDate('fecha_emision', '>=', today()->subDays(Tramites::DIAS_DE_PLAZO))
            ->distinct()
            ->orderBy('fecha_emision')
            ->pluck('fecha_emision');

        foreach ($fechas as $fecha) {
            $hecho = ResumenDiario::query()
                ->deConexion($conexion)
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
                $tramites->generarResumen($conexion->empresa, CarbonImmutable::parse($fecha));
            } catch (FallaDeFacturacion $falla) {
                $this->warn("{$conexion->empresa->nombre()}: {$falla->getMessage()}");
            }
        }
    }
}
