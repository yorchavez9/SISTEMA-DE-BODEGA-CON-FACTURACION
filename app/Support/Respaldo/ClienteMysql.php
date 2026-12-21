<?php

namespace App\Support\Respaldo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/** Ejecuta mysqldump y mysql con la conexión de la aplicación. */
class ClienteMysql
{
    private const int LIMITE_SEGUNDOS = 1800;

    public function volcar(string $destino): void
    {
        // Una transacción: la copia es de un mismo instante y no detiene las ventas.
        $this->ejecutar('mysqldump', [
            '--single-transaction', '--quick', '--skip-lock-tables', '--no-tablespaces', '--hex-blob', '--triggers',
            '--default-character-set=utf8mb4', "--result-file={$destino}", $this->conexion('database'),
        ]);

        $archivo = fopen($destino, 'rb') ?: throw new RuntimeException('No se pudo leer la copia de la base de datos.');
        fseek($archivo, -200, SEEK_END);
        $final = (string) stream_get_contents($archivo);
        fclose($archivo);

        // mysqldump escribe esta línea solo si llegó hasta el final.
        if (! str_contains($final, '-- Dump completed')) {
            throw new RuntimeException('La copia de la base de datos quedó incompleta.');
        }
    }

    public function cargar(string $origen, string $base): void
    {
        $archivo = fopen($origen, 'rb') ?: throw new RuntimeException('No se pudo leer la copia de la base de datos.');

        try {
            $this->ejecutar('mysql', ['--default-character-set=utf8mb4', $base], $archivo);
        } finally {
            fclose($archivo);
        }
    }

    /**
     * @param  list<string>  $argumentos
     * @param  resource|null  $entrada
     */
    private function ejecutar(string $programa, array $argumentos, $entrada = null): void
    {
        // La contraseña va en un archivo: como argumento la vería cualquier usuario del equipo.
        $credenciales = (string) tempnam(sys_get_temp_dir(), 'bd');
        chmod($credenciales, 0600);
        file_put_contents($credenciales, "[client]\n".implode("\n", array_map(
            fn (string $clave, string $valor): string => $clave.'="'.addcslashes($valor, '\\"').'"',
            ['host', 'port', 'user', 'password'],
            [$this->conexion('host'), $this->conexion('port'), $this->conexion('username'), $this->conexion('password')],
        ))."\n");

        try {
            Process::timeout(self::LIMITE_SEGUNDOS)
                ->when($entrada !== null, fn ($proceso) => $proceso->input($entrada))
                ->run([$this->ruta($programa), "--defaults-extra-file={$credenciales}", ...$argumentos])
                ->throw();
        } finally {
            @unlink($credenciales);
        }
    }

    private function ruta(string $programa): string
    {
        $carpetas = array_filter([
            config('respaldo.mysql'),
            // Con el servidor en este equipo, sus programas están a su lado.
            DB::scalar('select @@basedir').'/bin',
        ], is_string(...));

        return (new ExecutableFinder)->find($programa, null, array_values($carpetas))
            ?? throw new RuntimeException("No se encontró {$programa}. Indica su carpeta en RESPALDO_MYSQL.");
    }

    private function conexion(string $clave): string
    {
        $valor = DB::connection()->getConfig($clave);

        return is_scalar($valor) ? (string) $valor : '';
    }
}
