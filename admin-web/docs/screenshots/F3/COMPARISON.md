# F3 visual comparison (1440 px)

App screenshots (`app-*.png`, this folder) against the exported frames (`../screens/NN · *.png`).
Taken with `node scripts/screenshots.mjs F3` against the scratch e2e backend. The data was created
through the real API: students registered and uploaded a synthetic 1×1 PNG; activations used real codes from
a one-time CSV (kept in memory) and wrong codes. **The document area is masked (magenta) in every
screenshot**, the names are test names, and the scratch documents were deleted afterwards. Seed rows
(Sara Haddad, Omar Khatib, Yara Full) use legacy codes (backend_requests #15).

| Frame | App screenshot | Result |
|---|---|---|
| 41 طلبات التوثيق | app-41-verification-review.png | Matches: queue (avatar letter, name, «جامعة دمشق · قبل …»), selected row in mist, detail card with status pill, document box (~380 px), data rows, info note, reason select, «قبول وتوثيق» (green) and «رفض» (red). Added: queue header with the pending count (#56), «تاريخ الرفع» (#63), the link countdown under the document (#58) |
| 42 رفض بدون سبب | app-42-verification-reject-without-reason.png | Matches: «اختر سبب الرفض ليصل للطالب.» in red under the select; the select also gets the red border (decision #3). The page scrolled to the error |
| 55 سجل التفعيل — الكل | app-55-activation-log-all.png | Matches: header and description, alert cards (icon tile, title, meta, pill, «تمت المراجعة»), chips, table columns, «فشل» / «نجح» pills, serial links. Added: alerts section title and status chips (#66), the filter card (#64), date under the time and the device id in place of «Android · 5f10» (#65). Alert details are the backend's English text (#13) |
| 56 الفاشلة | app-56-activation-log-failed.png | Matches |
| 57 الناجحة | app-57-activation-log-success.png | Matches (two real activations) |
| 62 لا طلبات | app-62-verifications-empty.png | Matches |
| — (not drawn) | app-extra-verifications-pick-one.png | No request opened yet: nothing audited (#55) |
| — (not drawn) | app-extra-verification-reject-confirm.png | Reject confirmation naming the reason (#60) |
| — (not drawn) | app-extra-fraud-review.png | Review an alert with an optional note (#66) |

States covered by the e2e tests but not captured (they would show a document): PDF download state, expired
link with «طلب رابط جديد», zoom lightbox, 409 messages.

## What I can't match

1. «Android · 5f10» and «خلال ١١ دقيقة — Android · e7c2»: the API has no device platform (#17) and the alerts have
   no structured subject (#13).
2. The illustration in the document box is mock content: the real document is shown there.
3. Alert titles are written per type in Arabic; the frame's titles carry counts («١٤ محاولة فاشلة من جهاز واحد») that
   the API only has inside the English text.
4. Thousands separator «٬» in Tajawal (approved in F0).
