# F2 visual comparison (1440 px)

App screenshots (`app-*.png`, this folder) against the exported frames (`../screens/NN · *.png`).
They were taken against the scratch e2e backend with data created through the API (real seed names,
not the Figma mock data). No CSV was downloaded for the screenshots.

| Frame | App screenshot | Result |
|---|---|---|
| 17 الدفعات — الكل | app-17-batches-all.png | Matches: header, chips with counts, columns, pills, next-step buttons with icons. Extra chip «بانتظار الموافقة» (a large batch is waiting); activation column «x من y» |
| 18 بانتظار الطباعة | app-18-batches-awaiting-print.png | Matches |
| 19 بانتظار التسليم | app-19-batches-awaiting-delivery.png | Matches |
| 20 لدى المكاتب | app-20-batches-at-offices.png | Matches |
| 21 دفعة جديدة ١/٣ | app-21-wizard-university-tier.png | Matches (progress fills right to left, approved #21) |
| 22 دفعة جديدة ٢/٣ | app-22-wizard-quantity.png | Matches, incl. the QR note (icon crop) |
| 23 دفعة جديدة ٣/٣ المراجعة | app-23-wizard-review.png | Matches: summary, mandatory checkbox, disabled «توليد الدفعة» |
| 24 جاهزة للتوليد | app-24-wizard-ready.png | Matches |
| 25 مولّدة: تصدير للطباعة | app-25-drawer-generated-export.png | Matches; format select offers CSV only; small «تعطيل الدفعة» section at the bottom (#43) |
| 26 مطبوعة: التسليم لمكتب | app-26-drawer-printed-deliver.png | Matches without the box-scanning note (#45) |
| 27 لدى المكتب | app-27-drawer-delivered.png | Matches; no «جرّب تفعيل بطاقة» (#47); footer «إغلاق» + «تعطيل الدفعة» |
| 28 معطّلة | app-28-drawer-disabled.png | Matches |
| 29 أول دفعة للجامعة | app-29-wizard-first-batch-prefix-lock.png | Matches (lock icon crop) |
| 30 مطبوعة ولا يوجد مكتب | app-30-drawer-printed-no-office.png | Matches |
| 32 مستهلكة | — | Not captured: producing it needs a code from the CSV. Covered by the e2e test (real activation) |
| 33 جاهزة للتفعيل | app-33-card-ready.png | Matches; the demo «جرّب:» links are replaced by the format hint (#48) |
| 34 غير مسلَّمة | app-34-card-not-delivered.png | Matches |
| 35 من دفعة معطّلة | app-35-card-disabled-batch.png | Matches |
| 36 غير موجودة | app-36-card-not-found.png | Matches |
| — (not drawn) | app-extra-drawer-pending-approval.png | Pending approval as the creator (#38) |
| — (not drawn) | app-extra-export-result.png | Export result with the one-time link (#40) |
| — (not drawn) | app-extra-disable-confirmation.png | Disable confirmation (#42) |

## What I can't match

1. Icons are raster crops of the frames (docs/frames_missing.md lists the SVGs needed).
2. PDF export, the simulator buttons and the box-scanning delivery note: not in the backend.
3. Activation counter shows «x من y» instead of the bare count (requested).
4. Thousands separator «٬» in Tajawal (approved in F0).
