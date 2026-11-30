# وِصال — تقرير المرحلة M0-A: تدقيق المشروع والتخطيط

**الحالة: PARTIAL** — أُنجز التدقيق الساكن والتخطيط والوثائق. تمنع فجوات SDK/تصميم/BRD والجامعات العامة الانتقال السلس إلى التنفيذ؛ لم تبدأ M0-B. التاريخ: 2026-11-30 (Asia/Damascus).

> **مراجعة تصحيحية بتاريخ 2026-11-30 — FVM ومخططات الاستجابة:** نتيجة SDK في التدقيق الأصلي تخص النسخة العالمية فقط. توجد نسخة FVM متوافقة مثبتة، لكن لا يوجد pin للمشروع؛ لذا يُستبدل وصف «SDK المشروع غير متوافق» بوصف «SDK المشروع غير محدد بعد». لا تغييرات تنفيذية في هذه المراجعة. التفاصيل في القسم 11، وهو المرجع الأحدث عند تعارضه مع نص التدقيق الأصلي أدناه.

## 1. النطاق والعمل المنجز

قراءة `MOBILE_APPS_PROMPT.md` كاملًا، OpenAPI الحالي ونسخته في Laravel، الوثائق المتاحة، مصدر Laravel واختباراته ذات الصلة، وهياكل Flutter والمنصات. أُنشئت ملفات التخطيط والجرد وطلبات backend أدناه. التعليمات الأحدث لـ M0-A قيّدت الصلاحيات: وثائق Flutter فقط، Laravel للقراءة، Figma بقراءة واحدة إضافية، ولا Git/dependencies/migrations/server. اتُبعت هذه القيود بدل التعليمات الأقدم المتعارضة داخل `MOBILE_APPS_PROMPT.md`.

## 2. جاهزية البيئة

| الفحص | النتيجة الفعلية |
|---|---|
| `flutter doctor -v` | Flutter stable 3.24.0، Dart 3.5.0؛ تحذير واحد: حالة تراخيص Android غير معروفة. Xcode 26.6 وCocoaPods 1.17.0 متاحان. |
| `flutter --version`, `dart --version` | Flutter 3.24.0، Dart 3.5.0. |
| `php --version`, `composer --version` | PHP 8.5.9، Composer 2.10.2. |
| `flutter devices` | Android emulator `emulator-5554` (Android 16)، macOS، Mac Designed for iPad، Chrome؛ خطأ تصفح iPhone لاسلكي code -27. |
| `flutter emulators` | iOS Simulator، Medium Phone، Pixel 9 Pro XL 2. |
| `xcrun simctl list devices available` | أجهزة iOS 18.6 و26.5 متاحة، كلها Shutdown. داخل العزل فشل الاتصال بـ CoreSimulatorService؛ نجح الفحص خارجه. |

فشلت أوامر Flutter العالمية أولًا داخل العزل عند قفل SDK (`.../flutter/bin/cache/lockfile`) ثم نجحت خارجه. **استنتاج التدقيق الأصلي للنسخة العالمية فقط:** `pubspec.yaml:22` يشترط `sdk: ^3.11.3` بينما Dart على PATH هو 3.5.0. صححت مراجعة FVM أدناه تصنيف هذا العائق: نسخة متوافقة مثبتة محليًا، لكن المشروع غير مثبت عليها بعد. لم تُثبت أو تُحدث حزم.

## 3. تقييم Flutter

المشروع scaffold افتراضي: `lib/main.dart` عداد `Flutter Demo` و`test/widget_test.dart` اختبار العداد فقط. الاعتماديات الحالية `flutter`, `cupertino_icons`, `flutter_test`, `flutter_lints`؛ لا Dio/Bloc/router/storage/l10n/fonts. `pubspec.yaml` لا يعلن أصول Tajawal أو IBM Plex Mono، و`design/screens/student/` و`design/screens/patient/` فارغان. Android applicationId الحالي `com.example.dental_app`، واسم التطبيق ما زال placeholder. لا Git في مجلد Flutter؛ لم تُنشأ `.git` وفق التفويض.

