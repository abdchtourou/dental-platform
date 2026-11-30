# شبكة WISAL وتخزينها الآمن — M0-C

## إعداد العنوان

مرر `--dart-define=API_BASE_URL=<absolute URL>` صراحةً عند تشغيل تطبيق يحتاج API. لا توجد قيمة افتراضية في الكود. العنوان الأساسي ينتهي بـ `/api/`؛ تُكتب المسارات النسبية مثل `student/login` أو `app/v1/academic-years` دون `/api` أو `/` في البداية. `ApiConfig` يقبل `/api` ويحوّله إلى `/api/`، ويرفض المسار المكرر، العنوان المطلق كمسار endpoint، الاستعلام في العنوان الأساسي، بيانات المستخدم داخل URL، الأحرف المرمزة `%` في المسار النسبي، والانتقال `..`.

| البيئة | مثال إعداد تطوير صريح |
|---|---|
| محاكي Android | `--dart-define=API_BASE_URL=http://10.0.2.2:8000/api/` |
| محاكي iOS | `--dart-define=API_BASE_URL=http://127.0.0.1:8000/api/` |
| جهاز فعلي | عنوان LAN للمطور، مثل `http://192.168.1.10:8000/api/`؛ لا يعمل `127.0.0.1` على الجهاز نفسه للخادم المضيف |
| Release | عنوان HTTPS معتمد وصريح، مثل `https://api.example.com/api/` كمثال صياغة فقط؛ لا يُضمَّن عنوان إنتاج فعلي في المصدر |

في Release يرفض `ApiConfig` HTTP والمضيفات المحلية/الخاصة حتى لو مرر المستدعي `isRelease: false`؛ يعتمد أيضًا على `dart.vm.product`. إن غاب العنوان أو فسد، يفشل إنشاء الإعداد بدل الاتصال بعنوان تطوير خفي. لا تبدأ `FoundationView` الحالية أي شبكة، لذلك لا تحتاج قيمة API لتفتح.

في Android يملك Manifest الأساسي إذن الإنترنت مع `usesCleartextTraffic=false` و`allowBackup=false` لحماية مفاتيح `flutter_secure_storage` من نسخ احتياطي غير متوافق. Manifest الخاص بـ Debug فقط يبدّل cleartext إلى true. في iOS يستخدم Debug ملف `Info-Debug.plist` مع `NSAllowsArbitraryLoads=true`؛ Release وProfile يستخدمان `Info.plist` دون استثناء ATS. يجب إبقاء نسختَي plist متزامنتين عند أي تعديل مشترك لاحق. أضيفت entitlements لمجموعة Keychain الفارغة في إعدادات iOS حسب متطلبات plugin؛ التحقق من التخزين الفعلي على الأجهزة ينتظر smoke test.

## عميل Dio والحد الأمني

`ApiClient` ينشئ Dio داخليًا: `Accept: application/json` دائمًا، connect 10 ثوانٍ، receive 30 ثانية، وsend 120 ثانية لـ `FormData` فقط. لا يفرض `Content-Type` عامًا؛ Dio يحدد حد multipart. يمكن حقن `HttpClientAdapter` للاختبارات، و`CancelToken` لكل عملية. ترتيب التنفيذ: **interceptor حارس المسار والترويسات → `SafeNetworkLogger` → adapter**؛ بعد فشل الطلب يقرر `RetryPolicy` داخل `execute` هل يعاد، ثم يحول `ApiErrorMapper` النتيجة النهائية إلى `Failure`. كل محاولة تعبر الحارس مجددًا. لا يُتبع redirect إطلاقًا، ولذلك لا تنتقل credentials إلى أصل آخر.

