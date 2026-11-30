<?php

namespace Tests\Feature;

use App\Support\ApiSpec;
use Tests\TestCase;

class ApiDocsTest extends TestCase
{
    public function test_docs_are_not_reachable_outside_local(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->get('/docs/api')->assertNotFound();
        $this->get('/docs/api.json')->assertNotFound();
        $this->getJson('/api/docs/api.json')->assertNotFound();

        $uris = collect(app('router')->getRoutes()->getRoutes())->map->uri();
        $this->assertFalse($uris->contains(fn ($u) => str_starts_with($u, 'docs')), 'docs routes are registered only in the local env');
    }

    public function test_the_controller_refuses_outside_local_even_if_routed(): void
    {
        \Illuminate\Support\Facades\Route::get('/_test/docs.json', [\App\Http\Controllers\ApiDocsController::class, 'json']);
        $this->get('/_test/docs.json')->assertNotFound();
    }

    /** Scramble's code analysis is memory-hungry: keep it out of the main test process. */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function test_the_generated_spec_covers_every_api_route_with_the_right_security(): void
    {
        if (! ApiSpec::available()) {
            $this->markTestSkipped('dedoc/scramble (dev dependency) not installed');
        }
        $spec = ApiSpec::generate();

        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            $path = '/'.substr($route->uri(), 4);
            $guard = collect($route->gatherMiddleware())->first(fn ($m) => is_string($m) && str_starts_with($m, 'auth:'));
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $op = $spec['paths'][$path][strtolower($method)] ?? null;
                $this->assertNotNull($op, "{$method} {$path} missing from the spec");
                $this->assertSame($guard ? [[substr($guard, 5).'Bearer' => []]] : [], $op['security'], "{$method} {$path} security");
            }
        }
        $this->assertSame('#/components/responses/TooManyRequests', $spec['paths']['/app/v1/patient/bookings']['post']['responses']['429']['$ref']);
        $this->assertArrayHasKey('multipart/form-data', $spec['paths']['/app/v1/verification']['post']['requestBody']['content']);

        // Typed admin answers (AdminApiSchemas), checked against real responses in AdminResponseSchemaTest.
        $schemaOf = fn (string $method, string $path, int $status = 200) => $spec['paths'][$path][$method]['responses'][(string) $status]['content']['application/json']['schema']['$ref'] ?? null;
        foreach (\App\Support\AdminApiSchemas::OPERATIONS as $key => $op) {
            [$method, $path] = explode(' ', $key, 2);
            $status = array_key_first($op['responses']);
            $name = $op['responses'][$status];
            if (! in_array($name, ['text/csv', 'binary'], true)) {
                $this->assertSame("#/components/schemas/{$name}", $schemaOf($method, $path, $status), "{$key} → {$name}");
                $this->assertArrayHasKey($name, $spec['components']['schemas']);
            }
        }
        $this->assertSame(['type' => 'integer', 'minimum' => 0], $spec['components']['schemas']['NavBadges']['properties']['overdue_offices']);
        $this->assertCount(3, $spec['components']['schemas']['LoginResponse']['oneOf']);
        $this->assertArrayHasKey('examples', $spec['paths']['/admin/login']['post']['responses']['200']['content']['application/json']);
        $this->assertSame('#/components/schemas/BatchRequest', $spec['paths']['/admin/batches']['post']['requestBody']['content']['application/json']['schema']['$ref']);
        $this->assertArrayNotHasKey('200', $spec['paths']['/admin/batches']['post']['responses']);
        $this->assertContains('tier_in_use', $spec['components']['schemas']['ErrorCode']['enum']);
        $this->assertContains('course_in_use', $spec['components']['schemas']['ErrorCode']['enum']);
        $success = collect($spec['paths']['/admin/activation-attempts']['get']['parameters'])->firstWhere('name', 'success');
        $this->assertSame(['type' => 'boolean'], $success['schema']);
    }
}
