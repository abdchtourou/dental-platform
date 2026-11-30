<?php

namespace App\Http\Middleware;

use App\Support\AppError;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage: ->middleware('login.throttle:admin')
 *
 * Counts FAILED logins (401) per (guard, email, IP) and per (guard, IP); limits and
 * window in config/security.php. A successful login clears the email + IP counter.
 * The IP counter is not cleared and only counts failures, so many students logging in
 * successfully from the same university Wi-Fi never hit it.
 */
class ThrottleLogins
{
    public function handle(Request $request, Closure $next, string $guard): Response
    {
        $config = config('security.login');
        $email = Str::lower(trim((string) $request->input('email')));
        $ip = (string) $request->ip();

        // Hashed so raw emails never end up as cache keys.
        $emailKey = "login:{$guard}:email-ip:".sha1($email.'|'.$ip);
        $ipKey = "login:{$guard}:ip:".sha1($ip);

        foreach ([[$emailKey, $config['max_per_email_ip']], [$ipKey, $config['max_per_ip']]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = max(1, RateLimiter::availableIn($key));

                throw AppError::shared('too_many_attempts', 429, replace: ['seconds' => $seconds], extra: ['retry_after' => $seconds], headers: ['Retry-After' => (string) $seconds]);
            }
        }

        $response = $next($request);

        if ($response->getStatusCode() === 401) {
            RateLimiter::hit($emailKey, $config['decay_seconds']);
            RateLimiter::hit($ipKey, $config['decay_seconds']);
        } elseif ($response->isSuccessful()) {
            RateLimiter::clear($emailKey);
        }

        return $response;
    }
}
