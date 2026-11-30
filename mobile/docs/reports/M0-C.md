# تقرير WISAL — M0-C: الشبكة والأخطاء والتخزين

**التاريخ:** 2026-11-30
**الحالة: PARTIAL.** اكتمل الكود والاختبارات الآلية، لكن smoke test على Android وإثبات إعدادات native عمليًا لم يكتمل: بقي `assembleDebug` بلا نتيجة نحو 14 دقيقة، فأُلغيت المحاولة بشكل منظم (exit 130). لا يبدأ M0-D دون موافقة مستقلة.

## 1. التنفيذ والنطاق

أُنشئ حد بيانات للشبكة دون اتصال فعلي بـ Laravel. `ApiConfig` يقرأ `API_BASE_URL` الصريح بصيغة `/api/`، ويمنع العنوان الناقص أو ذي credentials والـHTTP في Release. `ApiClient` يملك Dio داخليًا ويعرض `execute<T>` بنتيجة `Either<Failure,T>`؛ decoder في Data يحول JSON لاحقًا إلى DTO/Entity. لم تُنشأ repositories أو DTO للميزات، ولا login أو session Bloc أو routes أو شاشات. Laravel وOpenAPI وصور التصميم لم تتغير، ولم يُستدع Figma MCP.

```text
lib/core/
  failure/failure.dart
  network/api_config.dart
  network/api_client.dart
  network/api_error_mapper.dart
  network/retry_policy.dart
  network/safe_network_logger.dart
  storage/secure_store.dart
  storage/session_record.dart
  storage/installation_id.dart
test/
  api_config_test.dart
  api_client_test.dart
  api_error_mapper_test.dart
  storage_test.dart
  support/fake_http_adapter.dart
```

## 2. الاعتماديات والعمارة

| الحزمة المحلولة | السبب |
|---|---|
| `dio 5.11.1` | عميل HTTP وadapter و`CancelToken` وmultipart |
| `fpdart 1.2.0` | `Either<Failure,T>` عند حد Data/Domain |
| `flutter_secure_storage 11.2.0` | Keychain/Android secure store خلف واجهة حقن |
| `uuid 4.6.0` | UUID v4 عشوائي لمعرف التثبيت |

بقي `intl 0.20.2` و`flutter_lints 6.0.0` من M0-B. لم تُضف `mocktail` لأن fakes صغيرة كفت، ولا Bloc/get_it/go_router/Firebase/codegen أو `dependency_overrides`. توافق الحزم تحقق بـ`fvm flutter pub get` مع Flutter 3.41.5/Dart 3.11.3؛ لم يُستعمل SDK العالمي.

مثل مطور يكتب Dio مباشرةً من Cubit: في هذه البنية لا يرى Cubit استثناء Dio أو HTTP response. استثناء النقل يتحول في `ApiClient.execute` إلى `Failure` pure Dart؛ repository مستقبلي يفك JSON إلى DTO ثم entity ويعيد `Either`. هذه هي dependency inversion هنا: Domain يعرف قيمة الخطأ والكيان، بينما Data وحدها تعرف Dio وJSON.

## 3. الإعداد والحارس وinterceptors

`API_BASE_URL` مطلوب صراحة بصيغة `https://host/api/` في Release. أمثلة Debug: Android `http://10.0.2.2:8000/api/`، iOS `http://127.0.0.1:8000/api/`، والجهاز الفعلي يحتاج LAN صريحًا. endpoints نسبية دون `/api`، ويُرفض URL مطلق أو مسار مرمز/متراجع؛ اختبارات adapter تثبت عدم ظهور `/api/api`. لا قيمة localhost تلقائية في Release.

الترتيب: **حارس المسار والترويسات → SafeNetworkLogger → adapter**؛ قرار retry في `execute` بعد الاستثناء، وكل محاولة تمر بالحارس من جديد؛ ثم `ApiErrorMapper` عند الفشل النهائي. Dio يرسل `Accept: application/json`، connect 10 ثوانٍ، receive 30 ثانية، وsend 120 ثانية لـ multipart فقط. لا `Content-Type` عام، وDio يولد boundary. `CancelToken` يدعم الإلغاء أثناء الطلب وخلال الانتظار. `followRedirects=false` و`maxRedirects=0` يمنعان انتقال credentials عبر redirect لأصل آخر.

