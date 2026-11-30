# خطة معمارية عملية — WISAL

## النطاق والتدرج

تطبيق Flutter واحد، هوية تثبيت واحدة، ودور نشط واحد في كل لحظة (`student` أو `patient`). يبدأ اختيار الدور قبل تسجيل الدخول. بناء الهيكل تدريجيًا وفق M0-B إلى M0-F، ثم ميزات M1–M8. لا يُنشأ تجريد أو use case بلا سلوك أو حاجة اختبار واضحة؛ مع ذلك تبقى حدود `domain` مستقلة عن Flutter وDio.

```text
lib/
  app/            app, router, DI, role gate
  core/           network, Failure, storage, theme, l10n, widgets
  features/
    session/
    student/<feature>/{data/{datasources,models,repositories},domain/{entities,repositories,usecases},presentation/{cubit,pages,widgets}}
    patient/<feature>/{data/{datasources,models,repositories},domain/{entities,repositories,usecases},presentation/{cubit,pages,widgets}}
    shared/<feature>/
```

`Cubit` هو الخيار الافتراضي: مثل controller صغير يغيّر حالة الشاشة، لكن `state` صريحة وقابلة للاختبار. يُستخدم `Bloc` فقط عندما تكون الأحداث ذات ترتيب أو دمج مهم، مثل استعادة الجلسة، البحث المؤجل أو عداد زمني؛ لا حاجة لتحويل كل Cubit إلى Bloc. `domain` يعرّف كيانًا وسلوكًا وعقد repository، و`data` يحوّل JSON إلى DTO ثم إلى كيان. `Either<Failure,T>` يجعل الخطأ نتيجة متوقعة بدل نشر `try/catch` في كل Widget؛ تحتفظ `Failure` بـ HTTP status و`code` والرسالة العربية و`field/errors/retry_after` حيث تنطبق.

## حزم مقترحة للمرحلة المناسبة

`flutter_bloc`, `dio`, `get_it`, `go_router`, `fpdart`, `flutter_secure_storage`, `intl`, `timezone`, `json_serializable` و`build_runner`؛ `freezed` عند الحاجة لاتحادات حالة/DTO كثيرة، و`equatable` للحالات البسيطة. `mobile_scanner` و`image_picker` و`cached_network_image` و`url_launcher` و`firebase_messaging` تؤجل لميزاتها. `shared_preferences` للإعدادات غير الحساسة فقط. لا تثبيت في M0-A، ولا نسخ إصدار من دون فحص توافق SDK في M0-B.

## الجلسة والعزل

- تخزن `{role, token}` في `flutter_secure_storage`. استعادة الجلسة تتحقق من دور التوكن عبر `/student/me` أو `/patient/me`. توكنات التطبيق صالحة حتى 30 يومًا دون refresh؛ 401 يلغي الجلسة محليًا.
- `get_it` scope للدور يُدفع بعد نجاح الدخول/الاستعادة ويُزال عند الخروج. لا يستورد `student` من `patient` أو العكس؛ المشترك في `core` أو `features/shared`.
- `go_router` يحظر التنقل والروابط العميقة عبر الدور الخاطئ. `RoleGuard` في Dio يمنع إرسال Bearer إلى مجموعة مسارات الدور الآخر قبل الشبكة. الاختبارات المطلوبة: منع route، منع token cross-role، وإتلاف scope عند الخروج.
- عند logout ألغِ طلبات Dio المعلقة بـ `CancelToken`، ارفع رقم جيل الجلسة لمنع وصول استجابة قديمة إلى Cubit جديد، ألغِ تسجيل push token إن كان endpoint موجودًا، ثم امسح التوكن والبيانات والصور الخاصة بالدور. لا تمسح معرّف التثبيت العشوائي `device_id` عند تبديل الحساب؛ هو يخص التثبيت وليس الحساب. لا تخزن رقم هاتف الطرف الآخر محليًا.

## الشبكة والأخطاء

