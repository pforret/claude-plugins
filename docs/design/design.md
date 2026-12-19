---
version: alpha
name: "fodo dashboard design system"
description: "Visual rules for the fodo dashboard: colours, type, layout, shapes, motion and components."
# Extracted by /fogue:init from plugins/fodo/dashboard/style.css (default scheme light-colors; dark-colors
# under colors.dark). The light-mono and dark-mono schemes are greyscale variants of the same tokens.
colors:
  primary: "#4F46E5"        # from plugins/fodo/dashboard/style.css (--primary)
  primary-hover: "#4338CA"  # from plugins/fodo/dashboard/style.css (--primary-hover)
  primary-active: "#3730A3" # from plugins/fodo/dashboard/style.css (--primary-active)
  primary-soft: "#EEF2FF"   # from plugins/fodo/dashboard/style.css (--primary-soft)
  on-primary: "#FFFFFF"     # from plugins/fodo/dashboard/style.css (--on-accent)
  secondary: "#06B6D4"      # from plugins/fodo/dashboard/style.css (--secondary; also the plan stage colour)
  tertiary: "#F97316"       # from plugins/fodo/dashboard/style.css (--tertiary; skipped stage)
  neutral: "#FAFAFA"        # from plugins/fodo/dashboard/style.css (--zinc-50, page background)
  muted: "#71717A"          # from plugins/fodo/dashboard/style.css (--zinc-500, captions and metadata)
  border: "#E4E4E7"         # from plugins/fodo/dashboard/style.css (--zinc-200)
  error: "#DC2626"          # from plugins/fodo/dashboard/style.css (--error-text)
  error-soft: "#FEF2F2"     # from plugins/fodo/dashboard/style.css (--error-soft)
  success: "#16A34A"        # from plugins/fodo/dashboard/style.css (--success-text)
  success-soft: "#F0FDF4"   # from plugins/fodo/dashboard/style.css (--success-soft)
  warning: "#F59E0B"        # from plugins/fodo/dashboard/style.css (--warning)
  stage-busy: "#EA580C"     # from plugins/fodo/dashboard/style.css (--busy, light-colors scheme)
  type-bug: "#E11D48"       # from plugins/fodo/dashboard/style.css (--type-bug)
  type-bug-bg: "#FFF1F2"    # from plugins/fodo/dashboard/style.css (--type-bug-bg)
  type-feature: "#2563EB"   # from plugins/fodo/dashboard/style.css (--type-feature)
  type-feature-bg: "#EFF6FF" # from plugins/fodo/dashboard/style.css (--type-feature-bg)
  type-change: "#7C3AED"    # from plugins/fodo/dashboard/style.css (--type-change)
  type-change-bg: "#F5F3FF" # from plugins/fodo/dashboard/style.css (--type-change-bg)
  light:
    surface: "#FFFFFF"      # from plugins/fodo/dashboard/style.css (--surface)
    on-surface: "#18181B"   # from plugins/fodo/dashboard/style.css (--zinc-900)
  dark:
    surface: "#18181B"      # from plugins/fodo/dashboard/style.css (dark-colors --surface)
    on-surface: "#F4F4F5"   # from plugins/fodo/dashboard/style.css (dark-colors --zinc-900)
    primary: "#818CF8"      # from plugins/fodo/dashboard/style.css (dark-colors --primary)
    on-primary: "#0F0F12"   # from plugins/fodo/dashboard/style.css (dark-colors --on-accent)
    neutral: "#0F0F12"      # from plugins/fodo/dashboard/style.css (dark-colors --zinc-50)