## 4. تدقيق Laravel بحسب الميزة (قراءة مصدر فقط)

| مجموعة | نتيجة المصدر | مرجع رئيسي/اختبارات موجودة |
|---|---|---|
| مصادقة/تسجيل الطالب | موجودة؛ `university_id` وسنة نشطة مطلوبان، token عند التسجيل/الدخول | `routes/api.php:38-47`; `Student/AuthController.php:14-35`; `StudentAuthService.php:15-60`; `AppAuthTest.php` |
| مصادقة/تسجيل المريض | موجودة؛ age/gender/city مطلوبة، الملف الطبي يستكمل لاحقًا | `routes/api.php:103-112`; `Patient/AuthController.php:14-40`; `PatientAuthService.php:15-39`; `AppAuthTest.php` |
| جامعات/سنوات عامة | سنوات أكاديمية عامة موجودة؛ جامعات عامة مفقودة BE-001 | `routes/api.php:52,153-155`; `App/AcademicYearController.php:11-13`; `AcademicYearsTest.php` |
| استعادة الجلسة والخروج | `/me`, `/logout`, `/logout-all` للدورين؛ مدة توكن التطبيق 30 يومًا، بلا refresh | `routes/api.php:42-45,107-110`; `MeController.php:13-21`; `SessionController.php:13-27`; `TokenIssuer.php:17-23`; `SessionTest.php` |
| توثيق الطالب | عرض حالة ورفع مستند؛ منع الخدمات بوسيط `student.verified` | `routes/api.php:58-63`; `App/VerificationController.php:14-36`; `StudentVerificationService.php:22-64`; `StudentVerificationUploadTest.php` |
| تفعيل البطاقة/الجهاز | QR/manual، `device_id`، `platform` اختياري، 423/429؛ المعرّف soft signal | `routes/api.php:60`; `App/ActivationController.php:18-45`; `CardActivationService.php:48-172`; `CardActivationTest.php` |
| الأرصدة/الاشتراكات/المقررات | القوائم والاختيار متاحة؛ اختيار المقرر مرة، اكتمال `all_templates` افتراضيًا بحسب backend الأحدث | `routes/api.php:64-67`; `StudentCreditService.php:20-178`; `CourseProgressService.php:32-66`; `StudentCreditsTest.php`, `CourseCompletionTest.php` |
| المهام والصور | إنشاء/تعديل/حذف وصور، قيود النوع والحجم والعدد وملكية السجلات | `routes/api.php:69-73`; `App/TaskController.php:13-65`; `StudentTaskService.php:33-213`; `StudentTasksTest.php` |
| حجوزات الطالب | قائمة مرقمة وaccept/reject/cancel/complete؛ transitions في service | `routes/api.php:76-80`; `App/BookingController.php:18-46`; `BookingService.php:159-300`; `BookingTransitionsTest.php` |
| الملف الطبي للمريض | قائمة الحالات، GET/PUT profile، `condition_ids` يجب أن يكون حاضرًا | `routes/api.php:88-90`; `Patient/ProfileController.php:13-37`; `PatientProfileService.php:11-63`; `PatientProfileTest.php` |
| تصفح الأطباء | filters/list/detail مع q وpagination؛ الطبيب بلا مهام قابلة للحجز مخفي | `routes/api.php:92-94`; `Patient/DoctorController.php:14-34`; `DoctorDirectoryService.php:32-220`; `PatientDirectoryTest.php` |
| حجوزات المريض/البلاغ | create/list/show/cancel/report، idempotency اختياري في backend، 48h pending، 3 إلغاءات شهرية | `routes/api.php:96-100`; `Patient/BookingController.php:18-63`; `BookingService.php:46-220`; `BookingCreateTest.php`, `CancellationLimitTest.php` |
| إشعارات/device tokens | لا mobile endpoints؛ أحداث backend وحدها لا تكفي | `routes/api.php:38-112`; `docs/TODO.md`; BE-002 |
| تغيير/استرداد كلمة المرور | لا endpoints للجوال؛ admin password route منفصل | `routes/api.php:38-112,149`; BE-006 |
| حذف الحساب | لا endpoint للجوال | `routes/api.php:38-112`; BE-007 |