- `API_BASE_URL` من `--dart-define` ويحتوي `/api` مرة واحدة. قيم debug للمحاكيات: Android `10.0.2.2:8000` وiOS `127.0.0.1:8000`؛ جهاز فعلي يحتاج عنوان LAN. release عبر HTTPS فقط. `Accept: application/json` دائمًا.
- Dio: connect 10s، receive 30s، upload 120s. Interceptors لإضافة توكن الدور، منع المسار الخاطئ، حفظ رمز الخطأ والرسالة العربية، وتنقية السجلات؛ لا تُسجّل كلمات المرور، التوكنات، أكواد البطاقات أو بيانات طبية. سجلات release معطلة.
- إعادة تلقائية لـ GET فقط عند انقطاع مؤقت بحد مرتين مع تأخير متزايد. POST الحجز يحمل `Idempotency-Key` ثابتًا لمحاولة الإرسال الواحدة (حتى النقر المزدوج)؛ يُعاد استخدام المفتاح عند إعادة المحاولة. لا تعاود تفعيل البطاقة تلقائيًا قط. احترم 429 `retry_after`/`Retry-After` واعرض عدادًا.
- خرائط الأخطاء: 401 انتهاء جلسة، 403 `not_verified` شاشة التوثيق، 404 تحديث القائمة، 409 رسالة عربية وتحديث، 422 أخطاء الحقول، 423 `MANUAL_ENTRY_BLOCKED` دعوة لمسح QR، 429 انتظار، و5xx/شبكة عرض إعادة المحاولة. احتفظ دائمًا بـ `code` الأصلي والرسالة العربية.

## الواجهة والبيانات

- عربية فقط، RTL، `gen-l10n` وARB. Tajawal للنص، IBM Plex Mono للمعرّفات LTR، أرقام عربية في العرض مع قبول الرقمين العربي واللاتيني في الإدخال. المال integer SYP، التاريخ UTC من API ويعرض بتوقيت Asia/Damascus.
- فصل DTO عن entity. قوائم كسولة مع pagination وpull-to-refresh وتحديث عند استئناف التطبيق. حالات loading/empty/error/data؛ `BlocSelector` و`buildWhen` عند الحاجة. ضغط الصور قبل الرفع، والتحقق من القيود نفسها على العميل مع بقاء الخادم مصدر الحقيقة.
- أعلام عدم وجود التصميم تمنع تنفيذ واجهة مفصلة حتى وصول المرجع المعتمد. شاشة اختيار الدور استثناء وظيفي مقترح من tokens ويحتاج تسجيل قرار التصميم.

## جودة وأمان

تحليل صارم وصفر تحذيرات؛ اختبارات use cases، repositories، Cubit/Bloc، widgets، عزل الاستيراد والدور، redaction، contract check للمسارات/الحقول، ثم smoke test محلي عند الموافقة. Debug HTTP فقط بإعدادات Android/iOS debug؛ لا analytics أو crash SDK بسبب المستندات الطبية والهوية. عناصر متابعة M8: certificate pinning، app attestation، حماية اللقطات، obfuscation. لا تنفذ هذه الإجراءات في M0-A.

## إضافة M0-A التصحيحية: FVM

كل أوامر التطوير والفحص تستدعي `fvm flutter ...` أو `fvm dart ...`، بما فيها `pub get`, `analyze`, `test`, `run`, `build`, `format`, `dart run` و`build_runner`. يجب أن يفشل `tool/check.sh` والسكربتات مستقبلًا بوضوح عند غياب نسخة FVM مثبتة للمشروع، بلا رجوع إلى SDK العالمي. في مراجعة M0-A لم يكن للمشروع `.fvmrc`؛ سجل ذلك محفوظ تاريخيًا. نفذ M0-B الخطوة المخططة أدناه.

## تنفيذ M0-B: أساس محدود

- `.fvmrc` يثبت Flutter 3.41.5/Dart 3.11.3؛ `.fvm/` محلي ومتجاهل، وCursor يشير إلى `.fvm/flutter_sdk`. لا commit حتى بوابة M0-F.
- `lib/app/app.dart` يملك `MaterialApp` عربيًا وحيد اللغة و`FoundationView` مؤقتة. `lib/core/theme/app_theme.dart` يملك لوحة الألوان والخطوط و`ThemeData` Material 3 الفاتح. `lib/l10n/app_ar.arb` و`l10n.yaml` يولدان `AppLocalizations`. `lib/core/utils/digits.dart` يعالج أرقام العرض/الإدخال الرقمي فقط؛ لا يلمس أكواد التفعيل أو كلمات المرور.
- لم تُنشأ مجلدات ميزات فارغة؛ عند M1 وما بعدها تُنشأ `features/student/<feature>/{data,domain,presentation}` حسب السلوك الفعلي. `session` و`patient` و`shared` تنتظر المرحلة المعنية. حدود Data/Domain/Presentation أعلاه خطة وليست بنية منفذة. لا Dio أو Cubit أو router أو DI في M0-B.
- حزم M0-B: `flutter_localizations` من Flutter SDK و`intl` لتنسيق الأرقام، إضافة إلى `flutter_lints` الموجودة. حزم الشبكة/الجلسة تؤجل. متغيرات الثيم المثبتة مأخوذة من `docs/design_tokens.md`؛ إعدادات المكونات غير المثبتة للموبايل مؤقتة وتُراجع مع PNG الطالب.
- التطوير M1–M4 للطالب أولًا، ثم قرار مراجعة الطالب قبل تنفيذ المريض. الأساس المشترك يظل متوافقًا مع الدورين. PNG الطالب 01–45 مرجع بصري محلي؛ غياب PNG المريض لا يوقف عمل الطالب.

