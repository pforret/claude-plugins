# Gotchas

One line each, newest last. Start a line with `path/to/file:` and the session-start hook shows it when that file is in your diff.

- 2026-10-28 plugins/fodo/scripts/fodo.sh: reindex writes an index.md into every stage folder under set -e, so mkdir -p every folder in reindex first; old repos lack the newer ones
- 2026-10-28 plugins/fodo/scripts/fodo.sh: in session(), the busy block exits 0 early; anything that must print without busy items goes before it
- 2026-10-28 plugins/fodo/scripts/fodo.sh: inside $(…), [ -t 1 ] is always false and stdout is captured; check the terminal before the substitution and print prompts to stderr (see pick/pick_one)
- 2026-10-28 plugins/fodo/scripts/fodo.sh: fzf under `script -q /dev/null` draws nothing until the pty has a size; run `stty rows 40 cols 140` first when checking fzf output (selection keys still work without it)
- 2026-10-28 plugins/fodo/scripts/fodo.sh: fzf `--with-nth 1..-2` also hides the last field (item path) from search, but the chosen line comes back whole, so `{-1}` in --preview and the row parsing still get the path
- 2026-10-29 plugins/fodo/scripts/web.sh: php -S without a router serves index.php (200) for any missing path, so tests cannot assert a 404; check removed files on disk
- 2026-10-29 tests/web.bats: ?repo=N indexes do not follow repos.csv order; look a repo's index up from the card links (?repo=N'>name<)
- 2026-10-29 plugins/fodo/dashboard/icons: rust, java (openjdk) and ios are #000000 and need the dark-scheme filter:invert rule in style.css; Simple Icons has no Java mark
- 2026-10-29 docs/todo/: the index.md files are rewritten by whichever fodo.sh runs last; a session on an older installed plugin reverts the table format, so reindex with the working copy before checking them
- 2026-10-29 tests/fodo.bats: index rows pad the ID to 2 digits (`| B1  |`, `| 1  |`), so greps like `| B1 |` no longer match
- 2026-10-30 plugins/fodo/dashboard/faq.md: every skills/<name>/ needs a '### /fodo:<name>' section and a '(#fodo-<name>)' link here, or tests/web.bats fails
- 2026-11-01 plugins/fodo/scripts/semver.sh: under set -o pipefail an empty 'git tag | grep' pipeline exits non-zero; add || true or the helper dies on repos without tags
- 2026-11-01 bin/release.sh: --help prints the header by line numbers (sed -n '2,9p'); widen the range when adding header comment lines
- 2026-11-06 plugins/fodo/reference/changelog.md: a promotion rewrites the [Unreleased]: footer link base; it is the one existing line the changelog skills may change
- 2026-12-09 tests/web.bats: bats run() declares a local T, so a helper function called through `run` sees T=1; use another variable ($TMP) inside such helpers
- 2026-12-09 plugins/fodo/scripts/agent.sh: the real claude CLI reads a prompt that starts with a dash as an option and exits; always pass the prompt after '--'
- 2026-12-09 plugins/fodo/scripts/agent.sh: under acceptEdits the allowlist only matches a helper call that is the whole command (no heredoc, pipe, && or ;); headless rules must say 'as a single command' and hand data over in a file
- 2026-12-09 plugins/fodo/scripts/valet.sh: after ~/.claude/todo/dashboard is re-pointed, PHP under Valet keeps serving the previous plugin version for about 100 seconds; wait before judging a change on fodo.test
- 2026-12-13 plugins/fodo/scripts/agent.sh: dashboard plan runs default to auto, not acceptEdits: under acceptEdits a headless plan cannot run node, npm or tests (refused, no prompt), so it plans blind; add stays acceptEdits.
- 2026-12-19 plugins/fogue/skills/audit/SKILL.md: call Google's validator as designmd (npx -p @google/design.md designmd lint <file>); the design.md bin name breaks on Windows
- 2026-12-19 plugins/fogue/reference/design.md: the official linter warns about every colour token no component references (orphaned tokens); keep a component per colour so the template stays warning-free
- 2026-12-19 plugins/fogue/: a headless claude -p --plugin-dir session cannot read the plugin's reference files without --allowedTools 'Read(/<plugin>/**)', even in auto mode (agent.sh already passes it for fodo)
- 2026-12-19 plugins/fogue/skills/audit/SKILL.md: in a headless auto-mode session npx (network install) is refused, so the lint is skipped unless designmd is installed globally
- 2026-12-19 mkdocs.yml: mkdocs build neither fails nor warns on invalid frontmatter (an unquoted ': ' title still builds); check frontmatter with a YAML parser, not with the docs build
- 2026-12-19 plugins/fodo/scripts/fodo.sh: skills run the installed copy from the plugin cache, so fixes in the working copy apply only after a release; run plugins/fodo/scripts/fodo.sh directly when the fix matters now
- 2026-12-19 .claude-plugin/marketplace.json: the plugin directory refuses a plugin name within one or two characters of an existing directory plugin (fesign vs Anthropic's design); check new names first
