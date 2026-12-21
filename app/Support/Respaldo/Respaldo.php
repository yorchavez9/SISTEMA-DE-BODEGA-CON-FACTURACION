<?php

namespace App\Support\Respaldo;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/** Base de datos y archivos privados (XML, CDR, PDF y logo) en un solo zip. */
class Respaldo
{
    private const string SQL = 'base.sql';

    private const string ARCHIVOS = 'archivos/';

    private const string PATRON = '/^respaldo-(\d{8}-\d{6})\.zip$/';

    public function __construct(private readonly ClienteMysql $mysql) {}

    public function crear(): string
    {
        $carpeta = config()->string('respaldo.ruta');
        File::ensureDirectoryExists($carpeta, 0700);
        $final = $carpeta.'/respaldo-'.now()->format('Ymd-His').'.zip';
        $parcial = "{$final}.parcial";
        $sql = (string) tempnam(sys_get_temp_dir(), 'respaldo');

        try {
            $this->mysql->volcar($sql);
            $this->comprimir($sql, $parcial);
            $this->revisar($parcial);
            // Solo lleva el nombre definitivo si está completo.
            File::move($parcial, $final);
        } finally {
            File::delete([$sql, $parcial]);
        }

        $this->limpiar();

        return $final;
    }

    /** Solo escribe en una base vacía y en una carpeta nueva: nunca pisa datos. */
    public function restaurar(string $origen, string $base, string $carpeta): void
    {
        if (preg_match('/^\w+$/', $base) !== 1) {
            throw new RuntimeException('El nombre de la base solo admite letras, números y guion bajo.');
        }

        DB::statement("CREATE DATABASE IF NOT EXISTS `{$base}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        if (DB::scalar('select count(*) from information_schema.tables where table_schema = ?', [$base]) > 0) {
            throw new RuntimeException("La base {$base} no está vacía. Elige otra.");
        }

        if (File::exists($carpeta)) {
            throw new RuntimeException("La carpeta {$carpeta} ya existe. Elige otra.");
        }

        $zip = $this->abrir($origen);

        try {
            if (! $zip->extractTo($carpeta)) {
                throw new RuntimeException('No se pudo abrir la copia. Revisa la clave.');
            }
        } finally {
            $zip->close();
        }

        $this->mysql->cargar("{$carpeta}/".self::SQL, $base);
        File::delete("{$carpeta}/".self::SQL);
    }

    /** Momento de la última copia completa. */
    public function ultimo(): ?CarbonImmutable
    {
        $fechas = array_keys($this->copias());

        return $fechas === [] ? null : CarbonImmutable::createFromFormat('Ymd-His', max($fechas));
    }

    private function comprimir(string $sql, string $destino): void
    {
        $zip = new ZipArchive;

        if ($zip->open($destino, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("No se pudo escribir en {$destino}.");
        }

        $archivos = [self::SQL => $sql];
        $raiz = storage_path('app/private');

        foreach (File::isDirectory($raiz) ? File::allFiles($raiz) : [] as $archivo) {
            $archivos[self::ARCHIVOS.str_replace('\\', '/', $archivo->getRelativePathname())] = $archivo->getPathname();
        }

        $clave = config('respaldo.clave');

        foreach ($archivos as $nombre => $ruta) {
            $zip->addFile($ruta, $nombre);

            if (is_string($clave) && $clave !== '') {
                $zip->setEncryptionName($nombre, ZipArchive::EM_AES_256, $clave);
            }
        }

        if (! $zip->close()) {
            throw new RuntimeException('No se pudo terminar la copia. Revisa el espacio en disco.');
        }
    }

    /** Vuelve a leer todo el zip: un disco dañado se detecta hoy y no al necesitarlo. */
    private function revisar(string $ruta): void
    {
        $zip = $this->abrir($ruta);

        try {
            for ($indice = 0; $indice < $zip->numFiles; $indice++) {
                $contenido = $zip->getStreamIndex($indice);

                if ($contenido === false) {
                    throw new RuntimeException('La copia no se puede leer.');
                }

                while (! feof($contenido)) {
                    if (fread($contenido, 1 << 20) === false) {
                        throw new RuntimeException('La copia está dañada.');
                    }
                }

                fclose($contenido);
            }
        } finally {
            $zip->close();
        }
    }

    private function abrir(string $ruta): ZipArchive
    {
        $zip = new ZipArchive;

        if ($zip->open($ruta, ZipArchive::RDONLY) !== true || $zip->locateName(self::SQL) === false) {
            throw new RuntimeException("{$ruta} no es una copia de este sistema.");
        }

        $clave = config('respaldo.clave');

        if (is_string($clave) && $clave !== '') {
            $zip->setPassword($clave);
        }

        return $zip;
    }

    private function limpiar(): void
    {
        $limite = now()->subDays(config()->integer('respaldo.dias'))->format('Ymd-His');

        foreach ($this->copias() as $fecha => $ruta) {
            if ($fecha < $limite) {
                File::delete($ruta);
            }
        }
    }

    /** @return array<string, string> Fecha => ruta. */
    private function copias(): array
    {
        $copias = [];

        foreach (glob(config()->string('respaldo.ruta').'/respaldo-*.zip') ?: [] as $ruta) {
            if (preg_match(self::PATRON, basename($ruta), $partes) === 1) {
                $copias[$partes[1]] = $ruta;
            }
        }

        return $copias;
    }
}
