# طلبات Laravel المرصودة — M0-A

هذا سجل قراءة مصدر فقط بتاريخ 2026-11-30. لم تُرسل طلبات إلى API ولم تُعدّل ملفات Laravel. المسارات أدناه كاملة مع `/api`. `Confirmed` يعني أن الفجوة ظهرت في المصدر/المواصفة، لا أنها أُعيدت عبر خادم حي.

## BE-001 — مرجع الجامعات العام مفقود

- **الخطورة/الحالة/الميزة/المرحلة:** High؛ Confirmed؛ تسجيل الطالب؛ M1؛ **Blocking**.
- **Endpoint:** مطلوب `GET /api/app/v1/universities` (المسار المقترح يحتاج اعتمادًا من backend). الموجود `GET /api/app/v1/academic-years` فقط.
- **المتوقع/الفعلي:** يجب أن يختار الطالب `university_id` من جامعات متاحة قبل التسجيل؛ `POST /api/student/register` يطلبه، ولا يوجد مسار عام لجلبها. مسار `/api/admin/universities` لا يصلح للتطبيق.
- **المصدر:** `../backend/routes/api.php:38-52,151-155`؛ `app/Http/Controllers/Api/Student/AuthController.php:16-23`؛ OpenAPI بلا مسار عام للجامعات.
- **الأثر/الإصلاح/الالتفاف:** يمنع نموذج تسجيل واقعي بلا بيانات ثابتة. أضف endpoint عامًا محدود المعدل يعيد `id,name,city` للجامعات النشطة مع schema واختبار. لا يوجد التفاف آمن؛ لا تستخدم admin endpoint أو IDs ثابتة.

## BE-002 — إشعارات وdevice tokens للجوال غير متاحة

- **الخطورة/الحالة/الميزة/المرحلة:** Medium؛ Confirmed؛ Notifications/Push؛ M7؛ **Non-blocking لمراحل M0–M6**.
- **Endpoint:** لا يوجد `GET /api/app/v1/{role}/notifications` أو register/unregister device token؛ أسماء المسارات النهائية تحتاج اتفاقًا.
- **المتوقع/الفعلي:** Inbox وFCM token lifecycle يحتاجان API؛ `routes/api.php:38-112` وOpenAPI لا يقدمانها. أحداث Laravel موجودة لكن ليست API للجوال.
- **المصدر:** `../backend/routes/api.php:38-112`؛ `docs/TODO.md` في Laravel، قسم Notifications.
- **الأثر/الإصلاح/الالتفاف:** لا يمكن مزامنة إشعارات أو تسجيل push آمن. صمّم endpoints مع عزل الدور وschema للـ payload، register/unregister. الحل الآمن: إبقاء `PushService` no-op وواجهة inbox غير مفعلة حتى يدعمها العقد.

## BE-003 — وسيط البحث `q` في قوائم الحجوزات لا يؤثر

- **الخطورة/الحالة/الميزة/المرحلة:** Low؛ Confirmed؛ حجوزات الطالب/المريض؛ M4/M6؛ **Non-blocking**.
- **Endpoint:** `GET /api/app/v1/bookings?q=` و`GET /api/app/v1/patient/bookings?q=`.
- **المتوقع/الفعلي:** OpenAPI يعلن `q`؛ `Pagination::rules()` يقبله، لكن `BookingPresenter::studentList/patientList` لا يطبّق شرط بحث. التصفية بـ `status` تعمل.
- **المصدر:** `../backend/app/Support/Pagination.php:19-25`؛ `app/Services/Booking/BookingPresenter.php:21-32,66-80`؛ OpenAPI العمليتان.
- **الأثر/الإصلاح/الالتفاف:** بحث الواجهة سيبدو ناجحًا دون تغيير النتائج. إمّا تنفيذ بحث محدد الحقول مع اختبار، أو إزالة `q` من العقد. التفاف آمن: لا تعرض البحث في قائمة الحجوزات؛ استخدم pagination وstatus فقط.

