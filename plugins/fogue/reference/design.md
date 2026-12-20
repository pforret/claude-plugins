---
version: alpha
name: "<TODO: product name> design system"
description: "Visual rules for <TODO: product name>: colours, type, layout, shapes, motion and components."
# Every value below is a neutral starter. Replace each one marked TODO with your own (or let
# /fogue:init extract them from the code). Keep values literal: hex colours, px/em/rem, ms.
colors:
  primary: "#1F4E79"        # TODO: replace; main brand colour, used for the primary action
  on-primary: "#FFFFFF"     # TODO: replace; text and icons on primary
  secondary: "#5B6770"      # TODO: replace; borders, captions, metadata
  tertiary: "#C2410C"       # TODO: replace; accent, used sparingly
  neutral: "#F7F7F5"        # TODO: replace; page background
  error: "#B42318"
  success: "#067647"
  warning: "#B54708"
  light:
    surface: "#FFFFFF"
    on-surface: "#1A1C1E"
  dark:
    surface: "#141618"
    on-surface: "#E6E8EA"
typography:
  headline-lg:
    fontFamily: Inter         # TODO: replace
    fontSize: 32px
    fontWeight: 600
    lineHeight: 1.2
    letterSpacing: -0.01em
  headline-md:
    fontFamily: Inter         # TODO: replace
    fontSize: 24px
    fontWeight: 600
    lineHeight: 1.25
  body-lg:
    fontFamily: Inter         # TODO: replace
    fontSize: 18px
    fontWeight: 400
    lineHeight: 1.6
  body-md:
    fontFamily: Inter         # TODO: replace
    fontSize: 16px
    fontWeight: 400
    lineHeight: 1.6
  body-sm:
    fontFamily: Inter         # TODO: replace
    fontSize: 14px
    fontWeight: 400
    lineHeight: 1.5
  label-md:
    fontFamily: Inter         # TODO: replace
    fontSize: 14px
    fontWeight: 500
    lineHeight: 1.2
rounded:
  none: 0px
  sm: 4px
  md: 8px
  lg: 12px
  full: 9999px
spacing:
  xs: 4px
  sm: 8px
  md: 16px
  lg: 24px
  xl: 40px
  gutter: 24px
  max-width: 1200px
motion:
  state-change:
    duration: 100ms
    delay: 0ms
    timingFunction: ease-out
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
    padding: 12px
  button-secondary:
    backgroundColor: "{colors.light.surface}"
    textColor: "{colors.primary}"
    typography: "{typography.label-md}"
    rounded: "{rounded.md}"
    padding: 12px
  input:
    backgroundColor: "{colors.light.surface}"
    textColor: "{colors.light.on-surface}"
    typography: "{typography.body-md}"
    rounded: "{rounded.sm}"
    padding: 8px
  card:
    backgroundColor: "{colors.light.surface}"
    rounded: "{rounded.lg}"
    padding: 24px
  card-dark:
    backgroundColor: "{colors.dark.surface}"
    textColor: "{colors.dark.on-surface}"
    rounded: "{rounded.lg}"
    padding: 24px
  page:
    backgroundColor: "{colors.neutral}"
    textColor: "{colors.light.on-surface}"
  alert-error:
    backgroundColor: "{colors.light.surface}"
    textColor: "{colors.error}"
    rounded: "{rounded.md}"
    padding: 12px
  alert-success:
    backgroundColor: "{colors.light.surface}"
    textColor: "{colors.success}"
    rounded: "{rounded.md}"
    padding: 12px
  alert-warning:
    backgroundColor: "{colors.light.surface}"
    textColor: "{colors.warning}"
    rounded: "{rounded.md}"
    padding: 12px
---

# Design

The visual rules of this app. Behaviour lives in `interactions.md`, names and terms in
`brand.md`, emails in `email.md` and exports (PDF, CSV, Excel, images, SVG) in `exports.md`.

## Overview

<TODO: two or three sentences on the look and feel: who uses the app, and whether it should feel
calm or lively, dense or spacious, playful or professional.>

## Colors

- **Primary:** the one colour for the most important action on a screen and for clickable text.
- **Secondary:** borders, captions, metadata.
- **Tertiary:** a rare accent for highlights; never for body text.
- **Neutral:** the page background.
- **Error, success, warning:** only for status, never for decoration.

Light and dark surfaces are grouped under `light` and `dark`; brand colours are the same in both.

## Typography

<TODO: which font for headings and which for body text, and why.> Use the levels defined in the
tokens; do not invent sizes in between.

## Layout

Spacing follows the `spacing` scale (4 px steps). Content is at most `max-width` wide and centred.
<TODO: grid, breakpoints, density.>

## Elevation & Depth

<TODO: shadows or flat? How cards, dialogs and menus stand out from the page.>

## Shapes

Corners use the `rounded` scale: `md` for buttons and inputs, `lg` for cards and dialogs, `full`
for avatars and pills. Do not mix sharp and rounded corners in one view.

## Motion & Micro-interaction

Feedback on a control (`state-change`) is immediate; surfaces that appear decelerate
(`surface-enter`) and leave faster (`surface-exit`). Honour `prefers-reduced-motion`. How each
pattern behaves (toggles, hold-to-confirm, skeletons) is described in `interactions.md`.

## Voice & Content Strategy

Product names, spelling and the glossary are in the Terminology section of `brand.md`. <TODO: tone of voice,
sentence case or title case, button label grammar, wording of empty and error states.>

## Components

Components take their values from the tokens above; states such as hover and pressed get their own
entries (`button-primary-hover`). Icons: <TODO: icon set and stroke, e.g. Lucide, 1.5 px>.

## Do's and Don'ts

- Do use the primary colour for one main action per screen.
- Do keep text contrast at WCAG AA (4.5:1) or better.
- Don't add colours, font sizes or radii that are not in the tokens.
- Don't use more than two font weights on one screen.
