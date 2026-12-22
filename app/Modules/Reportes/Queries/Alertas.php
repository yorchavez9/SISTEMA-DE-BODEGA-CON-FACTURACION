<?php

namespace App\Modules\Reportes\Queries;

use App\Http\Controllers\InicioController;
use App\Models\User;
use App\Modules\Caja\Models\SesionCaja;
use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Facturacion\Enums\EstadoComprobante;
use App\Modules\Reportes\Services\Cifras;
use App\Modules\Seguridad\Enums\Permiso;
use App\Support\EstadoCola;
use App\Support\Respaldo\Respaldo;
use Illuminate\Support\Facades\DB;

/**
 * Lo que necesita atención ahora, para la campana del header. Son estados, no
 * mensajes: cada alerta desaparece sola cuando se resuelve. Cada una se calcula
 * solo si el usuario puede abrir la página a la que lleva, y con el mismo
 * criterio que esa página, para que el número coincida al entrar.
 */
class Alertas
{
    public function __construct(
        private readonly EstadoCola $cola,
        private readonly Respaldo $respaldo,
    ) {}

    /**
     * @return list<array{clave: string, nivel: 'critica'|'aviso', titulo: string, detalle: string, href: string, cantidad: int}>
     */
    public function de(User $usuario, Sucursal $sucursal): array
    {
        $puede = fn (Permiso $permiso): bool => $usuario->can($permiso->value);
        $alertas = [];

        if ($puede(Permiso::SistemaVerEstado)) {
            array_push($alertas, ...$this->sistema());
        }

        if ($puede(Permiso::ConfiguracionGestionar)) {
            $alertas[] = $this->facturacion($sucursal);
        }

        if ($puede(Permiso::ComprobantesGestionar)) {
            $alertas[] = $this->comprobantes($sucursal);
        }

        if ($puede(Permiso::InventarioVer)) {
            array_push($alertas, ...$this->vencimientos($sucursal), ...$this->stock($sucursal));
        }

        if ($puede(Permiso::VentasCobrar)) {
            $alertas[] = $this->fiados();
            $alertas[] = $this->cajas($sucursal, $puede(Permiso::CajaSupervisar) ? null : $usuario->id);
        }

        if ($puede(Permiso::ComprasGestionar)) {
            $alertas[] = $this->compras($sucursal);
        }

        // Primero lo crítico; dentro de cada nivel, el orden de arriba.
        $alertas = array_values(array_filter($alertas));
        usort($alertas, fn (array $a, array $b): int => ($a['nivel'] === 'critica' ? 0 : 1) <=> ($b['nivel'] === 'critica' ? 0 : 1));

        return $alertas;
    }

    /**
     * Lo mismo que avisa el inicio: sin procesos en segundo plano no sale nada a SUNAT.
     *
     * @return list<array{clave: string, nivel: 'critica'|'aviso', titulo: string, detalle: string, href: string, cantidad: int}>
     */
    private function sistema(): array
    {
        $inicio = route('dashboard', absolute: false);
        $alertas = [];

        if (! $this->cola->activa()) {
            $latido = $this->cola->ultimoLatido();
            $alertas[] = $this->alerta(
                'procesos', 'critica', 'Procesos en segundo plano detenidos',
                'No se envían comprobantes a SUNAT.'.($latido ? ' Última actividad: '.$latido->diffForHumans().'.' : ''),
                $inicio,
            );
        }

        // Solo importa donde hay datos reales.
        if (app()->isProduction() && ! ($this->respaldo->ultimo()?->isAfter(now()->subHours(InicioController::HORAS_SIN_RESPALDO)) ?? false)) {
            $alertas[] = $this->alerta('respaldo', 'aviso', 'Sin copia de seguridad reciente', 'La última copia tiene más de un día o no existe.', $inicio);
        }

        return $alertas;
    }

