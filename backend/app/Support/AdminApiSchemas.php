<?php

namespace App\Support;

use App\Models\Batch;
use App\Models\Card;
use App\Models\LedgerEntry;
use App\Services\Admin\BatchService;
use App\Services\Admin\UniversityJourneyService;

/**
 * Typed OpenAPI schemas for every admin-panel answer (and the request bodies Scramble can't
 * infer). ApiSpec::postProcess() puts them in components.schemas and points each operation
 * at them; tests/Feature/Admin/AdminResponseSchemaTest.php checks the real responses against
 * them field by field (unknown or missing fields fail), so the two can't drift apart.
 *
 * Conventions: every listed property is required (nullable ones say so with "null" in the
 * type); timestamps are ISO-8601 strings (format date-time); counts are integers >= 0.
 */
final class AdminApiSchemas
{
    // ---- tiny DSL ------------------------------------------------------------------------------

    private static function obj(array $properties, array $optional = [], ?string $description = null): array
    {
        $schema = ['type' => 'object', 'properties' => $properties];
        $required = array_values(array_diff(array_keys($properties), $optional));
        if ($required) {
            $schema['required'] = $required;
        }
        if ($description) {
            $schema['description'] = $description;
        }

        return $schema;
    }

    private static function ref(string $name): array
    {
        return ['$ref' => "#/components/schemas/{$name}"];
    }

    private static function nullable(array $schema): array
    {
        if (isset($schema['$ref'])) {
            return ['anyOf' => [$schema, ['type' => 'null']]];
        }
        $schema['type'] = array_values(array_unique([...(array) $schema['type'], 'null']));
        if (isset($schema['enum'])) {
            $schema['enum'][] = null;
        }

        return $schema;
    }

    private static function str(?string $description = null): array
    {
        return $description ? ['type' => 'string', 'description' => $description] : ['type' => 'string'];
    }

    private static function int(?string $description = null): array
    {
        return ['type' => 'integer'] + ($description ? ['description' => $description] : []);
    }

    private static function count(?string $description = null): array
    {
        return ['type' => 'integer', 'minimum' => 0] + ($description ? ['description' => $description] : []);
    }

    private static function bool(?string $description = null): array
    {
        return ['type' => 'boolean'] + ($description ? ['description' => $description] : []);
    }

    private static function dt(?string $description = null): array
    {
        return ['type' => 'string', 'format' => 'date-time'] + ($description ? ['description' => $description] : []);
    }

    private static function enum(array $values, ?string $description = null): array
    {
        return ['type' => 'string', 'enum' => array_values($values)] + ($description ? ['description' => $description] : []);
    }

    private static function arr(array $items): array
    {
        return ['type' => 'array', 'items' => $items];
    }

    private static function page(string $item, array $extra = []): array
    {
        return self::obj(['data' => self::arr(self::ref($item)), 'meta' => self::ref('PageMeta')] + $extra);
    }

    private static function with(string $base, array $properties, array $optional = []): array
    {
        return ['allOf' => [self::ref($base), self::obj($properties, $optional)]];
    }

    // ---- components ----------------------------------------------------------------------------

