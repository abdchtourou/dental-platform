# تقرير M0-D — الجلسة وBloc والعزل والتوجيه

**الحالة: PASS للتنفيذ والفحوص الآلية.** التحقق اليدوي من M0-D معلّق لدى مالك المشروع؛ لا يغيّر حالة التنفيذ إلى PARTIAL. لم يبدأ M0-E. لم تُشغّل تطبيقات أو محاكيات أو خوادم أو اختبارات backend runtime، ولم يُعدل Laravel أو OpenAPI ولم يُنشأ commit.

## ما نُفذ

- `SessionRepositoryImpl` يقرأ سجل `{role,token}` الآمن؛ الغائب يفتح اختيار الدور، والتالف يُحذف، والحاضر يُتحقق منه عبر `GET student/me` أو `GET patient/me` حسب دوره. `/me` يعيد `id:int` مباشرة في Laravel وOpenAPI. لا يفتح نطاق الدور قبل نجاح هذا الطلب. 401 يمسح السجل؛ شبكة/مهلة/5xx و403/429 تبقيه لمحاولة جديدة. خطأ التخزين يظل منفصلًا عن غياب السجل.
- `SessionIdentity` يحفظ الدور ومعرف المستخدم فقط. `SessionEstablished` قناة تسليم رمز من تسجيل دخول ناجح مستقبلي، بلا شاشة دخول أو رمز تجريبي في الإنتاج. `SessionBloc` يملك `Initial`, `Restoring`, `Unauthenticated`, `Authenticated`, `RestorationFailure`, `SigningOut` وأحداث البدء، الإعادة، تأسيس الجلسة، الخروج، الانتهاء، واختيار الدور. للمطور المعتاد على Cubit: Cubit يطلق دوال تغيير حالة مباشرة؛ Bloc هنا يستقبل أحداثًا من الشبكة والتخزين والواجهة يمكن أن تتداخل، فيستخدم رقم عملية لمنع نتيجة حدث قديم من نشر حالة جديدة.
- `RoleGuard` يملك الرمز داخل Data. `ApiClient` يصنف الطريقة والمسار الدقيق مقابل 39 عملية mobile موثقة، مع معرفات ديناميكية رقمية موجبة. الخمسة العامة بلا Bearer دائمًا. رمز الطالب لا يصل patient والعكس. سياق الاستعادة يسمح `/me` المطابق فقط؛ وسياق الخروج يسمح `/logout` المطابق فقط بعدما تتوقف صلاحيات الميزات. المسار المجهول أو الخارجي، الترويسة `Authorization` المقدمة من caller، وإعادة التوجيه محظورة قبل adapter.
- لكل طلب محمي lease بجيل الجلسة و`CancelToken`. الخروج أو تبديل الدور أو 401 الحالي يلغي الطلبات والـretry؛ يفحص العميل الجيل قبل وبعد decode لرفض النجاح المتأخر. 401 القديم لا يطلق انتهاء جلسة أحدث. يحمل حدث `SessionExpired` رقم الجيل، فيتجاهله Bloc إن وصلت الإشارة بعد قيام جلسة جديدة. عمليات التخزين متسلسلة ومرقمة أيضًا كي لا يمسح خروج أو خطأ كتابة قديم سجلًا أحدث.
- الخروج العادي يحاول `POST /logout` للدور الحالي بمهلات Dio المحددة، ثم ينهي صلاحية الذاكرة ويحذف مفتاح الحساب حتى لو أخفق الخادم. لا يعتمد على `revoked_tokens`؛ يعتمد على `logged_out` لتأكيد الإبطال. عند إخفاق الخادم يذكر عدم تأكد الإبطال. عند إخفاق حذف التخزين يُعرض فشل صريح وتُمنع إعادة الاستعادة في العملية الجارية حتى تنجح إعادة التنظيف. يبقى `InstallationId` محفوظًا. لا `deleteAll` ولا زر logout-all.
- `AppDependencies.create` هو composition root لـ secure store، installation ID، RoleGuard، ApiClient، repository، scope وBloc. حقن constructor داخل الميزات؛ لا استدعاء GetIt من Widgets أو repository. `SessionScopeManager` يفتح scope واحدًا بعد `/me` فقط وينتظر disposal عند الخروج/الانتقال. يُسجل الآن `SessionIdentity` فقط؛ موارد cache/stream مستقبلًا يجب تسجيل disposer لها داخل هذا scope.
- `MaterialApp.router` يحافظ على الثيم والعربية وRTL والخطوط. يراقب GoRouter حالات Bloc: splash أثناء الاستعادة/الخروج، retry عند خطأ الاستعادة، اختيار دور للمستخدم غير الموثق، ومساحة الدور الصحيح فقط للموثق. الروابط المحمية أو للدور الخطأ تُردّ دون شبكة داخل redirect. صفحات M0-D مؤقتة؛ دخول الطالب النهائي في M1-A والمريض بعد إكمال الطالب.

