<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\Serie;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Enums\TipoComprobante;
use App\Modules\Seguridad\Enums\RolBase;
use App\Support\EstadoCola;
use App\Support\Respaldo\Respaldo;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Lista de comprobación antes de empezar a vender y después de cada cambio
 * en el servidor. Solo lee: no corrige nada.
 */
#[Signature('sistema:revisar')]
#[Description('Revisa si el sistema está listo para operar en producción')]
class RevisarSistemaCommand extends Command
{
    private const int HORAS_SIN_RESPALDO = 30;

    /** Las de las cuentas de prueba y las primeras que se prueban para entrar. */
    private const array CONTRASENAS_CONOCIDAS = ['password', '12345678', '123456789', 'admin123', 'bodega123', 'qwerty123'];

    private int $fallas = 0;

    private int $avisos = 0;

    public function handle(EstadoCola $cola, Respaldo $respaldo): int
    {
        $this->servidor();
        $this->procesos($cola, $respaldo);
        $this->facturacion();
        $this->accesos();

        $this->newLine();

        if ($this->fallas > 0) {
            $this->error("{$this->fallas} por corregir y {$this->avisos} avisos. No empieces a vender hasta corregirlos.");

            return self::FAILURE;
        }

        $this->info($this->avisos === 0 ? 'Todo listo.' : "Listo para operar, con {$this->avisos} avisos que conviene revisar.");

        return self::SUCCESS;
    }

    private function servidor(): void
    {
        $this->titulo('Servidor');
        $url = config()->string('app.url');
        $https = str_starts_with($url, 'https://');

        $this->comprobar(app()->isProduction(), 'APP_ENV es production', 'APP_ENV debe ser production.');
        $this->comprobar(! config()->boolean('app.debug'), 'APP_DEBUG está apagado', 'APP_DEBUG=true muestra datos internos cuando algo falla. Ponlo en false.');
        $this->comprobar($https, "La dirección usa HTTPS ({$url})", "APP_URL no usa HTTPS ({$url}). Solo es aceptable si el sistema no sale de la red de la bodega.", grave: false);

        if ($https) {
            $this->comprobar(config()->boolean('session.secure'), 'La sesión solo viaja cifrada', 'Con HTTPS, pon SESSION_SECURE_COOKIE=true.');
        }

        $this->comprobar(config()->boolean('session.encrypt'), 'Las sesiones se guardan cifradas', 'Pon SESSION_ENCRYPT=true: las sesiones se guardan en la base de datos.', grave: false);
        $this->comprobar(config('logging.channels.'.config('logging.default').'.level', 'debug') !== 'debug', 'El registro no guarda detalles de depuración', 'Pon LOG_LEVEL=warning.', grave: false);

        $correo = config()->string('mail.default');
        $this->comprobar(! in_array($correo, ['log', 'array'], true), 'Los correos salen', "MAIL_MAILER={$correo}: no salen los comprobantes por correo ni la recuperación de contraseña. Configura MAIL_*.", grave: false);
        $this->comprobar(config('mail.from.address') !== 'hello@example.com', 'El remitente de los correos es tuyo', 'MAIL_FROM_ADDRESS sigue con el ejemplo: pon un correo de la bodega.', grave: false);
        $this->comprobar(is_file(public_path('build/manifest.json')), 'Pantallas compiladas', 'Falta compilar las pantallas: npm ci && npm run build.');
        $this->comprobar(app()->configurationIsCached(), 'Configuración en caché', 'Ejecuta php artisan optimize después de cada actualización.', grave: false);
        $this->comprobar(! config()->boolean('inertia.ssr.enabled'), 'Sin servidor de renderizado aparte', 'Pon INERTIA_SSR_ENABLED=false: no hace falta y sería un proceso más que vigilar.', grave: false);
    }

    private function procesos(EstadoCola $cola, Respaldo $respaldo): void
    {
        $this->titulo('Procesos y copias');
        $latido = $cola->ultimoLatido()?->format('d/m/Y H:i') ?? 'nunca';
        // El latido lo programa el cron y lo ejecuta la cola: confirma ambos.
        $this->comprobar($cola->activa(), 'La cola y las tareas programadas funcionan', "La cola o las tareas programadas están detenidas (último latido: {$latido}). Sin ellas no se envían comprobantes.");

        $ultima = $respaldo->ultimo();
        $this->comprobar(
            $ultima?->isAfter(now()->subHours(self::HORAS_SIN_RESPALDO)) ?? false,
            'Copia de seguridad del '.$ultima?->format('d/m/Y H:i'),
            $ultima === null ? 'No hay copias de seguridad. Ejecuta php artisan respaldo:crear.' : "La última copia es del {$ultima->format('d/m/Y H:i')}: revisa las tareas programadas.",
        );

        $ruta = str_replace('\\', '/', config()->string('respaldo.ruta'));
        $this->comprobar(! Str::startsWith($ruta, str_replace('\\', '/', base_path())), 'Las copias se guardan fuera del sistema', 'Las copias están dentro de la carpeta del sistema: si se pierde el equipo, se pierden con él. Configura RESPALDO_RUTA.', grave: false);
        $this->comprobar(filled(config('respaldo.clave')), 'Las copias van cifradas', 'Las copias no van cifradas y llevan datos de clientes. Configura RESPALDO_CLAVE y guárdala aparte.', grave: false);
    }