## BE-004 — حالة 423 للتفعيل غائبة من OpenAPI responses

- **الخطورة/الحالة/الميزة/المرحلة:** Medium؛ Documentation-only؛ التفعيل؛ M2؛ **Non-blocking** إذا عالجها العميل.
- **Endpoint:** `POST /api/app/v1/activations`.
- **المتوقع/الفعلي:** المصدر قد يعيد 423 `MANUAL_ENTRY_BLOCKED` و`retry_after`؛ OpenAPI يذكرها في الوصف لكنه لا يسرد 423 تحت `responses`.
- **المصدر:** `../backend/app/Http/Controllers/Api/App/ActivationController.php:35-42`؛ `app/Services/App/CardActivationService.php:103-172`؛ `docs/card_qr_format.md`.
- **الأثر/الإصلاح/الالتفاف:** مولدات العقد والتحقق قد تسقط الحالة. أضف 423 schema ومثالًا؛ عالج 423 اعتمادًا على المصدر إلى أن يُحدّث العقد. لا تُعد المحاولة تلقائيًا.

## BE-005 — حالة 404 عند إنشاء الحجز غائبة من OpenAPI responses

- **الخطورة/الحالة/الميزة/المرحلة:** Medium؛ Documentation-only؛ حجز المريض؛ M6؛ **Non-blocking** إذا عالجها العميل.
- **Endpoint:** `POST /api/app/v1/patient/bookings`.
- **المتوقع/الفعلي:** `task_not_found` 404 عند مهمة مخفية أو غير موجودة؛ OpenAPI يذكرها في الوصف لكنه لا يسرد 404 في `responses`.
- **المصدر:** `../backend/app/Services/Booking/BookingService.php:74-80`؛ `routes/api.php:97`؛ OpenAPI العملية.
- **الأثر/الإصلاح/الالتفاف:** يجب تحديث قائمة المهام بعد 404؛ أضف response schema. يعالج العميل 404 ويحدث القائمة حتى إصلاح الوثيقة.

## BE-006 — تغيير/استرداد كلمة مرور مستخدمي التطبيق غير متاح

- **الخطورة/الحالة/الميزة/المرحلة:** Medium؛ Confirmed؛ Account؛ M7؛ **Non-blocking لمراحل M0–M6**.
- **Endpoint:** لا يوجد مسار mobile change/forgot/reset password؛ `/api/admin/me/password` خاص بالإدارة.
- **المتوقع/الفعلي:** يحتاج التطبيق مسارات موثقة لكل دور؛ `routes/api.php:38-112` لا يتضمنها و`docs/TODO.md` يضع recovery ضمن غير المنجز.
- **المصدر:** `../backend/routes/api.php:38-112,149`؛ `docs/TODO.md`.
- **الأثر/الإصلاح/الالتفاف:** لا تعرض إجراء غير عامل. أضف flow آمن بمزود mail/SMS، رموز منتهية، limit، واختبارات؛ إلى حينه أخفِ الميزة بدل استخدام admin API.

## BE-007 — حذف الحساب غير متاح

- **الخطورة/الحالة/الميزة/المرحلة:** High؛ Confirmed؛ Account deletion؛ M7/M8؛ **Blocking للإصدار** بحسب متطلبات المنتج المذكورة.
- **Endpoint:** لا يوجد `DELETE /api/student/account` أو `DELETE /api/patient/account` (الأسماء مقترحة فقط).
- **المتوقع/الفعلي:** مسار موثق وموثوق للحذف/الإغلاق؛ `routes/api.php:38-112` وOpenAPI يخلو منه.
- **المصدر:** `../backend/routes/api.php:38-112`؛ OpenAPI؛ `MOBILE_APPS_PROMPT.md` قسم Account deletion.
- **الأثر/الإصلاح/الالتفاف:** لا يمكن إتمام تدفق حذف الحساب. صمّم سياسة احتفاظ للسجلات الطبية والحجوزات قبل API واختبارات. التفاف آمن: feature flag معطل حتى اعتماد المسار؛ لا تستعمل حذف admin.

