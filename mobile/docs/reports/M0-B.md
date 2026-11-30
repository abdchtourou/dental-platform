# تقرير WISAL — M0-B: أساس المشروع

**التاريخ:** 2026-11-30
**الحالة النهائية: PARTIAL.** اكتمل الأساس البرمجي والوثائقي واجتازت فحوصه الآلية، لكن تشغيل Android العملي ولقطة الشاشة لم يُنجزا: طلب الإذن لتشغيل `fvm flutter run` خارج sandbox رُفض، لذا لم أكرر المحاولة. لا يبدأ M0-C إلا بموافقة مستقلة.

## 1. FVM وGit

- `fvm --version`: **4.1.0**. فُحص `fvm use --help` ثم نُفذ `fvm use 3.41.5 --skip-pub-get --skip-setup` باستخدام نسخة مثبتة سلفًا. `.fvmrc` يثبت Flutter **3.41.5**، و`.fvm/flutter_sdk` يشير إلى `/Users/wonder/fvm/versions/3.41.5`.
- `fvm flutter --version` أكد Flutter **3.41.5** وDart **3.11.3**؛ `fvm dart --version` أكد Dart **3.11.3**. شرط `pubspec.yaml` هو `^3.11.3`، إذًا متوافق. Flutter العالمي 3.24.0/Dart 3.5.0 غير متوافق ولا يُستخدم. Cursor يقرأ `.fvm/flutter_sdk` من `.vscode/settings.json` دون فقد إعداد موجود (لم يكن الملف موجودًا).
- `fvm flutter doctor -v`: نجح مع تحذير **Android license status unknown**؛ Xcode 26.6 وCocoaPods 1.17.0. `fvm flutter devices`: محاكي Android 16، macOS، Chrome؛ فحص iPhone لاسلكي أظهر code -27. `fvm flutter emulators` فُحص في مرحلة التحقق السابقة؛ لا يلزم تشغيل محاكٍ جديد.
- تحققنا أن المشروع لم يكن ضمن Git آخر، ثم نُفذ `git init` محليًا. الحالة: `main` بلا أي commit، ولا remote ولا push ولا staging. `.fvmrc` و`pubspec.yaml` و`pubspec.lock` والمصدر والاختبارات والوثائق قابلة للتتبع في commit لاحق عند M0-F.
- `.gitignore` يغطي `.fvm/`, `.dart_tool/`, `build/`, caches، `.env*`، Firebase config، مفاتيح التوقيع والشهادات، `/docs/screenshots/`، `/private/` و`/medical-data/`. لم تُقرأ أسرار أو ملفات `.env`.

## 2. الحزم والبنية

`fvm flutter pub get` نجح. الحزم المباشرة المحلولة: `flutter_localizations` من SDK (lockfile `0.0.0`) لترجمة Flutter العربية، `intl 0.20.2` لتنسيق الأرقام، و`flutter_lints 6.0.0` للتدقيق. أبقينا `flutter_test` من SDK. لم تُثبت حزم Dio/Cubit/DI/router/storage/QR/Firebase أو `dependency_overrides`؛ تنتمي إلى مراحل سلوكها. تحذير Pub بوجود 8 نسخ أحدث غير متوافقة مع قيود الاعتماديات ليس فشل حل.

```text
lib/
  main.dart
  app/app.dart                   MaterialApp + FoundationView مؤقتة
  core/theme/app_theme.dart     ألوان وخطوط وثيم فاتح
  core/utils/digits.dart        تحويل أرقام غير حساسة وتنسيق عرض عربي
  l10n/app_ar.arb               المصدر العربي الوحيد
  l10n/app_localizations*.dart  ناتج gen-l10n
test/
  widget_test.dart
  digits_test.dart
assets/fonts/
  tajawal/                     400، 500، 700، 800 + OFL.txt
  ibm_plex_mono/               400، 500، 700 + OFL.txt
```

لم تُنشأ مجلدات ميزات فارغة. `features/student/<feature>` و`features/session` و`features/patient` و`features/shared` تُنشأ عند وجود سلوك فعلي في المراحل المعنية، بحدود Data/Domain/Presentation الموثقة في `architecture_plan.md`. للمطور المعتاد على Cubit/Dio: هذا المستوى يضبط `MaterialApp` والثيم والترجمة فقط؛ لا توجد state machine أو طلبات HTTP أو DTO أو repository أو role guard أو مسارات نهائية لادعاء اختبارها.

## 3. التصميم والخطوط والترجمة

