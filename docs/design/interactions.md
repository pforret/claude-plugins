---
name: "fodo interactions"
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

The dashboard has no toasts: the result of an action (a save on /config, a run started, an edit) is a
`.notice` line at the top of `main`, green for success and red (`.notice.error`) for errors, carried
over the redirect as `?msg=` or `?err=` (from plugins/fodo/dashboard/index.php). Pages may reload
themselves every 60 seconds (`<meta http-equiv="refresh">`, not on /config).

Prefer inline feedback, next to what the user is looking at: copy-to-clipboard confirmations, form
field validation, toggle state changes, and any action where the user's focus is on a specific
element. Toasts are only acceptable for background processes completing (a run or an upload
finished), system notifications unrelated to the current task, and information users won't mind
missing.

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

A sticky top bar on every page (from plugins/fodo/dashboard/index.php): the fodo logo (links home),
pill counters per stage, buttons to show or hide someday/done/skipped, Agents and Runs, then the FAQ
and settings icons. No sidebar, tabs or bottom bar; the current page's button gets
`aria-current="page"`. Sub-pages (a repo, /faq, /config, /agents, /runs) start with a "← all repos"
breadcrumb back to home. An item opens in a side panel next to the board on wide screens (URL
fragment target) and inline below 900px; everything else is its own page, with no dialogs.

## Accessibility

Meet WCAG `wcag`. Every control is reachable by keyboard with a visible focus ring; touch targets
are at least `min-target`. Honour `prefers-reduced-motion`.

## Do's and Don'ts

- Do give every action visible feedback.
- Do prefer Undo over "Are you sure?" dialogs.
- Don't block the whole screen for a local action.
- Don't move content when it finishes loading.
