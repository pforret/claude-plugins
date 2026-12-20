---
name: fix
description: '[this repo] Investigate one page, route, controller or component (by URL, route path or file), list where it breaks the design rules in docs/design/ (tokens, components, behaviour, brand terms, email or export rules, fit with the persona of that page), let the user choose which changes to apply, and apply them. Use when asked to "fix the design of /settings", "make this page follow our design", "fogue:fix https://app.test/invoices" or "what on this page breaks our style".'
argument-hint: "<url | route path | file>"
---

Read `reference/conventions.md` of this plugin (two folders up from this skill's folder) first, especially "Fixing a page".

The arguments are the target.

## FIX

1. If `docs/design/` does not exist, say that `/fogue:init` creates it and stop. If the arguments
   are empty, ask which page (URL, route path or file) and stop.
2. **Investigate** as "Fixing a page" steps 1–3 describe: find the code behind the target, compare
   it with the rule files it touches, and write the numbered findings with their class (safe or
   needs a decision). Show the files that serve the target first (route → controller/component →
   views), then the findings grouped by rule file. If there are none, say the page follows the
   rules and stop.
3. **Let the user choose.** Ask with AskUserQuestion, multi-select, one question per group of
   findings (at most 4 questions, at most 4 options each; group related findings into one option
   when there are more, and name the finding numbers in each label). Safe findings come first,
   marked "(Recommended)"; for a finding that needs a decision, offer the concrete alternatives as
   separate options. "Other" lets the user name findings by number or change one.
4. **Apply** only what was chosen, as "Fixing a page" steps 4–5 describe, and report. Findings that
   were not chosen are listed once at the end, so the user can run `/fogue:fix` again later.
   Do not commit.
