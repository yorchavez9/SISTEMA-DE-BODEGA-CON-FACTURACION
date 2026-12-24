<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\RespuestaEnlaceNoEnviado;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, RespuestaEnlaceNoEnviado::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::authenticateUsing($this->autenticar(...));
    }

    private function autenticar(Request $request): ?User
    {
        $correo = $request->string('email')->toString();
        $usuario = User::query()->where('email', $correo)->first();

        // Se verifica una contraseña aunque el correo no exista: así la demora no delata qué correos hay.
        $valida = Hash::check($request->string('password')->toString(), $usuario->password ?? self::hashFicticio());

        if ($usuario === null || ! $valida) {
            return null;
        }

        // Se informa solo a quien acertó la contraseña.
        if (! $usuario->activo) {
            event(new Failed('web', $usuario, ['email' => $correo]));

            throw ValidationException::withMessages(['email' => __('auth.inactivo')]);
        }

        return $usuario;
    }

    private static function hashFicticio(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(32));
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        // Sin ningún usuario no hay con quién entrar: primero se crea el administrador.
        Fortify::loginView(fn (Request $request) => User::query()->exists()
            ? Inertia::render('auth/login', [
                'canResetPassword' => Features::enabled(Features::resetPasswords()),
                'status' => $request->session()->get('status'),
            ])
            : to_route('registro'));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            // Por cuenta y, además, por equipo: probar muchos correos desde un mismo lugar también se frena.
            return [
                Limit::perMinute(5)->by($throttleKey),
                Limit::perMinute(20)->by('ip|'.$request->ip()),
            ];
        });

        // Las demás rutas de Fortify: pedir enlaces de recuperación o cambiar la contraseña, sin abuso.
        RateLimiter::for('fortify', fn (Request $request) => $request->isMethod('GET')
            ? Limit::perMinute(60)->by('fortify|'.$request->ip())
            : Limit::perMinute(6)->by('fortify|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
