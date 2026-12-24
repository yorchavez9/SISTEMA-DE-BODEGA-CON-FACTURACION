<?php

use App\Exceptions\ErrorDeNegocio;
use App\Http\Middleware\AsignarReferencia;
use App\Http\Middleware\CabecerasDeSeguridad;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LimitarPorRuta;
use App\Modules\Seguridad\Http\Middleware\ExigirUsuarioActivo;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->append([AsignarReferencia::class, CabecerasDeSeguridad::class]);
        $middleware->alias(['throttle' => LimitarPorRuta::class]);

        $middleware->web(append: [
            ExigirUsuarioActivo::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->dontReport(ErrorDeNegocio::class);

        // Un formulario rechazado se guarda en la sesión: las credenciales no.
        $exceptions->dontFlash(['api_key', 'api_secret', 'token', 'sol_user', 'sol_pass', 'client_id', 'client_secret', 'contrasena_certificado']);

        $exceptions->render(function (ErrorDeNegocio $error, Request $request) {
            if ($request->expectsJson()) {
                // `errors` es lo que lee el cliente HTTP de Inertia en un 422.
                return response()->json([
                    'message' => $error->getMessage(),
                    'errors' => ['general' => [$error->getMessage()]],
                ], 422);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => $error->getMessage()]);

            return back();
        });

        $exceptions->respond(function (Response $response, Throwable $error, Request $request) {
            $estado = $response->getStatusCode();

            if ($response instanceof JsonResponse) {
                return $response;
            }

            if ($estado === 419) {
                Inertia::flash('toast', ['type' => 'warning', 'message' => 'La sesión expiró. Vuelve a intentarlo.']);

                return back();
            }

            // Abrir en el navegador una dirección que solo recibe formularios equivale a que no exista.
            if ($estado === 405 && $request->isMethod('GET')) {
                $estado = 404;
            }

            // En desarrollo se conserva la página de depuración de Laravel.
            if (! in_array($estado, [403, 404, 500, 503], true) || ($estado === 500 && config('app.debug'))) {
                return $response;
            }

            return Inertia::render('error', [
                'estado' => $estado,
                'referencia' => Context::get('referencia'),
            ])->toResponse($request)->setStatusCode($estado);
        });
    })->create();
