<?php

namespace App\Modules\Importacion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Importacion\Exceptions\ArchivoInvalido;
use App\Modules\Importacion\Services\HojaExcel;
use App\Modules\Importacion\Services\Importador;
use App\Modules\Importacion\Services\ImportadorClientes;
use App\Modules\Importacion\Services\ImportadorProductos;
use App\Modules\Importacion\Services\Revision;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * El archivo se envía dos veces, para revisar y para cargar: así no quedan
 * copias en el servidor y siempre se vuelve a comprobar antes de guardar.
 */
class ImportacionController extends Controller
{
    private const int SEGUNDOS = 300;

    private const int MENSAJES = 100;

    public function __construct(private readonly HojaExcel $hoja, private readonly SucursalActiva $activa) {}

    public function plantilla(string $tipo): StreamedResponse
    {
        $importador = $this->importador($tipo);

        return response()->streamDownload(function () use ($importador): void {
            $temporal = (string) tempnam(sys_get_temp_dir(), 'plantilla');

            try {
                $this->hoja->escribirPlantilla($importador, $temporal);
                readfile($temporal);
            } finally {
                @unlink($temporal);
            }
        }, "plantilla-{$tipo}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function revisar(Request $request, string $tipo): JsonResponse
    {
        $revision = $this->leer($request, $this->importador($tipo));

        return response()->json([
            'cantidad' => count($revision->registros),
            'resumen' => $revision->resumen,
            'errores' => array_slice($revision->errores, 0, self::MENSAJES),
            'total_errores' => count($revision->errores),
            'avisos' => array_slice($revision->avisos, 0, self::MENSAJES),
            'total_avisos' => count($revision->avisos),
        ]);
    }

    public function cargar(Request $request, string $tipo, Auditor $auditor): RedirectResponse
    {
        $importador = $this->importador($tipo);
        set_time_limit(self::SEGUNDOS);
        $turno = Cache::lock('importacion', self::SEGUNDOS);

        if (! $turno->get()) {
            throw new ArchivoInvalido('Hay otra carga en curso. Espera a que termine.');
        }

        try {
            $mensaje = DB::transaction(function () use ($request, $importador, $auditor, $tipo): string {
                $revision = $this->leer($request, $importador);

                if ($revision->errores !== []) {
                    throw new ArchivoInvalido('El archivo tiene errores. Revísalo de nuevo; no se guardó nada.');
                }

                $mensaje = $importador->guardar($revision, $request->user(), $this->activa->exigir($request->user()));
                $auditor->registrar(AccionAuditada::DatosImportados, $request->user(), nombre: ucfirst($tipo), despues: array_column($revision->resumen, 'valor', 'titulo'));

                return $mensaje;
            });
        } finally {
            $turno->release();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back();
    }

    private function leer(Request $request, Importador $importador): Revision
    {
        $request->validate([
            'archivo' => ['required', 'file', 'extensions:xlsx', 'max:5120'],
            'sucursal_id' => ['required', 'integer'],
        ], [
            'archivo.extensions' => 'El archivo debe ser de Excel (.xlsx). Si es .xls o .csv, guárdalo como .xlsx.',
            'archivo.max' => 'El archivo no puede pesar más de 5 MB.',
        ]);
        $archivo = $request->file('archivo');
        abort_unless($archivo instanceof UploadedFile, 422);
        $usuario = $request->user();

        return $importador->revisar(
            $this->hoja->leer($archivo->getRealPath() ?: $archivo->getPathname(), $importador),
            $usuario,
            $this->activa->exigir($usuario, $request->integer('sucursal_id')),
        );
    }

    private function importador(string $tipo): Importador
    {
        return app($tipo === 'productos' ? ImportadorProductos::class : ImportadorClientes::class);
    }
}
