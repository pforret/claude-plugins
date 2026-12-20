# Fogue privacy policy

Fogue is a Claude Code plugin by Peter Forret. It runs entirely on your own computer. It collects
no personal data, has no server, uses no analytics or tracking, and sends nothing to the author or
to anyone else.

## What Fogue reads and writes on your computer

- **Your repository:** the rule files in `docs/design/` (`design.md`, `interactions.md`,
  `email.md`, `brand.md`, `exports.md`, `personas.md`). Fogue creates them from its templates and edits them when
  you run a `/fogue:` command. It never commits, pushes or deletes anything.
- **Your app's code, read-only:** `/fogue:init` reads style and theme files (Tailwind config,
  CSS and Sass, theme files, design-token JSON, font imports), the base layout templates, the
  framework configuration that points to them, the project manifests, logo or favicon file
  names, the README and the route files, to fill in the rule files. Personas are archetypes written
  from what the app does; Fogue reads no user accounts or customer data. It does not read files that hold secrets, never copies a
  secret into `docs/design/`, and never changes these files.
- **Your app's code, edited on request:** `/fogue:fix` and `/fogue:autofix` read the route,
  controller, components and views behind the page you name, and edit those files to follow the
  rules (`fix` only the changes you pick). They work from the source files only and never commit.
- **No hooks and no scripts:** Fogue ships no hooks and runs nothing in the background. The
  `rules` skill only makes Claude read `docs/design/` before design work.

## Nothing leaves your computer

Fogue uses no outside tools and no network. `/fogue:audit` checks the rule files by reading them.

## Contact

Questions: open an issue in the repository named in the plugin listing.
