<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use App\Models\Patient;
use App\Models\Student;
use App\Services\Auth\TokenIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Tests\Concerns\BuildsAppData;
use Tests\TestCase;

/**
 * Generated from the live route table, so a new route can't slip in unclassified:
 *  - every route is either authenticated (auth:<guard>) or on the PUBLIC allowlist;
 *  - every authenticated route refuses the other two guards' tokens;
 *  - every admin route names a permission (or is on the SELF_SERVICE list) and that
 *    permission is enforced for the roles that lack it.
 */
class RouteSecurityTest extends TestCase
{
    use BuildsAppData, RefreshDatabase;

    /** METHOD uri => why it is public. */
    public const PUBLIC = [
        'GET /' => 'Laravel welcome page (no data)',
        'GET up' => 'health check',
        'POST api/admin/login' => 'login (throttled)',
        'POST api/admin/login/mfa' => 'second login step: needs the 5-minute single-use challenge (throttled)',
        'POST api/student/register' => 'sign-up (throttled per IP)',
        'POST api/student/login' => 'login (throttled)',
        'POST api/patient/register' => 'sign-up (throttled per IP)',
        'POST api/patient/login' => 'login (throttled)',
        'GET api/app/v1/academic-years' => 'active academic years for the sign-up screen: codes and Arabic names only (throttled per IP)',
        'GET api/app/v1/universities' => 'universities for the sign-up screen: id, name and city only (throttled per IP)',
        'GET api/admin/batches/{batch}/download' => 'one-time signed link (signature = credential)',
        'GET api/admin/verifications/{verification}/document' => 'short-lived signed link (signature = credential)',
    ];

    /** Admin routes any signed-in admin may use for their own account. */
    public const SELF_SERVICE = [
        'GET api/admin/me', 'POST api/admin/me/password', 'POST api/admin/logout', 'POST api/admin/logout-all',
        'POST api/admin/mfa/setup', 'POST api/admin/mfa/confirm', 'DELETE api/admin/mfa',
    ];

    /** Admin routes a restricted MFA-setup token may reach (no admin.mfa middleware). */
    public const MFA_EXEMPT = [
        'POST api/admin/mfa/setup', 'POST api/admin/mfa/confirm', 'POST api/admin/logout', 'POST api/admin/logout-all',
    ];

    /** @return Collection<string, Route> keyed "METHOD uri" (HEAD dropped). */
    private function routes(): Collection
    {
        $out = collect();
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $out["{$method} {$route->uri()}"] = $route;
            }
        }

        return $out;
    }

    private function guardOf(Route $route): ?string
    {
        foreach ($route->gatherMiddleware() as $m) {
            if (is_string($m) && str_starts_with($m, 'auth:')) {
                return substr($m, 5);
            }
        }

        return null;
    }

    private function has(Route $route, string $prefix): bool
    {
        return collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, $prefix));
    }

    public function test_every_route_is_authenticated_or_explicitly_public(): void
    {
        $routes = $this->routes();
        $unclassified = $routes->filter(fn (Route $r, $key) => $this->guardOf($r) === null && ! array_key_exists($key, self::PUBLIC))->keys()->all();

        $this->assertSame([], $unclassified, 'Unclassified public routes: authenticate them or add them to PUBLIC with a reason');

        // No stale allowlist entries, and nothing on it is secretly authenticated.
        foreach (array_keys(self::PUBLIC) as $key) {
            $this->assertTrue($routes->has($key), "PUBLIC lists {$key}, which no longer exists");
            $this->assertNull($this->guardOf($routes[$key]), "{$key} is authenticated; remove it from PUBLIC");
        }
        foreach (['GET api/admin/batches/{batch}/download', 'GET api/admin/verifications/{verification}/document'] as $key) {
            $this->assertTrue($this->has($routes[$key], 'signed'), "{$key} must check the signature");
        }
        foreach (['POST api/student/register', 'POST api/patient/register'] as $key) {
            $this->assertTrue($this->has($routes[$key], 'throttle:register'), "{$key} must be throttled");
        }
    }

    public function test_authenticated_routes_are_rate_limited_and_admin_routes_name_a_permission(): void
    {
        foreach ($this->routes() as $key => $route) {
            $guard = $this->guardOf($route);
            if ($guard === null) {
                continue;
            }
            $this->assertTrue($this->has($route, 'throttle:'), "{$key} has no rate limit");

            if ($guard === 'admin' && ! in_array($key, self::MFA_EXEMPT, true)) {
                $this->assertTrue($this->has($route, 'admin.mfa'), "{$key} is reachable without MFA");
            }

            if ($guard === 'admin' && ! in_array($key, self::SELF_SERVICE, true)) {
                $this->assertTrue($this->has($route, 'permission:'), "{$key} checks no permission");
                $this->assertTrue($this->has($route, 'admin.active'), "{$key} doesn't block deactivated admins");
                foreach (collect($route->gatherMiddleware())->filter(fn ($m) => is_string($m) && str_starts_with($m, 'permission:')) as $m) {
                    foreach (explode(',', substr($m, 11)) as $permission) {
                        $this->assertArrayHasKey($permission, config('admin_permissions.permissions'), "{$key} uses unknown permission {$permission}");
                    }
                }
            }
        }
    }

    public function test_every_authenticated_route_refuses_the_other_guards(): void
    {
        $university = $this->makeUniversity();
        $tokens = [
            'admin' => app(TokenIssuer::class)->issue($this->makeAdmin('super_admin'), 't'),
            'student' => app(TokenIssuer::class)->issue($this->makeStudent($university), 't'),
            'patient' => app(TokenIssuer::class)->issue($this->makePatient(), 't'),
        ];
        $checked = 0;

        foreach ($this->routes() as $key => $route) {
            $guard = $this->guardOf($route);
            if ($guard === null) {
                continue;
            }
            [$method] = explode(' ', $key);
            $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());

            foreach (array_diff(array_keys($tokens), [$guard]) as $other) {
                $this->app['auth']->forgetGuards();
                $status = $this->withToken($tokens[$other])->json($method, $uri)->getStatusCode();
                $this->assertContains($status, [401, 403], "{$key} answered {$status} to a {$other} token");
                $checked++;
            }
        }
        $this->assertGreaterThan(150, $checked);
    }

    public function test_admin_permissions_are_enforced_for_roles_that_lack_them(): void
    {
        $tokens = collect(['super_admin', 'auditor', 'support'])->mapWithKeys(fn ($role) => [$role => app(TokenIssuer::class)->issue($this->makeAdmin($role), 't')]);
        $checked = 0;

        foreach ($this->routes() as $key => $route) {
            $permissions = collect($route->gatherMiddleware())
                ->filter(fn ($m) => is_string($m) && str_starts_with($m, 'permission:'))
                ->flatMap(fn ($m) => explode(',', substr($m, 11)));
            if ($permissions->isEmpty()) {
                continue;
            }
            [$method] = explode(' ', $key);
            $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());

            foreach ($tokens as $role => $token) {
                $allowed = $permissions->contains(fn ($p) => in_array($p, config("admin_permissions.roles.{$role}"), true));
                if ($allowed) {
                    continue;
                }
                $this->app['auth']->forgetGuards();
                $this->withToken($token)->json($method, $uri)->assertStatus(403);
                $checked++;
            }
        }
        $this->assertGreaterThan(10, $checked);
    }
}