فُحصت أيضًا `app/Http/Middleware` (الحراسة، idempotency، المعدل، JSON/HTTPS)، وتعريفات الحالات والعلاقات والحقول في Models ذات الصلة، ومفاتيح/علاقات migrations للحسابات والمهام والحجوزات، ومواضع بيانات `DatabaseSeeder.php`، وأسماء اختبارات السلوك في ملفات Feature/Security ذات الصلة؛ لم تُشغّل اختبارات Laravel أو تُفتح قاعدة بيانات. أظهر الجرد 31 Controller، 40 Service، 27 Model، 29 migration، 65 ملف اختبار PHP. هذه أعداد ملفات وقراءة مصدر لا شهادة تغطية. استعلام `rg` واحد أشار خطأً إلى `app/Models/PersonalAccessToken.php` غير الموجود (رمز خروج 2)؛ التطبيق يستخدم `Laravel\Sanctum\PersonalAccessToken` في `SessionController.php:7`، ولم يؤثر ذلك على الجرد.

## 5. العقد وعمليات API

OpenAPI 3.1.2 في Flutter وLaravel متطابقان SHA-256 (`46c64c8d...d607`). 39 عملية جوال في العقد تطابق method/path في `routes/api.php:38-112`. `docs/api_inventory.md` يسجل **كل عملية**: method/path، guard، الحقول وأنواعها وrequired، حقول الاستجابة المتداخلة، HTTP statuses، source line، operationId والمرحلة؛ ويضيف القيود وجدول أكواد الأخطاء لكل عملية من القراءة الساكنة. `docs/hoppscotch_collection.json` الحالية تضم مجلدات Auth/Student app/Patient app/Bookings/Sessions؛ فُحصت بنية المجموعة فقط، ولم تُشغّل طلباتها أو نصوصها.

فروق العقد المؤكدة: BE-003 (`q` للحجوزات متجاهل)، BE-004 (423 للتفعيل غير مسرد)، BE-005 (404 لإنشاء الحجز غير مسرد)، BE-009 (`revoked_tokens` string في logout-all بدل integer في المصدر). غياب الجامعات العامة BE-001 مؤكد في العقد والمصدر. 401/404/423/429 وأكوادها العربية محفوظة في الجرد. لا يوجد دليل runtime جديد؛ أُكدت النتائج من قراءة المصدر/العقد فقط.

## 6. Figma والتصميم

تأكد سابقًا نجاح `whoami` بخطة Starter ومقعد Full، وأن العقدة `2:73` صفحة `📱 الطالب · Student`. من metadata السابقة ظهرت شاشات الطالب 01 login، 02 register، 03 الوثيقة مرفوعة، 04 home pending، 05 tasks locked، 11 verification pending، 12 home verified، 45 verification verified؛ IDs في `docs/figma_inventory.md`. في M0-A استُدعيت `create_session` مرة، ثم **استُهلك طلب قراءة واحد**: `get_metadata` دون node ID. فشل بسبب حد Figma MCP ولم يُعد؛ لذلك اسم/ID صفحة المريض غير متحققين. نص الخطأ وصف View/Professional، وهو يخالف نتيجة whoami السابقة؛ لا نستنتج تغيير الخطة. لا screenshots أو design context. `docs/design_inventory.md` يميز الإطارات المتحققة عن الشاشات المستنتجة من العقد، ولا يختلق شكلًا بصريًا.

