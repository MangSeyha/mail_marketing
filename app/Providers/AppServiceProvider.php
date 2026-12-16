<?php

namespace App\Providers;

use App\Models\Contact;
use App\Observers\ContactObserver;
use App\Services\MailThrottle;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // On the live site every generated link (unsubscribe, tracking, webview) must be https.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Global sending throttle used by the SendMessage job middleware.
        RateLimiter::for('outgoing-mail', fn () => MailThrottle::limit());

        // Protect public signup endpoints from abuse.
        RateLimiter::for('public-forms', function ($request) {
            return Limit::perMinute(20)->by($request->ip());
        });

        Contact::observe(ContactObserver::class);
    }
}
