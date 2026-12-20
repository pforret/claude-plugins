---
name: rules
description: 'Apply this repo''s design rules from docs/design/ (design.md, interactions.md, email.md, brand.md, exports.md, personas.md). Use before any UI, component, page, screen, layout, styling, CSS or Tailwind work, a redesign or restyle, colours, fonts, icons, dark mode, toggles, dialogs, loading states or forms, before writing UI copy, onboarding, empty states, product names or error messages, before admin screens, and before building email templates or PDF, CSV, Excel, image or SVG exports. Only when the repo has a docs/design/ folder; otherwise do nothing.'
---

Read `reference/conventions.md` of this plugin (two folders up from this skill's folder) for the file shapes and which file covers what.

## RULES

1. If `docs/design/` does not exist in this repo, stop here silently: this skill does nothing.
2. Read the files the task touches, frontmatter first:
   - screens, components, styling → `design.md` and `interactions.md`
   - UI text, names, logos → `brand.md` (and design.md's Voice & Content Strategy)
   - emails → `email.md`, `brand.md`, design.md tokens
   - PDF, CSV, Excel, image, SVG → `exports.md`, `brand.md`, design.md tokens
   - UI copy, onboarding, empty states, permissions, admin screens → `personas.md` (the persona
     whose `routes` match the screen; the admin persona for admin screens)
3. Apply them while working:
   - Use only the tokens: colours, type levels, spacing, radii and motion from design.md. In code,
     use the app's existing variables or Tailwind classes that hold those values; do not hard-code a
     value that has a token, and do not introduce a colour, size or radius that is not in the tokens.
   - Follow the behaviour patterns of interactions.md and the names, spelling and terminology of
     brand.md exactly.
   - Write and lay out each screen for its persona: their words, skill, devices and
     accessibility needs.
   - Follow each file's Do's and Don'ts.
4. When the task needs something the rules do not cover (a new component, a new colour), say so,
   pick the closest existing token or pattern, and suggest `/fogue:add <rule>` to record the
   choice. When the user asks for something that breaks a rule, point out the rule and do what the
   user decides.
5. In the final message, name the rule files you followed in one line.