لا PNG في المجلدين. `docs/design_tokens.md` متاح لكنه يمزج tokens مع سياق admin web CSS؛ الألوان المرجعية `#315778`, `#DD4728`, `#0B2239` والخطان Tajawal/IBM Plex Mono. `BRD-mvp.pdf` غير موجود في المسارين؛ `../dental-platform/docs/PRD-silah.pdf` (20 صفحة) يخص لوحة الإدارة وهو مرجع تاريخي فقط. المطلوب في `docs/frames_needed.md`.

## 7. المعمارية والقرارات المهمة

الخطة في `docs/architecture_plan.md`: feature-first Clean Architecture، Cubit افتراضيًا وBloc للأحداث التي تحتاج ترتيبًا، Dio وget_it scopes وgo_router و`fpdart Either<Failure,T>` وsecure storage، DTO منفصل عن entity، عربية RTL وl10n. بالنسبة لمطور يعرف Cubit/Dio: Cubit يحتفظ بحالة الشاشة؛ use case يضع قرار العمل خارج Cubit؛ repository يعطي domain عقدًا بلا Dio؛ data source وDTO يعالجان JSON؛ `Either` يحول الخطأ المتوقع إلى قيمة بدل `try/catch` متكرر. `get_it` scope يشبه تسجيل dependencies مؤقتة لدور واحد ثم إتلافها، وrouter/RoleGuard يمنعان توكن دور من عبور مسار الدور الآخر.

الأمان: تخزين `{role,token}` المشفر، `device_id` لكل تثبيت منفصل عن الحساب، إلغاء الطلبات عند الخروج وجيل جلسة يمنع استجابات قديمة، تنظيف cache خاص، لا تسجيل رموز أو بيانات طبية، إعادة GET الحذرة فقط، مفتاح Idempotency ثابت لمحاولة الحجز، وعدم إعادة تفعيل البطاقة تلقائيًا. الواجهة تحتفظ بكود الخطأ ورسالة الخادم العربية. release HTTPS فقط؛ لا analytics/crash SDK الآن. لا استخدام admin endpoint أو بيانات hardcoded لسد BE-001.

## 8. الملفات المنشأة/المعدلة

أُنشئت فقط: `AGENTS.md`, `docs/architecture_plan.md`, `docs/api_inventory.md`, `docs/design_inventory.md`, `docs/figma_inventory.md`, `docs/frames_needed.md`, `docs/backend_requests.md`, `docs/design_questions.md`, `docs/assumptions.md`, `docs/phase_status.md`, `docs/reports/M0-A.md`. لم تُعدل الملفات الأصلية. نسخة Flutter من `FLUTTER_NOTES.md` و`booking_rules.md` أقدم من Laravel؛ BE-008 يسجل ذلك دون استبدالهما.

## 9. الأوامر والفحوص والاختبارات

نُفذت أوامر القراءة: `pwd`, `rg --files`, `rg -n`, `ls`, `find`, `cat`, `nl`, `diff`, `cmp`, `shasum -a 256`، وقراءة JSON/PDF باستخدام Python (`json`, `pypdf`). نُفذت أوامر البيئة الثمانية المحددة أعلاه؛ الإخفاق الأول داخل العزل والنتيجة النهائية موثقان في القسم 2. تحقق JSON parsing وSHA للمواصفة ومطابقة 39 method/path وجرد 9 معرفات BE فريدة ووجود ملفات التوثيق المطلوبة. لم تُنفذ `flutter test`, `flutter analyze`, `dart format`, `php artisan test`, contract check التنفيذي أو اختبارات تكامل؛ توافق Dart الحالي يمنع الاعتماد على نتيجة Flutter، وM0-A لا يجيز تشغيل خادم/قاعدة. لا توجد اختبارات فاشلة مُدعاة؛ اختبارات التطبيق والخادم **غير منفذة**.

## 10. العوائق والافتراضات ومعايير القبول