    /** @return array{clave: string, nivel: 'critica'|'aviso', titulo: string, detalle: string, href: string, cantidad: int}|null */
    private function facturacion(Sucursal $sucursal): ?array
    {
        $empresa = $sucursal->empresa;
        $conexion = $empresa->conexion;
        $href = route('configuracion.empresas.show', ['empresa' => $empresa->id, 'seccion' => 'facturacion'], absolute: false);

        return match (true) {
            $conexion === null => $this->alerta('facturacion', 'aviso', 'Facturación electrónica sin conectar', "{$empresa->nombre()} aún no puede emitir boletas ni facturas.", $href),
            $conexion->pausada_at !== null => $this->alerta('facturacion', 'critica', 'Envíos a SUNAT en pausa', $conexion->pausa_motivo ?? 'La API rechazó el acceso. Revisa las credenciales.', $href),
            $conexion->verificada_at === null => $this->alerta('facturacion', 'aviso', 'Conexión con la API sin verificar', "Prueba la conexión de {$empresa->nombre()} para poder emitir.", $href),
            default => null,
        };
    }

    /** @return array{clave: string, nivel: 'critica'|'aviso', titulo: string, detalle: string, href: string, cantidad: int}|null */
    private function comprobantes(Sucursal $sucursal): ?array
    {
        $cantidad = DB::table('comprobantes')->where('sucursal_id', $sucursal->id)
            ->whereIn('estado', array_column(EstadoComprobante::conProblema(), 'value'))->count();

        return $cantidad === 0 ? null : $this->alerta(
            'comprobantes', 'critica',
            $cantidad === 1 ? '1 comprobante con problemas' : "{$cantidad} comprobantes con problemas",
            'SUNAT los rechazó o tienen datos por corregir.',
            route('comprobantes.index', ['filtro' => 'problemas'], absolute: false),
            $cantidad,
        );
    }

    /** @return list<array{clave: string, nivel: 'critica'|'aviso', titulo: string, detalle: string, href: string, cantidad: int}> */
    private function vencimientos(Sucursal $sucursal): array
    {
        $hoy = today()->toDateString();
        $limite = today()->addDays(Configuracion::avisos()['dias_por_vencer'])->toDateString();
        $lotes = DB::table('lotes')->join('productos', 'productos.id', 'lotes.producto_id')
            ->where('lotes.sucursal_id', $sucursal->id)->where('lotes.cantidad', '>', 0)->where('productos.controla_vencimiento', true)
            ->selectRaw('COALESCE(SUM(lotes.vence_el < ?), 0) AS vencidos, COALESCE(SUM(lotes.vence_el >= ? AND lotes.vence_el <= ?), 0) AS proximos', [$hoy, $hoy, $limite])
            ->first();
        $vencidos = (int) ($lotes->vencidos ?? 0);
        $proximos = (int) ($lotes->proximos ?? 0);

        return array_values(array_filter([
            $vencidos === 0 ? null : $this->alerta(
                'vencidos', 'critica',
                $vencidos === 1 ? '1 lote vencido' : "{$vencidos} lotes vencidos",
                'Siguen en stock: retíralos para no venderlos.',
                route('vencimientos.index', ['ver' => 'vencidos'], absolute: false),
                $vencidos,
            ),
            $proximos === 0 ? null : $this->alerta(
                'por_vencer', 'aviso',
                $proximos === 1 ? '1 lote por vencer' : "{$proximos} lotes por vencer",
                'Vencen en los próximos '.Configuracion::avisos()['dias_por_vencer'].' días.',
                route('vencimientos.index', ['ver' => 'proximos'], absolute: false),
                $proximos,
            ),
        ]));
    }

