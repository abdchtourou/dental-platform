<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * Proxies come from config (TRUSTED_PROXIES: unset = none, "*" = all, or a comma list),
 * read at request time so it works with `php artisan config:cache`.
 */
class TrustProxies extends Middleware
{
    protected function proxies()
    {
        $value = config('security.trusted_proxies');
        if ($value === null || $value === '') {
            return null;
        }

        return $value === '*' ? '*' : array_map('trim', explode(',', $value));
    }
}