- **عوائق التدقيق الأصلي (أعيد تصنيف SDK في المراجعة):** Dart العالمي 3.5.0 مقابل `^3.11.3`؛ BE-001 لتسجيل الطالب؛ غياب `BRD-mvp.pdf` وPNG؛ فشل طلب Figma الوحيد يمنع تأكيد صفحة المريض؛ Android license تحذير. BE-007 مانع محتمل للإصدار حسب المتطلبات. تفصيل الافتراضات في `docs/assumptions.md` والأسئلة في `docs/design_questions.md`.
- **معيار M0-A المحقق:** جرد كل عمليات العقد الـ39 ومراجع المسارات، تسجيل issues ذات IDs، خطة معمارية، سير عمل دائم، تقرير عربي، توثيق فحص البيئة وFigma، وعدم تعديل Laravel أو التطبيق.
- **معيار لم يتحقق:** جرد بصري كامل للطالب/المريض وقراءة BRD؛ تحقق runtime للـ API والتطبيق؛ جاهزية SDK للتطوير. لذلك الحالة PARTIAL وليست PASS.

**المرحلة الموصى بها التالية بعد موافقة صريحة:** M0-B، بدءًا بقرار توافق Flutter/Dart، ثم Git/dependencies/skeleton/theme/fonts/l10n ضمن نطاقها؛ لا تبدأ شاشة تفصيلية قبل المرجع المعتمد ولا تسجيل الطالب الكامل قبل BE-001. **توقف هنا.** لم تُعدل أي ملفات مصدر Laravel.

## 11. مراجعة FVM ومخططات OpenAPI — التصنيف الأحدث

### نتيجة FVM

| البند | النتيجة |
|---|---|
| FVM | `command -v fvm` → `/opt/homebrew/bin/fvm`؛ `fvm --version` → **4.1.0**. |
| إعداد المشروع | لا `.fvmrc` ولا `.fvm/fvm_config.json` ولا `.fvm/flutter_sdk` symlink ولا `.vscode/settings.json`. `fvm doctor`: `Config Present: No`, `Pinned Version: None`. |
| قائمة المثبت | `fvm list` خارج العزل: Flutter **3.41.5/Dart 3.11.3** وFlutter 3.24.0/Dart 3.5.0. فشل أولًا داخل العزل عند جلب فهرس releases، ثم نجح خارج العزل؛ لم يُثبت شيئًا. تحقق مباشر من binary Dart في cache أظهر 3.11.3. |
| SDK العالمي | PATH يشير إلى `/Users/wonder/development/flutter`: Flutter 3.24.0/Dart 3.5.0، غير متوافق مع `^3.11.3`. |
| SDK المشروع | **غير محدد**: لا pin محلي. تشير إعدادات `.idea` إلى Flutter 3.41.5 مباشرة، لكن ذلك لا يثبت اختيار FVM CLI. يوجد مسار Dart قديم من مشروع آخر في `.idea/libraries/Dart_SDK.xml`. لم يُغيّر أي إعداد IDE. |
| توافق المرشح | Flutter 3.41.5 المثبت يتضمن Dart 3.11.3، ويطابق `pubspec.yaml` (`^3.11.3`). هذا توافق **النسخة المرشحة**، وليس نتيجة `fvm flutter` للمشروع. |

لم تُشغّل أوامر proxy `fvm flutter --version`, `fvm dart --version`, `fvm flutter doctor -v`, `fvm flutter devices`, `fvm flutter emulators`، لأن شرطها في طلب المراجعة هو وجود SDK **مُعد للمشروع** ومثبت؛ التثبيت موجود لكن اختيار المشروع مفقود. تشغيل proxy قبل pin قد يختار نسخة أخرى أو يسقط إلى global، وهو مخالف لقاعدة عدم fallback الصامت. لا يوجد سبب لتنزيل SDK: النسخة المتوافقة موجودة. الخطوة الأولى المقترحة في M0-B بعد الموافقة: تثبيت 3.41.5 في `.fvmrc` مع حفظ إعدادات IDE، ثم إعادة أوامر proxy للتحقق الفعلي.

