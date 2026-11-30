# Mobile API operation inventory (M0-A)

Source: `docs/openapi.json` (OpenAPI 3.1.2) checked against Laravel `routes/api.php`. Paths below are relative to `/api`. `*` means required by OpenAPI. Response fields are top-level fields with JSON types. Exact validation and discrepancies are in the Arabic notes below and `backend_requests.md`. Static source inspection only; no live HTTP calls.

| Method and path | Guard | Request fields / query fields (OpenAPI) | Success response fields and types | OpenAPI HTTP statuses | Laravel source line | operationId | Phase |
|---|---|---|---|---|---|---|---|
| `GET /app/v1/academic-years` | public | - | data:array* | 200, 429 | `../backend/routes/api.php:52` | `academicYear.index` | M1 |
| `POST /app/v1/activations` | studentBearer | serial:string*, code:string*, method:string*, device_id:string*, platform:string/null | message:string, serial:string, tier:string, course_count:integer, credits:array | 201, 401, 403, 409, 422, 429 | `../backend/routes/api.php:60` | `activation.store` | M2 |
| `GET /app/v1/bookings` | studentBearer | -; query page:integer, page_size:integer, q:string/null, status:string | data:array, meta:object | 200, 401, 403, 422, 429 | `../backend/routes/api.php:76` | `booking.index` | M4 |
| `POST /app/v1/bookings/{booking}/accept` | studentBearer | - | - | 200, 401, 403, 404, 409, 422, 429 | `../backend/routes/api.php:77` | `booking.accept` | M4 |
| `POST /app/v1/bookings/{booking}/cancel` | studentBearer | reason:string* | - | 200, 401, 403, 404, 409, 422, 429 | `../backend/routes/api.php:79` | `booking.cancel` | M4 |
| `POST /app/v1/bookings/{booking}/complete` | studentBearer | - | - | 200, 401, 403, 404, 409, 422, 429 | `../backend/routes/api.php:80` | `booking.complete` | M4 |
| `POST /app/v1/bookings/{booking}/reject` | studentBearer | reason:string* | - | 200, 401, 403, 404, 409, 422, 429 | `../backend/routes/api.php:78` | `booking.reject` | M4 |
| `GET /app/v1/courses/available` | studentBearer | - | data:array* | 200, 401, 403, 429 | `../backend/routes/api.php:67` | `subscription.availableCourses` | M2 |
| `GET /app/v1/patient/bookings` | patientBearer | -; query page:integer, page_size:integer, q:string/null, status:string | data:string*, meta:object* | 200, 401, 403, 422, 429 | `../backend/routes/api.php:96` | `patient.booking.index` | M6 |
| `POST /app/v1/patient/bookings` | patientBearer | task_id:integer* | id:integer, status:string, status_label:string, task:object, created_at:string, expires_at:string, seconds_left:integer, responded_at:string/null, rejection_reason:string/null, cancelled_by:string/null, cancellation_reason:string/null, cancelled_at:string/null, doctor:object, can_cancel:boolean, can_report:boolean | 201, 401, 403, 409, 422, 429 | `../backend/routes/api.php:97` | `booking.store` | M6 |
| `GET /app/v1/patient/bookings/{booking}` | patientBearer | - | - | 200, 401, 403, 404, 429 | `../backend/routes/api.php:98` | `booking.show` | M6 |
| `POST /app/v1/patient/bookings/{booking}/cancel` | patientBearer | reason:string* | id:integer, status:string, status_label:string, cancelled_by:string, cancellation_reason:string, cancellations_this_month:integer, limit:integer, booking_blocked_until:string | 200, 401, 403, 404, 409, 422, 429 | `../backend/routes/api.php:99` | `patient.booking.cancel` | M6 |
| `POST /app/v1/patient/bookings/{booking}/report` | patientBearer | type:string*, note:string* | id:integer*, booking_id:integer*, type:string*, note:string*, status:string*, created_at:string/null* | 201, 401, 403, 404, 409, 422, 429 | `../backend/routes/api.php:100` | `booking.report` | M6 |
| `GET /app/v1/patient/doctors` | patientBearer | -; query page_size:integer, city:string/null, university_id:integer/null, treatment:string/null, page:integer, q:string/null | data:array, meta:object | 200, 401, 403, 422, 429 | `../backend/routes/api.php:93` | `doctor.index` | M5 |
| `GET /app/v1/patient/doctors/{student}` | patientBearer | - | id:integer*, full_name:string*, university:object*, tasks:array*, tasks_count:integer* | 200, 401, 403, 404, 429 | `../backend/routes/api.php:94` | `doctor.show` | M5 |
| `GET /app/v1/patient/filters` | patientBearer | - | cities:array*, universities:string*, treatments:object* | 200, 401, 403, 429 | `../backend/routes/api.php:92` | `doctor.filters` | M5 |
| `GET /app/v1/patient/medical-conditions` | patientBearer | - | data:string* | 200, 401, 403, 429 | `../backend/routes/api.php:88` | `profile.medicalConditions` | M5 |
| `GET /app/v1/patient/profile` | patientBearer | - | id:integer*, full_name:string*, age:integer*, gender:string*, phone:string*, email:string*, city:string*, conditions:array*, other_conditions_note:string/null*, medical_profile_completed:boolean*, medical_profile_completed_at:string/null* | 200, 401, 403, 429 | `../backend/routes/api.php:89` | `profile.show` | M5 |
| `PUT /app/v1/patient/profile` | patientBearer | full_name:string*, age:integer*, gender:string*, phone:string*, city:string*, condition_ids:array*, other_conditions_note:string/null | id:integer*, full_name:string*, age:integer*, gender:string*, phone:string*, email:string*, city:string*, conditions:array*, other_conditions_note:string/null*, medical_profile_completed:boolean*, medical_profile_completed_at:string/null* | 200, 401, 403, 409, 422, 429 | `../backend/routes/api.php:90` | `profile.update` | M5 |
| `GET /app/v1/subscriptions` | studentBearer | - | data:array | 200, 401, 403, 429 | `../backend/routes/api.php:64` | `subscription.index` | M2 |
| `GET /app/v1/subscriptions/{subscription}` | studentBearer | - | - | 200, 401, 403, 404, 429 | `../backend/routes/api.php:65` | `subscription.show` | M2 |
| `POST /app/v1/subscriptions/{subscription}/course` | studentBearer | course_id:integer* | - | 200, 401, 403, 404, 409, 422, 429 | `../backend/routes/api.php:66` | `subscription.pickCourse` | M2 |
| `POST /app/v1/subscriptions/{subscription}/tasks` | studentBearer | definition_id:integer*, description:string*, required_patients:integer*, images:array | id:integer, definition_id:integer, task_name:string, description:string, required_patients:integer, max_patients:integer, filled_patients:integer, pending_count:integer, seats_remaining:integer, status:string, images:array, created_at:string | 201, 401, 403, 404, 409, 422, 429 | `../backend/routes/api.php:69` | `task.store` | M3 |
| `PATCH /app/v1/tasks/{task}` | studentBearer | description:string, required_patients:integer | id:integer*, definition_id:integer*, task_name:string*, description:string*, required_patients:integer*, max_patients:integer*, filled_patients:integer*, pending_count:integer*, seats_remaining:?*, status:string*, images:array*, created_at:string/null* | 200, 401, 403, 404, 409, 422, 429 | `../backend/routes/api.php:70` | `task.update` | M3 |
| `DELETE /app/v1/tasks/{task}` | studentBearer | - | deleted:boolean*, id:integer* | 200, 401, 403, 404, 409, 422, 429 | `../backend/routes/api.php:71` | `task.destroy` | M3 |
| `POST /app/v1/tasks/{task}/images` | studentBearer | images:array* | id:integer*, definition_id:integer*, task_name:string*, description:string*, required_patients:integer*, max_patients:integer*, filled_patients:integer*, pending_count:integer*, seats_remaining:?*, status:string*, images:array*, created_at:string/null* | 201, 401, 403, 404, 409, 422, 429 | `../backend/routes/api.php:72` | `task.storeImages` | M3 |
| `DELETE /app/v1/tasks/{task}/images/{image}` | studentBearer | - | id:integer*, definition_id:integer*, task_name:string*, description:string*, required_patients:integer*, max_patients:integer*, filled_patients:integer*, pending_count:integer*, seats_remaining:?*, status:string*, images:array*, created_at:string/null* | 200, 401, 403, 404, 409, 422, 429 | `../backend/routes/api.php:73` | `task.destroyImage` | M3 |
| `GET /app/v1/verification` | studentBearer | - | eligibility_status:string*, rejection_reason:string/null*, can_submit:boolean*, requests:array* | 200, 401, 403, 429 | `../backend/routes/api.php:58` | `verification.show` | M1 |
| `POST /app/v1/verification` | studentBearer | document_type:string*, document:string* | - | 201, 401, 403, 409, 422, 429 | `../backend/routes/api.php:59` | `verification.store` | M1 |
| `POST /patient/login` | public | email:string*, password:string* | patient:object*, token:string* | 200, 401, 422, 429 | `../backend/routes/api.php:105` | `patient.auth.login` | M5 |
| `POST /patient/logout` | patientBearer | - | logged_out:boolean*, revoked_tokens:integer* | 200, 401, 403, 409, 422, 429 | `../backend/routes/api.php:109` | `auth.session.logout_37` | M5 |
| `POST /patient/logout-all` | patientBearer | - | logged_out:boolean*, revoked_tokens:string* | 200, 401, 403, 409, 422, 429 | `../backend/routes/api.php:110` | `auth.session.logoutAll_38` | M5 |
| `GET /patient/me` | patientBearer | - | id:integer*, full_name:string*, age:integer*, gender:string*, phone:string*, email:string*, city:string*, conditions:array*, other_conditions_note:string/null*, medical_profile_completed:boolean*, medical_profile_completed_at:string/null* | 200, 401, 403, 429 | `../backend/routes/api.php:108` | `me.patient` | M5 |
| `POST /patient/register` | public | full_name:string*, age:integer*, gender:string*, phone:string*, email:string*, password:string*, city:string*, other_conditions_note:string/null | patient:object*, token:string* | 201, 409, 422, 429 | `../backend/routes/api.php:104` | `patient.auth.register` | M5 |
| `POST /student/login` | public | email:string*, password:string* | student:object*, token:string* | 200, 401, 422, 429 | `../backend/routes/api.php:40` | `student.auth.login` | M1 |
| `POST /student/logout` | studentBearer | - | logged_out:boolean*, revoked_tokens:integer* | 200, 401, 403, 409, 422, 429 | `../backend/routes/api.php:44` | `auth.session.logout_3` | M1 |
| `POST /student/logout-all` | studentBearer | - | logged_out:boolean*, revoked_tokens:string* | 200, 401, 403, 409, 422, 429 | `../backend/routes/api.php:45` | `auth.session.logoutAll_4` | M1 |
| `GET /student/me` | studentBearer | - | id:integer*, full_name:string*, email:string*, phone:string*, university:object*, academic_year:string/null*, academic_year_label:string/null*, university_number:string*, eligibility_status:string*, rejection_reason:string/null*, card_visibility:boolean*, frozen_until:string/null*, created_at:string/null* | 200, 401, 403, 429 | `../backend/routes/api.php:43` | `me.student` | M1 |
| `POST /student/register` | public | full_name:string*, university_number:string*, university_id:integer*, academic_year:string*, phone:string*, email:string*, password:string* | student:object, token:string | 201, 409, 422, 429 | `../backend/routes/api.php:39` | `student.auth.register` | M1 |

