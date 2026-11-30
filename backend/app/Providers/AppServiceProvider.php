<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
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
        if (config('security.force_https')) {
            URL::forceScheme('https');
        }

        $this->rateLimiters();
    }

    /**
     * Named limiters used as `throttle:<name>` on routes. Values in config/security.php.
     * Over a limit: 429 too_many_requests with retry_after (bootstrap/app.php).
     */
    private function rateLimiters(): void
    {
        $limits = fn (string $key) => (int) config("security.rate_limits.{$key}");
        $user = fn (Request $r) => $r->user() ? strtolower(class_basename($r->user())).':'.$r->user()->getKey() : 'ip:'.$r->ip();

        // Anti mass sign-up: registrations per IP (students and patients share it).
        RateLimiter::for('register', fn (Request $r) => Limit::perHour($limits('register_per_ip_per_hour'))->by('register:'.$r->ip()));

        // Public reference data (academic years), per IP.
        RateLimiter::for('public', fn (Request $r) => Limit::perMinute($limits('public_per_ip_per_minute'))->by('public:'.$r->ip()));

        // Every authenticated app route, per user.
        RateLimiter::for('app', fn (Request $r) => Limit::perMinute($limits('app_per_user_per_minute'))->by('app:'.$user($r)));
        RateLimiter::for('admin', fn (Request $r) => Limit::perMinute($limits('admin_per_user_per_minute'))->by('admin:'.$user($r)));

        // Uploads (ID document, task photos), per user.
        RateLimiter::for('uploads', fn (Request $r) => Limit::perMinutes(10, $limits('uploads_per_user_per_10_minutes'))->by('uploads:'.$user($r)));

        // The two signed download links (no bearer token): per IP.
        RateLimiter::for('signed-links', fn (Request $r) => Limit::perMinute($limits('signed_links_per_ip_per_minute'))->by('signed:'.$r->ip()));

        // Password change, per user.
        RateLimiter::for('password', fn (Request $r) => Limit::perMinutes(15, $limits('password_change_per_user_per_15_minutes'))->by('password:'.$user($r)));
    }
}
