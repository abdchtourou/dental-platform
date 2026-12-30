<?php

namespace App\Support;

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Support\Facades\Route;

/**
 * OpenAPI 3.1 document for the Flutter apps and the admin panel.
 *
 * dedoc/scramble (dev dependency) infers paths, parameters and request bodies from the
 * Laravel code; this class adds what it can't infer: the three areas (tag groups), the
 * three Bearer schemes per route guard, the unified error responses, and response
 * schemas + examples for the main flows. Export: `php artisan api:spec` → docs/openapi.json.
 */
class ApiSpec
{
    public static function available(): bool
    {
        return class_exists(Scramble::class);
    }

    public static function generate(): array
    {
        $spec = app(Generator::class)(Scramble::getGeneratorConfig(Scramble::DEFAULT_API));

        return self::postProcess($spec);
    }

    public static function postProcess(array $spec): array
    {
        $routes = self::routeInfo();
        $tags = [];

        $spec['servers'] = [['url' => '/api', 'description' => 'This server (prefix every path with your host)']];
        $spec['info']['title'] = 'Dental Platform API';
        $spec['info']['description'] = self::description();

        foreach ($spec['paths'] as $path => &$item) {
            foreach ($item as $method => &$op) {
                if (! in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                    continue;
                }
                $info = $routes["{$method} {$path}"] ?? null;
                $area = self::area($path);

                $op['tags'] = array_map(fn ($t) => "{$area}: {$t}", $op['tags'] ?? ['General']);
                foreach ($op['tags'] as $t) {
                    $tags[$area][$t] = true;
                }

                $op['security'] = $info && $info['guard'] ? [[$info['guard'].'Bearer' => []]] : [];

                $op['responses'] = self::errorResponses($op['responses'] ?? [], $method, $path, $info);

                if ($example = self::EXAMPLES["{$method} {$path}"] ?? null) {
                    self::applyExample($op, $example);
                }
                if ($typed = AdminApiSchemas::OPERATIONS["{$method} {$path}"] ?? null) {
                    self::applyTyped($op, $typed);
                }
                foreach ($op['parameters'] ?? [] as $i => $param) {
                    if (($param['in'] ?? null) === 'query' && in_array($param['name'] ?? null, AdminApiSchemas::BOOLEAN_QUERY, true)) {
                        $op['parameters'][$i]['schema'] = ['type' => 'boolean'];
                        $op['parameters'][$i]['description'] = trim(($param['description'] ?? '').' Accepts true/false/1/0 (also yes/no, any case); empty = no filter.');
                    }
                }
            }
        }
        unset($item, $op);

        $spec['tags'] = [];
        $spec['x-tagGroups'] = [];
        foreach (['Admin', 'Student app', 'Patient app'] as $area) {
            $names = array_keys($tags[$area] ?? []);
            sort($names);
            $spec['x-tagGroups'][] = ['name' => $area, 'tags' => $names];
            foreach ($names as $name) {
                $spec['tags'][] = ['name' => $name];
            }
        }

        $spec['components']['securitySchemes'] = [
            'adminBearer' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Admin panel token: POST /admin/login (+ /admin/login/mfa when MFA is on). Lives 12 hours.'],
            'studentBearer' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Student app token: POST /student/register or /student/login. Lives 30 days.'],
            'patientBearer' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Patient app token: POST /patient/register or /patient/login. Lives 30 days.'],
        ];
        $spec['components']['schemas'] = array_merge($spec['components']['schemas'] ?? [], self::ERROR_SCHEMAS, AdminApiSchemas::components(), [
            'ErrorCode' => self::errorCodeSchema(),
        ]);
        $spec['components']['responses'] = array_merge($spec['components']['responses'] ?? [], self::errorComponents());

        ksort($spec['paths']);

        return $spec;
    }

