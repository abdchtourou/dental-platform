# جرد التصميم والوظائف — تدقيق M0-A مع تحديث أصول M0-B

في M0-A لم توجد PNG. في M0-B وصلت **45 صورة طالب** مرقمة 01–45 داخل `design/screens/student/`، ولا تزال `design/screens/patient/` فارغة. أسماء الصور الكاملة وفهرستها في القسم أدناه. حقول `route` أدناه **مسارات Flutter مقترحة** للتخطيط، وليست شيفرة منشأة أو أسماء routes معتمدة. `Figma verified` يعني اسم إطار شوهد في metadata السابقة، و`inferred` يعني مطلبًا وظيفيًا من `MOBILE_APPS_PROMPT.md`/OpenAPI فقط. لا يحدد هذا الجرد تفاصيل مكونات غير متحققة.

| الشاشة أو الحالة | المصدر | Flutter route مقترح | الدور | الميزة | API اللازم (المسار نسبي إلى `/api`) | المرحلة | فجوة |
|---|---|---|---|---|---|---|---|
| 01 تسجيل الدخول | Figma verified `190:19378` | `/student/login` | student | auth | `POST /student/login` | M1 | PNG متاح |
| 02 إنشاء حساب | Figma verified `190:19401` | `/student/register` | student | auth | `GET /app/v1/academic-years`, `GET /app/v1/universities` مطلوب، `POST /student/register` | M1 | PNG متاح؛ endpoint الجامعات مفقود |
| 03 إنشاء حساب — الوثيقة مرفوعة | Figma verified `190:19426` | `/student/register/preview` | student | auth | `POST /app/v1/verification` بعد التسجيل | M1 | PNG متاح؛ تحقق ترتيب flow لاحقًا |
| 04 الرئيسية — الحساب قيد المراجعة | Figma verified `190:19451` | `/student/home` | student | home | `GET /student/me`, `GET /app/v1/verification` | M1 | PNG متاح |
| 05 تبويب المهام مقفل | Figma verified `190:19519` | `/student/tasks` | student | locked state | `GET /app/v1/subscriptions` عند التوثيق | M2/M3 | PNG متاح |
| 11 الوثائق الجامعية — قيد المراجعة | Figma verified `218:71752` | `/student/verification` | student | verification | `GET /app/v1/verification`, `POST /app/v1/verification` | M1 | PNG متاح |
| 12 الرئيسية — الحساب موثّق | Figma verified `218:71785` | `/student/home` | student | home | `GET /student/me`, `GET /app/v1/subscriptions` | M1/M2 | PNG متاح |
| 45 الوثائق الجامعية — موثّقة | Figma verified `218:73493` | `/student/verification` | student | verification | `GET /app/v1/verification` | M1 | PNG متاح |
| اختيار الدور/استعادة الجلسة | inferred | `/role`, `/splash` | shared | session | `GET /student/me` أو `GET /patient/me` | M0-D | لا إطار موثق؛ تصميم role gate من tokens يحتاج قرارًا |
| حالة رفض الوثيقة وإعادة إرسالها | inferred | `/student/verification` | student | verification | `GET/POST /app/v1/verification` | M1 | رقم الإطار وتفاصيله غير متحققة |
| تفعيل البطاقة ومسح QR | inferred | `/student/activate` | student | credits | `POST /app/v1/activations` | M2 | رقم الإطار وتفاصيله غير متحققة |
| الرصيد/المقررات/تفاصيل الرصيد | inferred | `/student/credits`, `/student/credits/:id` | student | credits | `GET /app/v1/subscriptions`, `GET /app/v1/subscriptions/{subscription}`, `GET /app/v1/courses/available`, `POST /app/v1/subscriptions/{subscription}/course` | M2 | تفاصيل الشاشة غير متحققة |
| إضافة/تعديل مهمة وصورها | inferred | `/student/tasks/:id` | student | tasks | `POST /app/v1/subscriptions/{subscription}/tasks`, `PATCH/DELETE /app/v1/tasks/{task}`, `POST/DELETE /app/v1/tasks/{task}/images` | M3 | تفاصيل الشاشة غير متحققة |
| قائمة حجوزات الطالب وتفاصيلها | inferred | `/student/bookings` | student | bookings | `GET /app/v1/bookings`، عمليات accept/reject/cancel/complete | M4 | تفاصيل الشاشة غير متحققة |
| تسجيل/دخول المريض | inferred | `/patient/register`, `/patient/login` | patient | auth | `POST /patient/register`, `POST /patient/login` | M5 | صفحة المريض وPNG غير متحققين |
| الملف الطبي | inferred | `/patient/profile` | patient | profile | `GET /app/v1/patient/medical-conditions`, `GET/PUT /app/v1/patient/profile` | M5 | التفاصيل غير متحققة |
| تصفح الأطباء والمرشحات والتفاصيل | inferred | `/patient/doctors`, `/patient/doctors/:id` | patient | discovery | `GET /app/v1/patient/filters`, `GET /app/v1/patient/doctors`, `GET /app/v1/patient/doctors/{student}` | M5 | التفاصيل غير متحققة |
| حجز المريض، قائمته، البلاغ | inferred | `/patient/bookings`, `/patient/bookings/:id` | patient | bookings | `GET/POST /app/v1/patient/bookings`, `GET /app/v1/patient/bookings/{booking}`, cancel/report | M6 | التفاصيل غير متحققة |
| الإشعارات/استرداد كلمة المرور/حذف الحساب | inferred | غير معتمد | shared | account | لا endpoints للجوال | M7/M8 | Backend وتصميم غير متاحين؛ BE-002/006/007 |

