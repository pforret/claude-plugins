---
name: "<TODO: product name> interactions"
# Exact values for behaviour. Behaviour timing (toasts, undo windows, loading thresholds) is set
# here; animation timing is not: refer to design.md motion tokens as {design.motion.<name>}.
# Replace each value marked TODO.
feedback:
  toast-duration: 4000ms            # TODO: replace; how long a toast stays
  toast-position: bottom-right      # TODO: replace
  max-toasts: 3
toggles:
  saves: immediately                # immediately | on-submit
  undo: toast                       # toast | none
confirmation:
  destructive: hold-to-confirm      # hold-to-confirm | dialog | undo
  hold-duration: "{design.motion.hold-to-confirm}"
  undo-window: 5000ms
loading:
  skeleton-after: 300ms             # show a skeleton only when loading takes longer than this
  min-skeleton: 500ms               # once shown, keep it at least this long, so it does not flash
  hand-off: "{design.motion.surface-enter}"
forms:
  validate: on-blur                 # on-blur | on-submit | on-input
  required-marker: none             # none | asterisk | "(optional)" on optional fields
accessibility:
  wcag: AA
  focus-ring: "{design.colors.primary}"
  min-target: 44px
---

# Interactions

How the app behaves. Colours, type and timing tokens are in `design.md`.

## Overview

<TODO: the overall feel of interaction: immediate and forgiving (undo everywhere) or careful
(confirm first); keyboard-first or touch-first.>

## Feedback & States

Every action gets feedback within `{design.motion.state-change}`: a pressed state at once, a toast
when it finishes elsewhere. Hover, focus, pressed and disabled are distinct for every control.

## Toggles & Switches

A toggle saves immediately, with no Save button, and shows a toast with Undo when the change is
hard to see. Toggles are for on/off settings only; never for actions.

## Confirmation

Destructive actions use hold-to-confirm: the button fills over `hold-duration`; releasing early
cancels. Reversible actions do not ask first: they run and offer Undo for `undo-window`.

## Loading

Show a skeleton only after `skeleton-after`, keep it at least `min-skeleton`, and replace it with
the content in place (same size and position) using the `hand-off` motion. Never show a spinner
and a skeleton together.

## Forms & Validation

<TODO: when fields validate, where errors appear, how the submit button behaves while sending.>

## Navigation

<TODO: navigation pattern (sidebar, tabs, bottom bar), back behaviour, what opens in a dialog and
what gets its own page.>

## Accessibility

Meet WCAG `wcag`. Every control is reachable by keyboard with a visible focus ring; touch targets
are at least `min-target`. Honour `prefers-reduced-motion`.

## Do's and Don'ts

- Do give every action visible feedback.
- Do prefer Undo over "Are you sure?" dialogs.
- Don't block the whole screen for a local action.
- Don't move content when it finishes loading.
