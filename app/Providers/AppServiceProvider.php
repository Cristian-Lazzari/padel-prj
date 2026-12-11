<?php

namespace App\Providers;

use App\Mail\Transport\RetryTransport;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Paginator::useBootstrapFive();

        // Mailer che riprova ('transactional' in config/mail.php). I trasporti
        // si creano a ogni tentativo leggendo la config del momento.
        Mail::extend('retry', function (array $config) {
            $transports = [];

            foreach ($config['mailers'] ?? [] as $name) {
                $transports[$name] = fn () => app('mail.manager')->createSymfonyTransport(
                    config("mail.mailers.{$name}") ?? []
                );
            }

            return new RetryTransport($transports, $config['waits'] ?? [3]);
        });
    }
}
