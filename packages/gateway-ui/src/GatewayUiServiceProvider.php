<?php

namespace Gateway\Ui;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

final class GatewayUiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $resources = __DIR__.'/../resources';

        $this->loadViewsFrom($resources.'/views', 'gateway-ui');
        Blade::anonymousComponentPath($resources.'/views/components', 'gateway-ui');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                $resources.'/public' => public_path('vendor/gateway-ui'),
            ], 'gateway-ui-assets');
        }
    }
}