## مراجعة M0-C والأمان

كانت `classifyRoute` تعتمد بادئات واسعة تسمح بتصنيف مسارات غير معروفة؛ استبدلت بقائمة طريقة ومسار دقيقة واختبار عقد يغطي العمليات الـ39. أبقيت رفض URL مطلق، الترويسات المحظورة، redirect، وتسجيل metadata الآمن. `SessionRecordStore.readRaw()` يميز الغائب من التالف؛ أخطاء plugin لا تُحوّل إلى «لا جلسة». تحققت ثابتًا من Android INTERNET و`allowBackup=false` وcleartext لـDebug فقط، ومن استثناء ATS في iOS Debug وKeychain entitlements؛ لم يثبت ذلك سلوك التخزين على جهاز. اختبارات التسجيل السابقة تتحقق من عدم طباعة token/password/query/body، واختبارات M0-D تتحقق من عدم تسرب Bearer إلى العامة أو الخارجية.

أصلحت خلال الإغلاق: التراجع غير الآمن عند فشل الحذف؛ خطأ كتابة قديم كان يمكن أن يلغي جلسة أحدث؛ حدث انتهاء قديم كان يمكن أن يصل بعد تأسيس جلسة أخرى؛ والتنقل من اختيار الدور إلى صفحة الطالب وزر الرجوع المؤقت. لكل حالة اختبار رجعي.

## العقود والاعتماديات

راجعنا `routes/api.php`, `MeController.php`, `SessionController.php` و`docs/openapi.json`: `GET /student/me`, `GET /patient/me`, `POST /student/logout`, `POST /patient/logout` مطابقون للاستخدام الحالي. Laravel لا يقدم refresh token. BE-009 يبقى خطأ توثيق في `logout-all` فقط: `revoked_tokens` عدد صحيح في Laravel وstring في OpenAPI؛ لا يمنع M0-D. لا فجوة backend جديدة تمنع المرحلة، ولا اختبارات حية للخادم.

أُضيفت بالإصدارات المحلولة: `flutter_bloc 9.1.2`, `bloc_test 10.0.1`, `get_it 9.3.0`, `go_router 17.5.0`. أبقيت Dio وfpdart وflutter_secure_storage وuuid. SDK المشروع عبر FVM Flutter 3.41.5/Dart 3.11.3.

## الملفات

- الكود: `pubspec.yaml`, `pubspec.lock`, `lib/core/network/api_client.dart`, `lib/core/failure/failure.dart`, `lib/core/storage/session_record.dart`, `lib/features/session/domain/session.dart`, `lib/features/session/data/{role_guard,session_repository_impl}.dart`, `lib/features/session/presentation/session_bloc.dart`, `lib/app/di/{app_dependencies,session_scope}.dart`, `lib/app/router/app_router.dart`, `lib/app/app.dart`.
- الاختبارات: تعديل `test/api_client_test.dart`, `test/widget_test.dart`؛ إنشاء `test/api_route_contract_test.dart`, `test/session_architecture_test.dart`, `test/session_bloc_test.dart`, `test/session_repository_test.dart`, `test/session_scope_test.dart`, `test/support/memory_secure_store.dart`.
- التوثيق: `AGENTS.md`, `docs/architecture_plan.md`, `docs/networking.md`, `docs/phase_status.md`, `docs/assumptions.md`, `docs/backend_requests.md`, `docs/design_questions.md`, إنشاء `docs/session_management.md` وهذا التقرير. حُفظت نتائج M0-A/B/C الأصلية وسجلت الإضافات كتحديث M0-D.

