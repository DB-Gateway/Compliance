<?php

namespace App\Providers;

use App\View\WindowsBladeCompiler;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\DynamicComponent;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->app->singleton('blade.compiler', function ($app) {
                $config = $app['config'];
                $compiler = new WindowsBladeCompiler(
                    $app['files'],
                    $config->get('view.compiled'),
                    $config->get('view.relative_hash', false) ? str_replace('/', '\\', $app->basePath()) : '',
                    $config->get('view.cache', true),
                    $config->get('view.compiled_extension', 'php'),
                    $config->get('view.check_cache_timestamps', true),
                );
                $compiler->component('dynamic-component', DynamicComponent::class);

                return $compiler;
            });
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ResetPassword::createUrlUsing(fn ($user, $token) => route('password.reset', [
            'token' => $token,
            'username' => $user->username,
        ]));
    }
}
