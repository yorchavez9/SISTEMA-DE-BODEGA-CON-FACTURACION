<?php

namespace App\Modules\Reportes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Configuracion\Services\SucursalActiva;
use App\Modules\Reportes\Queries\Alertas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Las alertas de la campana del header, de la sucursal activa. La consulta cada minuto. */
class AlertaController extends Controller
{
    public function __invoke(Request $request, SucursalActiva $activa, Alertas $alertas): JsonResponse
    {
        $usuario = $request->user();
        $sucursal = $activa->obtener($usuario);
        $lista = $sucursal === null ? [] : $alertas->de($usuario, $sucursal);

        return response()->json([
            'alertas' => $lista,
            'actualizado' => now()->toIso8601String(),
        ])->header('Cache-Control', 'no-store');
    }
}
