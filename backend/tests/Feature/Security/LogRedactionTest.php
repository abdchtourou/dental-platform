<?php

namespace Tests\Feature\Security;

use App\Logging\RedactSecrets;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** Logs and exception reports never keep tokens, passwords, codes, signatures or document paths. */
class LogRedactionTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = storage_path('logs/redaction-test.log');
        @unlink($this->file);
        config(['logging.channels.redaction_test' => [
            'driver' => 'single', 'path' => $this->file, 'level' => 'debug', 'tap' => [RedactSecrets::class],
        ]]);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_secrets_are_redacted_by_key_and_by_pattern(): void
    {
        $token = '42|'.str_repeat('a1B2', 10);
        Log::channel('redaction_test')->error("Request failed for Bearer {$token} at /api/admin/batches/1/download?expires=1&signature=deadbeef0123", [
            'headers' => ['Authorization' => "Bearer {$token}", 'Cookie' => 'laravel_session=abc'],
            'password' => 'hunter2-secret',
            'code' => 'ACTIVATIONCODE123',
            'mfa_secret' => 'JBSWY3DPEHPK3PXP',
            'recovery_codes' => ['aaaa-bbbb'],
            'document_path' => 'verifications/abcdefghij.png',
            'note' => "stored at verifications/AbC123xyz.pdf, token {$token}",
            'exception' => new \RuntimeException("Failed with Bearer {$token}"),
        ]);

        $log = file_get_contents($this->file);
        foreach ([$token, 'hunter2-secret', 'ACTIVATIONCODE123', 'JBSWY3DPEHPK3PXP', 'aaaa-bbbb', 'abcdefghij.png', 'AbC123xyz.pdf', 'deadbeef0123', 'laravel_session=abc'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
        $this->assertStringContainsString('[redacted]', $log);
        $this->assertStringContainsString('RuntimeException', $log, 'the exception class and location are kept');
    }

    public function test_the_default_channels_have_the_tap(): void
    {
        foreach (['single', 'daily'] as $channel) {
            $this->assertContains(RedactSecrets::class, config("logging.channels.{$channel}.tap"));
        }
    }
}