## التحقق الساكن من Laravel وأخطاء العقد

- `routes/api.php:38-112` يطابق جميع عمليات الجوال الـ39 في OpenAPI من حيث method/path. لا يوجد مرجع جامعات عام رغم أن `Student/AuthController.php:16-23` يفرض `university_id`؛ BE-001.
- `POST /app/v1/activations` يعيد 423 `MANUAL_ENTRY_BLOCKED` في `CardActivationService.php:119` و`ActivationController.php:35-42`، لكن OpenAPI لا يسرد 423 في `responses`؛ BE-004.
- `POST /app/v1/patient/bookings` يعيد 404 `task_not_found` في `BookingService.php:74-80`، لكن OpenAPI لا يسرد 404؛ BE-005.
- `GET /app/v1/bookings` و`GET /app/v1/patient/bookings`: `q` مقبول من `Pagination.php:19-25` ومذكور في OpenAPI، لكن `BookingPresenter.php:21-32,66-80` لا يستخدمه؛ BE-003. بالمقابل `DoctorController.php:21-26` يمرر `q` إلى `DoctorDirectoryService.php:106` فتصفية الأطباء تعمل.
- `logout-all` يعيد integer من `SessionController.php:23-27`، فيما OpenAPI يصف `revoked_tokens` string؛ BE-009.
- قيود التسجيل: الطالب `full_name` ≤255، `university_number` ≤50، جامعة موجودة، سنة أكاديمية نشطة، `phone` ≤30، بريد فريد، وكلمة مرور 8–255 ومختلفة عن البريد (`Student/AuthController.php:14-24`). المريض يضيف `age` 1–120، `gender` male/female، `city` ≤100، و`other_conditions_note` ≤1000 (`Patient/AuthController.php:14-26`). تسجيل الدخول يتطلب بريدًا وكلمة مرور؛ الخطأ `invalid_credentials` 401.
- توثيق الطالب: `document_type` من `config/verifications.php` و`document` JPEG/PNG/WebP/PDF حتى 5120 KiB بالمحتوى (`VerificationController.php:19-27`). التفعيل: `serial` ≤64، `code` ≤128، `method` qr/manual، `device_id` ≤191، و`platform` الاختياري android/ios (`ActivationController.php:18-30`).
- اختيار مقرر يتطلب `course_id:integer` (`SubscriptionController.php:28-32`). إنشاء مهمة يتطلب `definition_id`، وصفًا 10–1000، وعدد مرضى 1–1000؛ الصور 0–5، JPEG/PNG/WebP، ≤3072 KiB لكل صورة. التعديل يتطلب واحدًا من الوصف/العدد؛ إضافة الصور تتطلب 1–5 (`TaskController.php:13-65`, `config/tasks.php:4-21`).
- ملف المريض الطبي `PUT` يتطلب `full_name`, `age`, `gender`, `phone`, `city`, و`condition_ids` array حتى لو فارغة؛ كل ID موجود وفريد؛ note اختياري ≤1000 (`Patient/ProfileController.php:24-35`). تصفح الأطباء: `page≥1`, `page_size≤50`, `q≤100`, `city≤100`, `treatment≤255`, `university_id:integer` (`Patient/DoctorController.php:19-26`, `Pagination.php:19-25`).
- الحجوزات: القائمة `page≥1`, `page_size≤100`, `q≤100`, و`status` من حالات `Booking::STATUSES`. الإنشاء `task_id:integer`، الرفض/الإلغاء `reason` 3–500، البلاغ `type` من `config/patients.php:11` و`note` 3–1000 (`App/BookingController.php:18-46`, `App/Patient/BookingController.php:18-63`).
- `Idempotency-Key` اختياري في backend الحالي للحجز؛ يتطلب نمطًا بطول 8–100 إذا أُرسل، ويحفظ الرد الناجح ويعيده لنفس المسار والجسم. اختلاف الجسم 422 `idempotency_key_reused`، وتزامن المفتاح 409 `idempotency_in_progress` (`EnsureIdempotency.php:23-94`). سيرسله Flutter دائمًا للحجز، ولا يعيد التفعيل تلقائيًا.
- أخطاء المصدر عربية في `lang/ar/app.php:6-55`، ويجب الاحتفاظ بـ `code` و`message` و`field/errors` و`retry_after`. حدود التوكن 30 يومًا للتطبيق بلا refresh (`TokenIssuer.php:9-23`, `config/security.php:23`). الرقم الآخر لا يظهر قبل accepted/done (`BookingPresenter.php:47-125`).

