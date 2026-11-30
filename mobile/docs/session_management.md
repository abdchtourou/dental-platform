# إدارة الجلسة وعزل الدور — M0-D

## العقد وحدود الطبقات

`features/session/domain/session.dart` يعرّف `UserRole` و`SessionIdentity(role,userId)` وعقد `SessionRepository` وعمليات الاستعادة والتأسيس والخروج. لا يحوي الكيان رمز وصول أو بيانات ملف شخصي. `SessionRepositoryImpl` وحده يقرأ سجل `{role,token}` من `SessionRecordStore`، ويحوّل نجاح `/me` إلى الهوية المختصرة. تعبر نتائج repository الحد إلى Bloc بصيغة `Either<Failure,T>`؛ لا يعبر `DioException` أو secure storage إلى Domain. `SessionEstablished` قناة تسليم رمز من تسجيل دخول ناجح مستقبلي، وليست حالة واجهة، و`toString` لها لا يطبع الرمز. لم يُبنَ تسجيل الدخول في M0-D.

## دورة الحياة

| الحدث | التنفيذ | الحالة الظاهرة |
|---|---|---|
| `SessionStarted` / `SessionRetryRequested` | قراءة السجل ثم GET `student/me` أو `patient/me` بالرمز المؤقت | `Restoring` ثم `Unauthenticated` أو `Authenticated` أو `RestorationFailure` |
| `SessionEstablished(role,token)` | تنظيف السجل القديم، التحقق من `/me`، كتابة سجل جديد، فتح scope | `Restoring` ثم `Authenticated` أو فشل |
| `SessionLogoutRequested` | إيقاف وصول الميزات فورًا، محاولة POST `/logout` للدور الحالي، إلغاء الطلبات، حذف سجل الحساب | `SigningOut` ثم `Unauthenticated`؛ خطأ التخزين يذهب إلى `RestorationFailure` |
| `SessionExpired` | بعد 401 من طلب محمي للجيل الحالي فقط؛ إلغاء الجيل وتنظيف الحساب | `SigningOut` ثم `Unauthenticated` أو فشل التخزين |
| `SessionRoleSelected` | مسح الجلسة القديمة واختيار دور *غير موثق* | `SigningOut` ثم `Unauthenticated(selectedRole)` |

السجل الغائب ينتج `Unauthenticated`. السجل التالف أو الناقص يُحذف قبل المتابعة. خطأ قراءة/كتابة/حذف التخزين ينتج `StorageFailure` ويمنع فتح الميزات؛ عند فشل الحذف يعيد التطبيق محاولة التنظيف قبل استعادة أخرى في العملية الجارية. 401 في `/me` يمسح السجل؛ انقطاع الشبكة أو مهلة أو 5xx، وكذلك 403/429، يترك السجل محفوظًا ويعرض إعادة المحاولة. لا refresh token في Laravel؛ انتهاء صلاحية التوكن تحدده استجابة الخادم. مع `API_BASE_URL` غائب، أول تشغيل بلا سجل يفتح اختيار الدور دون خادم؛ وجود سجل محفوظ يعرض retry لأن التحقق مستحيل حتى تحديد العنوان.

`SessionBloc` مناسب هنا لأن أحداث البدء والخروج وانتهاء الصلاحية وتبديل الدور يمكن أن تتداخل وتكمل بترتيب مختلف. `Cubit` يكفي عادةً لحالة شاشة بسيطة، لكن Bloc يفصل مصادر الأحداث هنا. `_operation` يمنع نتيجة حدث قديم من نشر حالة جديدة. ينسق repository عمليات التخزين بالتسلسل ويستخدم `_epoch`، فيما يستخدم `RoleGuard` جيلًا للطلبات. لا نعتمد على تسلسل Bloc التلقائي.

يحمل `SessionExpired` رقم جيل الحارس الذي أصدر 401؛ إذا بدأ جيل أحدث قبل معالجة الحدث، يتجاهله Bloc. كذلك لا يسمح خطأ كتابة/حذف قديم بتغيير حارس جلسة أحدث بعد تغير `_epoch`.

## RoleGuard وDio

