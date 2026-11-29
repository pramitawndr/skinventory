<?php

namespace App\Providers;

use App\Services\Chain\ChainClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ChainClient::class, fn () => ChainClient::make());
    }

    public function boot(): void
    {
        Carbon::setLocale('id');
    }
}