## فجوات الربط

- توجد PNG الطالب 01–45 للمطابقة البصرية في M1–M4؛ PNG المريض غير متاحة. `docs/design_tokens.md` يحتوي tokens لكنه يصف كثيرًا من سياق admin CSS؛ استخدامه للموبايل يكون بعد فحص الإطارات المعتمدة.
- توجد API بلا شاشة متحققة في هذا الجرد، خصوصًا `logout-all`، صور المهام وحالات أخطاء 404/409/423/429. قد تكون إطارات موجودة في Figma لكن لم تُفهرس هنا؛ لا نستنتج غيابها من عدم ظهورها في المقتطف السابق.
- توجد وظيفة بلا API: اختيار الجامعة العام، الإشعارات/device tokens، استرداد/تغيير كلمة المرور، حذف الحساب. راجع `docs/backend_requests.md`.
- الحالات التي يجب طلب مرجعها بصريًا: loading، empty، error/retry، validation، pending/expired booking، 403 verification، frozen card، وrole switch. هذه **حالات مطلوبة** وليست تصميمات مخترعة.
- `BRD-mvp.pdf` المذكور في التعليمات غير موجود في مجلدي Flutter/Laravel؛ `PRD-silah.pdf` المتاح يخص لوحة الإدارة ويُستخدم كخلفية تاريخية لا كمرجع شاشة جوال.

## صادرات الطالب المحلية (M0-B)

هذه الأسماء ملفات PNG محلية للمرجع البصري في المراحل اللاحقة، لا شاشات منفذة.

- `01 · تسجيل الدخول.png`
- `02 · إنشاء حساب.png`
- `03 · إنشاء حساب — الوثيقة مرفوعة.png`
- `04 · الرئيسية — الحساب قيد المراجعة.png`
- `05 · تبويب المهام مقفل.png`
- `06 · تبويب الحجوزات مقفل.png`
- `07 · تفاصيل المقرر — قبل الاشتراك.png`
- `08 · الرئيسية — الوثيقة مرفوضة.png`
- `09 · حسابي — قبل الاشتراك.png`
- `10 · الوثائق الجامعية — مرفوضة.png`
- `11 · الوثائق الجامعية — قيد المراجعة.png`
- `12 · الرئيسية — الحساب موثّق.png`
- `13 · مسح بطاقة الاشتراك.png`
- `14 · مسح — إدخال الرمز يدوياً.png`
- `15 · مسح — بطاقة مستخدمة.png`
- `16 · مسح — بطاقة من جامعة أخرى.png`
- `17 · مسح — دفعة معطّلة.png`
- `18 · مسح — بطاقة لم تُسلَّم.png`
- `19 · مسح — رمز غير صالح.png`
- `20 · اختيار المقررات.png`
- `21 · تم الاشتراك.png`
- `22 · الرئيسية — بعد الاشتراك.png`
- `23 · إدارة المهام — لم تُجهّز.png`
- `24 · تعبئة بيانات المهمة — فارغة.png`
- `25 · تعبئة بيانات المهمة — مكتملة.png`
- `26 · إدارة المهام — مهمة جاهزة.png`
- `27 · الرئيسية — المهام جاهزة للنشر.png`
- `28 · الحجوزات — الكارت غير منشور.png`
- `29 · معاينة الكارت — قبل النشر.png`
- `30 · معاينة الكارت — منشور.png`
- `31 · الرئيسية — حجز جديد.png`
- `32 · الحجوزات المستلمة.png`
- `33 · ملف المريض — مع تنبيه طبي.png`
- `34 · ملف المريض — بلا تنبيهات.png`
- `35 · رفض الحجز — اختيار السبب.png`
- `36 · الحالات المؤكدة.png`
- `37 · الحالات المؤكدة — حالة مُنجزة.png`
- `38 · الحجوزات — ألغاها المريض.png`
- `39 · الرئيسية — الكارت منشور.png`
- `40 · مؤشر التقدّم.png`
- `41 · تفاصيل المقرر — مشترك.png`
- `42 · حسابي.png`
- `43 · بياناتي.png`
- `44 · تعديل بيانات التواصل.png`
- `45 · الوثائق الجامعية — موثّقة.png`


## Monorepo upload note (2026-12-01)

The 45 student PNG references listed above remain in the original local `dental_app/design/screens/student/` directory. They were omitted from the GitHub monorepo at the owner’s request to reduce upload size. They must be transferred separately before visual implementation on another device.
