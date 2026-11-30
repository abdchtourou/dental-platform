# Design tokens

Extracted once from the Figma variables and text styles of section `215:3812` (page `2:75`) with
`get_variable_defs`, plus the radii, spacing and shadows read from the frames with `get_design_context`
(frames 01, 11, 12, 16, 17, 21, 25, 31, 32, 36 and the settings card of 07). Figma only defines a light theme.

In code: `src/styles/tokens.css` (CSS variables, the only place colors live) and `src/styles/main.css`
(Tailwind `@theme` mapping the variables to utilities such as `bg-surface-brand`, `text-text-muted`).
The dark values (F6) come from the PRD section 7 and are listed at the end.

## Colors (Figma variables)

| Figma variable | CSS variable | Light value | Used for |
|---|---|---|---|
| `surface/paper` | `--surface-paper` | `#fbfcfd` | Page background |
| `surface/white` | `--surface-white` | `#ffffff` | Cards, sidebar, inputs, dialogs |
| `surface/brand` | `--surface-brand` | `#315778` | Primary button, active nav item, current step |
| `surface/mist` | `--surface-mist` | `#e8f2f4` | Table header, icon tiles, next-step bar, soft button |
| `surface/mist-2` | `--surface-mist-2` | `#f4f9f9` | Upcoming steps, radio/checkbox cards |
| `surface/deep` | `--surface-deep` | `#0b2239` | (dark surfaces) |
| `surface/disabled-ink` | `--surface-disabled-ink` | `rgba(11,34,57,.18)` (`#0b22392e`) | BatchSteps connectors |
| `surface/canvas` | — | `#444444` | Figma canvas only, not used |
| `brand/primary` | `--brand-primary` | `#315778` | Focus ring of the current step |
| `brand/secondary` | `--brand-secondary` | `#8cc0c7` | Stat-card icons, focus ring |
| `brand/accent-imported` | `--brand-accent` | `#dd4728` | Nav count badges |
| `brand/deep` | `--brand-deep` | `#0b2239` | |
| `text/heading` | `--text-heading` | `#0b2239` | H1, metrics |
| `text/primary` | `--text-primary` | `#0b2239` | Body text |
| `text/secondary` | `--text-secondary` | `#4f6070` | Labels, table cells |
| `text/secondary-strong` | `--text-secondary-strong` | `#3c4a57` | CardPreview caption |
| `text/muted` | `--text-muted` | `#85919c` | Subtitles, metadata, group labels |
| `text/placeholder` | `--text-placeholder` | `#757575` | Input placeholders |
| `text/brand` | `--text-brand` | `#315778` | Links, active tab, brand text |
| `text/on-brand` | `--text-on-brand` | `#ffffff` | Text on brand or badge fills |
| `icon/brand` | `--icon-brand` | `#315778` | Icons, brand borders |
| `icon/on-brand` | `--icon-on-brand` | `#ffffff` | Icons on brand |
| `icon/secondary` | `--icon-secondary` | `#85919c` | Close icon |
| `line/soft` | `--line-soft` | `rgba(11,34,57,.09)` (`#0b223917`) | Card borders, dividers |
| `line/input` | `--line-input` | `rgba(11,34,57,.18)` (`#0b22392e`) | Inputs, secondary buttons |
| `line/control` | `--line-control` | `#767676` | Radio and checkbox borders |
| `line/section-outline` | — | `rgba(255,255,255,.1)` | Figma canvas only, not used |
| `functional/success` | `--success` | `#3e8e6e` | Done states |
| `functional/success-surface` | `--success-surface` | `#e7f2ed` | |
| `functional/warning-strong` | `--warning-strong` | `#a8781c` | Warnings, role chip |
| `functional/warning-surface` | `--warning-surface` | `#fbf3e3` | |
| `functional/error` | `--error` | `#c0564f` | Errors |
| `functional/error-surface` | `--error-surface` | `#faebea` | |
| `functional/neutral-surface` | `--neutral-surface` | `#eef1f4` | Neutral pills, upcoming step circles |
| `overlay/backdrop-strong` | `--overlay-backdrop` | `rgba(11,34,57,.5)` (`#0b223980`) | Modal / drawer backdrop |
| `effect/shadow-subtle` | `--shadow-subtle-color` | `rgba(11,34,57,.05)` | Dialog shadow, layer 1 |
| `effect/shadow-soft` | `--shadow-soft-color` | `rgba(11,34,57,.06)` | Card shadow |
| `effect/shadow-strong` | `--shadow-strong-color` | `rgba(11,34,57,.22)` | Dialog shadow, layer 2 |

## Typography (Figma text styles)

Fonts: **Tajawal** (400, 500, 700, 800) for all text and **IBM Plex Mono** (400, 500, 700) for serials, codes,
prefixes and ranges (always `dir="ltr"`). Bundled locally with `@fontsource`. Line height is 1.55 × size.