- طبقنا القيم المثبتة في `docs/design_tokens.md`: brand `#315778`، accent `#DD4728`، text `#0B2239`، وألوان success/warning/error والسطح. `ThemeData` يستخدم Material 3 ووضعًا فاتحًا فقط. اختيار بعض تفاصيل عناصر Material الافتراضية مؤقت إلى مراجعة PNG؛ انظر DQ-006.
- صُدرت **45 PNG طالب** 01–45، كلها **780×1688** بكسل؛ فُهرست بأسمائها في `docs/design_inventory.md`. نسبة 2x محتملة وتحتاج تأكيد المصدر. `design/screens/patient/` ما زال بلا PNG. لم يُستدع Figma MCP، ولم تُنفذ أي شاشة من الصور.
- Tajawal 400/500/700/800 وIBM Plex Mono 400/500/700 أُخذت من [Google Fonts/Tajawal](https://github.com/google/fonts/tree/main/ofl/tajawal) و[Google Fonts/IBM Plex Mono](https://github.com/google/fonts/tree/main/ofl/ibmplexmono) مع `OFL.txt` لكل عائلة. تحققت صيغة TTF بـ `file`؛ الخطوط محلية ولا تتطلب تحميل runtime. لا وزن مفقود من الأوزان المطلوبة.
- `l10n.yaml` و`app_ar.arb` يولدان `AppLocalizations` بالعربية فقط؛ اتجاه `RTL` يأتي من Flutter localization، ويستخدم العرض `EdgeInsetsDirectional`. `FoundationView` للتمهيد الفني وليست تصميم منتج. `formatArabicNumber` يحوّل أرقام ناتج `intl` إلى Arabic-Indic صراحةً؛ `normalizeDecimalDigits` لإدخال رقمي غير سري فقط. كلمات المرور وأكواد التفعيل والتسلسل وأرقام الهاتف تُترك لقواعد الحقول/الخادم.
- أصبح الاسم المعروض المؤقت `وِصال` في `android/app/src/main/AndroidManifest.xml` و`ios/Runner/Info.plist`. بقي `com.example.dental_app` ومعرّفات المنصات الافتراضية placeholders حتى اعتماد الإصدار.

## 4. مزامنة Laravel وBE-008

قارنت الأربع وثائق بنسخ Laravel المحلية للقراءة فقط. `FLUTTER_NOTES.md` و`booking_rules.md` كانتا أقدم، ولم تتضمنا إضافات Flutter خاصة، فنسخت المصدر الأحدث بعد مراجعة الفرق. الأول أضاف academic years، عربية الأخطاء، `platform`، قواعد completion وتفاصيل admin؛ الثاني أضاف `all_templates` وإلغاء المريض للحجز المقبول. نسختا `card_qr_format.md` و`openapi.json` كانتا متطابقتين ولم تتغيرا. **BE-008 = resolved documentation sync**؛ بقية BE لم تُحل.

| الملف | SHA-256 المتطابق مع Laravel بعد M0-B |
|---|---|
| `FLUTTER_NOTES.md` | `253fff36a43bac63c4cde7e55a8226c665e6c682afef2c46482658eaa1650896` |
| `booking_rules.md` | `48958d83a5859ca020c5cd9b3673cf5c03cd638826d493db1c28a5eb73fad7fd` |
| `card_qr_format.md` | `36c18d911b8338c9129ef04b161836f5edb300833d74468d33e60a9565fcb3c3` |
| `openapi.json` | `46c64c8dde027f459c678834d0d0eaaa5f59b4c030a6c674accefb54a2a3d607` |

مصدر النسخ: `../dental-platform/docs/`، تعديلات المصدر مؤرخة محليًا في 2026-11-29. لم يُعدل Laravel أو OpenAPI.

## 5. الملفات المتغيرة

- **أُنشئت:** `.fvmrc`، `.vscode/settings.json`، `l10n.yaml`، `lib/app/app.dart`، `lib/core/theme/app_theme.dart`، `lib/core/utils/digits.dart`، `lib/l10n/app_ar.arb` وملفات الترجمة المولدة، `test/digits_test.dart`، 7 ملفات TTF وملفا OFL، وهذا التقرير.
- **عُدلت:** `.gitignore`، `pubspec.yaml`، `pubspec.lock`، `analysis_options.yaml`، `lib/main.dart`، `test/widget_test.dart`، AndroidManifest وInfo.plist، `AGENTS.md`، `docs/phase_status.md`، `docs/architecture_plan.md`، `docs/assumptions.md`، `docs/design_questions.md`، `docs/design_inventory.md`، `docs/frames_needed.md`، `docs/backend_requests.md`، `docs/FLUTTER_NOTES.md`، `docs/booking_rules.md`.
- **لم تُعدل:** Laravel، `docs/openapi.json`، `docs/card_qr_format.md`، أصول PNG، `docs/reports/M0-A.md`.

## 6. الأوامر والنتائج الفعلية

| الأمر | النتيجة |
|---|---|
| `fvm use --help` ثم `fvm use 3.41.5 --skip-pub-get --skip-setup` | pin ورابط SDK نجحا؛ تحذير cache محلي في FVM لم يمنع العمل |
| `fvm flutter --version`، `fvm dart --version`، `fvm flutter doctor -v`، `fvm flutter devices` | توافق SDK مثبت؛ تحذير تراخيص Android وفحص iPhone لاسلكي |
| `git init` | مستودع محلي على `main` بلا commit أو remote |
| `fvm flutter pub get` | نجح؛ `intl 0.20.2` |
| `fvm flutter gen-l10n` | نجح؛ يولد الملفات من `l10n.yaml` |
| `fvm dart format lib test` | نجح، نسق 3 ملفات من 8 |
| `fvm dart format --output=none --set-exit-if-changed lib test` | نجح؛ **0 ملفات متغيرة** |
| `fvm flutter analyze` | نجح؛ **No issues found** |
| `fvm flutter test` | نجح؛ **3/3 اختبارات**: startup/Arabic/RTL/theme، normalization، Arabic formatting |
| `fvm flutter run -d emulator-5554 --no-pub --no-resident` | لم يُنفذ؛ طلب الإذن خارج sandbox رُفض |

الاختبار الأول كشف أن `intl` أعاد أرقامًا لاتينية مع `ar`؛ أصلحت أداة العرض وأعدت الاختبارات والتحليل فنجحت. أوامر FVM proxy داخل sandbox اصطدمت بكتابة SDK cache (`engine.stamp: Operation not permitted`)، فأُعيدت فحوص البناء والتحليل المصرح بها خارج sandbox؛ لا fallback إلى Flutter العالمي.

## 7. القبول والعوائق والخطوة التالية

| معيار القبول | الحالة |
|---|---|
| FVM pin وSDK متوافق وCursor | PASS |
| Git محلي وتجاهل الملفات الحساسة، بلا commit | PASS |
| وثائق Laravel وBE-008 | PASS |
| الهيكل المحدود والثيم والخطوط والتعريب واسم التطبيق | PASS |
| pub get، gen-l10n، format، analyze، 3 اختبارات | PASS |
| تشغيل المحاكي ولقطة شاشة غير حساسة | NOT RUN: رُفض إذن التنفيذ؛ لا لقطة |
| عدم بدء M0-C أو ميزات الطالب/المريض | PASS |

**عوائق M0-B:** لا عائق للكود أو الفحوص الآلية؛ يبقى smoke test ولقطة الشاشة غير منجزين. **عوائق الميزات:** BE-001 قبل تسجيل الطالب، BE-017 قبل نموذج توثيقه، BE-014 في M2، BE-015 في M4؛ والبقية حسب `backend_requests.md`. **العوائق البصرية:** `BRD-mvp.pdf` وصفحة/صور المريض غير متاحة؛ ملفات الطالب متاحة ولا يمنع نقص المريض تطويره. **عوائق الإصدار:** معرف الحزمة النهائي، توقيع المتاجر، مراجعة تراخيص Android، وBE-007 حذف الحساب. لا يلزم حل هذه البنود لكتابة أساس M0-C، لكن M0-C نفسه غير معتمد بعد.

**القرار المعماري:** تركنا طبقات Data/Domain/Presentation وCubit/Dio إلى وجود حالة استخدام حقيقية، فبقي الأساس صغيرًا قابلًا للتشغيل. `MaterialApp` المشترك سيخدم الدورين مع عزل ميزاتهما لاحقًا؛ يبدأ M1–M4 بالطالب، ثم تُعرض مراجعة ميزاته للاعتماد قبل المريض. الصور المحلية هي المرجع البصري، وFigma MCP مغلق حتى إذن صريح.

**نطاق M0-C المقترح فقط بعد الموافقة:** إعداد `API_BASE_URL` وDio، نموذج `Failure`/معالجة JSON والأخطاء، تخزين آمن وحدود redaction، مع اختبارات مركزة لعقد الشبكة والأخطاء. لا login أو session أو role routing في M0-C إن بقيت مجدولة لـ M0-D.
