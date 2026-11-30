# Missing design assets

No numbered frame is missing: all 62 are exported in `docs/screenshots/screens/`.

## Icons

Resolved in F3 (design_questions.md #54): icons are vectors from `lucide-vue-next` at the frames' size and stroke
(1.8), not pixel crops, so they follow the text color and adapt to the dark theme (F6). The 2x crops
(`src/assets/figma/*@2x-crop.png`) were deleted. No SVG export is needed any more.

| Icon | Where (frame) | Library icon |
|---|---|---|
| print | «تصدير للطبع» (17, 06), «تصدير وتعليمها «مطبوعة»» (25) | `Printer` |
| deliver | «تسليم لمكتب» (17, 06), «تأكيد التسليم» (26) | `Package` |
| qr | card-content note in the wizard (22) | `QrCode` |
| lock | prefix-lock warning (29), locked prefix line (07) | `Lock` |
| trash | remove a task row (13, 14) | `Trash2` |
| office | «no office» warning in the batch drawer (30) | `Building2` |

The sidebar, stat-card and note icons exported from Figma in F0 (`src/assets/figma/*.svg`) are real vectors
and are kept.