typography:
  headline-lg:
    fontFamily: Futura      # from plugins/fodo/dashboard/style.css (--font-head; fallbacks Century Gothic, Trebuchet MS, system-ui)
    fontSize: 1.6rem        # from plugins/fodo/dashboard/style.css (.card.repo-detail h2)
    fontWeight: 800
    lineHeight: 1.3
    letterSpacing: 0.015em
  headline-md:
    fontFamily: Futura      # from plugins/fodo/dashboard/style.css (--font-head)
    fontSize: 1.2rem        # from plugins/fodo/dashboard/style.css (.card > .head h2)
    fontWeight: 800
    lineHeight: 1.3
    letterSpacing: 0.01em
  body-lg:
    fontFamily: Palatino    # from plugins/fodo/dashboard/style.css (--font; fallbacks Palatino Linotype, Book Antiqua, Georgia, serif)
    fontSize: 15px          # from plugins/fodo/dashboard/style.css (body, .card.faq .md)
    fontWeight: 400
    lineHeight: 1.6
  body-md:
    fontFamily: Palatino    # from plugins/fodo/dashboard/style.css (--font)
    fontSize: 14px          # from plugins/fodo/dashboard/style.css (ul.items li, .md, table.detail)
    fontWeight: 400
    lineHeight: 1.5
  body-sm:
    fontFamily: Palatino    # from plugins/fodo/dashboard/style.css (--font)
    fontSize: 12px          # from plugins/fodo/dashboard/style.css (.kcard .meta, footer, time)
    fontWeight: 600
    lineHeight: 1.4
  label-md:
    fontFamily: Palatino    # from plugins/fodo/dashboard/style.css (.btn inherits --font)
    fontSize: 14px          # from plugins/fodo/dashboard/style.css (.btn)
    fontWeight: 600
    lineHeight: 1.2
  label-sm:
    fontFamily: Palatino    # from plugins/fodo/dashboard/style.css (.overline, small.type, table.detail th)
    fontSize: 11px
    fontWeight: 800
    lineHeight: 1.2
    letterSpacing: 0.09em
  code:
    fontFamily: ui-monospace # from plugins/fodo/dashboard/style.css (--mono; fallbacks SFMono-Regular, Menlo, monospace)
    fontSize: 0.85em        # from plugins/fodo/dashboard/style.css (code)
    fontWeight: 600
    lineHeight: 1
rounded:
  none: 0px
  sm: 4px                   # from plugins/fodo/dashboard/style.css (code, mark, small.type)
  item: 6px                 # from plugins/fodo/dashboard/style.css (.kcard, ul.items li)
  md: 8px                   # from plugins/fodo/dashboard/style.css (--radius: cards, buttons, notices, tables)
  lg: 12px
  full: 9999px              # from plugins/fodo/dashboard/style.css (pills in the top bar, dots)
spacing:
  xs: 4px
  sm: 8px
  md: 16px
  lg: 24px
  xl: 40px
  gutter: 12px              # from plugins/fodo/dashboard/style.css (.grid gap .75rem)
  max-width: 1600px         # from plugins/fodo/dashboard/style.css (.container)
motion:
  state-change:
    duration: 150ms         # from plugins/fodo/dashboard/style.css (.btn, .settings, list rows: transition .15s)
    delay: 0ms
    timingFunction: ease    # from plugins/fodo/dashboard/style.css (CSS default, no easing given)
  hover-lift:
    duration: 200ms         # from plugins/fodo/dashboard/style.css (.card.repo: box-shadow, transform .2s)
    delay: 0ms
    timingFunction: ease
  busy-spin:
    duration: 1000ms        # from plugins/fodo/dashboard/style.css (@keyframes busy-spin, 1s)
    delay: 0ms
    timingFunction: linear
  surface-enter:
    duration: 250ms
    delay: 0ms
    timingFunction: cubic-bezier(0.2, 0, 0, 1)
  surface-exit:
    duration: 150ms
    delay: 0ms
    timingFunction: cubic-bezier(0.3, 0, 1, 1)
  hold-to-confirm:
    duration: 800ms
    delay: 0ms
    timingFunction: linear
