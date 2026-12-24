<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Cupo de APIsPERU: suficiente para atender, no para barrer documentos.
        RateLimiter::for('consultas', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->getAuthIdentifier()));

        DevCommands::artisan('schedule:work', 'schedule');
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Una relación olvidada multiplica las consultas: se detecta al desarrollar.
        Model::preventLazyLoading(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Detrás de un proxy (Nginx aparte, Cloudflare): solo a ese equipo se le cree la IP real y el HTTPS.
        if (filled(config('app.proxies'))) {
            TrustProxies::at(config()->string('app.proxies'));
        }

        // Con una dirección https, todos los enlaces que arma el sistema también lo son.
        URL::forceHttps(app()->isProduction() && str_starts_with((string) config('app.url'), 'https://'));

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
