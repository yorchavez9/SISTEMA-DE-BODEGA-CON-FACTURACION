<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Deja un logo listo para guardar: lo reduce a un lado máximo y lo vuelve a
 * escribir en PNG (conserva la transparencia y quita los metadatos). Así se
 * puede subir la imagen tal como sale de la cámara o del diseñador.
 */
final class ReducirImagen
{
    /** Lo más que pesa el resultado: la API de facturación no acepta más de 2 MB. */
    public const int PESO_MAXIMO = 1024 * 1024;

    /** Por debajo de este lado ya no se reduce más para ganar peso. */
    private const int LADO_MINIMO = 256;

    public static function aPng(UploadedFile $archivo, int $lado, string $campo = 'imagen'): UploadedFile
    {
        $original = @imagecreatefromstring((string) file_get_contents($archivo->getRealPath()));

        if ($original === false) {
            throw ValidationException::withMessages([$campo => 'No se pudo leer la imagen. Prueba con otro archivo PNG, JPG o WEBP.']);
        }

        do {
            $contenido = self::png($original, $lado);
            $lado = (int) floor($lado * 0.75);
        } while (strlen($contenido) > self::PESO_MAXIMO && $lado >= self::LADO_MINIMO);

        imagedestroy($original);

        $ruta = tempnam(sys_get_temp_dir(), 'img');

        if ($ruta === false || file_put_contents($ruta, $contenido) === false) {
            throw ValidationException::withMessages([$campo => 'No se pudo preparar la imagen. Vuelve a intentarlo.']);
        }

        $nombre = pathinfo($archivo->getClientOriginalName(), PATHINFO_FILENAME) ?: 'imagen';

        return new UploadedFile($ruta, $nombre.'.png', 'image/png', test: true);
    }

    private static function png(\GdImage $original, int $lado): string
    {
        $ancho = imagesx($original);
        $alto = imagesy($original);
        $escala = min(1, $lado / max($ancho, $alto));
        $nuevoAncho = max(1, (int) round($ancho * $escala));
        $nuevoAlto = max(1, (int) round($alto * $escala));

        $reducida = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
        imagealphablending($reducida, false);
        imagesavealpha($reducida, true);
        imagefill($reducida, 0, 0, (int) imagecolorallocatealpha($reducida, 0, 0, 0, 127));
        imagecopyresampled($reducida, $original, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);

        ob_start();
        imagepng($reducida, null, 9);
        $contenido = (string) ob_get_clean();
        imagedestroy($reducida);

        return $contenido;
    }
}