## أوامر الفحص ونتائجها

| الأمر | النتيجة |
|---|---|
| `fvm flutter pub get` | نجح؛ حُلّت الاعتماديات دون override |
| `fvm flutter gen-l10n` مع `shasum lib/l10n/app_localizations*.dart` قبل/بعد | نجح؛ الملفات المولّدة لم تتغير |
| `fvm dart format lib test` | نجح؛ آخر تشغيل 0 ملفات متغيرة |
| `fvm dart format --output=none --set-exit-if-changed lib test` | نجح؛ 0 تغييرات |
| `fvm flutter analyze` | نجح؛ 0 issues بعد إصلاح ملاحظات التطوير |
| `fvm flutter test --reporter expanded` | **66 ناجحًا، 0 فاشلًا، 0 متخطيًا**؛ كل اختبارات M0-C الأصلية بقيت ناجحة |
| `fvm flutter test test/session_architecture_test.dart test/api_route_contract_test.dart --reporter expanded` | 4 ناجحة؛ حدود Domain/GetIt و39 مسار mobile مطابقًا لقائمة OpenAPI |
| `git diff --check` و`git status --short` | لا خطأ diff؛ لكن Git لديه 0 ملفات متتبعة، فالفحص لا يشمل الملفات الجديدة. فحص مستقل لكل ملفات Dart وجد 0 ملفات بمسافات نهائية |
| `tool/check.sh` | غير موجود؛ لم يُشغّل |

استخدمت fake HTTP adapter وsecure store في الاختبارات. لا حسابات أو خادم حي. نُفذت الفحوص عبر FVM فقط، ولا رجوع إلى Flutter/Dart العالمي.

## القيود والعمل المؤجل

- التشغيل على Android/iOS والأجهزة الفعلية، وسلوك secure storage/ATS/cleartext عمليًا، والتحقق الحي من `/me` وlogout: **غير مُنجز بواسطة Codex** وفق سياسة المالك. لا login UI في M0-D، لذلك لا يستطيع المالك اختبار جلسة جديدة عاديًا حتى M1-A. اختبار backend runtime يحتاج إذنًا منفصلًا.
- إذا أخفق إبطال الخادم **وحذف الرمز محليًا** ثم أُغلق التطبيق قبل إصلاح التخزين، فقد يعود السجل القديم عند التشغيل التالي؛ لا يمكن ضمان حذف دائم مع plugin يرفض الكتابة/الحذف. أُغلق الوصول في العملية الحالية، ووُثق الخطر لفحص native وسياسة الإبطال قبل الإصدار.
- لا cache أو push subscription لميزة بعد؛ scope يهيئ disposal لأي موارد مستقبلية دون إنشاء خدمات وهمية. لا endpoint push mobile حاليًا. BE-001/BE-017 تخص M1، BE-014 M2، BE-015 M4؛ صور المريض وBRD غير متاحتين. هذه لا تمنع إغلاق M0-D.
- شجرة Git في حالة تأسيس: 0 ملفات متتبعة وكل الملفات `??`، ولا commit وفق حد M0-F المتفق عليه. لذلك `git diff --check` وحده لا يثبت مراجعة diff للملفات الجديدة؛ عُوّض بفحص format/analyze/tests/whitespace.

## القبول والمرحلة التالية