components:
  button-primary:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.on-primary}"
    typography: "{typography.label-md}"
    rounded: "{rounded.md}"
    padding: 8px            # from plugins/fodo/dashboard/style.css (.btn padding .5rem 1.125rem)
  button-primary-hover:
    backgroundColor: "{colors.primary-hover}"
    textColor: "{colors.on-primary}"
  button-primary-active:
    backgroundColor: "{colors.primary-active}"
    textColor: "{colors.on-primary}"
  button-primary-dark:
    backgroundColor: "{colors.dark.primary}"
    textColor: "{colors.dark.on-primary}"
  button-secondary:
    backgroundColor: "{colors.light.surface}"
    textColor: "{colors.primary}"
    typography: "{typography.label-md}"
    rounded: "{rounded.md}"
    padding: 8px
  input:
    backgroundColor: "{colors.light.surface}"
    textColor: "{colors.light.on-surface}"
    typography: "{typography.body-md}"
    rounded: "{rounded.sm}"
    padding: 8px
  card:
    backgroundColor: "{colors.light.surface}"
    rounded: "{rounded.md}"         # from plugins/fodo/dashboard/style.css (.card uses --radius)
    padding: 16px           # from plugins/fodo/dashboard/style.css (.card > .body 12px 16px)
  card-dark:
    backgroundColor: "{colors.dark.surface}"
    textColor: "{colors.dark.on-surface}"
    rounded: "{rounded.md}"
    padding: 16px
  kanban-card:
    backgroundColor: "{colors.light.surface}"
    typography: "{typography.body-md}"
    rounded: "{rounded.item}"
    padding: 8px
  page:
    backgroundColor: "{colors.neutral}"
    textColor: "{colors.light.on-surface}"
    typography: "{typography.body-lg}"
  page-dark:
    backgroundColor: "{colors.dark.neutral}"
    textColor: "{colors.dark.on-surface}"
  caption:
    textColor: "{colors.muted}"
    typography: "{typography.body-sm}"
  table-header:
    backgroundColor: "{colors.neutral}"
    textColor: "{colors.muted}"
    typography: "{typography.label-sm}"
  divider:
    backgroundColor: "{colors.border}"
    height: 1px
  code-inline:
    backgroundColor: "{colors.border}"
    textColor: "{colors.light.on-surface}"
    typography: "{typography.code}"
    rounded: "{rounded.sm}"
  badge-stage:
    backgroundColor: "{colors.secondary}"
    textColor: "{colors.on-primary}"
    typography: "{typography.label-sm}"
    rounded: "{rounded.sm}"
  badge-stage-busy:
    backgroundColor: "{colors.stage-busy}"
    textColor: "{colors.on-primary}"
  badge-stage-skipped:
    backgroundColor: "{colors.tertiary}"
    textColor: "{colors.on-primary}"
  pill-count:
    backgroundColor: "{colors.primary-soft}"
    textColor: "{colors.primary}"
    rounded: "{rounded.full}"
  badge-type-bug:
    backgroundColor: "{colors.type-bug-bg}"
    textColor: "{colors.type-bug}"
    typography: "{typography.label-sm}"
    rounded: "{rounded.sm}"
  badge-type-feature:
    backgroundColor: "{colors.type-feature-bg}"
    textColor: "{colors.type-feature}"
    typography: "{typography.label-sm}"
    rounded: "{rounded.sm}"
  badge-type-change:
    backgroundColor: "{colors.type-change-bg}"
    textColor: "{colors.type-change}"
    typography: "{typography.label-sm}"
    rounded: "{rounded.sm}"
  alert-error:
    backgroundColor: "{colors.error-soft}"
    textColor: "{colors.error}"
    rounded: "{rounded.md}"
    padding: 8px            # from plugins/fodo/dashboard/style.css (.notice.error padding .5rem .75rem)
  alert-success:
    backgroundColor: "{colors.success-soft}"
    textColor: "{colors.success}"
    rounded: "{rounded.md}"
    padding: 8px            # from plugins/fodo/dashboard/style.css (.notice)
  alert-warning:
    backgroundColor: "{colors.light.surface}"
    textColor: "{colors.warning}"
    rounded: "{rounded.md}"
    padding: 8px
---

# Design