### مراجعة مخططات الردود

أضيفت BE-010 إلى BE-018 إلى `docs/backend_requests.md` بعد مقارنة OpenAPI بمصدر Laravel. الفروق **مؤكدة على مستوى العقد والمصدر**، دون اختبار HTTP حي:

| IDs | الخلل المؤكد |
|---|---|
| BE-010/011 | `data:string` لقائمة حجوزات المريض والحالات الطبية، بينما المصدر يعيد قائمتين. |
| BE-012 | مرشحات المرضى: `universities:string` و`treatments:object` بدل قوائم، وitems للمدن غير محددة. |
| BE-013 | `tasks` في تفاصيل الطبيب مصفوفة مصفوفات في العقد، وهي قائمة كائنات مع صور في المصدر. |
| BE-014 | تفاصيل الاشتراك ونتيجة اختيار المقرر موصوفتان `array` غير محددة، وهما كائن واحد في المصدر. |
| BE-015/016 | انتقالات حجز الطالب وتفاصيل حجز المريض موصوفة `array` غير محددة، وهي كائنات حجز. |
| BE-017 | رفع وثيقة التوثيق موصوف `array`، ويعيد كائن status زائد `request_id`. |
| BE-018 | نوع `seats_remaining` غير محدد في ثلاث عمليات مهمة، والمصدر يعيده integer غير سالب. |

### العوائق بعد التصحيح

- **M0-B:** غياب pin صريح لـ FVM هو خطوة أولى لازمة قبل أوامر Flutter/Dart. توافق SDK المرشح متحقق؛ لا يلزم تثبيت نسخة جديدة. Android license تحذير لتنفيذ Android لاحقًا، وليس مانعًا لإعداد الهيكل. مواءمة Cursor مع FVM مطلوبة مع حفظ إعداداته الحالية.
- **خاصة بميزات:** BE-001 يمنع تسجيل طالب كامل بلا بيانات جامعات عامة. BE-010–017 تمنع الاعتماد على DTO مولد مباشرة من المخططات في M1/M2/M4/M5/M6، مع إمكانية DTO يدوي مؤقت موثق من المصدر بعد فحوص تلك المراحل. BE-002/006 تؤثر M7.
- **التنفيذ البصري:** PNG و`BRD-mvp.pdf` مفقودان، وصفحة المريض غير متحققة بسبب حد Figma؛ تمنع مطابقة شاشات مفصلة، وخاصة M0-E وما بعدها.
- **الإصدار:** BE-007 حذف الحساب غير مدعوم؛ قرار backend/احتفاظ بيانات مطلوب قبل الإصدار. قيود الأمان والإطلاق الأخرى في خطة M8.

**هل يمكن بدء M0-B؟** نعم **بعد الموافقة الصريحة**، لأن SDK متوافقًا مثبتًا؛ يبدأ M0-B بإنشاء/حفظ pin للمشروع والتحقق بأوامر FVM قبل dependencies أو build. لم تبدأ M0-B في هذه المراجعة.

**ملفات هذه المراجعة فقط:** `AGENTS.md`, `docs/reports/M0-A.md`, `docs/phase_status.md`, `docs/assumptions.md`, `docs/architecture_plan.md`, `docs/backend_requests.md`. لا تغييرات في `pubspec.yaml`, `.fvmrc`, IDE، Laravel، OpenAPI أو شيفرة التطبيق؛ لا `pub get` ولا اختبارات تنفيذية. الأوامر الجديدة: `command -v fvm`, `fvm --version`, `fvm list` (إخفاق داخل العزل ثم نجاح خارجه), `fvm doctor`, `fvm config`, فحص وجود ملفات FVM/IDE، قراءة قيد SDK، قراءة binary Dart للنسخة المثبتة، واستعلامات قراءة JSON/مصدر Laravel. لم تُجرَ مكالمات Figma MCP.
