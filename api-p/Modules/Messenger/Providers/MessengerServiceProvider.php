<?php

namespace Modules\Messenger\Providers;

use Dotenv\Dotenv;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Messenger\Models\FacebookPage;

class MessengerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadEnvironment();
        $this->mergeConfigFrom(__DIR__.'/../Config/config.php', 'messenger');
    }

    public function boot(): void
    {
        Relation::morphMap(['facebook_page' => FacebookPage::class]);

        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        if (! $this->app->routesAreCached()) {
            Route::prefix('api')->middleware('api')->group(__DIR__.'/../Routes/api.php');
        }
    }

    /**
     * Laravel only reads the main .env, so the module loads its own. Variables that are already set are kept.
     */
    private function loadEnvironment(): void
    {
        if (! $this->app->configurationIsCached()) {
            Dotenv::create(Env::getRepository(), __DIR__.'/..')->safeLoad();
        }
    }
}
