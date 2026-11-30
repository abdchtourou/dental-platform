# F5 visual comparison (1440 px)

App screenshots (`app-*.png`, this folder) against the exported frames (`../screens/NN · *.png`).
Taken with `node scripts/screenshots.mjs F5` against the scratch e2e backend. All data was created through the real
app APIs (a fully set-up «جامعة البعث» with a student, a task, bookings and reports from test patients; the seed
«جامعة دمشق» with a generated batch; test admins). Names, phones and report texts are test data (some reuse the
frames' mock names); the seed's own patients appear with English names. No real personal data.

| Frame | App screenshot | Result |
|---|---|---|
| 01 الرئيسية — جامعة قيد الإعداد | app-01-home-university-in-setup.png | Matches: four stat cards, journey with selector «جامعة دمشق (٤/٧)», current step ring, next-step bar «صدّر ملف الطباعة», «يحتاج إجراء» with icons and buttons, pipeline with arrows. Differences: one row per item key, not per batch (#94); «—» under printing (no batch code in the dashboard, #95); the owed card's net line and the rate card's hint are added (#93) |
| 02 الرئيسية — جامعة جاهزة | app-02-home-university-ready.png | Matches: all seven steps green, the green «تعمل بالكامل» bar, «جاهزية الجامعات» beside «يحتاج إجراء» (#96) |
| 58 المرضى والبلاغات | app-58-patients-and-reports.png | Matches: stats, booking rules (5 tiles), reports card with «N مفتوح», patients table. Added: status chips, the search box, the «x/٣» column (red at 3/3) and the read-only reminder (#85, #86) |
| 59 بلاغ مفتوح | app-59-report-open.png | Matches the layout and the three footer actions. More rows (phone, city, university, card, booking) and the history; the notification note is replaced by what each action does (#87) |
| 60 بلاغ مغلق | app-60-report-closed.png | Matches: «مغلق», only «إغلاق»; the history shows the warning and the closing with the admin's name |
| 61 مستخدمو اللوحة | app-61-panel-users.png | Matches: header with «دعوة مستخدم», name, role pills, Arabic permission text, last login. Added: email, MFA, status, actions; «أنت» on the own row (#88) |
| — (not drawn) | app-extra-invite-user.png | Invite form with role cards and the temporary password (#89) |
| — (not drawn) | app-extra-edit-user-confirm.png | Confirmation of a role change and a deactivation (#89) |
| — (not drawn) | app-extra-report-hide-card-confirm.png | Confirmation of «إيقاف ظهور كارته» (#87) |
| — (not drawn) | app-extra-account.png | My account and the password change (#91) |

## What I can't match

1. Per-batch / per-office «يحتاج إجراء» rows and the waiting batch codes in the journey: the dashboard API aggregates (#26, #31).
2. «مقبول · <student>» in the patients table: the API has the status only (#30).
3. Task-photo removal: no admin endpoint exposes photos (#25).
4. Thousands separator «٬» and the Arabic decimal «٫» in Tajawal (approved in F0).