    private function facturacion(): void
    {
        foreach (Empresa::query()->where('activa', true)->with('conexion')->orderBy('id')->get() as $empresa) {
            $this->empresa($empresa);
        }
    }

    private function empresa(Empresa $empresa): void
    {
        $this->titulo("Empresa {$empresa->nombre()}");
        $faltan = array_keys(array_filter([
            'RUC' => $empresa->ruc, 'razón social' => $empresa->razon_social, 'régimen' => $empresa->regimen,
            'dirección' => $empresa->direccion, 'ubigeo' => $empresa->ubigeo,
        ], blank(...)));
        $this->comprobar($faltan === [], 'Datos de la empresa completos', 'Faltan datos de la empresa: '.implode(', ', $faltan).'. Complétalos en Configuración, Empresas.');

        $conexion = $empresa->conexion;

        if ($conexion === null || $conexion->desconectada()) {
            $this->comprobar(false, '', 'No está conectada a la API de facturación. Conéctala en Configuración, Empresas.');

            return;
        }

        $this->comprobar($conexion->verificada_at !== null, 'La conexión con la API respondió con su RUC', 'La conexión nunca respondió con el RUC de la empresa. Pruébala en Configuración, Empresas.');

        if ($conexion->verificada_at !== null) {
            $this->comprobar($conexion->puedeEnviar(), 'La API acepta envíos', "La API rechazó el acceso: {$conexion->pausa_motivo}");
        }

        $this->comprobar($conexion->entorno === Entorno::Produccion, 'Conectada a producción', 'La conexión está en beta: los comprobantes no tienen validez ante SUNAT.');

        $tipos = $empresa->regimen === Regimen::NuevoRus ? [TipoComprobante::Boleta] : [TipoComprobante::Boleta, TipoComprobante::Factura];
        $series = Serie::query()->where('empresa_id', $empresa->id)->where('activa', true)->where('entorno', $conexion->entorno)->get();

        foreach ($empresa->sucursales()->where('activa', true)->orderBy('id')->get() as $sucursal) {
            $propias = $series->where('sucursal_id', $sucursal->id);
            $faltan = array_map(fn (TipoComprobante $tipo): string => $tipo->name, array_filter($tipos, fn (TipoComprobante $tipo): bool => $propias->where('tipo_comprobante', $tipo)->isEmpty()));
            $sinSincronizar = $propias->whereNull('sincronizada_at')->pluck('serie')->all();

            $this->comprobar(
                $faltan === [] && $sinSincronizar === [],
                "Series de {$sucursal->nombre}: ".$propias->pluck('serie')->implode(', '),
                match (true) {
                    $faltan !== [] => "{$sucursal->nombre} no tiene serie de ".Str::lower(implode(' ni de ', $faltan))." en {$conexion->entorno->value}.",
                    default => "{$sucursal->nombre}: la API aún no conoce las series ".implode(', ', $sinSincronizar).'. Sincronízalas en Configuración, Empresas.',
                },
            );
        }
    }

    private function accesos(): void
    {
        $this->titulo('Accesos');
        // Sin `role()`: falla si los permisos aún no se sincronizaron.
        $administradores = User::query()->whereHas('roles', fn ($roles) => $roles->where('name', RolBase::Administrador->value))->where('activo', true)->get();
        $sinDosPasos = $administradores->whereNull('two_factor_confirmed_at')->pluck('email')->all();

        $this->comprobar($administradores->isNotEmpty(), 'Hay administradores activos', 'No hay ningún administrador activo. Crea uno con php artisan seguridad:crear-admin.');
        $this->comprobar($sinDosPasos === [], 'Los administradores usan verificación en dos pasos', 'Sin verificación en dos pasos: '.implode(', ', $sinDosPasos).'. Actívala en su perfil, Seguridad.', grave: false);

        $activos = User::query()->where('activo', true)->get();
        $dePrueba = $activos->filter(fn (User $usuario): bool => Str::endsWith(Str::lower($usuario->email), ['@bodega.test', '@example.com', '.test']))->pluck('email')->all();
        $conocidas = $activos->filter(fn (User $usuario): bool => collect(self::CONTRASENAS_CONOCIDAS)->contains(fn (string $clave): bool => Hash::check($clave, $usuario->password)))->pluck('email')->all();

        $this->comprobar($dePrueba === [], 'No quedan cuentas de prueba', 'Cuentas de prueba activas: '.implode(', ', $dePrueba).'. Desactívalas en Administración, Usuarios.');
        $this->comprobar($conocidas === [], 'Ninguna cuenta usa una contraseña conocida', 'Con una contraseña fácil de adivinar: '.implode(', ', $conocidas).'. Cámbiala desde su perfil o en Administración, Usuarios.');
    }

    private function titulo(string $texto): void
    {
        $this->newLine();
        $this->line("<options=bold>{$texto}</>");
    }

    private function comprobar(bool $bien, string $correcto, string $problema, bool $grave = true): void
    {
        if ($bien) {
            $this->line("  <fg=green>✓</> {$correcto}");

            return;
        }

        $grave ? $this->fallas++ : $this->avisos++;
        $this->line($grave ? "  <fg=red>✗</> {$problema}" : "  <fg=yellow>!</> {$problema}");
    }
}