    /** "get /admin/batches/{batch}" => [guard, throttled] from the real route table. */
    private static function routeInfo(): array
    {
        $out = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            $middleware = collect($route->gatherMiddleware())->filter(fn ($m) => is_string($m));
            $guard = $middleware->first(fn ($m) => str_starts_with($m, 'auth:'));
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $out[strtolower($method).' /'.substr($route->uri(), 4)] = [
                    'guard' => $guard ? substr($guard, 5) : null,
                    'throttled' => $middleware->contains(fn ($m) => str_starts_with($m, 'throttle') || str_starts_with($m, 'login.throttle')),
                    'student_verified' => $middleware->contains('student.verified'),
                ];
            }
        }

        return $out;
    }

    private static function area(string $path): string
    {
        return match (true) {
            str_starts_with($path, '/admin') => 'Admin',
            str_starts_with($path, '/app/v1/patient'), str_starts_with($path, '/patient') => 'Patient app',
            default => 'Student app',
        };
    }

    private static function errorResponses(array $responses, string $method, string $path, ?array $info): array
    {
        $ref = fn (string $name) => ['$ref' => "#/components/responses/{$name}"];
        $isLogin = (bool) preg_match('#/login(/mfa)?$#', $path);

        if (($info['guard'] ?? null) || $isLogin) {
            $responses['401'] = $ref('Unauthenticated');
        } else {
            unset($responses['401']);
        }
        if ($info['guard'] ?? null) {
            $responses['403'] = $ref('Forbidden');
        }
        if (str_contains($path, '{')) {
            $responses['404'] = $ref('NotFound');
        }
        if ($method !== 'get' && ! $isLogin) {
            $responses['409'] = $ref('Conflict');
        }
        if (isset($responses['422']) || $method !== 'get' || str_contains(json_encode($responses), 'validation')) {
            $responses['422'] = $ref('ValidationFailed');
        }
        if ($info['throttled'] ?? false) {
            $responses['429'] = $ref('TooManyRequests');
        }
        ksort($responses);

        return $responses;
    }

    /** Points the operation at the typed admin schemas, keeping any examples already set. */
    private static function applyTyped(array &$op, array $typed): void
    {
        foreach ($typed['responses'] as $status => $schema) {
            $status = (string) $status;
            if ($status === '201') {
                unset($op['responses']['200']);
            }
            $content = match ($schema) {
                'text/csv' => ['text/csv' => ['schema' => ['type' => 'string', 'description' => 'One-time CSV file (serial, activation code, backup code)']]],
                'binary' => [
                    'image/jpeg' => ['schema' => ['type' => 'string', 'contentMediaType' => 'image/jpeg']],
                    'image/png' => ['schema' => ['type' => 'string', 'contentMediaType' => 'image/png']],
                    'image/webp' => ['schema' => ['type' => 'string', 'contentMediaType' => 'image/webp']],
                    'application/pdf' => ['schema' => ['type' => 'string', 'contentMediaType' => 'application/pdf']],
                ],
                default => ['application/json' => array_filter([
                    'schema' => ['$ref' => "#/components/schemas/{$schema}"],
                    'examples' => $op['responses'][$status]['content']['application/json']['examples'] ?? null,
                ])],
            };
            $op['responses'][$status] = [
                'description' => $op['responses'][$status]['description'] ?? ($status === '201' ? 'Created' : 'Success'),
                'content' => $content,
            ];
        }
        if (isset($typed['request'])) {
            $op['requestBody'] = [
                'required' => true,
                'content' => ['application/json' => array_filter([
                    'schema' => ['$ref' => "#/components/schemas/{$typed['request']}"],
                    'example' => $op['requestBody']['content']['application/json']['example'] ?? null,
                ])],
            ];
        }
        ksort($op['responses']);
    }

    /** Every stable `code` with its Arabic text (x-enumDescriptions). */
    private static function errorCodeSchema(): array
    {
        $codes = AdminApiSchemas::errorCodes();

        return [
            'type' => 'string',
            'description' => 'Stable error codes (`code` of the error body). Branch on the code; `message` is the Arabic text shown here (placeholders filled in).',
            'enum' => array_keys($codes),
            'x-enumDescriptions' => $codes,
        ];
    }

    private static function applyExample(array &$op, array $example): void
    {
        if (isset($example['request'])) {
            $type = isset($op['requestBody']['content']['multipart/form-data']) ? 'multipart/form-data' : 'application/json';
            $op['requestBody']['content'][$type]['example'] = $example['request'];
        }
        foreach ($example['responses'] ?? [] as $status => $examples) {
            $first = reset($examples);
            $op['responses'][(string) $status] = [
                'description' => $example['descriptions'][$status] ?? 'Success',
                'content' => ['application/json' => [
                    'schema' => self::schemaFrom($first),
                    'examples' => array_map(fn ($v) => ['value' => $v], $examples),
                ]],
            ];
        }
        if (isset($example['description'])) {
            $op['description'] = trim(($op['description'] ?? '')."\n\n".$example['description']);
        }
    }

    /** A JSON schema derived from an example value (used for the main-flow responses). */
    private static function schemaFrom(mixed $value): array
    {
        return match (true) {
            is_array($value) && array_is_list($value) => ['type' => 'array', 'items' => $value ? self::schemaFrom($value[0]) : new \stdClass],
            is_array($value) => ['type' => 'object', 'properties' => array_map(fn ($v) => self::schemaFrom($v), $value)],
            is_int($value) => ['type' => 'integer'],
            is_float($value) => ['type' => 'number'],
            is_bool($value) => ['type' => 'boolean'],
            $value === null => ['type' => ['string', 'null']],
            default => ['type' => 'string'],
        };
    }

    private static function description(): string
    {
        return <<<'MD'
        Three clients, three token types (see the security schemes): the **admin panel**, the **student app**
        and the **patient app**. A token of one kind is refused (401) on the other two areas.

        **Errors** always look like `{code, message, field?}` — `code` is stable and machine-readable
        (full list with the Arabic texts: the `ErrorCode` schema), `message` is Arabic in every area (admin
        included), `field` names the input at fault. Some errors add context (`stage`, `cap`, `available`…). Validation errors add
        `errors: {field: [messages]}`. Rate limits answer 429 with `retry_after` (seconds) and a
        `Retry-After` header. Another user's record is always 404, never 403.

        Every `api/*` request is answered in JSON, even without an `Accept: application/json` header.
        Boolean query filters accept `true`/`false`/`1`/`0`.

        Flows and app rules: docs/FLUTTER_NOTES.md, docs/booking_rules.md, docs/card_qr_format.md, docs/mfa.md.
        MD;
    }

    private const ERROR_SCHEMAS = [
        'Error' => [
            'type' => 'object',
            'required' => ['code', 'message'],
            'properties' => [
                'code' => ['type' => 'string', 'description' => 'Stable machine-readable code: see the ErrorCode schema for the full list', 'examples' => ['not_found']],
                'message' => ['type' => 'string', 'description' => 'Arabic message (every area)'],
                'field' => ['type' => 'string', 'description' => 'The input at fault, when there is one'],
            ],
            'additionalProperties' => true,
        ],
        'ValidationError' => [
            'type' => 'object',
            'required' => ['code', 'message', 'field', 'errors'],
            'properties' => [
                'code' => ['type' => 'string', 'const' => 'validation_failed'],
                'message' => ['type' => 'string'],
                'field' => ['type' => 'string', 'description' => 'First failing field'],
                'errors' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
            ],
        ],
        'RateLimitError' => [
            'type' => 'object',
            'required' => ['code', 'message', 'retry_after'],
            'properties' => [
                'code' => ['type' => 'string', 'enum' => ['too_many_requests', 'too_many_attempts', 'RATE_LIMITED']],
                'message' => ['type' => 'string'],
                'retry_after' => ['type' => 'integer', 'description' => 'Seconds to wait'],
            ],
        ],
    ];

    private static function errorComponents(): array
    {
        $error = fn (string $description, array $examples) => [
            'description' => $description,
            'content' => ['application/json' => [
                'schema' => ['$ref' => '#/components/schemas/Error'],
                'examples' => array_map(fn ($e) => ['value' => $e], $examples),
            ]],
        ];

        return [
            'Unauthenticated' => $error('Missing, expired or revoked token, a token of another app, or wrong credentials', [
                'unauthenticated' => ['code' => 'unauthenticated', 'message' => trans('app.unauthenticated', [], 'ar')],
                'invalid_credentials' => ['code' => 'invalid_credentials', 'message' => trans('app.invalid_credentials', [], 'ar')],
                'mfa_code_invalid' => ['code' => 'mfa_code_invalid', 'message' => trans('admin.mfa_code_invalid', [], 'ar'), 'attempts_left' => 4],
            ]),
            'Forbidden' => $error('Not allowed in the current state or role', [
                'not_verified' => ['code' => 'not_verified', 'message' => 'يجب توثيق حسابك قبل استخدام هذه الميزة.'],
                'forbidden' => ['code' => 'forbidden', 'message' => trans('app.forbidden', [], 'ar')],
                'account_disabled' => ['code' => 'account_disabled', 'message' => trans('admin.account_disabled', [], 'ar')],
                'mfa_required' => ['code' => 'mfa_required', 'message' => trans('admin.mfa_required', [], 'ar')],
                'booking_blocked' => ['code' => 'booking_blocked', 'message' => 'لا يمكنك الحجز حالياً…', 'blocked_until' => '2026-11-30T21:00:00.000000Z'],
            ]),
            'NotFound' => $error('Unknown id, or a record that belongs to someone else', [
                'not_found' => ['code' => 'not_found', 'message' => 'العنصر المطلوب غير موجود.'],
            ]),
            'Conflict' => $error('The record is not in a state that allows this action', [
                'invalid_booking_state' => ['code' => 'invalid_booking_state', 'message' => 'لا يمكن تنفيذ هذا الإجراء على حجز حالته الحالية: مؤكد.', 'status' => 'accepted'],
                'active_booking_exists' => ['code' => 'active_booking_exists', 'message' => 'لديك حجز نشط بالفعل…'],
                'booking_expired' => ['code' => 'booking_expired', 'message' => 'انتهت مهلة الرد على هذا الحجز.', 'status' => 'expired'],
                'tier_in_use' => ['code' => 'tier_in_use', 'message' => trans('admin.tier_in_use', [], 'ar')],
                'course_in_use' => ['code' => 'course_in_use', 'message' => trans('admin.course_in_use', [], 'ar'), 'field' => 'academic_year'],
                'invalid_batch_state' => ['code' => 'invalid_batch_state', 'message' => trans('admin.batch_not_awaiting_approval', ['code' => 'B-0007'], 'ar'), 'stage' => 'generated'],
            ]),
            'ValidationFailed' => [
                'description' => 'Invalid input (messages in Arabic)',
                'content' => ['application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/ValidationError'],
                    'example' => ['code' => 'validation_failed', 'message' => 'حقل السبب مطلوب.', 'field' => 'reason', 'errors' => ['reason' => ['حقل السبب مطلوب.']]],
                ]],
            ],
            'TooManyRequests' => [
                'description' => 'Rate limited: wait retry_after seconds (also in the Retry-After header)',
                'headers' => ['Retry-After' => ['schema' => ['type' => 'integer'], 'description' => 'Seconds to wait']],
                'content' => ['application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/RateLimitError'],
                    'example' => ['code' => 'too_many_requests', 'message' => trans('app.too_many_requests', ['seconds' => 42], 'ar'), 'retry_after' => 42],
                ]],
            ],
        ];
    }

    /** Request/response examples for the main flows. "method /path" as in the spec. */
    private const EXAMPLES = [
        'post /admin/login' => [
            'description' => 'With MFA enabled the answer is a challenge (no token): continue with POST /admin/login/mfa. An admin who must use MFA but has not set it up gets a token restricted to /admin/mfa/setup and /admin/mfa/confirm.',
            'request' => ['email' => 'admin@dental.com', 'password' => 'admin12345'],
            'responses' => [200 => [
                'session' => ['admin' => ['id' => 1, 'full_name' => 'Super Admin', 'email' => 'admin@dental.com', 'role' => 'super_admin', 'is_active' => true, 'mfa_enabled' => false], 'permissions' => ['read', 'batches.create'], 'token' => '12|Xy…'],
                'mfa_challenge' => ['mfa_required' => true, 'challenge' => 'q8Zp…64 chars', 'expires_in' => 300],
                'mfa_setup_required' => ['mfa_setup_required' => true, 'admin' => ['id' => 1, 'role' => 'super_admin'], 'permissions' => [], 'token' => '13|Ab…'],
            ]],
        ],
        'post /admin/login/mfa' => [
            'request' => ['challenge' => 'q8Zp…64 chars', 'code' => '492039'],
            'responses' => [200 => ['session' => ['admin' => ['id' => 1, 'role' => 'super_admin'], 'permissions' => ['read'], 'token' => '14|Cd…']]],
        ],
        'get /app/v1/academic-years' => [
            'description' => 'No token. Active years only, for the sign-up screen: send `code` as `academic_year` when registering.',
            'responses' => [200 => ['years' => ['data' => [['id' => 1, 'code' => '4th', 'name_ar' => 'السنة الرابعة', 'sort_order' => 4], ['id' => 2, 'code' => '5th', 'name_ar' => 'السنة الخامسة', 'sort_order' => 5]]]]],
        ],
        'get /app/v1/universities' => [
            'description' => 'No token. Every university by name, for the sign-up screen: send `id` as `university_id` when registering.',
            'responses' => [200 => ['universities' => ['data' => [['id' => 1, 'name' => 'جامعة دمشق', 'city' => 'دمشق']]]]],
        ],
        'post /student/register' => [
            'request' => ['full_name' => 'سارة حداد', 'university_number' => '2021-05-1234', 'university_id' => 1, 'academic_year' => '5th', 'phone' => '0999000111', 'email' => 'sara@example.com', 'password' => 'password1', 'heard_from' => 'friend'],
            'responses' => [201 => ['created' => ['student' => ['id' => 8, 'full_name' => 'سارة حداد', 'email' => 'sara@example.com', 'phone' => '0999000111', 'university' => ['id' => 1, 'name' => 'جامعة دمشق', 'city' => 'دمشق'], 'academic_year' => '5th', 'academic_year_label' => 'السنة الخامسة', 'university_number' => '2021-05-1234', 'eligibility_status' => 'pending', 'rejection_reason' => null, 'card_visibility' => true, 'frozen_until' => null, 'created_at' => '2026-11-25T10:00:00.000000Z'], 'token' => '15|Ef…']]],
        ],
        'post /patient/register' => [
            'request' => ['full_name' => 'هدى صالح', 'age' => 46, 'gender' => 'female', 'phone' => '0988000333', 'email' => 'huda@example.com', 'password' => 'password1', 'city' => 'دمشق', 'heard_from' => 'friend'],
        ],
        'post /app/v1/activations' => [
            'description' => 'The QR under the scratch layer holds `v1:<serial>:<activation_code>`: split it and send method=qr. With method=manual send the printed backup code; the serial is then optional. course_ids: exactly as many as the card opens, all opened in the same step; when /activations/check answers a free_course_id it is one of them and that subscription becomes a card one, with its tasks and bookings. 422 course_count_mismatch / course_not_available and 409 course_already_held leave the card unused. Failures: 403 NOT_VERIFIED, 409 USED_ALREADY, 422 FREE_COURSE_FIRST / CODE_INVALID / BATCH_DISABLED / TOO_MANY_COURSES (course_count, available) / …, 423 MANUAL_ENTRY_BLOCKED, 429 RATE_LIMITED (retry_after).',
            'request' => ['serial' => 'DM-000123', 'code' => 'K7Q2…activation code', 'method' => 'qr', 'device_id' => 'b9f2c1e0-installation-id', 'course_ids' => [2]],
            'responses' => [201 => ['activated' => ['message' => 'تم تفعيل البطاقة بنجاح.', 'serial' => 'DM-000123', 'tier' => 'مقرر واحد', 'course_count' => 1, 'credits' => [['subscription_id' => 5, 'course_id' => 2, 'expires_at' => '2027-05-24T10:00:00.000000Z']]]]],
        ],
        'post /app/v1/activations/check' => [
            'description' => 'Checks a card without using it, so that the student can pick its courses. Same body as /activations without course_ids, same failures; a failed check counts like a failed activation. free_course_id: the free course, when the card needs it to be complete (null otherwise).',
            'request' => ['serial' => 'DM-000123', 'code' => 'K7Q2…activation code', 'method' => 'qr', 'device_id' => 'b9f2c1e0-installation-id'],
            'responses' => [200 => ['valid' => ['serial' => 'DM-000123', 'tier' => '٣ مواد', 'course_count' => 3, 'free_course_id' => null]]],
        ],
        'get /app/v1/subscriptions' => [
            'responses' => [200 => ['credits' => ['data' => [['id' => 5, 'source' => 'card', 'expires_at' => '2027-05-24T10:00:00.000000Z', 'expired' => false, 'held' => false, 'completed_at' => null, 'course' => ['id' => 1, 'name' => 'مداواة الأسنان', 'academic_year' => '5th', 'academic_year_label' => 'السنة الخامسة'], 'tasks_count' => 1, 'state' => 'active']]]]],
        ],
        'put /app/v1/free-course' => [
            'description' => 'Chooses the free course of the current term, or changes it until its first task is published. One per student per term, open until the term ends; the same course again answers the same subscription. 409: no_current_term, free_course_locked, course_already_held.',
            'request' => ['course_id' => 1],
            'responses' => [200 => ['chosen' => ['id' => 6, 'source' => 'free', 'expires_at' => '2027-04-30T20:59:59.000000Z', 'expired' => false, 'held' => false, 'completed_at' => null, 'course' => ['id' => 1, 'name' => 'مداواة الأسنان', 'academic_year' => '5th', 'academic_year_label' => 'السنة الخامسة'], 'tasks_count' => 0, 'state' => 'active', 'tasks' => [], 'available_templates' => [['id' => 3, 'task_name' => 'حشوة كومبوزيت', 'patients_per_task' => 3, 'waiting_patients' => 7]]]]],
        ],
        'post /app/v1/subscriptions/{subscription}/tasks' => [
            'description' => 'multipart/form-data. Photos: JPEG/PNG/WebP by real content type, max 3 MB each, 5 per task; re-encoded (metadata removed, longest side 1600 px) and served publicly under random names.',
            'request' => ['definition_id' => 3, 'description' => 'حشوة صنف ثاني على رحى سفلية', 'required_patients' => 2, 'images[]' => '(binary)'],
            'responses' => [201 => ['created' => ['id' => 9, 'definition_id' => 3, 'task_name' => 'حشوة كومبوزيت', 'description' => 'حشوة صنف ثاني على رحى سفلية', 'required_patients' => 2, 'max_patients' => 3, 'filled_patients' => 0, 'pending_count' => 0, 'seats_remaining' => 2, 'status' => 'open', 'waiting_patients' => 7, 'images' => [['id' => 4, 'url' => 'https://api.example.com/storage/task-images/tasks/2f1c….jpg']], 'created_at' => '2026-11-25T10:00:00.000000Z']]],
        ],
        'get /app/v1/patient/doctors' => [
            'responses' => [200 => ['page' => ['data' => [['id' => 3, 'full_name' => 'ليلى درويش', 'university' => ['id' => 2, 'name' => 'جامعة حلب', 'city' => 'حلب'], 'tasks' => [['id' => 2, 'task_name' => 'حشوة كومبوزيت', 'description' => '…', 'seats_remaining' => 2, 'image_url' => 'https://api.example.com/storage/task-images/tasks/a1….png']], 'tasks_count' => 2]], 'meta' => ['page' => 1, 'page_size' => 20, 'total' => 1, 'last_page' => 1]]]],
        ],
        'post /app/v1/patient/bookings' => [
            'description' => 'Optional `Idempotency-Key` header: a retry with the same key returns the first answer. Errors: 403 booking_blocked, 422 medical_profile_required, 409 active_booking_exists, 404 task_not_found, 409 task_unavailable.',
            'request' => ['task_id' => 2],
            'responses' => [201 => ['pending' => self::BOOKING_PATIENT]],
        ],
        'get /app/v1/patient/waitlist' => [
            'description' => 'The turn to show, or null. `offer_expires_at` is null until the team has contacted the patient. `whatsapp_consent`: already given.',
            'responses' => [200 => ['offered' => self::TURN, 'none' => ['turn' => null, 'whatsapp_consent' => false]]],
        ],
        'post /app/v1/patient/waitlist' => [
            'description' => 'Send `treatment` (with an optional city / university_id), or `booking_id` of a rejected or expired booking whose `can_queue_first` is true for a place at the front. Errors: 422 whatsapp_consent_required, treatment_unknown, medical_profile_required; 403 booking_blocked; 409 already_waiting, active_booking_exists, seats_available, queue_first_unavailable.',
            'request' => ['treatment' => 'معالجة لبية', 'city' => 'حمص', 'whatsapp_consent' => true],
            'responses' => [201 => ['waiting' => ['turn' => ['status' => 'waiting', 'doctor' => null, 'offer_expires_at' => null, 'seconds_left' => null] + self::TURN['turn'], 'whatsapp_consent' => true]]],
        ],
        'post /app/v1/patient/waitlist/{entry}/confirm' => [
            'description' => 'The offered seat becomes a pending booking. Errors: 409 offer_expired, offer_withdrawn, offer_not_open, active_booking_exists.',
            'responses' => [201 => ['pending' => self::BOOKING_PATIENT]],
        ],
        'delete /app/v1/patient/waitlist/{entry}' => [
            'description' => 'Leave the list, or give the offered seat to the next patient. Not a cancellation. Errors: 409 turn_ended.',
            'responses' => [200 => ['left' => ['turn' => null, 'whatsapp_consent' => true]]],
        ],
        'get /app/v1/bookings' => [
            'responses' => [200 => ['inbox' => ['data' => [self::BOOKING_STUDENT], 'meta' => ['page' => 1, 'page_size' => 20, 'total' => 1, 'last_page' => 1, 'counts' => ['pending' => 1, 'accepted' => 0, 'done' => 0, 'rejected' => 0, 'cancelled' => 0, 'expired' => 0]]]]],
        ],
        'post /app/v1/patient/bookings/{booking}/cancel' => [
            'request' => ['reason' => 'ظرف طارئ'],
            'responses' => [200 => ['cancelled' => ['id' => 21, 'status' => 'cancelled', 'status_label' => 'ملغى', 'cancelled_by' => 'patient', 'cancellation_reason' => 'ظرف طارئ', 'cancellations_this_month' => 3, 'limit' => 3, 'booking_blocked_until' => '2026-11-30T21:00:00.000000Z']]],
        ],
    ];

    private const BOOKING_PATIENT = [
        'id' => 21, 'status' => 'pending', 'status_label' => 'بانتظار رد الطالب', 'task' => ['id' => 2, 'task_name' => 'حشوة كومبوزيت'],
        'created_at' => '2026-11-25T10:00:00.000000Z', 'expires_at' => '2026-11-27T10:00:00.000000Z', 'seconds_left' => 172800, 'responded_at' => null,
        'rejection_reason' => null, 'cancelled_by' => null, 'cancellation_reason' => null, 'cancelled_at' => null,
        'doctor' => ['id' => 3, 'full_name' => 'ليلى درويش', 'university' => 'جامعة حلب', 'city' => 'حلب', 'phone' => null],
        'can_cancel' => true, 'can_report' => false, 'can_queue_first' => false,
    ];

    private const TURN = [
        'turn' => [
            'id' => 5, 'status' => 'offered', 'treatment' => 'معالجة لبية', 'city' => 'حمص', 'university' => null, 'priority' => false,
            'doctor' => ['id' => 3, 'full_name' => 'سلمى خوري', 'university' => 'جامعة البعث'],
            'offer_expires_at' => '2026-11-26T10:00:00.000000Z', 'seconds_left' => 82800, 'created_at' => '2026-11-24T10:00:00.000000Z',
        ],
        'whatsapp_consent' => true,
    ];

    private const BOOKING_STUDENT = [
        'id' => 21, 'status' => 'pending', 'status_label' => 'بانتظار رد الطالب', 'task' => ['id' => 2, 'task_name' => 'حشوة كومبوزيت'],
        'created_at' => '2026-11-25T10:00:00.000000Z', 'expires_at' => '2026-11-27T10:00:00.000000Z', 'seconds_left' => 172800, 'responded_at' => null,
        'rejection_reason' => null, 'cancelled_by' => null, 'cancellation_reason' => null, 'cancelled_at' => null,
        'patient' => ['id' => 7, 'full_name' => 'هدى صالح', 'age' => 46, 'gender' => 'female', 'city' => 'دمشق', 'medical_conditions' => ['السكري'], 'other_conditions_note' => null, 'phone' => null],
    ];
}