يصنف `ApiClient.classifyRoute` الطريقة والمسار النسبي القانوني بقائمة صريحة تطابق 39 عملية mobile في OpenAPI؛ المعرّفات الديناميكية أرقام موجبة فقط. المسارات العامة الخمسة هي تسجيل الدخول/التسجيل للدورين وGET academic-years، ولا يضاف لها Bearer. المسار المجهول أو طريقة غير معروفة أو عنوان مطلق أو Authorization مقدم من المستدعي يُرفض قبل adapter. يختار `RoleGuard` رمز الطالب لمسارات الطالب فقط ورمز المريض لمسارات المريض فقط. أثناء الاستعادة لا يصرح إلا GET `/me` المطابق؛ وعند الخروج لا يصرح إلا POST `/logout` المطابق بعد إيقاف صلاحيات الميزات.

كل طلب محمي يحمل `RequestAuthorization` مربوطًا بجيل وحالة إلغاء. تغير الجيل يلغي `CancelToken` لكل الطلبات المعلقة، بما فيها انتظار retry، ويمنع نتيجة قديمة من الوصول إلى decoder أو واجهة جديدة. 401 من الجيل الحالي فقط يطلق `SessionExpired` مرة واحدة؛ 401 من login عام أو جيل قديم لا يفعل ذلك. `SafeNetworkLogger` يكتب طريقة وفئة المسار والحالة والمدة فقط، بلا URL أو query أو header أو body أو token. لا يُتبع redirect.

## GetIt وGoRouter

`AppDependencies.create` هو composition root: يسجل secure store، `SessionRecordStore`، `InstallationId`، `RoleGuard`، `ApiClient` إن ضُبط العنوان، repository، `SessionScopeManager` و`SessionBloc`. لا تستخدم Widgets ولا repository موضع خدمة عالمي. `SessionScopeManager` يفتح scope واحدًا بعد نجاح `/me` فقط ويسجل `SessionIdentity` فيه. `clear()` ينتظر `popScope()`؛ أي cache أو stream خاص بالميزات مستقبلًا يجب تسجيله داخل هذا scope مع disposer. لا توجد caches أو اشتراكات ميزات في M0-D؛ لا ندّعي تنظيف ما لم يُنشأ بعد. تبقى هوية التثبيت في المستوى العام.

`AppRouter` يراقب stream حالات Bloc عبر `ChangeNotifier` قابل للتخلص، و`MaterialApp.router` يحافظ على العربية وRTL والثيم. `Initial/Restoring/SigningOut` تعيد `/splash`؛ فشل الاستعادة يذهب إلى `/retry`؛ غير الموثق إلى `/role` أو صفحة الدخول المؤقتة للدور المختار؛ الموثق إلى `/student/home` أو `/patient/home` وفق دوره فقط. الروابط العميقة المحمية أو للدور الآخر لا تفتح شاشة خاطئة. redirect يقرأ الحالة فقط ولا يبدأ شبكة، و`go` مع القاعدة المركزية يمنع العودة إلى صفحة محمية بعد الخروج.

## حدود متبقية

- لا واجهة login/register ولا backend runtime test في M0-D؛ التحقق الحي لـ `/me` والخروج ينتظر تسجيل دخول حقيقي ونتائج اختبار المالك. الحسابات الوهمية محصورة في الاختبارات.
- إذا أخفق حذف الرمز من secure storage ثم أُغلق التطبيق قبل نجاح إعادة التنظيف، فلا يمكن ضمان عدم بقاء السجل بين عمليتي تشغيل، خصوصًا إذا فشل إلغاء الرمز في الخادم أيضًا. تعرض الواجهة خطأ التخزين وتبقى مغلقة في العملية الجارية؛ يتطلب الحل الدائم تأكيد السلوك على الأجهزة وإستراتيجية إبطال موثوقة عند M0-F/الإصدار.
- تنظيف caches أو push subscriptions المستقبلية يتبع المرحلة التي تنشئها. M0-D يضمن التخلص من scope وموارد الاختبار المسجلة فيه؛ لا endpoint لإلغاء push حاليًا.
- `logout-all` موجود في العقد ومصنف ضمن الدور لكنه غير معروض في المنتج. BE-009 يخص نوع `revoked_tokens` فيه ولا يؤثر الخروج الفردي، الذي يعتمد على `logged_out` فقط.