المسارات العامة المسموحة حاليًا فقط: `POST student/login`, `POST student/register`, `POST patient/login`, `POST patient/register`, و`GET app/v1/academic-years`. هذه القائمة من `routes/api.php`. أي `Authorization` أو Cookie أو Host مقدم من المستدعي يُرفض حتى في الطلب العام. لا قراءة تلقائية للتوكن من التخزين. تُصنف `app/v1/patient/*` قبل `app/v1/*` حتى لا تختلط صلاحيات الدورين. البقية محمية وتفشل مغلقة افتراضيًا بـ `client_request_blocked`. `ProtectedRequestPolicy` عقد قابل للحقن للمستقبل فقط، ولا توجد له نسخة إنتاج أو تسجيل فعلي في التطبيق في M0-C؛ اختبار multipart يستعمل سياسة وهمية مع adapter وهمي. لا يُنشأ authenticated client قبل M0-D وتحقق RoleGuard من الدور والطريقة والمسار.

الطلب الناجح في `ApiClient.execute<T>` يمر إلى decoder في طبقة Data. نوع النتيجة `Either<Failure,T>` من fpdart؛ لا يعبر `Response` أو `DioException` إلى Domain. مستقبلاً يمكن لـ repository أن يحول JSON إلى DTO ثم entity، ويعطي Cubit قيمة `Left(Failure)` أو `Right(Entity)` دون `try/catch` داخل Widget. التحويل من exception إلى Failure يحدث مرة واحدة عند حد الشبكة، ولا توجد DTO لميزات الطالب أو المريض الآن.

## الأخطاء

`Failure` sealed وpure Dart؛ يحمل `statusCode` و`code` الأصلي دون تغيير حالة الأحرف، الرسالة العربية الآمنة، `fieldErrors`، `field`، و`retryAfter`/سياق محدود عند الحاجة. `toString` لا يعرض الرسالة أو السياق. الرسائل الفارغة/غير العربية/HTML تستبدل بنص عربي مركزي حسب الفئة. لا navigation أو إغلاق جلسة في mapper؛ لذلك 401 أثناء login العام لا يغيّر جلسة مستقبلية.

| المصدر | Failure |
|---|---|
| connectionError أو badCertificate | `NetworkFailure` |
| connection/send/receive/transform timeout | `TimeoutFailure` |
| إلغاء | `CancelledFailure` |
| 401/403/404 | `UnauthorizedFailure` / `ForbiddenFailure` / `NotFoundFailure` |
| 409 | `ConflictFailure` |
| 422 مع `validation_failed` أو `field`/`errors` | `ValidationFailure` |
| 422 business code مثل `CODE_INVALID` | `BusinessFailure` |
| 423 | `LockedFailure` مع `retryAfter` الممكن؛ يغطي BE-004 |
| 429 | `RateLimitedFailure` مع `retryAfter` الممكن |
| 5xx | `ServerFailure` |
| جسم غير متوقع/HTML نجاح أو حالة غير مصنفة | `UnknownFailure` |

`retry_after` ثوانٍ صحيحة 0–604800 من JSON له الأسبقية؛ عند غيابه/فساده يُقرأ `Retry-After` إن كان قيمة واحدة بالثواني ضمن الحد نفسه. القيم المتضاربة تختار JSON. تاريخ HTTP في الترويسة غير مستخدم في Laravel الحالي ويُعامل غير صالح؛ لا يبدأ عداد في M0-C. الحقول الإضافية المسموحة للسياق: `available`, `stage`, `count`, `cap`, `serials_left`, `decision`, `block_hours` بأنواع بسيطة فقط. لا تُعرض body أو HTML أو stack trace للمستخدم.

## إعادة المحاولة والتسجيل

الافتراضي: `GET` فقط عند `connectionError`, `connectionTimeout`, `receiveTimeout`، وبحد **محاولتين إضافيتين** بعد الطلب الأول مع 300 ثم 600 مللي ثانية؛ التأخير قابل للحقن. لا إعادة تلقائية للإلغاء أو 401/403/409/422/423/429 أو 5xx، ولا POST/PATCH/PUT/DELETE أو multipart، وبالتحديد لا إعادة تفعيل بطاقة. `Idempotency-Key` لحجز المريض ينتمي إلى M6؛ وجوده وحده لا يفعّل إعادة POST. يُفحص `CancelToken` قبل كل محاولة وخلال الانتظار.

