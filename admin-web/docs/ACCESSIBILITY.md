# Accessibility (F6)

Target: WCAG 2.1 AA, in the light and the dark theme, at any width down to 390 px and at 200 % zoom.

## Automated checks (run with the e2e suite)

| Check | Where | Result |
|---|---|---|
| axe-core, WCAG 2.0/2.1 A + AA rules (contrast included) on every route, light and dark, plus the wizard and a form with errors open | `e2e/f6-a11y.spec.ts` | **0 serious / critical** violations |
| No console warning or error on any page | same | none |
| A distinct Arabic `<title>` per page | same | yes («الدفعات · وِصال», …) |
| No page-level horizontal scroll at 1440 / 1100 / 860 / 520 / 390 px; targets ≥ 40 px below 860 px | `e2e/f6-responsive.spec.ts` | pass on every route |
| Theme: system default, persistence, `color-scheme`, applied before paint | `e2e/f6-theme.spec.ts` | pass |
| Earlier phases: skip link, focus trap + Escape + focus return, drawer by keyboard, RTL | `e2e/f0-a11y.spec.ts` | pass |

Axe runs with reduced motion and waits until no CSS transition is running, so it measures the settled colors.

## Manual keyboard checklist

Done keyboard-only in Chrome against the scratch backend on 2026-11-29 (a scripted walkthrough that only uses
Tab, Shift+Tab, Enter, Space, arrows and Escape, recording the focused element and its focus ring at every step).

### Sign-in and MFA
- [x] Tab order: email → password → «دخول»; every control shows the focus ring.
- [x] Enter in a field submits. **Fixed in F6:** when the MFA step replaces the form, focus now moves to «رمز التحقق»
  (it used to fall back to the page). Then «تحقق» → «استخدم رمز استرداد بدلاً من ذلك» → «رجوع إلى تسجيل الدخول».
- [x] Errors are `role="alert"` notes; field errors are linked with `aria-describedby` and `aria-invalid`.

### New-batch wizard
- [x] «دفعة جديدة» opens with Enter; focus goes to the dialog (its title is announced).
- [x] Tab cycles inside the dialog only (close → university → cancel → close …; disabled controls are skipped).
- [x] The university select opens with Enter, options change with the arrows, Enter selects, focus returns to the
  select; Tab then reaches the tier select.
- [x] Step progress is a `progressbar` with a name («خطوات دفعة جديدة», **added in F6**), `aria-valuenow` and text.
- [x] Escape closes; focus returns to «دفعة جديدة».

### Verification decision
- [x] A queue request opens with Enter (it is a link).
- [x] Reject reason: select with Enter / arrows; then Tab → «قبول وتوثيق» → «رفض».
- [x] «رفض» opens a confirmation dialog; Escape closes it and focus returns to «رفض».

### Recording a payment
- [x] Office rows open the statement with Enter (rows are focusable, `aria-current` on the selected one).
- [x] Amount → receipt → «تسجيل التحصيل»; Enter submits; an empty submit marks both fields `aria-invalid` with
  their messages linked.

### Changing a role
- [x] «تعديل: <name>» opens the dialog with Enter.
- [x] Role cards: the arrow keys move **and select** (fixed in F6: they used to move focus only; Space was
  needed), like native radios.
- [x] «حفظ» → the confirmation step («تغيير الدور من مدقّق إلى دعم…»); Escape closes and focus returns to the
  row's «تعديل» button.

### Everywhere
- [x] Visible focus: a 2 px ring, offset 2 px, on every control. The ring color passes 3:1 in both themes (light
  `#4c929c`, dark `#8cc0c7`).
- [x] Logical focus order follows the visual RTL order; the skip link «تخطَّ إلى المحتوى» is first and moves focus
  to `<main>`.
- [x] Dialogs and drawers: `role="dialog"`, named by their title, focus trapped, Escape closes, focus returns to
  the opener (Reka UI).
- [x] Every control has a label (`FormField` links `<label for>`; icon buttons have `aria-label`).
- [x] Tables: `<caption>` (visually hidden) and `<th scope="col">`; wide tables scroll inside their own region.
- [x] Tabs: `tablist` (named «أقسام الجامعة»), `tab`, `aria-selected`; arrows move between tabs.
- [x] Progress: the wizard steps and the Home readiness bars are `progressbar`s with values and a name.
- [x] Live regions: the toast region is a permanent polite live region (**F6**: it used to set `role="status"` on
  each new toast, which screen readers may miss); error toasts are `alert`s; loading states are `status`.
- [x] Landmarks: one `<nav>` (named «القائمة الرئيسية»), one `<main>`, the toast region; one `<h1>` per page.
- [x] Page language and direction: `<html lang="ar" dir="rtl">`; serials and codes are `dir="ltr"` inside.
- [x] `prefers-reduced-motion`: transitions and animations drop to ~0 ms (checked: 0.00001 s).
- [x] 200 % zoom (= a 720 px wide window at 1440): the top-bar layout, no page overflow on Home, batches, an office
  statement, panel users, a student profile.
- [x] Color is never the only signal: pills carry text; errors have text; required fields say so.
- [x] Contrast: AA in both themes; the light theme's muted and status texts were darkened slightly (design
  questions #98).

## Known limits

- Not tested with a real screen reader (VoiceOver / NVDA); roles, names and live regions were checked in the DOM
  and by axe.
- The MFA code field accepts the code but does not announce the 5-minute countdown continuously (it's a static
  line, `aria-live="off"`, to avoid chatter); a code sent after expiry gets an error note.