القائمة العامة الدقيقة من Laravel: `POST student/login`, `POST student/register`, `POST patient/login`, `POST patient/register`, `GET app/v1/academic-years`. أي Authorization/Cookie/Host مقدم من caller يُرفض، والعميل لا يقرأ التوكن من التخزين. يصنف `app/v1/patient/*` قبل `app/v1/*`. الطلبات المحمية مغلقة افتراضيًا؛ `ProtectedRequestPolicy` عقد حقن بلا تنفيذ إنتاج حتى M0-D. اختبار multipart يستعمل policy وهمية وadapter وهميًا فقط. 401 في login العام قيمة خطأ، بلا side effect للجلسة.

Android Manifest الرئيسي يمنع cleartext ويعطل backup لتفادي فقد مفاتيح secure storage؛ Debug Manifest وحده يجيز cleartext. iOS Debug يستعمل `Info-Debug.plist` باستثناء ATS، وRelease/Profile يستعملان `Info.plist` دون الاستثناء. أُضيفت Keychain entitlements المطلوبة للـplugin. تحققنا من صحة ملفات plist؛ تشغيل native للتخزين لا يزال يتطلب smoke test.

## 4. Failure وخرائط الأخطاء

`Failure` sealed بلا استيراد Flutter/Dio وله equality للقيم، `code` الأصلي، رسالة عربية آمنة، `field` و`fieldErrors` و`retryAfter` وسياق محدود. `toString` لا يطبع الرسائل/السياق. الرسالة العربية الصالحة من Laravel تُحفظ؛ عند غيابها أو HTML/نوع خاطئ تُستخدم جملة عربية مركزية. لا stack trace أو body خام للمستخدم، ولا navigation في mapper.

| الحالة | النوع |
|---|---|
| connectionError / badCertificate | `NetworkFailure` |
| connect/send/receive/transform timeout | `TimeoutFailure` |
| cancel | `CancelledFailure` |
| 401، 403، 404 | `UnauthorizedFailure`, `ForbiddenFailure`, `NotFoundFailure` |
| 409 | `ConflictFailure` |
| 422 مع validation fields/code | `ValidationFailure` |
| 422 business، مثل `CODE_INVALID` | `BusinessFailure` |
| 423 مع مدة محتملة | `LockedFailure` |
| 429 مع مدة محتملة | `RateLimitedFailure` |
| 5xx | `ServerFailure` |
| غير متوقع/JSON أو HTML غير صالح للنجاح | `UnknownFailure` |

تُقرأ `retry_after` من JSON أولًا إذا كانت ثواني صحيحة 0–604800؛ وإلا `Retry-After` إن كانت قيمة مفردة صحيحة بالثواني. التاريخ أو القيم الفاسدة تُترك null. الحقول الإضافية محدودة بـ`available`, `stage`, `count`, `cap`, `serials_left`, `decision`, `block_hours` بأنواع بسيطة. رموز uppercase للتفعيل وlowercase العامة محفوظة كما هي.

## 5. retry والتسجيل الآمن

`RetryPolicy` يعيد GET فقط عند connectionError/connectionTimeout/receiveTimeout، بحد محاولتين إضافيتين وتأخير 300 ثم 600 ms قابل للحقن. الإلغاء يوقف الطلب/الإعادة. لا إعادة POST/PATCH/PUT/DELETE أو multipart أو 429 أو 5xx أو 401/403/409/422/423؛ تفعيل البطاقة لا يعاد. وجود `Idempotency-Key` وحده لا يغيّر السياسة؛ سلوك حجز المريض ينفذ في M6.

`SafeNetworkLogger` يخرج في debug فقط method، فئة مسار ثابتة، status، المدة، رقم المحاولة وفئة الخطأ. لا يفحص URL أو query أو headers أو body أو multipart؛ لا `LogInterceptor` عام. حتى `enabled=true` لا يفعّله في Release. اختبارات تضم قيمًا وهمية مميزة لتوكن/هاتف/ملف/كلمة مرور/خطأ وتثبت غيابها من المخرجات في مسارات الخطأ والـretry.

## 6. التخزين وdevice_id

`SecureKeyValueStore` واجهة صغيرة قابلة لاستبدال plugin بذاكرة وهمية في الاختبار. `SessionRecordStore` يحفظ سجلًا واحدًا `{role,token}` في مفتاح حساب منفصل؛ الغائب/الفاسد/الناقص يعود null، و`toString` لا يظهر التوكن. `clearAccountData` يحذف سجل الحساب فقط، ولا يستخدم `deleteAll`. لا تخزين لكلمات مرور أو معلومات طبية أو أكواد تفعيل أو ردود API خاصة.

