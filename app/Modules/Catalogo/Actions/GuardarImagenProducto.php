<?php

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Models\Producto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Foto del producto para el punto de venta y el catálogo. Se reduce a un
 * tamaño de tarjeta y se guarda en WEBP: así carga rápido con miles de productos.
 */
final class GuardarImagenProducto
{
    public const int LADO = 480;

    private const int CALIDAD = 82;

    public function guardar(Producto $producto, UploadedFile $archivo): void
    {
        $original = @imagecreatefromstring((string) file_get_contents($archivo->getRealPath()));

        if ($original === false) {
            throw ValidationException::withMessages(['imagen' => 'No se pudo leer la imagen. Prueba con otro archivo PNG, JPG o WEBP.']);
        }

        $ancho = imagesx($original);
        $alto = imagesy($original);
        $escala = min(1, self::LADO / max($ancho, $alto));
        $nuevoAncho = max(1, (int) round($ancho * $escala));
        $nuevoAlto = max(1, (int) round($alto * $escala));

        $reducida = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
        // Conserva la transparencia de los PNG recortados.
        imagealphablending($reducida, false);
        imagesavealpha($reducida, true);
        imagefill($reducida, 0, 0, (int) imagecolorallocatealpha($reducida, 0, 0, 0, 127));
        imagecopyresampled($reducida, $original, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);

        ob_start();
        imagewebp($reducida, null, self::CALIDAD);
        $contenido = (string) ob_get_clean();
        imagedestroy($original);
        imagedestroy($reducida);

        $ruta = 'productos/'.$producto->id.'-'.bin2hex(random_bytes(6)).'.webp';
        Storage::disk('local')->put($ruta, $contenido);

        $anterior = $producto->imagen_path;
        $producto->forceFill(['imagen_path' => $ruta])->save();
        $this->borrar($anterior);
    }

    public function quitar(Producto $producto): void
    {
        $anterior = $producto->imagen_path;
        $producto->forceFill(['imagen_path' => null])->save();
        $this->borrar($anterior);
    }

    private function borrar(?string $ruta): void
    {
        if ($ruta !== null) {
            Storage::disk('local')->delete($ruta);
        }
    }
}