### أكواد الخطأ بحسب العملية/المجموعة

كل مسار محمي قد يرجع 401 `unauthenticated` و429 `too_many_requests`، وكل إدخال غير صالح 422 `validation_failed`؛ تسجيل الدخول قد يرجع 401 `invalid_credentials` و429 `too_many_attempts`. هذه حالات middleware/validation وقد لا تُسرد كلها تحت كل عملية في OpenAPI. الأكواد الخاصة أدناه من المصدر، وتضاف إلى HTTP statuses في الجدول:

| العملية أو العمليات | الأكواد الخاصة والحالة | مصدر التحقق |
|---|---|---|
| `POST /app/v1/verification` | 409 `already_verified`, `verification_pending` | `StudentVerificationService.php:22-64` |
| `POST /app/v1/activations` | 403 `NOT_VERIFIED`; 409 `USED_ALREADY`; 422 `CODE_INVALID`, `BATCH_DISABLED`, `BATCH_NOT_DELIVERED`, `UNIVERSITY_WRONG`, `PAUSED_UNIVERSITY`, `EXPIRED`; 423 `MANUAL_ENTRY_BLOCKED`; 429 `RATE_LIMITED` | `CardActivationService.php:103-163` |
| `POST /app/v1/subscriptions/{subscription}/course` | 404 `not_found`; 409 `course_already_chosen`, `course_already_held`; 422 `subscription_expired`, `subscription_held`, `course_not_available` | `StudentCreditService.php:68-103` |
| عمليات المهام والصور | 404 `not_found`; 409 `task_already_added`, `task_has_bookings`; 422 `task_not_in_course`, `too_many_images`, `invalid_image`, `image_too_large`, `required_patients_out_of_range`, `required_patients_below_seats`, `course_not_chosen`, `subscription_expired`, `subscription_held` حسب العملية | `StudentTaskService.php:33-213`, `TaskImageProcessor.php:19-35` |
| `POST /app/v1/patient/bookings` | 403 `booking_blocked`; 404 `task_not_found`; 409 `active_booking_exists`, `task_unavailable`, `idempotency_in_progress`; 422 `medical_profile_required`, `invalid_idempotency_key`, `idempotency_key_reused` | `BookingService.php:63-80`, `EnsureIdempotency.php:23-94` |
| عمليات تحويل الحجز/البلاغ للدورين | 404 `not_found`; 409 `invalid_booking_state`, `booking_expired`, `subscription_not_usable` (قبول الطالب), `report_already_open` (بلاغ المريض) | `BookingService.php:101-300` |

