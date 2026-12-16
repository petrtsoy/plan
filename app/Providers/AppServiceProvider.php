<?php

namespace App\Providers;

use App\Services\Audit;
use App\Services\Settings;
use His\SsoClient\Events\LoginDenied;
use His\SsoClient\Events\RemoteLogout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Настройки из БД поверх .env. В консоли – только перед командой: config:cache
        // поднимает приложение без команды, и значения из БД (с расшифрованными
        // секретами) не должны попасть в bootstrap/cache/config.php.
        if ($this->app->runningInConsole()) {
            Event::listen(CommandStarting::class, fn () => Settings::apply());
        } else {
            Settings::apply();
        }

        // Вход и выход идут через his/sso-client, журнал – здесь.
        Event::listen(function (Login $event) {
            $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            Audit::auth('login', $event->user->getAuthIdentifier());
        });
        Event::listen(function (Logout $event) {
            if ($event->user) {
                Audit::auth('logout', $event->user->getAuthIdentifier());
            }
        });
        Event::listen(fn (LoginDenied $event) => Audit::auth('login_denied', null, $event->reason, $event->iin ? ['iin' => $event->iin] : []));
        Event::listen(fn (RemoteLogout $event) => Audit::auth('logout', (int) $event->localUserId, 'Выход с сервера авторизации'));
    }
}