`InstallationId` يولد UUID v4 عشوائيًا مرة واحدة، يخزنه بمفتاح تثبيت مستقل، يعيد القيمة نفسها عند تكرار القراءة، ويمنع توليدين متزامنين في instance واحد. شرط Laravel الفعلي `device_id: required|string|max:191` في `ActivationController.php:27`؛ UUID مناسب، والهوية إشارة soft لا fingerprint أو hardware ID. تبديل الحساب لا يحذفها. إعادة التثبيت ليست ضمانًا لمسحها على جميع المنصات، خصوصًا Keychain.

## 7. الملفات والتحقق

- **أُنشئت:** ملفات `lib/core` التسعة وملفات الاختبارات الخمسة في الهيكل أعلاه، `docs/networking.md`، هذا التقرير، `ios/Runner/Info-Debug.plist` وملفا Keychain entitlements.
- **عُدلت:** `pubspec.yaml`, `pubspec.lock`, Android main/debug manifests، `ios/Runner.xcodeproj/project.pbxproj`, `AGENTS.md`, `docs/architecture_plan.md`, `docs/assumptions.md`, `docs/backend_requests.md`, `docs/phase_status.md`.
- **لم تُعدل:** Laravel، OpenAPI، أصول PNG، تطبيق M0-B المرئي/ترجمته. لا commit، ولا remote أو push.

| الأمر/الفحص | النتيجة |
|---|---|
| `fvm flutter pub get` | نجح، الحزم الأربع المباشرة محلولة |
| `fvm flutter gen-l10n` | نجح |
| `fvm dart format lib test` | نجح |
| `fvm dart format --output=none --set-exit-if-changed lib test` | نجح؛ 22 ملفًا، 0 تغيير |
| `fvm flutter analyze` | نجح؛ `No issues found` |
| `fvm flutter test --reporter expanded` | نجح؛ **29/29** اختبارًا، منها اختبارات M0-B الثلاثة؛ لا تحتاج Laravel |
| `plutil -lint` لملفات iOS | نجح للـInfo والـentitlements |
| `fvm flutter run -d emulator-5554 --no-pub --no-resident` | بدأ `assembleDebug` بلا مخرجات/نتيجة جديدة نحو 14 دقيقة، ثم أُلغي بـ Ctrl+C؛ exit 130. المحاكي `emulator-5554` متصل بـ`adb`، لكن التطبيق لم يُثبت أو يُفتح في هذه المحاولة؛ لا لقطة شاشة |

أظهر فحص وسيط خطأ const في assertion الخاص بـ`RetryPolicy`؛ صُحح، ثم نجح التحليل والاختبار النهائيان. لا يوجد فحص backend runtime أو contract checker تنفيذي شامل في M0-C.

## 8. backend وM0-D والقبول

أُعيدت قراءة `routes/api.php`, `ActivationController.php`, `ApiException.php` ومواضع الأخطاء في `bootstrap/app.php`. **BE-004** (423 التفعيل)، **BE-005** (404 إنشاء الحجز)، **BE-009** (نوع `revoked_tokens`) باقية مفتوحة، وكذلك BE-010–BE-018 لميزات مراحلها. لا فجوة backend مؤكدة جديدة في نطاق هذه المرحلة، ولا تعديل OpenAPI أو DTO مبني على مخطط ناقص. لا يُدّعى اختبار runtime مع Laravel.

| معيار | النتيجة |
|---|---|
| URL صريح وتحقق Release/Debug، بلا `/api/api` | PASS بالاختبارات المحلية |
| Dio JSON/multipart/timeouts/cancellation وadapter حقن | PASS بالاختبارات المحلية |
| رفض protected افتراضيًا وترويسات public الحساسة والredirect | PASS بالاختبارات المحلية |
| Failure mapping و422 business/validation و423/429 | PASS بالاختبارات المحلية |
| retry محدود وsafe logging | PASS بالاختبارات المحلية |
| تخزين السجل الواحد وUUID المستقل والتهيئة المتزامنة | PASS بالاختبارات المحلية |
| فحوص FVM النهائية | PASS: format، analyze، 29/29 test |
| تشغيل Android ولقطة غير حساسة | NOT COMPLETED: `assembleDebug` علق؛ لا لقطة. بقيت نتيجة M0-B غير مكتملة |

**لم يُنفذ بعد:** تكامل session الحقيقي، RoleGuard، حظر token عبر الأدوار في production، معالجة 401 للجلسة الموثقة، DI scopes، navigation وواجهات الطالب/المريض؛ هذه متطلبات M0-D والمراحل اللاحقة. نطاق M0-D المقترح بعد الموافقة: تخزين/استعادة الجلسة، سياسة مصادقة محققة للدور والمسار، توصيلها بـ`ProtectedRequestPolicy` واختبار منع التسرب، ثم role routing وفق الخطة. لا يبدأ تلقائيًا.