قوائم الحجوزات مرقمة؛ الطالب يحصل على `meta.counts` والمريض على `meta.cancellations_this_month`, `cancellation_limit`, `booking_blocked_until` (`BookingPresenter.php:21-80`). Pending ينتهي بعد 48 ساعة وتحرر مقعده؛ cancel المريض من pending/accepted يحتسب ضمن 3 شهريًا، و`done` ينشئه الطالب (`BookingService.php`, `Booking.php`, `config/booking.php:21`, `config/patients.php:8`). هذه قراءة مصدر، ولا تُعد اختبار تشغيل.

## Success response field paths from OpenAPI

The following expands nested fields (up to four levels) and array items from the current spec. These are documented JSON types, not runtime-proven values. For the source implementation, follow the route/controller references above.

### `GET /app/v1/academic-years` (200)

`data:array`, `data[]:object`, `data[].id:integer`, `data[].code:string`, `data[].name_ar:string`, `data[].sort_order:integer`

### `POST /app/v1/activations` (201)

`message:string`, `serial:string`, `tier:string`, `course_count:integer`, `credits:array`, `credits[]:object`, `credits[].id:integer`, `credits[].expires_at:string`

### `GET /app/v1/bookings` (200)

`data:array`, `data[]:object`, `data[].id:integer`, `data[].status:string`, `data[].status_label:string`, `data[].task:object`, `data[].task.id:integer`, `data[].task.task_name:string`, `data[].created_at:string`, `data[].expires_at:string`, `data[].seconds_left:integer`, `data[].responded_at:string/null`, `data[].rejection_reason:string/null`, `data[].cancelled_by:string/null`, `data[].cancellation_reason:string/null`, `data[].cancelled_at:string/null`, `data[].patient:object`, `data[].patient.id:integer`, `data[].patient.full_name:string`, `data[].patient.age:integer`, `data[].patient.gender:string`, `data[].patient.city:string`, `data[].patient.medical_conditions:array`, `data[].patient.medical_conditions[]:string`, `data[].patient.other_conditions_note:string/null`, `data[].patient.phone:string/null`, `meta:object`, `meta.page:integer`, `meta.page_size:integer`, `meta.total:integer`, `meta.last_page:integer`, `meta.counts:object`, `meta.counts.pending:integer`, `meta.counts.accepted:integer`, `meta.counts.done:integer`, `meta.counts.rejected:integer`, `meta.counts.cancelled:integer`, `meta.counts.expired:integer`

