# F4 visual comparison (1440 px)

App screenshots (`app-*.png`, this folder) against the exported frames (`../screens/NN · *.png`).
Taken with `node scripts/screenshots.mjs F4` against the scratch e2e backend. All data was created through
the real API: a university «جامعة البعث» with four offices (prepaid overdue, consignment with three real
activations and payments, empty, prepaid settled) and test students. The names are the frames' mock names used as
test data; phones and university numbers are generated. Card codes from the one-time CSV stayed in memory.

| Frame | App screenshot | Result |
|---|---|---|
| 37 كشف حساب متأخر | app-37-office-overdue.png | Matches: header with «إضافة مكتب», list (name with «متأخر», university, deal, amount due), statement title with the «مستحق» pill, summary rows, entries table, payment form with the balance as placeholder. Added: filter row (#69), «متأخر» pill and overdue note (#71), «تسوية يدوية» (#74). The overdue entries were backdated 34 days on the scratch database |
| 38 مكتب بلا حركات | app-38-office-no-entries.png | Matches: «لا مستحقات», «—», «لا حركات بعد. تظهر هنا عند استلام دفعة أو تفعيل بطاقاتها.» |
| 39 تحصيل بدون مبلغ | app-39-payment-without-amount.png | Matches: «اكتب المبلغ بالأرقام.» under the amount |
| 40 بعد تسجيل التحصيل | app-40-after-payment.png | Matches: new row «اليوم · دفعة نقدية · R-2301 · − ٢٠٬٠٠٠ ل.س» in green, pill and list updated, «آخر تسوية: اليوم», toast. Activations are one row each («تفعيل بطاقة · BTH-000051»), not grouped (#72) |
| 43 طالب موثّق | app-43-student-verified.png | Matches: table with status pills, profile with avatar letter, status pill, rows, «المقررات المفتوحة» with serial links and dates, action buttons and the manual-credit note. Added: filter row (#77), phone row; device id instead of «Android · d41f»; «ظاهر للمرضى» + «إخفاء» instead of «منشور · ٣ مهام» (#78); no simulator button |
| 44 بانتظار التوثيق | app-44-student-pending.png | Matches: «بانتظار التوثيق», «لا اشتراكات بعد.», «راجع وثيقته», «منح رصيد يدوي», «تصحيح الجامعة» |
| 45 منح رصيد يدوي | app-45-manual-credit.png | Matches: course, reason, ticket «TCK-000». The cap line appears only for support (#81); this is super admin |
| 46 بيانات ناقصة | app-46-manual-credit-missing-data.png | Same content, errors under the fields instead of one note (#81) |
| 47 تصحيح جامعة الطالب | app-47-change-university.png | Matches, with «لا يُحذف شيء.» added (#82) |
| — (not drawn) | app-extra-adjustment-form.png, app-extra-adjustment-review.png | Adjustment form and its review step (#74) |
| — (not drawn) | app-extra-overpayment-credit.png | Overpayment: «دفعة زائدة» note and «رصيد للمكتب» pill (#73) |
| — (not drawn) | app-extra-offices-overdue-filter.png | «متأخرة» filter |
| — (not drawn) | app-extra-change-university-confirm.png | Confirmation step of the move (#82) |
| — (not drawn) | app-extra-card-visibility-confirm.png | Hide the patient card, optional reason (#83) |

## What I can't match

1. Grouped activation rows («تفعيل ٢١٢ بطاقة · حتى …»): the API returns one entry per activation (backend_requests #23).
2. «منشور · ٣ مهام» and «Android · d41f»: not in the student detail (#21).
3. The simulator button «محاكاة تفعيل بطاقة» (not built).
4. Thousands separator «٬» in Tajawal (approved in F0).
