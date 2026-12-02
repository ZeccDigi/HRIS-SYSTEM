<?php

namespace App\Providers;

use App\Listeners\AuditLogListener;
// use App\Mail\BrevoTransport;
use App\Mail\DisabledTransport;
use App\Mail\GoogleAppsScriptTransport;
use App\Rules\AcceptablePasswordStrength;
use App\Services\MailDeliveryConfiguration;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        Mail::extend('disabled', fn () => new DisabledTransport);
        // Mail::extend('brevo', fn () => new BrevoTransport((string) config('services.brevo.key')));
        Mail::extend('apps_script', fn () => new GoogleAppsScriptTransport(
            (string) config('services.google_apps_script.url'),
            (string) config('services.google_apps_script.secret'),
        ));
        Event::listen(MessageSending::class, fn () => app(MailDeliveryConfiguration::class)->assertDeliverable());
        Password::defaults(fn () => Password::min(8)->rules([new AcceptablePasswordStrength]));
        View::composer(['layouts.app', 'layouts.sidebar', 'dashboard'], function () {
            if (Auth::check()) {
                Auth::user()->loadMissing('employee');
            }
        });

        Event::listen(Login::class, [AuditLogListener::class, 'handleLogin']);
        Event::listen(Failed::class, [AuditLogListener::class, 'handleFailed']);
        Event::listen(Logout::class, [AuditLogListener::class, 'handleLogout']);
    }
}