### `POST /app/v1/bookings/{booking}/accept` (200)

No response fields in the spec.

### `POST /app/v1/bookings/{booking}/cancel` (200)

No response fields in the spec.

### `POST /app/v1/bookings/{booking}/complete` (200)

No response fields in the spec.

### `POST /app/v1/bookings/{booking}/reject` (200)

No response fields in the spec.

### `GET /app/v1/courses/available` (200)

`data:array`, `data[]:object`, `data[].id:integer`, `data[].name:string`, `data[].academic_year:string/null`, `data[].academic_year_label:string/null`, `data[].description:string/null`, `data[].templates:array`, `data[].templates[]:object`, `data[].templates[].id:integer`, `data[].templates[].task_name:string`, `data[].templates[].patients_per_task:integer`, `data[].already_picked:boolean`

### `GET /app/v1/patient/bookings` (200)

`data:string`, `meta:object`, `meta.page:integer`, `meta.page_size:integer`, `meta.total:integer`, `meta.last_page:integer`, `meta.cancellations_this_month:integer`, `meta.cancellation_limit:integer`, `meta.booking_blocked_until:string/null`

### `POST /app/v1/patient/bookings` (201)

`id:integer`, `status:string`, `status_label:string`, `task:object`, `task.id:integer`, `task.task_name:string`, `created_at:string`, `expires_at:string`, `seconds_left:integer`, `responded_at:string/null`, `rejection_reason:string/null`, `cancelled_by:string/null`, `cancellation_reason:string/null`, `cancelled_at:string/null`, `doctor:object`, `doctor.id:integer`, `doctor.full_name:string`, `doctor.university:string`, `doctor.city:string`, `doctor.phone:string/null`, `can_cancel:boolean`, `can_report:boolean`

