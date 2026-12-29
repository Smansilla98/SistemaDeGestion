<?php

namespace App\Providers;

use App\Core\Database;
use App\Core\JwtTokenService;
use App\Core\Logger;
use App\Models\Event;
use App\Models\Order;
use App\Models\Workshop;
use App\Observers\OrderObserver;
use App\Repositories\ClientRepository;
use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Repositories\UserRepository;
use App\Services\SpecialMenuService;
use App\Support\CurrentRestaurant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Logger::class, static fn () => new Logger);
        $this->app->singleton(JwtTokenService::class, static fn () => new JwtTokenService);
        $this->app->singleton(CurrentRestaurant::class);
        $this->app->scoped(SpecialMenuService::class);

        $this->app->bind(ProductRepository::class, static fn () => new ProductRepository(Database::connection()));
        $this->app->bind(UserRepository::class, static fn () => new UserRepository(Database::connection()));
        $this->app->bind(OrderRepository::class, static fn () => new OrderRepository(Database::connection()));
        $this->app->bind(ClientRepository::class, static fn () => new ClientRepository(Database::connection()));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Importes en formato argentino: @money($total) → $1.234,50
        Blade::directive('money', fn (string $valor) => "<?php echo '\$'.number_format((float) ({$valor}), 2, ',', '.'); ?>");

        Carbon::setLocale('es');
        date_default_timezone_set(config('app.timezone'));

        // Tipos estables para ingresos/gastos y repartos por actividad (no se fuerza en el resto).
        Relation::morphMap([
            'workshop' => Workshop::class,
            'event' => Event::class,
        ]);

        if (config('app.env') === 'production' || request()->secure()) {
            URL::forceScheme('https');
        }

        Order::observe(OrderObserver::class);

        // También en tests: una carga diferida o un atributo descartado sin querer tiene que romper el CI, no producción.
        Model::shouldBeStrict($this->app->environment(['local', 'testing']));

        DB::whenQueryingForLongerThan(500, function ($connection, $event) {
            $sql = (string) $event->sql;
            if (strlen($sql) > 800) {
                $sql = substr($sql, 0, 800).'…';
            }
            Log::warning('Query lenta', ['sql' => $sql, 'ms' => $event->time]);
        });

        if ($this->app->isProduction()) {
            Model::handleLazyLoadingViolationUsing(function ($model, $relation) {
                Log::warning('N+1', ['model' => $model::class, 'relation' => $relation]);
            });
        }
    }
}