`SafeNetworkLogger` في debug فقط يخرج allowlist ثابتة: طريقة HTTP، فئة مسار (`public_student`, `student`...) بدل المسار الخام، status، مدة، رقم المحاولة، وفئة الخطأ. لا يقرأ URL/queries/headers/body أو بيانات FormData إطلاقًا. في Release معطل حتى لو ضُبط `enabled=true`. لا `LogInterceptor` عام. اختبارات حساسة تستخدم قيمًا وهمية معروفة وتفحص مخرجات التسجيل في مساري الخطأ والإعادة والرفع.

## التخزين ومعرف التثبيت

`SecureKeyValueStore` حد صغير (`read/write/delete`)؛ `FlutterSecureKeyValueStore` فقط يعرف plugin. `SessionRecordStore` يحفظ **سجلًا واحدًا** `{role,token}` في مفتاح الحساب `wisal.session.v1` ويعيد null إذا غاب أو فسد أو نقص. `clearAccountData` يحذف هذا المفتاح فقط، ولا يستخدم `deleteAll`. هذا **تهيئة لشكل البيانات** وليس تسجيل دخول أو استعادة جلسة أو خروج. لا نخزن كلمات مرور أو وثائق أو أكواد أو بيانات طبية.

Laravel يطلب `device_id` نصًا بطول أقصاه 191 في `ActivationController.php`؛ UUID v4 العشوائي يلائم هذا العقد. `InstallationId` يولده بمولد `uuid` المشفر، ويخزنه في مفتاح مستقل `wisal.installation_id.v1`، ويعيد القيمة نفسها لاحقًا، مع حماية التهيئة المتزامنة داخل instance واحد. لا يستخدم معرف جهاز عتاديًا. تبديل/مسح الحساب الطبيعي لا يمسح المفتاح. لا نضمن إعادة تعيينه بعد حذف التطبيق وإعادة تثبيته: سلوك Android backup وiOS Keychain يختلف حسب المنصة والإعدادات. ID إشارة soft لدى backend، لا إثبات هوية جهاز.

## متطلبات M0-D الباقية

تنفيذ `ProtectedRequestPolicy` موثوق بعد التحقق من session role والطريقة والمسار، مع RoleGuard قبل الشبكة، token للدور الصحيح فقط، اختبارات فصل student/patient والـdeep links، وتحديد معالجة 401 للطلبات الموثقة فقط. لا `get_it` scope أو navigation أو login أو session Bloc في M0-C. فحص جهاز فعلي/محاكي للتخزين وHTTP debug وATS/Manifest ما زال مطلوبًا؛ لا توجد اختبارات backend runtime أو contract checker شامل بعد.

## تحديث M0-D — سياسة الطلبات المحمية

وصف M0-C أعلاه محفوظ كسجل تاريخي. في M0-D أصبح `ProtectedRequestPolicy` منفذًا بواسطة `RoleGuard`، ولم تعد المسارات المحمية تُصنف بالبادئة. يقارن `ApiClient` الطريقة والمسار الدقيق مع 39 عملية mobile من `docs/openapi.json`؛ القيم الديناميكية المسموحة أرقام موجبة. لا طلب مجهول يصل إلى adapter. تحمي سياسة الدور من انتقال رمز الطالب إلى patient والعكس. تمر طلبات login/register وacademic-years العامة بلا Bearer حتى عند وجود جلسة موثقة. يرفض العميل URI المطلق أو Authorization مقدمًا من المستدعي، ويبقي redirect مغلقًا.

يحمل الطلب المحمي lease لجيل الجلسة مع `CancelToken`. عند الخروج/تبديل الدور/401 الحالي تُلغى الطلبات والـretry، وتُهمل الاستجابات المتأخرة. سياق الاستعادة المؤقت يسمح `/me` المطابق فقط؛ سياق الخروج يسمح `/logout` المطابق فقط بعد تعطيل وصول الميزات. 401 العام لا يطلق انتهاء الجلسة، و403/429 لا يمسحان رمزًا. فحوص OpenAPI آلية في `test/api_route_contract_test.dart`؛ لا اختبار backend runtime. راجع `docs/session_management.md` لدورة الجلسة الكاملة.
