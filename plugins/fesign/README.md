# Fesign

Fesign is a Claude Code plugin that keeps the design rules of an app as plain markdown files in
`docs/design/`, so every Claude session designs, redesigns and writes in one consistent style:
the same colours, fonts, spacing, interaction patterns, names, email layout and export formats,
screen after screen. The rules are read and applied by Claude; there is no build step.

FESIGN is to design what FODO is to todo: one letter off, quick to type.

## Install

```text
/plugin marketplace add pforret/claude-plugins
/plugin install fesign@pforret-claude
```

Supported surface: **Claude Code** (terminal, IDE, desktop Code tab). Fesign works on files in your
local repository. Only `/fesign:audit`'s lint step needs Node.js 18 or newer; everything else needs
nothing but Claude Code.

## The files

| File | What it defines |
|------|-----------------|
| `docs/design/design.md` | colours, typography, layout and spacing, elevation, shapes, motion, voice, components, in Google's [DESIGN.md](https://github.com/google-labs-code/design.md) format (tokens in YAML frontmatter, sections in a fixed order) |
| `docs/design/interactions.md` | behaviour: feedback, toggles, hold-to-confirm and undo, loading and skeleton hand-off, forms, navigation, accessibility |
| `docs/design/email.md` | emails: width, header and footer, fonts with fallbacks, buttons, images and logo, plain-text version, dark mode, client compatibility, unsubscribe |
| `docs/design/brand.md` | company, brand and product names and their spelling, logo and icon files, taglines, terminology, legal lines |
| `docs/design/exports.md` | every exported file: PDF (page setup, charts, tables, headers and footers, watermark, page breaks), CSV, Excel, images, SVG, file names |

Every file has the same shape: exact values in YAML frontmatter, then `##` sections in a fixed
order. The other files refer to design.md and brand.md values (`{design.colors.primary}`,
`{brand.logos.primary}`) instead of repeating them.

## Commands

| Command | What it does |
|---------|--------------|
| `/fesign:init` | create `docs/design/` from the templates, offer to extract the colours, fonts, radii, spacing, layout, navigation and names already in the code (Tailwind, CSS/Sass variables, theme files, design-token JSON, fonts, and the base layouts and stylesheets of Next.js, Remix, Express, Nuxt/SvelteKit, Flask, Django, FastAPI, Spring, Vaadin, Rails, Sinatra and Laravel apps), then ask about what is still missing |
| `/fesign:add <rule>` | file a rule into the right file and section, as a value in the frontmatter or a sentence in the prose |
| `/fesign:show [file]` | print all rules, or one file (`design`, `interactions`, `email`, `brand`, `exports`) |
| `/fesign:fix <url\|route\|file>` | investigate one page (route → controller or component → views), list where it breaks the rules (hard-coded values instead of tokens, hand-styled components, behaviour, brand terms, email or export rules) and let you choose which changes to apply |
| `/fesign:autofix <url\|route\|file>` | the same without questions: apply every safe change, list the ones that need a decision; also fine for unattended runs |
| `/fesign:audit [file]` | lint design.md with Google's validator (`@google/design.md`; the first audit offers to install it) and review the other files for section order, broken references and leftover placeholders |

One more skill, `rules`, has no command: Claude uses it on its own before UI, styling, copy, email
or export work in a repo that has `docs/design/`, so the rules are followed without asking.

## Use

```text
/fesign:init                                         # docs/design/ with values and layout taken from your code
/fesign:add toggles save immediately, no Save button # → interactions.md, Toggles & Switches
/fesign:add CSV exports use ; and a decimal comma    # → exports.md, csv frontmatter
restyle the settings page                            # the rules skill applies docs/design/ first
/fesign:fix https://myapp.test/settings              # what on this page breaks the rules? pick the fixes
/fesign:autofix /invoices                            # apply the safe fixes, list the rest
/fesign:audit                                        # lint + review, offers fixes
```

Fesign never commits; review the changes (in `docs/design/`, and in your code after fix or autofix) and commit them yourself.

## Privacy

Fesign reads and writes only files in your repository. See [PRIVACY.md](PRIVACY.md).

## License

MIT, see [LICENSE](LICENSE).
