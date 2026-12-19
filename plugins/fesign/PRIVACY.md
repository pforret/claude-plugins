# Fesign privacy policy

Fesign is a Claude Code plugin by Peter Forret. It runs entirely on your own computer. It collects
no personal data, has no server, uses no analytics or tracking, and sends nothing to the author or
to anyone else.

## What Fesign reads and writes on your computer

- **Your repository:** the rule files in `docs/design/` (`design.md`, `interactions.md`,
  `email.md`, `brand.md`, `exports.md`). Fesign creates them from its templates and edits them when
  you run a `/fesign:` command. It never commits, pushes or deletes anything.
- **Your app's code, read-only:** `/fesign:init` reads style and theme files (Tailwind config,
  CSS and Sass, theme files, design-token JSON, font imports), the base layout templates and the
  framework settings that point to them (for example Django `settings.py`, Spring
  `application.properties`, Rails `config/application.rb`), the project manifests (`package.json`,
  `composer.json`, `pyproject.toml`, `requirements.txt`, `pom.xml`, `build.gradle`, `Gemfile`),
  `.env.example` and logo or favicon file names, to fill in the rule files. It does not read `.env`
  or other secrets files, never copies a secret from a settings file into `docs/design/`, and
  never changes these files.
- **Your app's code, edited on request:** `/fesign:fix` and `/fesign:autofix` read the route,
  controller, components and views behind the page you name, and edit those files to follow the
  rules (`fix` only the changes you pick). For a page on your own machine (`.test`, `localhost`)
  they may fetch its HTML locally; they never fetch remote sites. They never commit.
- **No hooks and no scripts:** Fesign ships no hooks and runs nothing in the background. The
  `rules` skill only makes Claude read `docs/design/` before design work.

## The design.md validator

`/fesign:audit` checks `design.md` with Google's open-source validator, the npm package
`@google/design.md`. Fesign never installs it without asking. When you agree, it runs
`npm install -g @google/design.md` (or `npx -p @google/design.md designmd`), which downloads the
package from the npm registry; that download is between your computer and npm. The validator then
runs locally on `docs/design/design.md`. Declining skips the lint; nothing else changes.

## Contact

Questions: https://github.com/pforret/claude-plugins/issues