## BE-008 — تمت مزامنة نسخ Flutter المحلية من ملاحظات API والحجز في M0-B

- **الخطورة/الحالة/الميزة/المرحلة:** Medium؛ Resolved documentation sync في M0-B؛ كل الميزات؛ **Non-blocking**.
- **Endpoint:** وثائق مشتركة تؤثر `GET /api/app/v1/academic-years`، التفعيل والحجوزات.
- **المتوقع/الفعلي:** كانت النسختان قديمتين. راجعت الفروق ثم نسخت المصدر الأحدث إلى Flutter: السنة الأكاديمية، `platform`، قاعدة `all_templates`، إلغاء الحجز المقبول، وعربية الأخطاء، إضافةً إلى قسم admin في `FLUTTER_NOTES.md`. لم تكن هناك إضافات Flutter محلية خاصة في النسختين السابقين.
- **المصدر:** فرق النصين المحليين مع `../backend/docs/FLUTTER_NOTES.md` و`booking_rules.md`؛ `../backend/config/booking.php:21`؛ `app/Services/Booking/CourseProgressService.php:32-66`.
- **التحقق:** SHA-256 المتطابق بعد النسخ: `FLUTTER_NOTES.md` = `253fff36a43bac63c4cde7e55a8226c665e6c682afef2c46482658eaa1650896`؛ `booking_rules.md` = `48958d83a5859ca020c5cd9b3673cf5c03cd638826d493db1c28a5eb73fad7fd`؛ `card_qr_format.md` = `36c18d911b8338c9129ef04b161836f5edb300833d74468d33e60a9565fcb3c3`؛ `openapi.json` = `46c64c8dde027f459c678834d0d0eaaa5f59b4c030a6c674accefb54a2a3d607`. المصدر: نسخ Laravel المحلية بتاريخ 2026-11-29؛ لم يتغير Laravel أو OpenAPI.

## BE-009 — نوع `revoked_tokens` خاطئ في `logout-all` بعقد OpenAPI

- **الخطورة/الحالة/الميزة/المرحلة:** Medium؛ Documentation-only؛ session/logout؛ M0-D/M1/M5؛ **Non-blocking** إذا قُرئ النوع الصحيح.
- **Endpoint:** `POST /api/student/logout-all` و`POST /api/patient/logout-all`.
- **المتوقع/الفعلي:** المصدر يعيد عدد الصفوف المحذوفة من `tokens()->delete()`، وهو integer؛ OpenAPI يصف `revoked_tokens` بأنه string في العمليتين. `logout` المفرد موصوف integer.
- **المصدر:** `../backend/app/Http/Controllers/Api/Auth/SessionController.php:23-27`؛ `../backend/docs/openapi.json` العمليتان.
- **الأثر/الإصلاح/الالتفاف:** DTO يولد من العقد قد يفشل عند الإلغاء لجميع الأجهزة. صحح schema إلى integer وأضف اختبار contract لنوع الاستجابة؛ يقرأ Flutter العدد كـ integer بعد مراجعة العقد، أو يتجاهله إذا كان لا يحتاجه.

## إضافة مراجعة M0-A — مخططات استجابة OpenAPI (2026-11-30)

العناصر BE-010 إلى BE-018 **اختلافات عقد مؤكدة من مقارنة JSON بمصدر Laravel، وليست إخفاقات runtime مُعادة**. لم يُعدل OpenAPI أو Laravel. `array`/`object` في المصدر مؤكدة من بنية القيمة المعادة؛ حقول التاريخ nullable تحتاج تثبيتًا أدق عند تصحيح المخطط.

### BE-010 — قائمة حجوزات المريض موصوفة `data:string`

