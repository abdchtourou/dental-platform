<?php

namespace App\Support;

use App\Exceptions\ApiException;

/** Builds an ApiException whose message is the Arabic text of lang/ar/app.php. */
final class AppError
{
    public static function make(string $code, int $status, ?string $field = null, array $replace = [], array $extra = []): ApiException
    {
        return new ApiException($code, trans("app.{$code}", $replace, 'ar'), $status, $field, $extra);
    }

    /**
     * Admin panel error: Arabic text from lang/ar/admin.php. $messageKey picks another text
     * for the same code (e.g. several invalid_batch_state situations).
     */
    public static function admin(string $code, int $status, ?string $field = null, array $replace = [], array $extra = [], ?string $messageKey = null, array $headers = []): ApiException
    {
        return new ApiException($code, trans('admin.'.($messageKey ?? $code), $replace, 'ar'), $status, $field, $extra, $headers);
    }

    /** Text of a shared code (lang/ar/app.php) with an explicit status, e.g. invalid_credentials. */
    public static function shared(string $code, int $status, ?string $field = null, array $replace = [], array $extra = [], array $headers = []): ApiException
    {
        return new ApiException($code, trans("app.{$code}", $replace, 'ar'), $status, $field, $extra, $headers);
    }

    /** 404 for records that don't exist OR belong to someone else: ids can't be enumerated. */
    public static function notFound(): ApiException
    {
        return self::make('not_found', 404);
    }
}
