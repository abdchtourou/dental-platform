# F1 visual comparison (1440 px)

App screenshots (`app-NN-*.png`, this folder) against the exported frames (`../screens/NN · *.png`, 2x).
Data is the real local database, not the Figma mock content, so names, numbers and row counts differ.

| Frame | App screenshot | Result |
|---|---|---|
| 03 الجامعات | app-03-universities.png | Matches: header, add button, table columns, prefix in mono, «k / 7», status pills |
| 04 المقررات والمهام | app-04-university-courses.png | Matches: breadcrumb, status pill, journey card, tabs with counters, table + selected row, tasks side card, «تعديل المهام» |
| 05 فئات البطاقات | app-05-university-tiers.png | Matches: columns, «N يختارها الطالب», money «… ل.س», «N يوم» |
| 06 الدفعات | app-06-university-batches.png | Layout matches (seed has no batches, so the «لا دفعات بعد.» state shows). Action buttons have no icons (no asset, design_questions #32) |
| 07 الإعدادات | app-07-university-settings.png | Matches: two cards, prefix, validity, checkbox card, full-width save, linked offices, «إضافة مكتب». Seed prefix is not locked, so the lock line isn't visible here (covered in code) |
| 08 بلا مقررات | app-08-new-university-no-courses.png | Matches |
| 09 بلا فئات | app-09-new-university-no-tiers.png | Matches |
| 10 بلا دفعات | app-10-new-university-no-batches.png | Matches |
| 11 إضافة جامعة | app-11-add-university.png | Matches |
| 12 خطأ بالبادئة | app-12-add-university-prefix-error.png | Matches (error note at the bottom of the form) |
| 13 مقرر جديد | app-13-new-course.png | Matches; year options الرابعة/الخامسة instead of الثالثة (backend) |
| 14 تعديل مهام مقرر | app-14-edit-course-tasks.png | Matches; year select disabled (backend can't change it) |
| 15 فئة بطاقات جديدة | app-15-new-tier.png | Matches |
| 16 إضافة مكتب توزيع | app-16-add-office.png | Matches |
| 31 منتصف مسار التشغيل | app-31-new-university-mid-journey.png | Matches |

## What I can't match

1. **Next-step bar text** for the tier, batch and delivery steps: Figma has no description for them; the bar shows the
   title and the PRD button label only (design_questions #24).
2. **Step 7 button**: none, the simulator isn't built (#25).
3. **Icons**: trash and lock are raster crops of the frames (exact, but not vectors); the small icons on the batch action
   buttons are missing until their SVGs are exported (#31, #32).
4. **Course year**: 4th / 5th only, and read-only when editing (#22, #23).
5. **Thousands separator** «٬» is wider in Tajawal than in the Figma render (approved in F0).
