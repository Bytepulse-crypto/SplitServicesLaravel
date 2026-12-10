<?php

namespace App\Providers;

use App\Support\Jwt\SafeLcobucci;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Replace the stock signer. Its factory runs on the first login and
        // throws when the signing key is missing or a claim is an integer.
        $this->app->singleton('tymon.jwt.provider.jwt', function ($app) {
            $config = $app->make('config');
            $keys = $config->get('jwt.keys');

            return new SafeLcobucci(
                $config->get('jwt.secret'),
                $config->get('jwt.algo') ?: 'HS256',
                is_array($keys) ? $keys : ['public' => null, 'private' => null, 'passphrase' => null]
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
