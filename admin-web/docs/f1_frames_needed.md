# F1: frames to export

The Figma MCP is still rate-limited (checked 2026-11-27), so F1 can't read the frames it needs.
Please export each frame below from the Figma page **🖥 الأدمن · Admin** (file `Vvc2apzU37PsJ3BptELo39`)
as **PNG at 2x** into `design/screens/`, with exactly the file name given.

How: select the frame in the layers panel (search by node id with the link
`https://www.figma.com/design/Vvc2apzU37PsJ3BptELo39/?node-id=<id with - instead of :>`), then
Export → PNG → 2x. Export the whole frame (1440 px wide), including the sidebar and any open dialog.

| # | Frame (Arabic name) | Node id | File name | Used for |
|---|---|---|---|---|
| 03 | 03 · الجامعات | `215:4592` | `03-universities.png` | Universities table |
| 04 | 04 · جامعة دمشق — المقررات والمهام | `215:4812` | `04-university-courses.png` | University page: header, journey, tabs, courses table + tasks side card |
| 05 | 05 · جامعة دمشق — فئات البطاقات | `215:5072` | `05-university-tiers.png` | Tiers tab |
| 06 | 06 · جامعة دمشق — الدفعات | `215:5316` | `06-university-batches.png` | Batches tab (batches table filtered by university) |
| 07 | 07 · جامعة دمشق — الإعدادات | `215:5604` | `07-university-settings.png` | Settings tab: prefix, default validity, accept-activation, linked offices |
| 08 | 08 · جامعة جديدة — بلا مقررات | `215:5845` | `08-new-university-no-courses.png` | Empty state: courses |
| 09 | 09 · جامعة جديدة — بلا فئات | `215:6042` | `09-new-university-no-tiers.png` | Empty state: tiers (needs a course first) |
| 10 | 10 · جامعة جديدة — بلا دفعات | `215:6237` | `10-new-university-no-batches.png` | Empty state: batches |
| 11 | 11 · إضافة جامعة | `215:6432` | `11-add-university.png` | Add-university modal |
| 12 | 12 · إضافة جامعة — خطأ بالبادئة | `215:6684` | `12-add-university-prefix-error.png` | Prefix validation error |
| 13 | 13 · مقرر جديد | `215:6943` | `13-new-course.png` | New-course modal (year options, dynamic task list) |
| 14 | 14 · تعديل مهام مقرر | `215:7207` | `14-edit-course-tasks.png` | Edit-tasks modal |
| 15 | 15 · فئة بطاقات جديدة | `215:7480` | `15-new-tier.png` | New-tier modal |
| 16 | 16 · إضافة مكتب توزيع | `215:7744` | `16-add-office.png` | Add-office modal |
| 31 | 31 · جامعة جديدة — منتصف مسار التشغيل | `215:12440` | `31-new-university-mid-journey.png` | University page mid-journey (I have this one at 1x only) |

That's 15 files. Frames 01–02 (home) are F5; the offices finance frames (37–40) are F4.

As soon as the PNGs are in `design/screens/`, F1 can be built from them and from the tokens and
shared components that already exist (docs/design_tokens.md), with the visual comparison against them.
