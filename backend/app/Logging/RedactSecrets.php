<?php

namespace App\Logging;

use App\Services\Admin\AuditLogger;
use Illuminate\Log\Logger;
use Monolog\LogRecord;

/**
 * Log channel "tap": whatever code wrote the log line (including exception reports),
 * secret values are replaced with "[redacted]":
 *  - by key, anywhere in context/extra (card codes, passwords, tokens, Authorization
 *    headers, MFA secrets and recovery codes, document paths, URL signatures);
 *  - by pattern, in the message and every string value (Bearer tokens, Sanctum
 *    plain-text tokens "<id>|<40 chars>", ?signature=..., ID-document paths).
 */
class RedactSecrets
{
    /** Keys redacted in logs on top of the audit list (compared lower-case). */
    public const LOG_ONLY_KEYS = [
        'authorization', 'cookie', 'set-cookie', 'x-xsrf-token', 'plain_text_token', 'plaintexttoken', 'access_token',
        'refresh_token', 'secret', 'mfa_secret', 'otp', 'totp', 'recovery_code', 'recovery_codes', 'challenge',
        'document_path', 'signature', 'card_code', 'codes',
    ];

    private const PATTERNS = [
        '/Bearer\s+[A-Za-z0-9|._~+\/=-]+/i' => 'Bearer [redacted]',
        '/\b\d+\|[A-Za-z0-9]{40,}\b/' => '[redacted-token]',
        '/([?&]signature=)[A-Fa-f0-9]+/' => '$1[redacted]',
        '#verifications/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp|pdf)#i' => 'verifications/[redacted]',
    ];

    public function __invoke(Logger $logger): void
    {
        /** @var \Monolog\Logger $monolog */
        $monolog = $logger->getLogger();
        $monolog->pushProcessor(fn (LogRecord $record) => $record->with(
            message: self::scrub($record->message),
            context: self::redact($record->context),
            extra: self::redact($record->extra),
        ));
    }

    public static function redact(array $data): array
    {
        $keys = array_merge(AuditLogger::SECRET_KEYS, self::LOG_ONLY_KEYS);

        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), $keys, true)) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = self::redact($value);
            } elseif (is_string($value)) {
                $data[$key] = self::scrub($value);
            } elseif ($value instanceof \Throwable) {
                // Exception reports: keep the class and location, scrub the message.
                $data[$key] = get_class($value).': '.self::scrub($value->getMessage()).' at '.basename($value->getFile()).':'.$value->getLine();
            }
        }

        return $data;
    }

    public static function scrub(string $text): string
    {
        return (string) preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text);
    }
}
