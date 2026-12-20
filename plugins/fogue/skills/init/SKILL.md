---
name: init
description: '[once per repo] Set up design rules for this app in docs/design/ (design.md, interactions.md, email.md, brand.md, exports.md, personas.md) from templates, offer to extract the colours, fonts, radii, spacing, layout, navigation and brand names already in the code and a typical user (plus an admin when there is an admin area) from the routes (Tailwind, CSS/Sass variables, theme files, design tokens, and the base layouts and stylesheets of JS, Python, Java, Ruby and PHP frameworks such as Next.js, Remix, Express, Flask, Django, FastAPI, Spring, Vaadin, Rails, Sinatra, Laravel), then ask about what is still missing. Use when asked to "init fogue", "set up design rules", "create a design.md" or "document our design system".'
argument-hint: "[no-extract]"
---

Read `reference/conventions.md` of this plugin (two folders up from this skill's folder) first: layout, file shapes, extraction rules, deriving personas.

The arguments are empty or `no-extract`.

## INIT

1. **Copy the templates.** From the repo root, create `docs/design/` if needed. For each of
   `design.md`, `interactions.md`, `email.md`, `brand.md`, `exports.md`, `personas.md`: when it does not exist in
   `docs/design/`, copy the template of the same name from this plugin's `reference/` folder
   there unchanged. Never overwrite an
   existing file. Report which files were created and which already existed.
2. **Offer the extraction** (skip when the argument is `no-extract`). Detect the stack from its
   project manifest files (the conventions list them per stack; a repo may hold several, e.g. a Django API with a Next.js `frontend/`), then look for the
   sources the conventions list under "Extracting from code" for that stack: its base layout, its
   styles and theme config, its fonts (a quick search; skip the folders listed there). If none exist, say so and go to step 3. Otherwise ask with AskUserQuestion:
   "Extract the design values found in <the source files> into docs/design/design.md, and derive
   the personas?", options "Extract (Recommended)" (read them, show what was found, then merge) and
   "Skip" (keep the starter values and the placeholder persona).
   - **Extract:** read the sources and map them as the conventions describe. Show a compact
     summary before writing: per token group the values found and the source file, plus what could
     not be used and why (a `var()`, a function). Then merge into `docs/design/design.md`: replace
     unset values (still equal to the template's starter value, or `<TODO: …>`; see the conventions)
     and add new tokens, each with a `# from <path>` comment; never replace a value that differs from
     the template. Map dark-mode values (`.dark`, `[data-theme=dark]`) onto `colors.dark`. Keep
     `components` references valid: when a referenced token is renamed or dropped, point the
     reference at the new name. Fill `brand.md`
     names and logo/icon paths the same way. From the base layout, fill the prose of design.md's Layout
     section (container, grid, breakpoints) and interactions.md's Navigation section (sidebar, top
     bar, where flash messages appear) where they still hold a `<TODO: …>`. Update the prose of
     design.md's Colors and Typography sections to name what was extracted.
   - **Personas** (with Extract): derive them as "Deriving personas" in the conventions describes:
     one typical user, plus an admin when an admin area is found. Show them in the same summary
     (id, role, tasks, routes, and which source each came from) and write them into
     `docs/design/personas.md` with the design values.
3. **Ask about what is still missing.** List the `<TODO: …>` placeholders and `# TODO` starter
   values that remain in the rule files. Ask one AskUserQuestion round, at most 4 questions, only
   about those, picking from: product and company name; brand colours (primary, accent); heading
   and body fonts; which emails the app sends; PDF paper size, page numbers, watermark; CSV delimiter
   and decimal separator, Excel yes/no. Give concrete options (recommended first) and let "Other"
   carry exact values. Write the answers into the right keys and sections; leave the rest as
   placeholders.
4. **Check** design.md as `/fogue:audit` does (see "What audit checks" in the conventions) and fix
   any error you introduced.
5. **Report** the files in `docs/design/`, what came from the code, the personas written (and
   whether an admin area was found), what came from the answers, how
   many placeholders are left, and the next steps: `/fogue:add <rule>` to add rules,
   `/fogue:audit` to check them. Do not commit.
