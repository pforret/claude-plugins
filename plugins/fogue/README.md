# Fogue

Fogue is a Claude Code plugin that keeps the design rules of an app as plain markdown files in
`docs/design/`, so every Claude session designs, redesigns and writes in one consistent style:
the same colours, fonts, spacing, interaction patterns, names, email layout and export formats,
screen after screen. The rules are read and applied by Claude; there is no build step.

FOGUE is to design what FODO is to todo: one letter off, quick to type.

## Install

On Claude Code 2.1.275 or later, in one step:

```text
/plugin install fogue --marketplace pforret/claude-plugins
```

On older versions, add the marketplace first:

```text
/plugin marketplace add pforret/claude-plugins
/plugin install fogue@pforret-claude
```

Supported surface: **Claude Code** (terminal, IDE, desktop Code tab). Fogue works on files in your
local repository and needs nothing but Claude Code.

## The files

| File | What it defines |
|------|-----------------|
| `docs/design/design.md` | colours, typography, layout and spacing, elevation, shapes, motion, voice, components, in Google's [DESIGN.md](https://github.com/google-labs-code/design.md) format (tokens in YAML frontmatter, sections in a fixed order) |
| `docs/design/interactions.md` | behaviour: feedback, toggles, hold-to-confirm and undo, loading and skeleton hand-off, forms, navigation, accessibility |
| `docs/design/email.md` | emails: width, header and footer, fonts with fallbacks, buttons, images and logo, plain-text version, dark mode, client compatibility, unsubscribe |
| `docs/design/brand.md` | company, brand and product names and their spelling, logo and icon files, taglines, terminology, legal lines |
| `docs/design/exports.md` | every exported file: PDF (page setup, charts, tables, headers and footers, watermark, page breaks), CSV, Excel, images, SVG, file names |
| `docs/design/personas.md` | who uses the app: one entry per persona (role, goals, tasks, devices, skill, accessibility, the routes they use), roles and what admins may see |

Every file has the same shape: exact values in YAML frontmatter, then `##` sections in a fixed
order. The other files refer to design.md and brand.md values (`{design.colors.primary}`,
`{brand.logos.primary}`) instead of repeating them.

## Commands

| Command | What it does |
|---------|--------------|
| `/fogue:init` | create `docs/design/` from the templates, offer to extract the colours, fonts, radii, spacing, layout, navigation and names already in the code, and a typical user (plus an admin when the app has an admin area) from the README, the project instructions and the routes (Tailwind, CSS/Sass variables, theme files, design-token JSON, fonts, and the base layouts and stylesheets of Next.js, Remix, Express, Nuxt/SvelteKit, Flask, Django, FastAPI, Spring, Vaadin, Rails, Sinatra and Laravel apps), then ask about what is still missing |
| `/fogue:add <rule>` | file a rule into the right file and section, as a value in the frontmatter or a sentence in the prose |
| `/fogue:show [file]` | print all rules, or one file (`design`, `interactions`, `email`, `brand`, `exports`, `personas`) |
| `/fogue:fix <url\|route\|file>` | investigate one page (route → controller or component → views), list where it breaks the rules (hard-coded values instead of tokens, hand-styled components, behaviour, brand terms, email or export rules, labels or flows that don't fit the page's persona) and let you choose which changes to apply |
| `/fogue:autofix <url\|route\|file>` | the same without questions: apply every safe change, list the ones that need a decision; also fine for unattended runs |
| `/fogue:audit [file]` | check design.md against Google's DESIGN.md format and review the other files for section order, broken references and leftover placeholders |

One more skill, `rules`, has no command: Claude uses it on its own before UI, styling, copy, admin screens, email
or export work in a repo that has `docs/design/`, so the rules are followed without asking.

## Use

```text
/fogue:init                                         # docs/design/ with values and layout taken from your code
/fogue:add toggles save immediately, no Save button # → interactions.md, Toggles & Switches
/fogue:add CSV exports use ; and a decimal comma    # → exports.md, csv frontmatter
restyle the settings page                            # the rules skill applies docs/design/ first
/fogue:fix https://myapp.test/settings              # what on this page breaks the rules? pick the fixes
/fogue:autofix /invoices                            # apply the safe fixes, list the rest
/fogue:audit                                        # check + review, offers fixes
```

Fogue never commits; review the changes (in `docs/design/`, and in your code after fix or autofix) and commit them yourself.

## Privacy

Fogue reads and writes only files in your repository. See [PRIVACY.md](PRIVACY.md).

## License

MIT, see [LICENSE](LICENSE).