## تنفيذ M0-C: حد الشبكة والتخزين

- `core/network` يملك `ApiConfig` و`ApiClient` و`ApiErrorMapper` و`RetryPolicy` و`SafeNetworkLogger`. `API_BASE_URL` مطلوب صراحة وينتهي بـ `/api/`; لا عنوان افتراضي. طلبات HTTP المحمية مغلقة افتراضيًا، مع عقد `ProtectedRequestPolicy` مؤجل التنفيذ إلى M0-D. تُفحص مسارات `app/v1/patient/*` قبل `app/v1/*`، ويُمنع URL المطلق وإعادة التوجيه.
- `core/failure/failure.dart` pure Dart بلا Flutter/Dio. `ApiClient.execute<T>` يحول استثناء Dio إلى `Either<Failure,T>` عند حد Data؛ decoder في repository مستقبلًا يربط JSON بـ DTO ثم entity. لا يعتمد Domain على Dio. `BusinessFailure` يميز 422 التجارية عن validation.
- في التنفيذ الحالي interceptor حارس الطلبات أولًا، ثم logger آمن؛ حلقة retry داخل `execute` تعيد كل محاولة عبر الحارس. لا auth/session interceptor أو navigation side effects. الـ`CancelToken` يوقف الطلب والمحاولات اللاحقة.
- `core/storage` يعزل `flutter_secure_storage` خلف `SecureKeyValueStore`. سجل الحساب `{role,token}` مفتاح واحد مقروء بأمان، وUUID v4 للتثبيت مفتاح مستقل. هذا إعداد شكل التخزين فقط؛ لا استعادة جلسة أو logout.
- `docs/networking.md` يوثق حدود الأمان، إعدادات Android/iOS debug/release، خرائط الأخطاء، إعادة المحاولة، ومتطلبات M0-D. اختبارات adapter وهمي تتحقق من الطلب الفعلي دون Laravel حي؛ لا يوجد contract checker شامل بعد.

## تنفيذ M0-D: الجلسة والتوجيه

الوثيقة التفصيلية: `docs/session_management.md`. نفذ `features/session/{domain,data,presentation}` بكيان هوية دون token، وrepository يحول قراءة التخزين واستجابة `/me` إلى `Either<Failure,SessionIdentity?>`. `SessionBloc` يملك أحداث startup/retry/establish/logout/expired/role selection؛ اختير Bloc بدل Cubit لأن مصادر الأحداث غير المتزامنة تتداخل، ويحدد `_operation` نتيجة الحدث الحالية. يضيف repository تسلسلًا لعمليات التخزين وepoch، ويضيف `RoleGuard` generation لكل طلب محمي.

`AppDependencies.create` هو composition root؛ `SessionScopeManager` يفتح scope واحدًا فقط بعد تحقق `/me`، ويغلقه مع انتظار disposer عند الخروج أو تبديل الدور. `AppRouter` يراقب Bloc ويرد الروابط العميقة المحمية أو للدور الخطأ دون طلب شبكة في redirect. صفحات M0-D المؤقتة فقط: splash، اختيار الدور، دخول الطالب المؤجل لـ M1-A، دخول مريض مؤجل، retry، ومساحة موثقة مؤقتة للاختبار. يحفظ `MaterialApp.router` العربية وRTL والخطوط. لا تعد هذه تصميمًا نهائيًا، ولا توجد feature caches أو subscriptions حتى الآن؛ تُسجل موارد الحساب المستقبلية مع disposer في scope نفسه.

راجع `ApiClient.classifyRoute` من تصنيف بادئات واسع إلى allowlist دقيقة لـ 39 عملية mobile موثقة. الطلبات العامة الخمسة لا تحمل Bearer، و`RoleGuard` يربط الطلب بجيل الدور الصحيح. فشل حذف secure storage يمنع إعادة الاستعادة في العملية الجارية إلى حين نجاح التنظيف؛ انتهاء العملية قبل نجاح التنظيف يظل مخاطرة موثقة. تحققت الاختبارات الآلية دون خادم حي، والاختبار اليدوي M0-D لدى المالك.
