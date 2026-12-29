<?php

namespace App\Providers;

use App\Core\JwtTokenService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     *
     * @return void
     */
    public function boot()
    {
        // El throttle del grupo api corre antes de jwt.auth: sin esto todos los dispositivos de un local
        // (misma IP del Wi-Fi) compartían 60 req/min. Con token válido, el límite es por usuario.
        RateLimiter::for('api', function (Request $request) {
            $userId = $request->user()?->id ?: self::jwtUserId($request);

            return $userId
                ? Limit::perMinute(120)->by('user:'.$userId)
                : Limit::perMinute(60)->by('ip:'.$request->ip());
        });

        RateLimiter::for('auth-jwt', function (Request $request) {
            return Limit::perMinute(15)->by($request->ip());
        });

        RateLimiter::for('jwt-api', function (Request $request) {
            $userId = $request->user()?->id ?: self::jwtUserId($request);

            return Limit::perMinute(120)->by($userId ? 'user:'.$userId : 'ip:'.$request->ip());
        });

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /** Usuario del Bearer JWT (firma válida) o null; no consulta la base. */
    private static function jwtUserId(Request $request): ?int
    {
        $header = (string) $request->header('Authorization', '');
        if (! str_starts_with($header, 'Bearer ')) {
            return null;
        }

        try {
            $sub = (int) (app(JwtTokenService::class)->decode(trim(substr($header, 7)))->sub ?? 0);
        } catch (\Throwable) {
            return null;
        }

        return $sub > 0 ? $sub : null;
    }
}