- **الخطورة/الحالة/الميزة/المرحلة:** High؛ Confirmed contract mismatch؛ حجوزات المريض؛ M6؛ **Blocking لنماذج M6 المولدة من العقد**.
- **Endpoint:** `GET /api/app/v1/patient/bookings`.
- **المتوقع/الفعلي:** OpenAPI يصف `data` بـ `string`؛ Laravel يعيد `data` قائمة سجلات حجز مرقمة و`meta`، وكل عنصر من `BookingPresenter::forPatient` كائن حقول الحجز والطبيب.
- **المصدر:** `../backend/app/Services/Booking/BookingPresenter.php:21-34,47-61,111-126`؛ `app/Support/Pagination.php:28-45`؛ `docs/openapi.json` العملية.
- **الأثر/الإصلاح/الالتفاف:** DTO بقراءة string سيفشل. صحح `data: array<PatientBooking>` مع حقول/nullable وmeta واختبار عقد. الالتفاف الآمن مؤقتًا: DTO يدوي مبني على المصدر بعد التحقق في M6؛ لا تعتمد نوع OpenAPI الحالي.

### BE-011 — الحالات الطبية موصوفة `data:string`

- **الخطورة/الحالة/الميزة/المرحلة:** Medium؛ Confirmed contract mismatch؛ الملف الطبي؛ M5؛ **Blocking لنموذج M5 المولد من العقد**.
- **Endpoint:** `GET /api/app/v1/patient/medical-conditions`.
- **المتوقع/الفعلي:** OpenAPI يصف `data:string`؛ Laravel يعيد `data: [{id:int,name:string}]`.
- **المصدر:** `../backend/app/Services/Patient/PatientProfileService.php:11-14`؛ `docs/openapi.json` العملية.
- **الأثر/الإصلاح/الالتفاف:** تحويل القائمة سيفشل. صحح schema إلى array of objects واختبر الاستجابة. الالتفاف: DTO يدوي للحقول المثبتة إلى حين تصحيح العقد.

### BE-012 — أنواع مرشحات المرضى خاطئة أو غير محددة

- **الخطورة/الحالة/الميزة/المرحلة:** Medium؛ Confirmed contract mismatch مع نقص توثيق؛ تصفح الأطباء؛ M5؛ **Blocking لنموذج المرشحات المولد من العقد**.
- **Endpoint:** `GET /api/app/v1/patient/filters`.
- **المتوقع/الفعلي:** المصدر يعيد `cities: string[]`, `universities: {id:int,name:string,city:string}[]`, `treatments: string[]`. OpenAPI يضع `cities: array` بعناصر `{}` غير محددة، `universities:string`، و`treatments:object`.
- **المصدر:** `../backend/app/Services/Patient/DoctorDirectoryService.php:75-86`؛ `docs/openapi.json` العملية.
- **الأثر/الإصلاح/الالتفاف:** المرشحات قد تُفك بنوع خاطئ. صحح الأنواع والعناصر وأضف اختبار عقد؛ DTO يدوي مؤقتًا.

### BE-013 — مهام تفاصيل الطبيب موصوفة كمصفوفات متداخلة

- **الخطورة/الحالة/الميزة/المرحلة:** Medium؛ Confirmed contract mismatch؛ تفاصيل الطبيب؛ M5؛ **Blocking لنموذج التفاصيل المولد من العقد**.
- **Endpoint:** `GET /api/app/v1/patient/doctors/{student}`.
- **المتوقع/الفعلي:** OpenAPI يصف `tasks: array<array<unspecified>>`؛ المصدر يعيد `tasks: array<object>` بحقول `id`, `task_name`, `description`, `seats_remaining:int`, و`images:[{id,url}]` في التفاصيل.
- **المصدر:** `../backend/app/Services/Patient/DoctorDirectoryService.php:145-163,200-220`؛ `docs/openapi.json` العملية.
- **الأثر/الإصلاح/الالتفاف:** التفاصيل والصور لا يمكن نمذجتها من العقد. صحح items والحقول والـ nullable؛ DTO يدوي مؤقتًا.

