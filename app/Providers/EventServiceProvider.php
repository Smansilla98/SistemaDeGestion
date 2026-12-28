<?php

namespace App\Providers;

use App\Events\Internal\UserRegisteredViaJwt;
use App\Events\Internal\UserSignedInViaJwt;
use App\Listeners\LogUserRegisteredViaJwt;
use App\Listeners\LogUserSignedInViaJwt;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        UserSignedInViaJwt::class => [
            LogUserSignedInViaJwt::class,
        ],
        UserRegisteredViaJwt::class => [
            LogUserRegisteredViaJwt::class,
        ],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        //
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     *
     * @return bool
     */
    public function shouldDiscoverEvents()
    {
        return false;
    }
}