| Figma style | Class | Font | Size / line height | Use |
|---|---|---|---|---|
| ويب/Heading/Page | `type-page-title` | Tajawal 800 | 26 / 40.3 | H1 |
| ويب/Data/Metric Large | `type-metric-lg` | Tajawal 800 | 26 / 40.3 | Stat card value |
| ويب/Data/Metric | `type-metric` | Tajawal 800 | 20 / 31 | Pipeline values |
| ويب/Heading/Dialog | `type-dialog-title` | Tajawal 800 | 17 / 26.35 | Modal / drawer title |
| ويب/Heading/Section | `type-section-title` | Tajawal 700 | 15 / 23.25 | Card titles |
| ويب/Heading/Notice | `type-notice-title` | Tajawal 700 | 14 / 21.7 | Note titles |
| Mobile/Body/Default | `type-body` | Tajawal 400 | 14 / 21.7 | Body, nav items, inputs |
| Mobile/Heading/Content | `type-button` | Tajawal 700 | 14 / 21.7 | Buttons (44 px) |
| Mobile/Action/Segment | `type-tab` | Tajawal 500 | 14 / 21.7 | Tabs |
| ويب/Body/Supporting | `type-supporting` | Tajawal 400 | 13 / 20.15 | Page subtitle, KPI labels |
| ويب/Label/Default | `type-label` | Tajawal 500 | 13 / 20.15 | Field labels, chips |
| ويب/Label/Emphasis | `type-label-strong` | Tajawal 700 | 13 / 20.15 | Step titles |
| ويب/Action/Button Small | `type-button-sm` | Tajawal 700 | 13 / 1 | Small buttons (36 px) |
| ويب/Action/Link | `type-link` | Tajawal 500 | 13 / 20.15 | Links |
| Mobile/Body/Metadata | `type-meta` | Tajawal 400 | 12 / 18.6 | Hints, metadata |
| ويب/Body/Compact Metadata | `type-meta-compact` | Tajawal 400 | 12 / 17.825 | Step sub-lines |
| ويب/Label/Status | `type-status` | Tajawal 500 | 12 / 18.6 | Pills |
| ويب/Label/Status Emphasis | `type-status-strong` | Tajawal 700 | 12 / 18.6 | Current BatchSteps label |
| ويب/Table/Header | `type-th` | Tajawal 700 | 12 / 1 | Table header |
| ويب/Table/Cell | `type-td` | Tajawal 400 | 16 / 1 | Table cell |
| ويب/Table/Cell Emphasis | `type-td-strong` | Tajawal 500 | 16 / 1 | |
| ويب/Navigation/Section | `type-nav-group` | Tajawal 400 | 11 / 17.05 | Sidebar group labels |
| ويب/Label/Badge | `type-badge` | Tajawal 700 | 11 / 17.05 | Count badges, step numbers |
| ويب/Label/Counter | `type-counter` | Tajawal 500 | 11 / 17.05 | Tab counters |
| ويب/Mono/Eyebrow | `type-eyebrow` | Plex Mono 400 | 11 / 17.05, tracking 1.98 | «ADMIN CONSOLE» |
| ويب/Mono/Identifier | `type-mono-id` | Plex Mono 500 | 12 / 1, tracking .25 | Batch codes in tables |
| ويب/Mono/Range, Link Emphasis | `type-mono-strong` | Plex Mono 500 | 12 / 19.375, tracking .25 | Serial ranges |
| ويب/Mono/Metadata, Table Link, Code | `type-mono` | Plex Mono 400 | 12 / 19.375, tracking .25 | Serials in text |
| ويب/Field/Identifier, Mobile/Field/Code | `type-mono-field` | Plex Mono 400 | 14 / 21.7 | SerialInput, prefix input |
| Mobile/Mono/List Metadata | `type-mono-meta` | Plex Mono 400 | 12 / 18.6 | Role chip |

## Spacing, radii, sizes, shadows (read from frames)

- **Spacing scale used:** 2, 4, 6, 8, 10, 12, 14, 16, 18, 20, 24, 28, 32, 36, 48 px.
- **Layout:** sidebar 248 px (padding 28/20/20/20, item gap 2), content padding 32 px top and sides,
  48 px bottom, vertical gap 20 px; cards padding 20 px, inner gap 14 px.
- **Radii:** 20 dialog · 16 section card / table card · 14 stat card · 12 control, button (44), nav item, tile,
  note, input · 10 small button (36), CardPreview boxes · 8 icon button · 11 step circle (22 px) · 999 pill / chip.
- **Control heights:** input / select 46 · button 44 · small button 36 · chip 36 · nav item 42 · pill 26 ·
  close button 32 · checkbox / radio 20.
- **Shadows:** card `0 1px 1.5px var(--shadow-soft-color)` (table card `0 1px 3px`) · dialog and drawer
  `0 2px 4px var(--shadow-subtle-color), 0 24px 64px var(--shadow-strong-color)`.