### `GET /app/v1/patient/bookings/{booking}` (200)

No response fields in the spec.

### `POST /app/v1/patient/bookings/{booking}/cancel` (200)

`id:integer`, `status:string`, `status_label:string`, `cancelled_by:string`, `cancellation_reason:string`, `cancellations_this_month:integer`, `limit:integer`, `booking_blocked_until:string`

### `POST /app/v1/patient/bookings/{booking}/report` (201)

`id:integer`, `booking_id:integer`, `type:string`, `note:string`, `status:string`, `created_at:string/null`

### `GET /app/v1/patient/doctors` (200)

`data:array`, `data[]:object`, `data[].id:integer`, `data[].full_name:string`, `data[].university:object`, `data[].university.id:integer`, `data[].university.name:string`, `data[].university.city:string`, `data[].tasks:array`, `data[].tasks[]:object`, `data[].tasks[].id:integer`, `data[].tasks[].task_name:string`, `data[].tasks[].description:string`, `data[].tasks[].seats_remaining:integer`, `data[].tasks[].image_url:string`, `data[].tasks_count:integer`, `meta:object`, `meta.page:integer`, `meta.page_size:integer`, `meta.total:integer`, `meta.last_page:integer`

### `GET /app/v1/patient/doctors/{student}` (200)

`id:integer`, `full_name:string`, `university:object`, `university.id:integer`, `university.name:string`, `university.city:string`, `tasks:array`, `tasks[]:array`, `tasks_count:integer`

### `GET /app/v1/patient/filters` (200)

`cities:array`, `cities[]:?`, `universities:string`, `treatments:object`

### `GET /app/v1/patient/medical-conditions` (200)

`data:string`

### `GET /app/v1/patient/profile` (200)

`id:integer`, `full_name:string`, `age:integer`, `gender:string`, `phone:string`, `email:string`, `city:string`, `conditions:array`, `conditions[]:object`, `conditions[].id:integer`, `conditions[].name:string`, `other_conditions_note:string/null`, `medical_profile_completed:boolean`, `medical_profile_completed_at:string/null`

### `PUT /app/v1/patient/profile` (200)

`id:integer`, `full_name:string`, `age:integer`, `gender:string`, `phone:string`, `email:string`, `city:string`, `conditions:array`, `conditions[]:object`, `conditions[].id:integer`, `conditions[].name:string`, `other_conditions_note:string/null`, `medical_profile_completed:boolean`, `medical_profile_completed_at:string/null`

### `GET /app/v1/subscriptions` (200)

`data:array`, `data[]:object`, `data[].id:integer`, `data[].source:string`, `data[].expires_at:string`, `data[].expired:boolean`, `data[].held:boolean`, `data[].completed_at:string/null`, `data[].course:object`, `data[].course.id:integer`, `data[].course.name:string`, `data[].course.academic_year:string`, `data[].course.academic_year_label:string`, `data[].tasks_count:integer`, `data[].state:string`

### `GET /app/v1/subscriptions/{subscription}` (200)

No response fields in the spec.

### `POST /app/v1/subscriptions/{subscription}/course` (200)

No response fields in the spec.

### `POST /app/v1/subscriptions/{subscription}/tasks` (201)

`id:integer`, `definition_id:integer`, `task_name:string`, `description:string`, `required_patients:integer`, `max_patients:integer`, `filled_patients:integer`, `pending_count:integer`, `seats_remaining:integer`, `status:string`, `images:array`, `images[]:object`, `images[].id:integer`, `images[].url:string`, `created_at:string`

### `PATCH /app/v1/tasks/{task}` (200)

`id:integer`, `definition_id:integer`, `task_name:string`, `description:string`, `required_patients:integer`, `max_patients:integer`, `filled_patients:integer`, `pending_count:integer`, `seats_remaining:?`, `status:string`, `images:array`, `images[]:object`, `images[].id:integer`, `images[].url:string`, `created_at:string/null`

### `DELETE /app/v1/tasks/{task}` (200)

`deleted:boolean`, `id:integer`

### `POST /app/v1/tasks/{task}/images` (201)