### BE-014 — تفاصيل الرصيد واختيار المقرر موصوفان كمصفوفة فارغة النوع

- **الخطورة/الحالة/الميزة/المرحلة:** High؛ Confirmed contract mismatch؛ أرصدة/مقررات الطالب؛ M2؛ **Blocking لنماذج M2 المولدة من العقد**.
- **Endpoint:** `GET /api/app/v1/subscriptions/{subscription}` و`POST /api/app/v1/subscriptions/{subscription}/course`.
- **المتوقع/الفعلي:** نجاح العمليتين في OpenAPI هو `array` مع `items:{}`؛ Laravel يعيد كائن `summary` زائد `tasks` و`available_templates`، وتعيد عملية الاختيار الكائن نفسه.
- **المصدر:** `../backend/app/Services/App/StudentCreditService.php:68-105,108-174`؛ `App/SubscriptionController.php:23-32`؛ `docs/openapi.json` العمليتان.
- **الأثر/الإصلاح/الالتفاف:** لا يمكن بناء DTO آمن من المخطط الحالي. صحح كائن SubscriptionDetail وTask وTemplate، واختبر كلا الردين. DTO يدوي مؤقتًا بعد تحقق التنفيذ في M2.

### BE-015 — ردود انتقالات حجز الطالب موصوفة كمصفوفات

- **الخطورة/الحالة/الميزة/المرحلة:** High؛ Confirmed contract mismatch؛ حجوزات الطالب؛ M4؛ **Blocking لنماذج M4 المولدة من العقد**.
- **Endpoint:** `POST /api/app/v1/bookings/{booking}/accept`, `/reject`, `/cancel`, `/complete`.
- **المتوقع/الفعلي:** OpenAPI يصف نجاح الأربع `array` مع `items:{}`؛ Controllers تعيد كائن `BookingPresenter::forStudent` يحوي status وtask وpatient وحقول الحالة/الوقت.
- **المصدر:** `../backend/app/Http/Controllers/Api/App/BookingController.php:25-46`؛ `app/Services/Booking/BookingPresenter.php:93-126,129-132`؛ `docs/openapi.json` العمليات.
- **الأثر/الإصلاح/الالتفاف:** حالة الشاشة بعد الإجراء قد لا تُفك. صحح shared StudentBooking schema للانتقالات واختبر الحالات؛ DTO يدوي مؤقتًا مع تحديث القائمة بعد 409.

### BE-016 — تفاصيل حجز المريض موصوفة كمصفوفة

- **الخطورة/الحالة/الميزة/المرحلة:** Medium؛ Confirmed contract mismatch؛ تفاصيل الحجز؛ M6؛ **Blocking لنموذج التفاصيل المولد من العقد**.
- **Endpoint:** `GET /api/app/v1/patient/bookings/{booking}`.
- **المتوقع/الفعلي:** OpenAPI يصف `array` مع `items:{}`؛ Laravel يعيد كائن `BookingPresenter::forPatient`.
- **المصدر:** `../backend/app/Http/Controllers/Api/App/Patient/BookingController.php:25-30`؛ `app/Services/Booking/BookingPresenter.php:47-61,111-126`؛ `docs/openapi.json` العملية.
- **الأثر/الإصلاح/الالتفاف:** DTO خاطئ. صحح PatientBooking schema نفسها المستخدمة في BE-010 واختبر الرد؛ DTO يدوي مؤقتًا.

### BE-017 — رد رفع وثيقة التوثيق موصوف كمصفوفة