- **Widths:** modal 580 px · drawer 480 px full height · wizard = modal.

## Cross-check with the PRD (section 7)

| PRD token | PRD light | Figma | Result |
|---|---|---|---|
| `--brand` | `#315778` | `surface/brand` `#315778` | Agree |
| `--secondary` | `#8cc0c7` | `brand/secondary` `#8cc0c7` | Agree |
| `--accent` | `#dd4728` | `brand/accent-imported` `#dd4728` | Agree |
| `--surface` / `--bg` | `#ffffff` / `#fbfcfd` | `surface/white` / `surface/paper` | Agree |
| `--fg` | `#0b2239` | `text/primary` `#0b2239` | Agree |
| `--warn` / `--succ` / `--err` | `#a8781c` / `#3e8e6e` / `#c0564f` | same | Agree |
| `--r-md` / `--r-sm` | «12px / 16px» | 12 for controls, 16 for cards, plus 8, 10, 11, 14, 20, 999 | **Disagree** (the PRD labels look swapped and the PRD lists only two radii). Figma wins. |
| Fonts | Tajawal + IBM Plex Mono | same | Agree |

Figma also has tokens the PRD doesn't list (surface/mist, mist-2, neutral-surface, the *-surface status
colors, line/*, overlay, shadows). They're all used.

## Dark theme (F6, PRD section 7 + derived; not in Figma)

`:root[data-theme='dark']` in `src/styles/tokens.css` redefines every color token; `public/theme-init.js` sets the
attribute before the first paint. «PRD» = given by the PRD; the rest is derived (design_questions #99–#101).
Every text pair was checked for WCAG AA (≥ 4.5:1; ≥ 3:1 for the focus ring).

| CSS variable | Light | Dark | Source |
|---|---|---|---|
| `--surface-paper` / `--surface-white` | `#fbfcfd` / `#ffffff` | `#0b1621` / `#112030` | PRD |
| `--surface-brand` (fills) | `#315778` | `#4979a1` | PRD `#4f82ad`, darkened for white text |
| `--brand-primary` / `--brand-secondary` | `#315778` / `#8cc0c7` | `#4f82ad` / `#8cc0c7` | PRD |
| `--brand-accent` | `#d44022` (Figma `#dd4728`) | `#e8664a` | PRD; light darkened for AA |
| `--surface-mist` / `--surface-mist-2` / `--neutral-surface` | `#e8f2f4` / `#f4f9f9` / `#eef1f4` | `#17304a` / `#142839` / `#1c2b3a` | derived |
| `--text-heading`, `--text-primary` | `#0b2239` | `#e6edf3` | PRD |
| `--text-secondary` / `--text-secondary-strong` | `#4f6070` / `#3c4a57` | `#a9b7c4` / `#c4d0da` | derived |
| `--text-muted`, `--icon-secondary` | `#616d78` (Figma `#85919c`) | `#8d99a3` | derived (AA) |
| `--text-placeholder` | `#757575` | `#888888` | derived |
| `--text-brand`, `--icon-brand` | `#315778` | `#739cbf` | derived (PRD brand is 3.6:1 as text) |
| `--text-on-brand` / `-on-accent` / `-on-success` / `-on-error` | `#ffffff` | `#ffffff` / `#0b1621` ×3 | derived |
| `--success` / `--success-surface` | `#34775c` (Figma `#3e8e6e`) / `#e7f2ed` | `#5db48f` / `#13302a` | PRD / derived |
| `--warning-strong` / `--warning-surface` | `#8e6518` (Figma `#a8781c`) / `#fbf3e3` | `#dcac4c` / `#33290f` | PRD / derived |
| `--error` / `--error-surface` | `#b34740` (Figma `#c0564f`) / `#faebea` | `#e47f77` / `#3a1c1c` | PRD / derived |
| `--line-soft` / `--line-input` | ink 9 % / 18 % | `#e6edf3` 10 % / 22 % | derived |
| `--line-control` | `#767676` | `#8d99a3` | derived |
| `--overlay-backdrop` | ink 50 % | black 60 % | derived |
| shadows (subtle / soft / strong) | ink 5 / 6 / 22 % | black 25 / 30 / 55 % | derived |
| `--focus-ring` | `#4c929c` (PRD `#8cc0c7` is 2:1 on white) | `#8cc0c7` | PRD in dark |
| `--logo-ink` | `#315778` | `#9dbcd8` | derived |
| `--selection-bg` / `--selection-fg` | `#cfe4ea` / `#0b2239` | `#2b4d6b` / `#e6edf3` | derived |
| `--print-paper` / `--print-ink` | `#ffffff` / `#0b2239` | same | card preview only |

The light values marked «Figma …» were darkened in F6 so that every text meets AA (design_questions #98).