    /** @return list<array{clave: string, nivel: 'critica'|'aviso', titulo: string, detalle: string, href: string, cantidad: int}> */
    private function stock(Sucursal $sucursal): array
    {
        // Los mismos criterios que los filtros de Inventario.
        $stock = DB::table('existencias')->join('productos', 'productos.id', 'existencias.producto_id')
            ->where('existencias.sucursal_id', $sucursal->id)->where('productos.activo', true)->where('productos.es_servicio', false)
            ->selectRaw('COALESCE(SUM(existencias.cantidad = 0), 0) AS agotados, COALESCE(SUM(existencias.cantidad > 0 AND existencias.cantidad <= existencias.stock_minimo), 0) AS bajos')
            ->first();
        $agotados = (int) ($stock->agotados ?? 0);
        $bajos = (int) ($stock->bajos ?? 0);

        return array_values(array_filter([
            $agotados === 0 ? null : $this->alerta(
                'agotados', 'aviso',
                $agotados === 1 ? '1 producto agotado' : "{$agotados} productos agotados",
                'No se pueden vender hasta que entre stock.',
                route('inventario.index', ['stock' => 'agotado'], absolute: false),
                $agotados,
            ),
            $bajos === 0 ? null : $this->alerta(
                'stock_bajo', 'aviso',
                $bajos === 1 ? '1 producto con stock bajo' : "{$bajos} productos con stock bajo",
                'Llegaron a su stock mínimo: conviene reponerlos.',
                route('inventario.index', ['stock' => 'bajo'], absolute: false),
                $bajos,
            ),
        ]));
    }

    /**
     * En toda la empresa, como la página de fiados: se cobran en cualquier sucursal.
     *
     * @return array{clave: string, nivel: 'critica'|'aviso', titulo: string, detalle: string, href: string, cantidad: int}|null
     */
    private function fiados(): ?array
    {
        $vencidas = DB::table('ventas')->where('saldo', '>', 0)->where('vence_el', '<', today()->toDateString());
        $clientes = (clone $vencidas)->distinct()->count('cliente_id');

        return $clientes === 0 ? null : $this->alerta(
            'fiados', 'aviso',
            $clientes === 1 ? '1 cliente con fiado vencido' : "{$clientes} clientes con fiados vencidos",
            'Deben S/ '.Cifras::dinero((string) $vencidas->sum('saldo')).' ya vencidos.',
            route('fiados.index', ['ver' => 'vencidos'], absolute: false),
            $clientes,
        );
    }

    /**
     * Cajas que siguen abiertas desde un día anterior: se olvidó cerrarlas.
     *
     * @return array{clave: string, nivel: 'critica'|'aviso', titulo: string, detalle: string, href: string, cantidad: int}|null
     */
    private function cajas(Sucursal $sucursal, ?int $usuario): ?array
    {
        $cantidad = SesionCaja::query()->whereNull('cerrada_at')->where('abierta_at', '<', today())
            ->whereHas('caja', fn ($caja) => $caja->where('sucursal_id', $sucursal->id))
            ->when($usuario !== null, fn ($consulta) => $consulta->where('user_id', $usuario))
            ->count();

        return $cantidad === 0 ? null : $this->alerta(
            'cajas', 'aviso',
            $cantidad === 1 ? '1 caja abierta desde ayer o antes' : "{$cantidad} cajas abiertas desde ayer o antes",
            'Ciérrala para cuadrar el efectivo del día.',
            route('caja.index', absolute: false),
            $cantidad,
        );
    }

    /** @return array{clave: string, nivel: 'critica'|'aviso', titulo: string, detalle: string, href: string, cantidad: int}|null */
    private function compras(Sucursal $sucursal): ?array
    {
        $vencidas = DB::table('compras')->where('sucursal_id', $sucursal->id)->whereNull('anulada_at')
            ->where('saldo', '>', 0)->where('vence_el', '<', today()->toDateString());
        $cantidad = (clone $vencidas)->count();

        return $cantidad === 0 ? null : $this->alerta(
            'compras', 'aviso',
            $cantidad === 1 ? '1 compra vencida por pagar' : "{$cantidad} compras vencidas por pagar",
            'Se deben S/ '.Cifras::dinero((string) $vencidas->sum('saldo')).' a proveedores.',
            route('compras.index', ['filtro' => 'vencidas'], absolute: false),
            $cantidad,
        );
    }

    /**
     * @param  'critica'|'aviso'  $nivel
     * @return array{clave: string, nivel: 'critica'|'aviso', titulo: string, detalle: string, href: string, cantidad: int}
     */
    private function alerta(string $clave, string $nivel, string $titulo, string $detalle, string $href, int $cantidad = 1): array
    {
        return compact('clave', 'nivel', 'titulo', 'detalle', 'href', 'cantidad');
    }
}