`id:integer`, `definition_id:integer`, `task_name:string`, `description:string`, `required_patients:integer`, `max_patients:integer`, `filled_patients:integer`, `pending_count:integer`, `seats_remaining:?`, `status:string`, `images:array`, `images[]:object`, `images[].id:integer`, `images[].url:string`, `created_at:string/null`

### `DELETE /app/v1/tasks/{task}/images/{image}` (200)

`id:integer`, `definition_id:integer`, `task_name:string`, `description:string`, `required_patients:integer`, `max_patients:integer`, `filled_patients:integer`, `pending_count:integer`, `seats_remaining:?`, `status:string`, `images:array`, `images[]:object`, `images[].id:integer`, `images[].url:string`, `created_at:string/null`

### `GET /app/v1/verification` (200)

`eligibility_status:string`, `rejection_reason:string/null`, `can_submit:boolean`, `requests:array`, `requests[]:object`, `requests[].id:integer`, `requests[].document_type:string`, `requests[].status:string`, `requests[].reason:string/null`, `requests[].submitted_at:string`, `requests[].decided_at:string/null`

### `POST /app/v1/verification` (201)

No response fields in the spec.

### `POST /patient/login` (200)

`patient:object`, `patient.id:integer`, `patient.full_name:string`, `patient.age:integer`, `patient.gender:string`, `patient.phone:string`, `patient.email:string`, `patient.city:string`, `patient.conditions:array`, `patient.conditions[]:object`, `patient.conditions[].id:integer`, `patient.conditions[].name:string`, `patient.other_conditions_note:string/null`, `patient.medical_profile_completed:boolean`, `patient.medical_profile_completed_at:string/null`, `token:string`

### `POST /patient/logout` (200)

`logged_out:boolean`, `revoked_tokens:integer`

### `POST /patient/logout-all` (200)

`logged_out:boolean`, `revoked_tokens:string`

### `GET /patient/me` (200)

`id:integer`, `full_name:string`, `age:integer`, `gender:string`, `phone:string`, `email:string`, `city:string`, `conditions:array`, `conditions[]:object`, `conditions[].id:integer`, `conditions[].name:string`, `other_conditions_note:string/null`, `medical_profile_completed:boolean`, `medical_profile_completed_at:string/null`

### `POST /patient/register` (201)

`patient:object`, `patient.id:integer`, `patient.full_name:string`, `patient.age:integer`, `patient.gender:string`, `patient.phone:string`, `patient.email:string`, `patient.city:string`, `patient.conditions:array`, `patient.conditions[]:object`, `patient.conditions[].id:integer`, `patient.conditions[].name:string`, `patient.other_conditions_note:string/null`, `patient.medical_profile_completed:boolean`, `patient.medical_profile_completed_at:string/null`, `token:string`

### `POST /student/login` (200)

`student:object`, `student.id:integer`, `student.full_name:string`, `student.email:string`, `student.phone:string`, `student.university:object`, `student.university.id:integer`, `student.university.name:string`, `student.university.city:string`, `student.academic_year:string/null`, `student.academic_year_label:string/null`, `student.university_number:string`, `student.eligibility_status:string`, `student.rejection_reason:string/null`, `student.card_visibility:boolean`, `student.frozen_until:string/null`, `student.created_at:string/null`, `token:string`

### `POST /student/logout` (200)

`logged_out:boolean`, `revoked_tokens:integer`

### `POST /student/logout-all` (200)

`logged_out:boolean`, `revoked_tokens:string`

### `GET /student/me` (200)

`id:integer`, `full_name:string`, `email:string`, `phone:string`, `university:object`, `university.id:integer`, `university.name:string`, `university.city:string`, `academic_year:string/null`, `academic_year_label:string/null`, `university_number:string`, `eligibility_status:string`, `rejection_reason:string/null`, `card_visibility:boolean`, `frozen_until:string/null`, `created_at:string/null`

### `POST /student/register` (201)

`student:object`, `student.id:integer`, `student.full_name:string`, `student.email:string`, `student.phone:string`, `student.university:object`, `student.university.id:integer`, `student.university.name:string`, `student.university.city:string`, `student.academic_year:string`, `student.academic_year_label:string`, `student.university_number:string`, `student.eligibility_status:string`, `student.rejection_reason:string/null`, `student.card_visibility:boolean`, `student.frozen_until:string/null`, `student.created_at:string`, `token:string`


## Per-operation source error codes

Static source trace. Common middleware codes apply to every protected route: `401 unauthenticated`, `429 too_many_requests`; malformed request data can produce `422 validation_failed`. Student verified-only routes can produce `403 not_verified`. Login is separately throttled with `429 too_many_attempts`. The list below identifies operation-specific codes found in the current source; OpenAPI response status coverage is in the first table. This is not runtime verification.