    public static function components(): array
    {
        $roles = array_keys(config('admin_permissions.roles'));
        $stages = [Batch::PENDING_APPROVAL, Batch::GENERATING, Batch::GENERATED, Batch::PRINTED, Batch::DELIVERED, Batch::DISABLED];
        $idName = self::ref('IdName');
        $idFullName = self::ref('IdFullName');
        $uniRef = self::obj(['id' => self::int(), 'name' => self::str(), 'prefix' => self::str()]);
        $imageRef = self::ref('TaskImageRef');

        $admin = [
            'id' => self::int(), 'full_name' => self::str(), 'email' => self::str(),
            'role' => self::enum($roles), 'role_label' => self::str('Arabic role name'),
            'role_description' => self::str('Arabic description of what the role may do'),
            'is_active' => self::bool(), 'mfa_enabled' => self::bool(),
            'last_login_at' => self::nullable(self::dt()), 'created_at' => self::nullable(self::dt()),
        ];

        $office = [
            'id' => self::int(), 'university_id' => self::int(), 'name' => self::str(),
            'deal_type' => self::enum(['consignment', 'prepaid']),
            'last_settlement_at' => self::nullable(self::dt()),
            'created_at' => self::nullable(self::dt()), 'updated_at' => self::nullable(self::dt()),
        ];

        $batchRow = [
            'id' => self::int(), 'code' => self::str('B-0001'),
            'university' => $uniRef,
            'tier' => self::obj(['id' => self::int(), 'name' => self::str(), 'price' => self::int()]),
            'quantity' => self::int(), 'serial_from' => self::str(), 'serial_to' => self::str(),
            'total_value' => self::int('quantity × price'),
            'stage' => self::enum($stages),
            'office' => self::nullable($idName),
            'activated' => self::obj(['count' => self::count(), 'total' => self::count()]),
            'next_action' => self::nullable(self::enum(array_values(array_filter(Batch::NEXT_ACTION)))),
            'created_at' => self::nullable(self::dt()),
        ];

        $university = [
            'id' => self::int(), 'name' => self::str(), 'city' => self::str(), 'logo_url' => self::nullable(self::str()),
            'prefix' => self::str('2–4 capital letters; locked after the first batch'),
            'prefix_locked' => self::bool(), 'next_serial' => self::int(),
            'default_validity_days' => self::int(), 'accepts_activation' => self::bool(),
            'created_at' => self::nullable(self::dt()), 'updated_at' => self::nullable(self::dt()),
        ];

        $fraudAlert = [
            'id' => self::int(),
            'type' => self::str('Stable code: repeated_failures, device_frozen, device_many_failures, card_manual_blocked, same_card_multiple_accounts (older rows may hold other values)'),
            'severity' => self::enum(['low', 'medium', 'high']),
            'details' => self::str('English system text (kept for the log)'),
            'details_ar' => self::str('Arabic text built from type + meta + subject'),
            'student' => self::nullable($idFullName),
            'subject' => self::nullable(self::obj(['type' => self::enum(['student', 'device', 'serial']), 'value' => self::str()], description: 'What the alert is about (de-duplication key)')),
            'device_id' => self::nullable(self::str('Set when the subject is a device')),
            'serial' => self::nullable(self::str('Set when the subject is a card serial')),
            'meta' => self::obj([
                'failures' => self::int(), 'window_minutes' => self::int(), 'window_hours' => self::int(),
                'block_hours' => self::int(), 'students' => self::int(), 'frozen_until' => self::dt(),
            ], ['failures', 'window_minutes', 'window_hours', 'block_hours', 'students', 'frozen_until'], 'Numbers behind the text; keys depend on the type ({} on older rows)'),
            'auto_action' => self::nullable(self::enum(['frozen_15m', 'manual_blocked_24h'])),
            'status' => self::enum(['open', 'reviewed']),
            'reviewed_by' => self::nullable($idFullName),
            'reviewed_at' => self::nullable(self::dt()),
            'created_at' => self::nullable(self::dt()),
        ];

        return [
            // shared bits
            'PageMeta' => self::obj(['page' => self::int(), 'page_size' => self::int(), 'total' => self::count(), 'last_page' => self::int()]),
            'IdName' => self::obj(['id' => self::int(), 'name' => self::str()]),
            'IdFullName' => self::obj(['id' => self::int(), 'full_name' => self::str()]),
            'Message' => self::obj(['message' => self::str('Arabic')]),
            'TaskImageRef' => self::obj(['id' => self::int('Use with DELETE /admin/task-images/{id}'), 'url' => self::str('Public URL of the re-encoded photo')]),
            'CountLabel' => self::obj(['count' => self::count(), 'max' => self::int(), 'label' => self::str('"3/5"')], ['max']),

            // auth
            'Admin' => self::obj($admin, description: 'A panel user, as returned by login, /admin/me and /admin/admins'),
            'AdminMe' => self::with('Admin', ['mfa_confirmed_at' => self::nullable(self::dt()), 'updated_at' => self::nullable(self::dt())]),
            'AdminSession' => self::obj(['admin' => self::ref('Admin'), 'permissions' => self::arr(self::str()), 'token' => self::str('Bearer token (12 hours)')], description: 'Signed in'),
            'MfaChallenge' => self::obj(['mfa_required' => ['type' => 'boolean', 'const' => true], 'challenge' => self::str('Send it to POST /admin/login/mfa'), 'expires_in' => self::int('Seconds')], description: 'MFA is on: no token yet'),
            'MfaSetupSession' => self::obj(['mfa_setup_required' => ['type' => 'boolean', 'const' => true], 'admin' => self::ref('Admin'), 'permissions' => self::arr(self::str()), 'token' => self::str('Restricted to /admin/mfa/setup and /admin/mfa/confirm')], description: 'MFA is mandatory for the role and not set up yet'),
            'LoginResponse' => ['oneOf' => [self::ref('AdminSession'), self::ref('MfaChallenge'), self::ref('MfaSetupSession')], 'description' => 'Tell them apart by `mfa_required` / `mfa_setup_required`'],
            'MeResponse' => self::obj(['admin' => self::ref('AdminMe'), 'role' => self::enum($roles), 'permissions' => self::arr(self::str()), 'mfa_required' => self::bool('MFA is mandatory for this role')]),
            'LogoutResult' => self::obj(['logged_out' => self::bool(), 'revoked_tokens' => self::count()]),
            'MfaSetup' => self::obj(['secret' => self::str(), 'otpauth_uri' => self::str(), 'digits' => self::int(), 'period' => self::int()]),
            'MfaConfirmed' => self::obj(['mfa_enabled' => self::bool(), 'recovery_codes' => self::arr(self::str()), 'token' => self::str('Full session token')]),
            'MfaDisabled' => self::obj(['mfa_enabled' => self::bool()]),
            'MfaReset' => self::obj(['admin_id' => self::int(), 'mfa_enabled' => self::bool(), 'revoked_tokens' => self::count()]),
            'AdminList' => self::page('Admin'),
            'AdminUpdated' => self::with('Admin', ['revoked_tokens' => self::count()]),
            'PasswordChanged' => self::obj(['message' => self::str(), 'revoked_tokens' => self::count()]),

            // academic years
            'AcademicYear' => self::obj([
                'id' => self::int(), 'code' => self::str('Immutable; what requests send as `academic_year`'),
                'name_ar' => self::str(), 'sort_order' => self::int(), 'is_active' => self::bool('Inactive: closed to new registrations and new courses'),
                'courses_count' => self::count(), 'students_count' => self::count(),
                'created_at' => self::nullable(self::dt()), 'updated_at' => self::nullable(self::dt()),
            ]),
            'AcademicYearList' => self::obj(['data' => self::arr(self::ref('AcademicYear'))]),
            'AcademicYearCreate' => self::obj([
                'code' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$', 'maxLength' => 20],
                'name_ar' => ['type' => 'string', 'maxLength' => 100],
                'sort_order' => ['type' => 'integer', 'minimum' => 0],
            ], ['sort_order']),
            'AcademicYearUpdate' => self::obj([
                'name_ar' => ['type' => 'string', 'maxLength' => 100],
                'sort_order' => ['type' => 'integer', 'minimum' => 0],
                'is_active' => self::bool(),
            ], ['name_ar', 'sort_order', 'is_active'], '`code` is immutable (422 if sent)'),
            // terms (free course)
            'Term' => self::obj([
                'id' => self::int(), 'name_ar' => self::str(),
                'starts_on' => self::str('YYYY-MM-DD, Asia/Damascus, included'), 'ends_on' => self::str('YYYY-MM-DD, Asia/Damascus, included'),
                'state' => self::enum(['upcoming', 'current', 'ended']), 'free_courses_count' => self::count(),
                'created_at' => self::nullable(self::dt()), 'updated_at' => self::nullable(self::dt()),
            ]),
            'TermList' => self::obj(['data' => self::arr(self::ref('Term'))]),
            'TermCreate' => self::obj([
                'name_ar' => ['type' => 'string', 'maxLength' => 100], 'starts_on' => self::str('YYYY-MM-DD'), 'ends_on' => self::str('YYYY-MM-DD'),
            ], [], 'Terms never overlap (409 term_overlaps)'),
            'TermUpdate' => self::obj([
                'name_ar' => ['type' => 'string', 'maxLength' => 100], 'starts_on' => self::str('YYYY-MM-DD'), 'ends_on' => self::str('YYYY-MM-DD'),
            ], ['name_ar', 'starts_on', 'ends_on'], 'A new ends_on moves the end of the free courses of the term. Dates of an ended term: 409 term_ended'),
            'FreeCourseStatus' => self::obj([
                'term' => self::nullable(self::obj(['id' => self::int(), 'name' => self::str(), 'ends_at' => self::dt()])),
                'subscription' => self::nullable(self::obj(['id' => self::int(), 'course' => $idName])),
                'can_choose' => self::bool('A term is running, the student is verified and has not chosen yet'),
                'can_change' => self::bool('Chosen, and no task published yet'),
            ]),
            'PublicAcademicYearList' => self::obj(['data' => self::arr(self::obj([
                'id' => self::int(), 'code' => self::str(), 'name_ar' => self::str(), 'sort_order' => self::int(),
            ]))]),
            'PublicUniversityList' => self::obj(['data' => self::arr(self::obj([
                'id' => self::int(), 'name' => self::str(), 'city' => self::str(),
            ]))]),

            // catalog
            'JourneyStep' => self::obj([
                'step' => self::int(), 'key' => self::enum(UniversityJourneyService::STEPS), 'done' => self::bool(),
                'count' => self::count('courses, tiers, offices, batches, printed batches, delivered batches, activated cards'),
                'waiting_batches' => self::arr(self::str('Batch code waiting for this step (printed: generated batches; delivered: printed batches)')),
            ]),
            'Journey' => self::obj([
                'progress' => self::count(), 'total' => self::int(),
                'status' => self::enum(['setup_in_progress', 'operating', 'activation_paused']),
                'next_step' => self::nullable(self::enum(UniversityJourneyService::STEPS)),
                'activations' => self::count('Activated cards of the university, all time'),
                'steps' => self::arr(self::ref('JourneyStep')),
            ]),
            'UniversityCounts' => self::obj(['courses' => self::count(), 'tiers' => self::count(), 'offices' => self::count(), 'batches' => self::count(), 'activations' => self::count()]),
            'UniversityRecord' => self::obj($university),
            'University' => self::obj($university + ['counts' => self::ref('UniversityCounts'), 'journey' => self::ref('Journey')]),
            'UniversityList' => self::page('University'),
            'TaskDefinition' => self::obj([
                'id' => self::int(), 'course_id' => self::int(), 'task_name' => self::str(), 'patients_per_task' => self::int(),
                'description' => self::nullable(self::str()), 'created_at' => self::nullable(self::dt()), 'updated_at' => self::nullable(self::dt()),
            ]),
            'Course' => self::obj([
                'id' => self::int(), 'university_id' => self::int(), 'name' => self::str(),
                'academic_year_id' => self::int(), 'academic_year' => self::str('Year code (GET /admin/academic-years)'), 'academic_year_label' => self::str('Arabic name of the year'),
                'description' => self::nullable(self::str()), 'is_active' => self::bool(),
                'created_at' => self::nullable(self::dt()), 'updated_at' => self::nullable(self::dt()),
                'task_definitions' => self::arr(self::ref('TaskDefinition')),
            ]),
            'CourseList' => self::arr(self::ref('Course')),
            'CardTier' => self::obj([
                'id' => self::int(), 'university_id' => self::int(), 'name' => self::str(), 'course_count' => self::int(),
                'price' => self::int(), 'office_commission' => self::int(), 'validity_days' => self::int(),
                'created_at' => self::nullable(self::dt()), 'updated_at' => self::nullable(self::dt()),
                'university' => self::ref('UniversityRecord'),
            ], ['university'], 'PUT /admin/tiers/{tier} also returns `university`'),
            'CardTierList' => self::arr(self::ref('CardTier')),

            // offices & finance
            'OfficeRecord' => self::obj($office),
            'Office' => self::obj($office + [
                'balance' => self::int('Positive: the office owes us'),
                'overdue' => self::bool('balance > 0 and no settlement for more than overdue_after_days'),
                'credit_owed' => self::bool('balance < 0: we owe the office'),
                'days_since_settlement' => self::nullable(self::count()),
                'overdue_after_days' => self::int('The overdue threshold (config finance.office_overdue_days)'),
            ]),
            'OfficeList' => self::arr(self::ref('Office')),
            'OfficeRow' => self::with('Office', ['university' => $idName]),
            'OfficePage' => self::page('OfficeRow'),
            'OfficeDetail' => self::with('Office', ['university' => $idName, 'cards_received' => self::count()]),
            'LedgerEntry' => self::obj([
                'id' => self::int(), 'type' => self::enum([LedgerEntry::DELIVERY, LedgerEntry::ACTIVATION, LedgerEntry::PAYMENT, LedgerEntry::ADJUSTMENT]),
                'amount' => self::int('Signed: + the office owes more, − less'), 'ref' => self::nullable(self::str()),
                'receipt_no' => self::nullable(self::str()), 'note' => self::nullable(self::str()),
                'created_by' => self::nullable($idFullName), 'created_at' => self::nullable(self::dt()),
            ]),
            'Ledger' => self::obj(['office' => self::ref('OfficeDetail'), 'data' => self::arr(self::ref('LedgerEntry')), 'meta' => self::ref('PageMeta')]),
            'PaymentResult' => self::obj(['entry' => self::ref('LedgerEntry'), 'balance' => self::int(), 'overpayment' => self::bool('The balance went below zero')]),
            'AdjustmentResult' => self::obj(['entry' => self::ref('LedgerEntry'), 'balance' => self::int()]),

            // batches & cards
            'BatchRequest' => self::obj([
                'university_id' => self::int(), 'tier_id' => self::int(),
                'quantity' => ['type' => 'integer', 'minimum' => (int) config('cards.min_quantity'), 'maximum' => (int) config('cards.max_quantity')],
            ]),
            'BatchRow' => self::obj($batchRow),
            'BatchDetail' => self::obj($batchRow + [
                'requires_approval' => self::bool(),
                'stages' => self::arr(self::obj(['key' => self::enum($stages), 'status' => self::enum(['done', 'current', 'upcoming'])])),
                'cards_generated' => self::count(),
                'created_by' => self::nullable($idFullName), 'approved_by' => self::nullable($idFullName),
                'exported_at' => self::nullable(self::dt()), 'export_downloaded_at' => self::nullable(self::dt()),
                'delivered_at' => self::nullable(self::dt()), 'disabled_at' => self::nullable(self::dt()),
            ]),
            'BatchList' => self::page('BatchRow', ['counts' => self::obj(array_map(fn () => self::count(), BatchService::FILTERS), description: 'Batches per list tab (same filters as `filter`)')]),
            'BatchPreview' => self::obj([
                'university' => $uniRef,
                'tier' => self::obj(['id' => self::int(), 'name' => self::str(), 'price' => self::int(), 'office_commission' => self::int(), 'course_count' => self::int()]),
                'quantity' => self::int(), 'serial_from' => self::str(), 'serial_to' => self::str(), 'total_value' => self::int(),
                'first_batch' => self::bool('The prefix will be locked'), 'requires_approval' => self::bool('Large batch: four-eyes approval'),
                'warnings' => self::arr(self::obj(['code' => self::enum(['prefix_will_lock', 'requires_approval', 'activation_paused']), 'message' => self::str('Arabic')])),
            ]),
            'BatchExport' => self::obj([
                'download_url' => self::str('Signed, one-time link'), 'expires_at' => self::dt(), 'format' => self::enum(['CSV']),
                'one_time' => self::bool(), 'batch' => self::ref('BatchDetail'),
            ]),
            'BatchDisabled' => self::with('BatchDetail', [
                'unactivated_cards' => self::count('Delivered prepaid batch only'),
                'suggested_adjustment' => self::int('Delivered prepaid batch only: information, nothing is posted'),
            ], ['unactivated_cards', 'suggested_adjustment']),
            'CardLookup' => self::obj([
                'serial' => self::str(), 'serial_no' => self::int(),
                'status' => self::enum([Card::STATUS_CONSUMED, Card::STATUS_DISABLED, Card::STATUS_NOT_YET_DELIVERED, Card::STATUS_READY]),
                'university' => $uniRef,
                'tier' => self::obj(['id' => self::int(), 'name' => self::str(), 'price' => self::int(), 'course_count' => self::int(), 'validity_days' => self::int()]),
                'batch' => self::obj(['id' => self::int(), 'code' => self::str(), 'stage' => self::enum($stages)]),
                'office' => self::nullable($idName),
                'activation' => self::nullable(self::obj([
                    'student' => self::nullable(self::obj(['id' => self::int(), 'full_name' => self::str(), 'university_number' => self::str()])),
                    'method' => self::enum(['qr', 'manual']), 'at' => self::dt(),
                ])),
            ]),

            // verification
            'VerificationRow' => self::obj([
                'id' => self::int(), 'status' => self::enum(['pending', 'approved', 'rejected']),
                'student' => $idFullName, 'university' => $idName,
                'submitted_at' => self::nullable(self::dt()), 'decided_at' => self::nullable(self::dt()),
            ]),
            'VerificationList' => self::page('VerificationRow', ['pending_count' => self::count()]),
            'VerificationDetail' => self::obj([
                'id' => self::int(), 'status' => self::enum(['pending', 'approved', 'rejected']),
                'student' => self::obj(['id' => self::int(), 'full_name' => self::str(), 'academic_year' => self::str(), 'academic_year_label' => self::str(), 'university_number' => self::str(), 'eligibility_status' => self::enum(['pending', 'verified', 'rejected'])]),
                'university' => $idName,
                'submitted_at' => self::nullable(self::dt()),
                'document' => self::obj([
                    'type' => self::enum(config('verifications.student_document_types'), 'Document kind chosen by the student (older rows may hold other values)'),
                    'mime' => self::nullable(self::str('Media type of the stored file, e.g. image/png, application/pdf')),
                    'kind' => self::enum(['image', 'pdf', 'other'], 'image: the link shows it inline; otherwise it downloads'),
                    'url' => self::str('Signed link, no bearer token needed'),
                    'expires_at' => self::dt(),
                ]),
                'hint' => self::str('Arabic review hint'),
                'decision' => self::nullable(self::enum(['approved', 'rejected'])),
                'reason' => self::nullable(self::enum(config('verifications.rejection_reasons'))),
                'decided_by' => self::nullable($idFullName), 'decided_at' => self::nullable(self::dt()),
                'next_id' => self::nullable(self::int('Next pending request')),
            ]),
            'VerificationDecision' => self::obj([
                'id' => self::int(), 'status' => self::enum(['approved', 'rejected']), 'decision' => self::enum(['approved', 'rejected']),
                'reason' => self::nullable(self::enum(config('verifications.rejection_reasons'))), 'decided_at' => self::dt(),
                'student' => self::obj(['id' => self::int(), 'eligibility_status' => self::enum(['pending', 'verified', 'rejected'])]),
                'next_id' => self::nullable(self::int()), 'pending_count' => self::count(),
            ]),

            // students
            'StudentRow' => self::obj([
                'id' => self::int(), 'full_name' => self::str(), 'university' => self::nullable($idName),
                'academic_year' => self::str(), 'academic_year_label' => self::str(), 'university_number' => self::str(), 'phone' => self::str(),
                'eligibility_status' => self::enum(['pending', 'verified', 'rejected']), 'created_at' => self::nullable(self::dt()),
            ]),
            'StudentList' => self::page('StudentRow'),
            'StudentTask' => self::obj([
                'id' => self::int(), 'subscription_id' => self::int(), 'course' => self::nullable($idName),
                'task_name' => self::nullable(self::str()), 'description' => self::nullable(self::str()),
                'required_patients' => self::int(), 'filled_patients' => self::count(),
                'status' => self::enum(['open', 'closed']), 'images' => self::arr($imageRef), 'created_at' => self::nullable(self::dt()),
            ]),
            'StudentDetail' => self::obj([
                'id' => self::int(), 'full_name' => self::str(), 'email' => self::str(), 'phone' => self::str(),
                'university' => self::nullable($idName), 'academic_year' => self::str(), 'academic_year_label' => self::str(), 'university_number' => self::str(),
                'heard_from' => self::nullable(self::enum(config('signup.heard_from'), 'Optional answer at sign-up')),
                'eligibility_status' => self::enum(['pending', 'verified', 'rejected']), 'student_verified' => self::bool(),
                'rejection_reason' => self::nullable(self::str()),
                'device_id' => self::nullable(self::str()),
                'device_platform' => self::nullable(self::enum(['android', 'ios'], 'From the latest activation sent from device_id')),
                'pending_verification_id' => self::nullable(self::int('Open verification request, if any')),
                'failed_attempts' => self::ref('CountLabel'),
                'frozen_until' => self::nullable(self::dt()),
                'card_visibility' => self::bool('The admin switch (a HIDE_CARD report action turns it off)'),
                'published' => self::bool('Shown to patients now: verified, card visible and at least one visible task'),
                'tasks_count' => self::count(),
                'tasks' => self::arr(self::ref('StudentTask')),
                'bookings_summary' => ['type' => 'object', 'properties' => ['total' => self::count()], 'required' => ['total'], 'additionalProperties' => self::count(), 'description' => 'total + one count per booking status present'],
                'student_cancellations_this_month' => self::count(),
                'manual_credits' => self::obj([
                    'count' => self::count(), 'your_cap' => self::nullable(self::int('null = no cap for your role')),
                    'you_can_grant' => self::bool(),
                    'reasons' => self::arr(self::obj(['key' => self::enum(config('students.manual_credit_reasons')), 'label' => self::str('Arabic')])),
                ]),
                'subscriptions' => self::arr(self::obj([
                    'id' => self::int(), 'course' => self::nullable($idName), 'source' => self::enum(['card', 'manual', 'free']),
                    'card_serial' => self::nullable(self::str()), 'manual_reason' => self::nullable(self::str()), 'ticket_ref' => self::nullable(self::str()),
                    'expires_at' => self::dt(), 'expired' => self::bool(), 'held' => self::bool(), 'completed_at' => self::nullable(self::dt()),
                ])),
                'created_at' => self::nullable(self::dt()),
            ]),
            'ManualCreditResult' => self::obj([
                'subscription' => self::obj([
                    'id' => self::int(), 'course' => $idName, 'source' => self::enum(['manual']),
                    'manual_reason' => self::enum(config('students.manual_credit_reasons')), 'ticket_ref' => self::str(),
                    'expires_at' => self::dt(), 'held' => self::bool(),
                ]),
                'manual_credits' => self::obj(['count' => self::count(), 'your_cap' => self::nullable(self::int())]),
                'student_verified' => self::bool(),
            ]),
            'CardVisibilityResult' => self::obj(['student_id' => self::int(), 'card_visibility' => self::bool()]),
            'ChangeUniversityResult' => self::obj(['student_id' => self::int(), 'from_university_id' => self::nullable(self::int()), 'university' => $idName, 'held_count' => self::count()]),
            'TaskImageRemoved' => self::obj(['removed' => self::bool(), 'id' => self::int(), 'task_id' => self::int(), 'student_id' => self::int()]),

            // patients & reports
            'PatientStats' => self::obj(['registered_patients' => self::count(), 'active_bookings' => self::count(), 'expired_last_7_days' => self::count(), 'open_reports' => self::count()]),
            'PatientRow' => self::obj([
                'id' => self::int(), 'full_name' => self::str(), 'city' => self::nullable(self::str()), 'age' => self::nullable(self::int()),
                'gender' => self::nullable(self::enum(['male', 'female'])),
                'medical_alerts' => self::arr(self::str()), 'other_conditions_note' => self::nullable(self::str()),
                'last_booking_status' => self::nullable(self::enum(\App\Models\Booking::STATUSES)),
                'last_booking_student' => self::nullable($idFullName),
                'monthly_cancellations' => self::obj(['count' => self::count(), 'limit' => self::int(), 'label' => self::str('"1/3"')]),
                'cancellation_limit_reached' => self::bool(),
                'booking_blocked_until' => self::nullable(self::dt()),
            ]),
            'PatientList' => self::page('PatientRow'),
            'ReportRow' => self::obj([
                'id' => self::int(), 'status' => self::enum(['open', 'closed']), 'type' => self::enum(config('patients.report_types')),
                'patient' => $idFullName, 'student' => $idFullName,
                'booking' => self::obj(['id' => self::int(), 'status' => self::enum(\App\Models\Booking::STATUSES)]),
                'actions_count' => self::count(), 'last_action' => self::nullable(self::enum(config('patients.report_actions'))),
                'created_at' => self::nullable(self::dt()),
            ]),
            'ReportList' => self::page('ReportRow', ['open_count' => self::count()]),
            'ReportDetail' => self::obj([
                'id' => self::int(), 'status' => self::enum(['open', 'closed']), 'type' => self::enum(config('patients.report_types')),
                'note' => self::nullable(self::str()),
                'patient' => self::obj(['id' => self::int(), 'full_name' => self::str(), 'phone' => self::str(), 'city' => self::nullable(self::str())]),
                'student' => self::obj(['id' => self::int(), 'full_name' => self::str(), 'university' => self::nullable($idName), 'card_visibility' => self::bool()]),
                'booking' => self::obj([
                    'id' => self::int(), 'status' => self::enum(\App\Models\Booking::STATUSES),
                    'expires_at' => self::nullable(self::dt()), 'created_at' => self::nullable(self::dt()),
                    'task' => self::nullable(self::obj(['id' => self::int(), 'task_name' => self::nullable(self::str()), 'images' => self::arr($imageRef)])),
                ]),
                'actions' => self::arr(self::obj(['action' => self::enum(config('patients.report_actions')), 'admin_id' => self::int(), 'at' => self::dt(), 'admin_name' => self::nullable(self::str())])),
                'created_at' => self::nullable(self::dt()),
            ]),

            // monitoring
            'ActivationAttempt' => self::obj([
                'id' => self::int(), 'at' => self::nullable(self::dt()), 'student' => self::nullable($idFullName),
                'serial_input' => self::str('Serial as typed/scanned (never the code); empty when only a wrong code was typed'), 'card_serial' => self::nullable(self::str()),
                'method' => self::enum(['qr', 'manual']), 'success' => self::bool(),
                'failure_code' => self::nullable(self::str('Activation failure code: CODE_INVALID, RATE_LIMITED, NOT_VERIFIED, MANUAL_ENTRY_BLOCKED, BATCH_NOT_DELIVERED, BATCH_DISABLED, UNIVERSITY_WRONG, PAUSED_UNIVERSITY, EXPIRED, USED_ALREADY')),
                'device_id' => self::nullable(self::str()),
                'platform' => self::nullable(self::enum(['android', 'ios'], 'Sent by the app (optional)')),
            ]),
            'ActivationAttemptList' => self::page('ActivationAttempt'),
            'FraudAlert' => self::obj($fraudAlert),
            'FraudAlertList' => self::page('FraudAlert', ['open_count' => self::count()]),
            'FraudAlertReviewed' => self::obj($fraudAlert + ['open_count' => self::count()]),

            // dashboard
            'NavBadges' => self::obj([
                'pending_verifications' => self::count(), 'open_reports' => self::count(), 'open_fraud_alerts' => self::count(),
                'batches_to_export' => self::count(), 'overdue_offices' => self::count(), 'open_contacts' => self::count(),
            ]),

            // whom the team writes to on WhatsApp
            'Contact' => self::obj([
                'id' => self::int(), 'kind' => self::enum(\App\Models\ContactTask::KINDS), 'status' => self::enum(['open', 'done']),
                'recipient' => self::obj(['type' => self::enum(['patient', 'student']), 'id' => self::int(), 'full_name' => self::str(), 'phone' => self::str()]),
                'treatment' => self::nullable(self::str()), 'doctor' => self::nullable(self::str()),
                'booking_status' => self::nullable(self::enum(\App\Models\Booking::STATUSES)),
                'offer_status' => self::nullable(self::enum(\App\Models\WaitlistEntry::STATUSES)),
                'offer_expires_at' => self::nullable(self::dt()),
                'whatsapp_consent' => self::bool(), 'whatsapp_url' => self::nullable(self::str()), 'message' => self::str(),
                'created_at' => self::nullable(self::dt()), 'done_at' => self::nullable(self::dt()), 'done_by' => self::nullable($idFullName),
            ]),
            'ContactList' => self::page('Contact', ['open_count' => self::count()]),
            'NeedsActionItem' => self::obj([
                'key' => self::enum(['pending_verifications', 'batches_to_export', 'batches_to_deliver', 'open_reports', 'open_fraud_alerts', 'overdue_offices'], 'Stable identifier'),
                'label' => self::str('Arabic'),
                'count' => self::count(),
                'target' => self::str('The API list behind this item'),
                'items' => self::arr(self::obj([
                    'id' => self::int(), 'code' => self::str(), 'name' => self::str(), 'type' => self::str(), 'severity' => self::str(),
                    'university' => $idName, 'student' => $idFullName, 'patient' => $idFullName,
                    'quantity' => self::int(), 'balance' => self::int(),
                    'submitted_at' => self::nullable(self::dt()), 'created_at' => self::nullable(self::dt()),
                ], ['code', 'name', 'type', 'severity', 'university', 'student', 'patient', 'quantity', 'balance', 'submitted_at', 'created_at'],
                    'First rows (max 5). Batches: id, code, university, quantity. Verifications: id, student, submitted_at. Reports: id, type, patient, student, created_at. Fraud alerts: id, type, severity, created_at. Offices: id, name, university, balance.')),
            ]),
            'Dashboard' => self::obj([
                'stats' => self::obj([
                    'activations_this_month' => self::count(), 'owed_by_offices' => self::count(), 'net_office_balance' => self::int(),
                    'verified_students' => self::count(),
                    'activation_rate' => self::obj(['rate' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1], 'activated' => self::count(), 'delivered_cards' => self::count()]),
                ]),
                'needs_action' => self::arr(self::ref('NeedsActionItem')),
                'cards_pipeline' => self::obj(['generated' => self::count(), 'printed' => self::count(), 'at_offices' => self::count(), 'activated' => self::count()]),
                'journey' => self::obj([
                    'selected' => self::nullable(self::obj(['university' => $uniRef, 'counts' => self::ref('UniversityCounts'), 'journey' => self::ref('Journey')])),
                    'universities' => self::arr(self::obj(['id' => self::int(), 'name' => self::str(), 'progress' => self::count(), 'total' => self::int(), 'status' => self::enum(['setup_in_progress', 'operating', 'activation_paused'])])),
                ]),
            ]),
        ];
    }

    /**
     * "method /path" => ['responses' => [status => schema name], 'request' => schema name?].
     * Every admin route is listed (AdminResponseSchemaTest checks the coverage).
     */
    public const OPERATIONS = [
        'post /admin/login' => ['responses' => [200 => 'LoginResponse']],
        'post /admin/login/mfa' => ['responses' => [200 => 'AdminSession']],
        'post /admin/logout' => ['responses' => [200 => 'LogoutResult']],
        'post /admin/logout-all' => ['responses' => [200 => 'LogoutResult']],
        'post /admin/mfa/setup' => ['responses' => [200 => 'MfaSetup']],
        'post /admin/mfa/confirm' => ['responses' => [200 => 'MfaConfirmed']],
        'delete /admin/mfa' => ['responses' => [200 => 'MfaDisabled']],
        'get /admin/me' => ['responses' => [200 => 'MeResponse']],
        'post /admin/me/password' => ['responses' => [200 => 'PasswordChanged']],

        'get /admin/academic-years' => ['responses' => [200 => 'AcademicYearList']],
        'post /admin/academic-years' => ['responses' => [201 => 'AcademicYear'], 'request' => 'AcademicYearCreate'],
        'patch /admin/academic-years/{academicYear}' => ['responses' => [200 => 'AcademicYear'], 'request' => 'AcademicYearUpdate'],
        'get /admin/terms' => ['responses' => [200 => 'TermList']],
        'post /admin/terms' => ['responses' => [201 => 'Term'], 'request' => 'TermCreate'],
        'patch /admin/terms/{term}' => ['responses' => [200 => 'Term'], 'request' => 'TermUpdate'],
        'get /app/v1/free-course' => ['responses' => [200 => 'FreeCourseStatus']],
        'get /app/v1/academic-years' => ['responses' => [200 => 'PublicAcademicYearList']],
        'get /app/v1/universities' => ['responses' => [200 => 'PublicUniversityList']],
        'get /admin/universities' => ['responses' => [200 => 'UniversityList']],
        'post /admin/universities' => ['responses' => [201 => 'UniversityRecord']],
        'get /admin/universities/{university}' => ['responses' => [200 => 'University']],
        'put /admin/universities/{university}' => ['responses' => [200 => 'UniversityRecord']],
        'patch /admin/universities/{university}' => ['responses' => [200 => 'UniversityRecord']],
        'delete /admin/universities/{university}' => ['responses' => [200 => 'Message']],
        'get /admin/universities/{university}/courses' => ['responses' => [200 => 'CourseList']],
        'post /admin/universities/{university}/courses' => ['responses' => [201 => 'Course']],
        'put /admin/courses/{course}' => ['responses' => [200 => 'Course']],
        'get /admin/universities/{university}/tiers' => ['responses' => [200 => 'CardTierList']],
        'post /admin/universities/{university}/tiers' => ['responses' => [201 => 'CardTier']],
        'put /admin/tiers/{tier}' => ['responses' => [200 => 'CardTier']],
        'get /admin/universities/{university}/offices' => ['responses' => [200 => 'OfficeList']],
        'post /admin/universities/{university}/offices' => ['responses' => [201 => 'OfficeRecord']],
        'put /admin/offices/{office}' => ['responses' => [200 => 'OfficeRecord']],

        'get /admin/offices' => ['responses' => [200 => 'OfficePage']],
        'get /admin/offices/{office}' => ['responses' => [200 => 'OfficeDetail']],
        'get /admin/offices/{office}/ledger' => ['responses' => [200 => 'Ledger']],
        'post /admin/offices/{office}/payments' => ['responses' => [201 => 'PaymentResult']],
        'post /admin/offices/{office}/adjustments' => ['responses' => [201 => 'AdjustmentResult']],

        'get /admin/batches' => ['responses' => [200 => 'BatchList']],
        'post /admin/batches/preview' => ['responses' => [200 => 'BatchPreview'], 'request' => 'BatchRequest'],
        'post /admin/batches' => ['responses' => [201 => 'BatchDetail'], 'request' => 'BatchRequest'],
        'get /admin/batches/{batch}' => ['responses' => [200 => 'BatchDetail']],
        'post /admin/batches/{batch}/approve' => ['responses' => [200 => 'BatchDetail']],
        'post /admin/batches/{batch}/retry-generation' => ['responses' => [200 => 'BatchDetail']],
        'post /admin/batches/{batch}/export' => ['responses' => [200 => 'BatchExport']],
        'post /admin/batches/{batch}/deliver' => ['responses' => [200 => 'BatchDetail']],
        'post /admin/batches/{batch}/disable' => ['responses' => [200 => 'BatchDisabled']],
        'get /admin/batches/{batch}/download' => ['responses' => [200 => 'text/csv']],
        'get /admin/cards/{serial}' => ['responses' => [200 => 'CardLookup']],

        'get /admin/verifications' => ['responses' => [200 => 'VerificationList']],
        'get /admin/verifications/{verification}' => ['responses' => [200 => 'VerificationDetail']],
        'post /admin/verifications/{verification}/decision' => ['responses' => [200 => 'VerificationDecision']],
        'get /admin/verifications/{verification}/document' => ['responses' => [200 => 'binary']],

        'get /admin/students' => ['responses' => [200 => 'StudentList']],
        'get /admin/students/{student}' => ['responses' => [200 => 'StudentDetail']],
        'post /admin/students/{student}/manual-credits' => ['responses' => [201 => 'ManualCreditResult']],
        'post /admin/students/{student}/card-visibility' => ['responses' => [200 => 'CardVisibilityResult']],
        'post /admin/students/{student}/change-university' => ['responses' => [200 => 'ChangeUniversityResult']],
        'delete /admin/task-images/{taskImage}' => ['responses' => [200 => 'TaskImageRemoved']],

        'get /admin/patients/stats' => ['responses' => [200 => 'PatientStats']],
        'get /admin/patients' => ['responses' => [200 => 'PatientList']],
        'get /admin/reports' => ['responses' => [200 => 'ReportList']],
        'get /admin/reports/{report}' => ['responses' => [200 => 'ReportDetail']],
        'post /admin/reports/{report}/actions' => ['responses' => [200 => 'ReportDetail']],

        'get /admin/activation-attempts' => ['responses' => [200 => 'ActivationAttemptList']],
        'get /admin/fraud-alerts' => ['responses' => [200 => 'FraudAlertList']],
        'post /admin/fraud-alerts/{alert}/review' => ['responses' => [200 => 'FraudAlertReviewed']],

        'get /admin/admins' => ['responses' => [200 => 'AdminList']],
        'post /admin/admins' => ['responses' => [201 => 'Admin']],
        'patch /admin/admins/{admin}' => ['responses' => [200 => 'AdminUpdated']],
        'post /admin/admins/{admin}/mfa/reset' => ['responses' => [200 => 'MfaReset']],

        'get /admin/contacts' => ['responses' => [200 => 'ContactList']],
        'post /admin/contacts/{contact}/done' => ['responses' => [200 => 'Contact']],
        'get /admin/nav-badges' => ['responses' => [200 => 'NavBadges']],
        'get /admin/dashboard' => ['responses' => [200 => 'Dashboard']],
    ];

    /** Query flags that accept true/false/1/0 (BooleanInput). */
    public const BOOLEAN_QUERY = ['success', 'overdue', 'credit_owed'];

    /**
     * Every stable error code with its Arabic text (lang/ar/app.php + lang/ar/admin.php),
     * for the ErrorCode schema. Message-only keys (alternative texts, labels) are left out.
     */
    public static function errorCodes(): array
    {
        $notCodes = [
            'password_changed', 'university_deleted', 'adjustment_amount_zero', 'disable_confirm_required',
            'batch_not_awaiting_approval', 'batch_still_generating', 'batch_not_stuck_generating',
            'download_link_invalid', 'document_link_invalid', 'card_visibility_unchanged_visible', 'card_visibility_unchanged_hidden',
            'manual_credit_reason_invalid', 'verification_reason_required', 'verification_reason_invalid', 'report_action_invalid',
            'warning_prefix_will_lock', 'warning_requires_approval', 'warning_activation_paused',
        ];
        $codes = [];
        foreach (['app', 'admin'] as $file) {
            foreach (trans($file, [], 'ar') as $code => $text) {
                if (is_string($text) && ! in_array($code, $notCodes, true)) {
                    $codes[$code] = $text;
                }
            }
        }
        $codes['card_visibility_unchanged'] = trans('admin.card_visibility_unchanged_visible', [], 'ar').' / '.trans('admin.card_visibility_unchanged_hidden', [], 'ar');
        $codes['validation_failed'] = 'Invalid input: see errors{field: [messages]}';
        foreach (array_keys(trans('activation', [], 'ar')) as $code) {
            if ($code !== 'SUCCESS') {
                $codes[$code] = trans("activation.{$code}", ['minutes' => 15], 'ar');
            }
        }
        ksort($codes);

        return $codes;
    }
}