تحققت معايير M0-D الآلية: session restore، فصل الأدوار، 401 والسباقات، فشل التخزين، إلغاء الطلبات والـretry، DI disposal، redirects، العربية/RTL، فحص OpenAPI، وعدم تسريب Bearer العام. **الحالة اليدوية: بانتظار مالك المشروع.** نطاق M0-E المقترح بعد موافقة مستقلة: عناصر UI المشتركة وshells من مراجع PNG الطالب المعتمدة، مراجعة DQ-003 وشكل اختيار الدور، دون فتح ميزات M1 أو المريض قبل مواعيدهما.

## Manual Testing Checklist

هذه اختبارات **يدوية ينفذها المالك**؛ اختبارات Codex الآلية موثقة أعلاه. لا تُدخل token يدويًا ولا تستخدم حسابًا وهميًا في التطبيق.

| ما يفتحه المالك | الإعداد المطلوب | الخطوات الدقيقة | المتوقع | الحالات الطرفية | لقطة/سجل؟ |
|---|---|---|---|---|---|
| التطبيق لأول مرة | تثبيت نظيف بلا جلسة. أمر المالك: `fvm flutter run`؛ لا يحتاج backend ولا `API_BASE_URL` لهذا السيناريو | افتح التطبيق وانتظر انتهاء splash | اختيار الدور بالعربية وRTL | إذا كان سجل سابق موجودًا، استخدم اختبار الإعادة أدناه بدل اعتبارها أول مرة | لقطة فقط إذا ظهر خطأ بصري؛ سجل عند التعطل |
| دخول الطالب المؤقت | لا إعداد إضافي | اضغط «طالب»، اقرأ النص، ثم سهم الرجوع أو «العودة إلى اختيار الدور» | صفحة تخبر أن الدخول الفعلي في M1-A، ثم تعود لاختيار الدور؛ لا جلسة موثقة | زر رجوع النظام قد يخرج من التطبيق لأن الصفحات المؤقتة تستخدم `go`؛ اختبر سهم الصفحة المخصص | لقطة إذا تعطل التنقل، وسجل عند استثناء |
| مدخل المريض المؤجل | لا إعداد إضافي | اضغط «مريض»، ثم العودة | رسالة تأجيل المريض بعد الطالب؛ لا واجهة مريض فعلية | التبديل طالب ← مريض ومريض ← طالب عبر اختيار الدور | لقطة إذا ظهر محتوى مريض غير متوقع |
| إغلاق وإعادة فتح | بلا جلسة موثقة | أغلق التطبيق وافتحه | يعود اختيار الدور؛ لا تتحول عملية اختيار الدور وحدها إلى تسجيل دخول | كرر بعد اختيار الطالب أو المريض فقط | سجل إذا ظهرت صفحة محمية |
| retry لاستعادة جلسة حقيقية **إن كانت موجودة مسبقًا** | `API_BASE_URL` صريح ينتهي `/api/` ويشير إلى Laravel متاح؛ Android emulator: `fvm flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/`؛ iOS simulator: `fvm flutter run --dart-define=API_BASE_URL=http://127.0.0.1:8000/api/`؛ الجهاز الفعلي يستخدم عنوان LAN صحيحًا. لا تُنشئ رمزًا يدويًا | افتح التطبيق مع جلسة قديمة، افصل الشبكة، اضغط «إعادة المحاولة» بعد عودتها | عند الانقطاع تظهر retry ويبقى السجل؛ بعد عودة الشبكة تحقق `/me` الصحيح أو تنتهي الجلسة إن رد الخادم 401 | إذا لم توجد جلسة سابقة فهذا السيناريو **غير قابل للاختبار يدويًا في M0-D**؛ 403/429 لا يعنيان خروجًا | سجل خطأ منقح عند اختلاف النتيجة؛ لقطة شاشة للرسالة فقط |

المالك أكد سابقًا نجاح اختبار التطبيق السابق بصورة عامة، دون تفاصيل أجهزة أو سيناريوهات M0-D. لا تُنسب هذه النتيجة إلى اختبارات M0-D اليدوية. اختبار backend runtime بواسطة Codex مؤجل لإذن مستقل.