The visual rules of this app. Behaviour lives in `@interactions.md`, names and terms in
`@brand.md`, emails in `@email.md` and exports (PDF, CSV, Excel, images, SVG) in `@exports.md`.

## Overview

The fodo dashboard is a local developer tool for one person: it shows the todo items of every repo
on the machine. It should feel dense, calm and professional: many items per screen, quiet zinc
greys, and colour only where it carries meaning (an item's stage or type, an error).

## Colors

- **Primary:** the one colour for the most important action on a screen and for links.
- **Secondary:** borders, captions, metadata.
- **Tertiary:** a rare accent for highlights; never for body text.
- **Neutral:** the page background.
- **Error, success, warning:** only for status, never for decoration.

Light and dark surfaces are grouped under `light` and `dark`. Extracted from the dashboard's default
`light-colors` scheme (indigo primary, cyan secondary, orange tertiary on zinc greys); `dark` holds the
`dark-colors` values that differ. Each item type (bug, feature, change) has a text colour and a soft
background (`type-*`, `type-*-bg`), and each stage a badge colour (busy is `stage-busy`, plan is
`secondary`, skipped is `tertiary`, done is `success`). The user can switch to the greyscale
`light-mono` and `dark-mono` schemes on /config; they keep the same token names.

## Typography

Headings, the logo and table headers use Futura (geometric sans, `headline-*`); body text uses
Palatino (`body-*`, `label-*`); code uses the system monospace (`code`). Both families can be
changed by the user on /config, so never hard-code a family: use the levels. Use the levels defined
in the tokens; do not invent sizes in between.

## Layout

Spacing follows the `spacing` scale (4 px steps). Content is at most `max-width` wide and centred.
A sticky top bar (logo, stage counts, buttons, FAQ and settings icons) sits above a `main.container`
and a centred footer. Repo cards sit in a 4-column grid with a `gutter` gap, dropping to 3 columns
below 1200px, 2 below 900px and 1 below 600px; detail tables and the kanban board stack below 700px.
The layout is dense: list rows and cards use small padding so many items fit on one screen.

## Elevation & Depth

Soft shadows in three steps (from plugins/fodo/dashboard/style.css: `--shadow-sm` for the top bar,
logos and kanban cards, `--shadow-md` for cards, `--shadow-lg` for hover), always paired with a 1px
`border` line. Cards get a subtle top-to-bottom gradient in their head. In the dark schemes the
shadows are darker and stronger. The spec has no shadow token, so the values stay in the stylesheet.

## Shapes

Corners use the `rounded` scale: `md` for buttons and inputs, `lg` for cards and dialogs, `full`
for avatars and pills. Do not mix sharp and rounded corners in one view.

## Motion & Micro-interaction

Feedback on a control (`state-change`) is immediate; surfaces that appear decelerate
(`surface-enter`) and leave faster (`surface-exit`). Honour `prefers-reduced-motion`. How each
pattern behaves (toggles, hold-to-confirm, skeletons) is described in `@interactions.md`.

## Voice & Content Strategy

Product names, spelling and the glossary are in `@brand.md#terminology`. Plain and
short, in sentence case. Buttons start with a verb ("Show someday / done / skipped"); no exclamation
marks. Empty states say what is missing in one line; error messages say what went wrong and what to
do next (e.g. which command to run).

## Components

Components take their values from the tokens above; states such as hover and pressed get their own
entries (`button-primary-hover`). Icons: inline SVG line icons in the Feather/Lucide style, 24×24 viewBox shown at 20px,
`stroke="currentColor"`, stroke width 2, round caps and joins (from plugins/fodo/dashboard/index.php,
the top bar). Project-type icons are the SVG brand marks in `plugins/fodo/dashboard/icons/` at 16px.

## Do's and Don'ts

- Do use the primary colour for one main action per screen.
- Do keep text contrast at WCAG AA (4.5:1) or better.
- Don't add colours, font sizes or radii that are not in the tokens.
- Don't use more than two font weights on one screen.