| Operation | Specific source error codes / HTTP status |
|---|---|
| `GET /app/v1/academic-years` | No operation-specific business code found in inspected source. |
| `POST /app/v1/activations` | 403 NOT_VERIFIED; 409 USED_ALREADY; 422 CODE_INVALID, BATCH_DISABLED, BATCH_NOT_DELIVERED, UNIVERSITY_WRONG, PAUSED_UNIVERSITY, EXPIRED; 423 MANUAL_ENTRY_BLOCKED; 429 RATE_LIMITED |
| `GET /app/v1/bookings` | No operation-specific business code found in inspected source. |
| `POST /app/v1/bookings/{booking}/accept` | 404 not_found; 409 invalid_booking_state, booking_expired, subscription_not_usable |
| `POST /app/v1/bookings/{booking}/cancel` | 404 not_found; 409 invalid_booking_state, booking_expired |
| `POST /app/v1/bookings/{booking}/complete` | 404 not_found; 409 invalid_booking_state, booking_expired |
| `POST /app/v1/bookings/{booking}/reject` | 404 not_found; 409 invalid_booking_state, booking_expired |
| `GET /app/v1/courses/available` | No operation-specific business code found in inspected source. |
| `GET /app/v1/patient/bookings` | No operation-specific business code found in inspected source. |
| `POST /app/v1/patient/bookings` | 403 booking_blocked; 404 task_not_found; 409 active_booking_exists, task_unavailable, idempotency_in_progress; 422 medical_profile_required, invalid_idempotency_key, idempotency_key_reused |
| `GET /app/v1/patient/bookings/{booking}` | 404 not_found |
| `POST /app/v1/patient/bookings/{booking}/cancel` | 404 not_found; 409 invalid_booking_state, booking_expired |
| `POST /app/v1/patient/bookings/{booking}/report` | 404 not_found; 409 invalid_booking_state, booking_expired, report_already_open |
| `GET /app/v1/patient/doctors` | No operation-specific business code found in inspected source. |
| `GET /app/v1/patient/doctors/{student}` | 404 not_found |
| `GET /app/v1/patient/filters` | No operation-specific business code found in inspected source. |
| `GET /app/v1/patient/medical-conditions` | No operation-specific business code found in inspected source. |
| `GET /app/v1/patient/profile` | No operation-specific business code found in inspected source. |
| `PUT /app/v1/patient/profile` | No operation-specific business code found in inspected source. |
| `GET /app/v1/subscriptions` | No operation-specific business code found in inspected source. |
| `GET /app/v1/subscriptions/{subscription}` | 404 not_found |
| `POST /app/v1/subscriptions/{subscription}/course` | 404 not_found; 409 course_already_chosen, course_already_held; 422 subscription_expired, subscription_held, course_not_available |
| `POST /app/v1/subscriptions/{subscription}/tasks` | 404 not_found; 409 task_already_added; 422 task_not_in_course, course_not_chosen, subscription_expired, subscription_held, required_patients_out_of_range, invalid_image, image_too_large |
| `PATCH /app/v1/tasks/{task}` | 404 not_found; 422 required_patients_out_of_range, required_patients_below_seats, course_not_chosen, subscription_expired, subscription_held |
| `DELETE /app/v1/tasks/{task}` | 404 not_found; 409 task_has_bookings |
| `POST /app/v1/tasks/{task}/images` | 404 not_found; 422 too_many_images, invalid_image, image_too_large |
| `DELETE /app/v1/tasks/{task}/images/{image}` | 404 not_found |
| `GET /app/v1/verification` | No operation-specific business code found in inspected source. |
| `POST /app/v1/verification` | 409 already_verified, verification_pending |
| `POST /patient/login` | 401 invalid_credentials; 429 too_many_attempts |
| `POST /patient/logout` | No operation-specific business code found in inspected source. |
| `POST /patient/logout-all` | No operation-specific business code found in inspected source. |
| `GET /patient/me` | No operation-specific business code found in inspected source. |
| `POST /patient/register` | No operation-specific business code found in inspected source. |
| `POST /student/login` | 401 invalid_credentials; 429 too_many_attempts |
| `POST /student/logout` | No operation-specific business code found in inspected source. |
| `POST /student/logout-all` | No operation-specific business code found in inspected source. |
| `GET /student/me` | No operation-specific business code found in inspected source. |
| `POST /student/register` | No operation-specific business code found in inspected source. |
