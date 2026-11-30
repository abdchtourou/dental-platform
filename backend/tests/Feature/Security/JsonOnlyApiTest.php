<?php

namespace Tests\Feature\Security;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * backend_requests #5: a client that forgets `Accept: application/json` must still get JSON
 * errors, never an HTML page, a redirect, or a 500 "Route [login] not defined".
 */
class JsonOnlyApiTest extends TestCase
{
    use RefreshDatabase;

    /** Plain GET/POST without any Accept header (like curl or a misconfigured client). */
    private function bare(string $method, string $uri, array $data = [])
    {
        return $this->call($method, $uri, $data, [], [], ['HTTP_ACCEPT' => '*/*']);
    }

    public static function debugModes(): array
    {
        return ['debug on (local)' => [true], 'debug off (production)' => [false]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('debugModes')]
    public function test_unauthenticated_requests_without_accept_header_get_a_json_401(bool $debug): void
    {
        config(['app.debug' => $debug]);

        foreach (['/api/admin/me', '/api/admin/universities', '/api/student/me', '/api/patient/me', '/api/app/v1/subscriptions', '/api/app/v1/patient/profile'] as $uri) {
            $response = $this->bare('GET', $uri);
            $response->assertStatus(401)->assertHeader('Content-Type', 'application/json');
            $this->assertSame('unauthenticated', $response->json('code'), $uri);
            $this->assertStringNotContainsString('Route [login]', $response->getContent());
            $this->assertStringNotContainsString('<html', strtolower($response->getContent()));
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('debugModes')]
    public function test_validation_without_accept_header_is_a_json_422_not_a_redirect(bool $debug): void
    {
        config(['app.debug' => $debug]);

        $this->bare('POST', '/api/admin/login', ['email' => 'not-an-email'])
            ->assertStatus(422)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonPath('field', 'email');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('debugModes')]
    public function test_unknown_api_route_and_wrong_method_are_json(bool $debug): void
    {
        config(['app.debug' => $debug]);

        $this->bare('GET', '/api/admin/no-such-route')->assertStatus(404)->assertJsonPath('code', 'not_found');
        $this->bare('DELETE', '/api/admin/login')->assertStatus(405)->assertJsonPath('code', 'method_not_allowed');
    }

    public function test_a_server_error_without_accept_header_reveals_nothing_when_debug_is_off(): void
    {
        config(['app.debug' => false]);
        Route::get('/api/_test/boom', fn () => throw new \RuntimeException('Failed at '.base_path('app/Secret.php')));
        Route::get('/api/_test/sql', fn () => throw new QueryException('mysql', 'select * from admins where email = ?', ['boss@x.com'], new \Exception('SQLSTATE[42S02]')));

        foreach (['/api/_test/boom', '/api/_test/sql'] as $uri) {
            $response = $this->bare('GET', $uri)->assertStatus(500)->assertHeader('Content-Type', 'application/json');
            $this->assertSame(['code' => 'server_error', 'message' => trans('app.server_error', [], 'ar')], $response->json());
            foreach (['trace', 'exception', base_path(), 'select', 'SQLSTATE', 'boss@x.com', '.php', '<html'] as $needle) {
                $this->assertStringNotContainsString($needle, $response->getContent(), "{$uri} leaks {$needle}");
            }
        }
    }

    public function test_error_messages_on_admin_routes_are_arabic(): void
    {
        $arabic = '/\p{Arabic}/u';

        $this->assertMatchesRegularExpression($arabic, $this->bare('GET', '/api/admin/me')->json('message'));
        $this->assertMatchesRegularExpression($arabic, $this->postJson('/api/admin/login', ['email' => 'x@y.z', 'password' => 'bad'])->json('message'));

        $this->actingAsAdmin('support');
        $this->assertMatchesRegularExpression($arabic, $this->postJson('/api/admin/universities', [])->assertStatus(403)->json('message'));
        $this->assertMatchesRegularExpression($arabic, $this->getJson('/api/admin/universities/999999')->assertStatus(404)->json('message'));
    }
}
