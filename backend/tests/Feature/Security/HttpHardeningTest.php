<?php

namespace Tests\Feature\Security;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class HttpHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_on_api_responses(): void
    {
        $response = $this->getJson('/api/admin/me')->assertStatus(401);

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        $this->assertStringContainsString('camera=()', $response->headers->get('Permissions-Policy'));
        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_only_over_https_when_enabled(): void
    {
        config(['security.hsts' => true]);
        $this->getJson('/api/admin/me')->assertHeaderMissing('Strict-Transport-Security');
        $this->getJson('https://localhost/api/admin/me')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_https_is_enforced_when_configured(): void
    {
        config(['security.force_https' => true]);

        $this->getJson('http://localhost/api/admin/me')->assertStatus(403)->assertJsonPath('code', 'https_required');
        $this->getJson('https://localhost/api/admin/me')->assertStatus(401);
    }

    public function test_cors_allows_only_listed_origins(): void
    {
        config(['cors.allowed_origins' => ['https://panel.example.com', 'https://panel2.example.com']]);
        $preflight = fn (string $origin) => $this->call('OPTIONS', '/api/admin/login', server: [
            'HTTP_ORIGIN' => $origin, 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);

        $this->assertSame('https://panel.example.com', $preflight('https://panel.example.com')->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('https://evil.example.com', $preflight('https://evil.example.com')->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_production_cors_config_has_no_wildcard(): void
    {
        $config = (fn () => require base_path('config/cors.php'));
        putenv('APP_ENV=production');
        putenv('CORS_ALLOWED_ORIGINS=');
        try {
            $this->assertSame([], $config()['allowed_origins']);
            $this->assertFalse($config()['supports_credentials']);
        } finally {
            putenv('APP_ENV=testing');
            putenv('CORS_ALLOWED_ORIGINS');
        }
    }

    public function test_trusted_proxies_come_from_config(): void
    {
        Route::get('/api/_test/ip', fn () => response()->json(['ip' => request()->ip()]));
        $forwarded = ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.7'];

        $this->withServerVariables($forwarded)->getJson('/api/_test/ip')->assertJsonPath('ip', '10.0.0.1'); // none trusted by default

        config(['security.trusted_proxies' => '10.0.0.1']);
        $this->withServerVariables($forwarded)->getJson('/api/_test/ip')->assertJsonPath('ip', '203.0.113.7');
    }

    public function test_with_debug_off_errors_reveal_nothing(): void
    {
        config(['app.debug' => false]);
        Route::get('/api/_test/boom', fn () => throw new \RuntimeException('Failed at '.base_path('app/Secret.php').' with key '.config('app.key')));
        Route::get('/api/_test/sql', fn () => throw new QueryException('mysql', 'select * from admins where email = ?', ['boss@x.com'], new \Exception('SQLSTATE[42S02]')));

        foreach (['/api/_test/boom', '/api/_test/sql'] as $uri) {
            $response = $this->getJson($uri)->assertStatus(500);
            $this->assertSame(['code' => 'server_error', 'message' => trans('app.server_error', [], 'ar')], $response->json());
            foreach (['trace', 'exception', 'file', 'line', base_path(), 'select', 'SQLSTATE', 'boss@x.com', 'base64:', '.php'] as $needle) {
                $this->assertStringNotContainsString($needle, $response->getContent(), "{$uri} leaks {$needle}");
            }
        }

        $validation = $this->postJson('/api/admin/login', ['email' => 'not-an-email'])->assertStatus(422)->getContent();
        foreach (['trace', base_path(), '.php'] as $needle) {
            $this->assertStringNotContainsString($needle, $validation);
        }

        $this->deleteJson('/api/admin/login')->assertStatus(405)->assertExactJson(['code' => 'method_not_allowed', 'message' => trans('app.method_not_allowed', [], 'ar')]);
    }

    public function test_no_private_file_or_cookie_routes_exist(): void
    {
        $uris = collect(app('router')->getRoutes()->getRoutes())->map->uri();

        $this->assertFalse($uris->contains(fn ($u) => str_starts_with($u, 'storage/')), 'the private disk must not be served');
        $this->assertFalse($uris->contains('sanctum/csrf-cookie'));
        $this->get('/storage/card-secrets/batch-1.enc')->assertNotFound();
    }
}