- **الخطورة/الحالة/الميزة/المرحلة:** Medium؛ Confirmed contract mismatch؛ توثيق الطالب؛ M1؛ **Blocking لنموذج الرفع المولد من العقد**.
- **Endpoint:** `POST /api/app/v1/verification`.
- **المتوقع/الفعلي:** OpenAPI يصف `array` مع `items:{}`؛ Laravel يعيد كائن status بحقول `eligibility_status`, `rejection_reason`, `can_submit`, `requests[]` ويضيف `request_id:int`.
- **المصدر:** `../backend/app/Services/App/StudentVerificationService.php:53,64-80`؛ `App/VerificationController.php:19-36`؛ `docs/openapi.json` العملية.
- **الأثر/الإصلاح/الالتفاف:** لا يمكن قراءة نجاح الرفع بعقده الحالي. صحح VerificationSubmission schema واختبر 201؛ DTO يدوي مؤقتًا من المصدر.

### BE-018 — `seats_remaining` بلا نوع في بعض ردود المهمة

- **الخطورة/الحالة/الميزة/المرحلة:** Low؛ Documentation-only incomplete schema؛ المهام؛ M3؛ **Non-blocking** مع النوع اليدوي.
- **Endpoint:** `PATCH /api/app/v1/tasks/{task}`, `POST /api/app/v1/tasks/{task}/images`, `DELETE /api/app/v1/tasks/{task}/images/{image}`.
- **المتوقع/الفعلي:** `seats_remaining` في OpenAPI هو `{}` بلا `type` للعمليات الثلاث؛ Laravel يبنيه عددًا صحيحًا غير سالب بواسطة `max(0, ...)`. استجابة إنشاء المهمة تصفه `integer` بالفعل.
- **المصدر:** `../backend/app/Services/App/StudentCreditService.php:137-153`؛ `StudentTaskService.php:222-230`؛ `docs/openapi.json` العمليات.
- **الأثر/الإصلاح/الالتفاف:** التحقق/التوليد يفقد دقة النوع. أضف `type: integer`, `minimum: 0` واختبار عقد؛ يقبله Flutter كـ integer مؤقتًا.

## مراجعة M0-C — دون تعديل backend (2026-11-30)

- أُعيد فحص `routes/api.php` مع `ActivationController.php`, `ApiException.php`, و`bootstrap/app.php`. `device_id` مطلوب `string|max:191` في التفعيل؛ UUID v4 المحلي مناسب دون تغيير العقد. الجسم الخطأ `{code,message,field?,errors?,retry_after?}` وأحيانًا `Retry-After` ثوانٍ؛ طبقة العميل تحتفظ بالرمز الأصلي والحقول المهيكلة.
- **BE-004** (423 التفعيل) و**BE-005** (404 إنشاء الحجز) و**BE-009** (`revoked_tokens`) تبقى مفتوحة؛ عالج `ApiErrorMapper` 423 و404 عمومًا دون الادعاء بتصحيح OpenAPI. فجوات BE-010–BE-018 باقية لميزات مراحلها، ولم تُنشأ DTO اعتمادًا على مخططها الناقص.
- لم تظهر فجوة backend مؤكدة جديدة في نطاق M0-C. لم يُعدل Laravel أو `docs/openapi.json`، ولم يُجر اختبار runtime أمام الخادم أو contract checker تنفيذي شامل.

## مراجعة عقد الجلسة في M0-D (2026-11-30)

قورنت `GET /student/me`, `GET /patient/me`, `POST /student/logout`, `POST /patient/logout` ونسختا `logout-all` مع `routes/api.php`, `MeController.php`, `SessionController.php` و`docs/openapi.json`. كل مسار `/me` يعيد كائنًا فيه `id:int`، والخروج الفردي يعيد `logged_out:boolean` و`revoked_tokens:integer`. لا توجد فجوة backend جديدة تمنع M0-D، ولا endpoint لتجديد token. تبقى **BE-009** مفتوحة فقط لخروج جميع الأجهزة: يوثق OpenAPI `revoked_tokens:string` بينما Laravel يعيد عددًا صحيحًا؛ لا يعتمد تنفيذ الخروج الفردي على هذا الحقل. لم يُعدل Laravel أو OpenAPI ولم يُجر اختبار backend runtime.
