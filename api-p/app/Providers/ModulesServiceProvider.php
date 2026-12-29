<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class ModulesServiceProvider extends ServiceProvider
{
    /**
     * Registers Modules/{Name}/Providers/{Name}ServiceProvider for every module folder.
     */
    public function register(): void
    {
        foreach (glob(base_path('Modules/*'), GLOB_ONLYDIR) ?: [] as $path) {
            $name = basename($path);
            $provider = "Modules\\{$name}\\Providers\\{$name}ServiceProvider";

            if (class_exists($provider)) {
                $this->app->register($provider);
            }
        }
    }
}
