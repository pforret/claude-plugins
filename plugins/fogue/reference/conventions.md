# fogue conventions (shared by every /fogue:* skill)

fogue keeps an app's design rules in the repo, so every session designs, redesigns and writes in
one consistent style. The rules are plain markdown files; Claude reads and applies them, and `/fogue:fix` and
`/fogue:autofix` bring existing pages in line with them. fogue has no scripts and no hooks and
uses no outside tools.

## Layout

All rules live in the current repo under `docs/design/` (at the top of the repo):

```
docs/design/
  design.md         visual tokens and rules: colours, type, layout, elevation, shapes, motion, voice, components
                    (the DESIGN.md format, https://github.com/google-labs-code/design.md, spec "alpha")
  interactions.md   UI/UX behaviour: feedback, toggles, confirmation, loading and skeletons, forms, navigation, accessibility
  email.md          emails: layout, header and footer, type, colours, images, buttons, plain text, dark mode, clients
  brand.md          names and spelling, logos, app icons and favicons, taglines, terminology, legal lines
  exports.md        every file the app produces: PDF, CSV, Excel, images (PNG/JPG/WebP), SVG, export charts
  personas.md       who uses the app: one entry per persona (goals, tasks, devices, skill, routes), roles and admin
```

There is no root `DESIGN.md`: tools that look for one must be given `docs/design/design.md`.
The templates are the files of the same names in this plugin's `reference/` folder, next to this file.

## Shape of every file

1. **YAML frontmatter** between two `---` lines: the exact values (colours, sizes, durations,
   paths, formats). Prose never repeats a value that the frontmatter holds; it names the key.
2. An optional `# Title` line.
3. **`##` sections in the fixed order below.** A section may be left out, never reordered or
   repeated. Extra sections with other names are allowed after the known ones, before
   "Do's and Don'ts".

`name:` and any value with `: `, `#`, `{` or a leading `<`, `*`, `&`, `!`, `[` is double-quoted.

### Section order

| File | Sections, in order |
|---|---|
| design.md | Overview (alias Brand & Style), Colors, Typography, Layout (Layout & Spacing), Elevation & Depth (Elevation), Shapes, Motion & Micro-interaction (Motion & Micro-interactions, Motion), Voice & Content Strategy, Components, Do's and Don'ts |
| interactions.md | Overview, Feedback & States, Toggles & Switches, Confirmation, Loading, Forms & Validation, Navigation, Accessibility, Do's and Don'ts |
| email.md | Overview, Layout & Width, Header & Footer, Typography, Colors, Images & Logo, Buttons & Links, Plain-text Version, Dark Mode, Client Compatibility, Legal & Unsubscribe, Generation, Do's and Don'ts |
| brand.md | Overview, Names, Logos, App Icons & Favicons, Taglines & Baselines, Terminology, Legal, Do's and Don'ts |
| exports.md | Overview, File Naming, PDF, CSV, Excel, Images, SVG, Charts, Generation, Do's and Don'ts |
| personas.md | Overview, Personas (one `###` per persona `id`, in list order), Admin & Roles, Do's and Don'ts |

`exports.md` is the only file with fixed `###` subsections, inside `## PDF`, in this order:
Page Setup, Typography, Images, Charts, Tables, Headers & Footers, Watermark, Page Breaks.

### design.md tokens (the DESIGN.md spec)

Top-level keys: `version` ("alpha"), `name`, `description`, `omitted`, `colors`, `typography`,
`rounded`, `spacing`, `motion`, `components`. At least `colors.primary`. Values are literal:

- colours: hex (`#RRGGBB` preferred), named, `rgb()`/`hsl()`/`oklch()` and the like, `color-mix(in srgb, …)`
- dimensions: `px`, `em` or `rem`; spacing may be a unitless number; durations: `ms`
- typography levels: `fontFamily`, `fontSize`, `fontWeight` (number), `lineHeight`, `letterSpacing`
- motion tokens: `duration`, `delay`, `timingFunction`
- components: properties `backgroundColor`, `textColor`, `typography`, `rounded`, `padding`, `size`,
  `height`, `width`; values are literals or references such as `"{colors.primary}"`; a state is its
  own entry (`button-primary-hover`)

Never put a placeholder in a token value: an invalid value is an audit finding. Starter values carry a
`# TODO: replace` YAML comment; prose placeholders are `<TODO: …>`.

Prose may link to the sibling files as an inline code span `` `@brand.md` `` or with a heading
fragment `` `@brand.md#terminology` ``. These resolve from `docs/design/` and audit checks them.

### References between files

In the other rule files, a frontmatter value may refer to a token of another file:
`{design.<path>}` (e.g. `{design.colors.primary}`, `{design.motion.surface-enter}`) or
`{brand.<path>}` (e.g. `{brand.logos.primary}`). Animation timing (how long and how
something moves: duration and easing of a transition) is defined only in `design.md` (`motion`);
interactions.md refers to it. Behaviour timing (how long a toast stays, an undo window, how long
to wait before showing a skeleton) is not animation and belongs in interactions.md. Anything else in
braces (`{year}`, `{page}`, `{subject}`) is a runtime placeholder, not a reference.

## Which file a rule belongs in

| The rule is about | File, section |
|---|---|
| colour, font, size, spacing, radius, shadow, motion timing, component look, icon set, tone of voice | design.md |
| what happens on click, toggle, hold, load, error, form input, navigation; accessibility behaviour | interactions.md |
| anything in an email | email.md |
| a name, its spelling, a logo or icon file, a tagline, a term to use or avoid, a legal line | brand.md |
| a PDF, CSV, Excel file, exported image or SVG, a file name of an export | exports.md |
| who uses the app, a persona's goals, tasks, devices or skill, a role and what it may see | personas.md |

An exact value (a number, colour, path, format) goes in the frontmatter, under the key the template
uses or a new key next to it; the reason or the pattern goes in the section's prose. When a rule
fits two files, put it where it is applied and refer to it from the other.

## Extracting from code (/fogue:init)

Read-only: extraction never edits the app's own files, never reads files that hold secrets,
and never copies a secret value into `docs/design/` (only the folder paths and names it needs). First find out what the project is (the
manifest files below), then read the places that framework keeps its look and its layout. Skip
third-party code and build output: the folders that hold third-party packages, virtual
environments, caches, build and dist folders, collected static files, and minified files.

### Value sources, in this order of trust

1. DTCG token files: `tokens.json`, `*.tokens.json`
2. Tailwind: `tailwind.config.{js,ts,cjs,mjs}` (`theme` and `theme.extend`), CSS `@theme { … }` (Tailwind 4)
3. Framework theme config: MUI `createTheme`, Chakra `extendTheme`, Vuetify, Mantine, shadcn
   (`components.json` + its CSS), Flux, Vaadin Lumo properties, Bootstrap or Bulma Sass variables
4. CSS custom properties in `:root` / `[data-theme]` / `.dark` blocks; Sass/Less variables
   (`primary` and the like) in `_variables.scss`, `custom.scss`, `theme.less` and the like
5. Fonts: `@font-face`, Google Fonts or Bunny Fonts links in the base layout, `next/font`,
   imports of self-hosted font packages
6. Plain stylesheets: the colours, fonts and radii that the base layout's own CSS uses most

### Where each framework keeps its look and layout

| Stack (detect by) | Base layout (structure, navigation, container, `<title>`, font links) | Styles and theme |
|---|---|---|
| Next.js (`next` dependency) | `app/layout.{tsx,jsx}` (App Router) or `pages/_app.*` + `pages/_document.*` | `app/globals.css`, `styles/`, `next/font` calls in the layout, `components/ui/` (shadcn) |
| Remix / React Router 7 (Remix or React Router dependency) | `app/root.{tsx,jsx}` (`Layout`, `links()`) | `app/tailwind.css`, `app/app.css`, `app/styles/` |
| Express (`express`) | the view engine set in `app.js`/`server.js`: `views/layout.{ejs,pug,hbs}`, `views/layouts/main.handlebars`, `views/partials/` | the `express.static` folder: `public/css/`, `public/stylesheets/` |
| Nuxt, SvelteKit, Vite SPA | `app.vue` + `layouts/default.vue`; `src/app.html` + `src/routes/+layout.svelte`; `index.html` + `src/App.*` | `assets/css/`, `src/app.css`, `src/styles/`, `nuxt.config`/`vite.config` css entries |
| Flask (`flask` dependency) | `templates/base.html` or `layout.html` (Jinja `{% block %}`), or the app's `template_folder` | `static/css/`, the app's `static_folder`; Flask-Bootstrap or Flask-Tailwind config |
| Django (`django` dependency) | `TEMPLATES[...]['DIRS']` in settings, `templates/base.html`, `<app>/templates/<app>/base.html` | `STATICFILES_DIRS`, `<app>/static/<app>/css/`; the Django Tailwind theme app (`theme/static_src/tailwind.config.js`); `CRISPY_TEMPLATE_PACK` (bootstrap5, tailwind) for the form style |
| FastAPI (`fastapi`) | the `Jinja2Templates(directory=…)` folder, usually `templates/base.html`; if the UI is a separate SPA (`frontend/`, `web/`, `client/`), use that project's row | the folder of `app.mount("/static", StaticFiles(directory=…))` |
| Spring Boot (spring-boot dependency) | `src/main/resources/templates/`: the Thymeleaf layout (`layout:decorate`, `th:fragment` header/nav/footer), or Mustache/FreeMarker layouts | `src/main/resources/static/css/`; webjars (Bootstrap version) among the dependencies; `spring.thymeleaf.*` in `application.properties`/`.yml` |
| Vaadin (`vaadin` dependency) | `MainLayout.java` (`AppLayout`, drawer or navbar, `SideNav`), the `AppShellConfigurator` class with `@Theme` | `frontend/themes/<theme>/styles.css` and `theme.json`; Lumo custom properties (lumo-primary-color, lumo-font-family, lumo-border-radius-m, lumo-space-m, lumo-font-size-m) |
| Rails (`rails` dependency) | `app/views/layouts/application.html.{erb,haml,slim}`, partials in `app/views/layouts/` and `app/views/shared/`, ViewComponents in `app/components/` | `app/assets/stylesheets/` (application.css/.scss, variables), `app/assets/tailwind/application.css` (tailwindcss-rails 4) or `config/tailwind.config.js`; cssbundling sources in `app/assets/stylesheets/` (not `builds/`) |
| Sinatra (`sinatra` dependency) | `views/layout.{erb,haml,slim}` (or the `:views` setting) | `public/css/` (or the `:public_folder` setting) |
| Laravel (Laravel framework dependency) | `resources/views/layouts/` and `resources/views/components/layouts/` (Blade, Livewire) | `resources/css/app.css`, `tailwind.config.js` or its `@theme`; Flux among the dependencies |

Other stacks: find the template or view folder and the static or asset folder from the framework's
config, then read them the same way.

### What to take from them

- **Tokens** (design.md frontmatter): colours → `colors` (keep the source's names, lowercase with
  hyphens; `500`-style scales become a group, e.g. `colors.brand.500`); font family, size, weight,
  line height → `typography` levels; border radius → `rounded`; spacing scale, container max width,
  gutter → `spacing`; transition duration and easing → `motion`; dark variants → `colors.dark`.
  Bootstrap/Sass: the primary and theme colours → `colors`, font-family-base and font-size-base →
  `body-md`, the border-radius variables → `rounded`, spacer → `spacing`. Lumo: lumo-primary-color →
  `colors.primary`, lumo-border-radius-s, -m and -l → `rounded.{sm,md,lg}`, the lumo-space
  properties → `spacing`.
- **Layout** (design.md `## Layout` prose, and `spacing` where it is a value): the container and
  its max width, the grid (columns, gutters), the breakpoints (`sm`/`md`/`lg`/`xl` from Tailwind,
  Bootstrap's grid breakpoints, media queries in the base CSS), sidebar or top bar, sticky
  header, footer. Breakpoint values go in prose (the spec has no breakpoint token); responsive
  spacing may use `spacing.sm`/`spacing.lg` groups.
- **Navigation and behaviour** (interactions.md `## Navigation`, and `## Feedback & States` when the
  layout has a flash-message or toast area): what the base layout shows: sidebar, top bar, tabs,
  bottom bar, breadcrumbs, where flash messages appear.
- **Components** (design.md `## Components`, `components` tokens): the shared button, input and card
  components or partials (`components/ui/`, `app/components/`, Blade or Thymeleaf fragments),
  their classes and the CSS framework they come from.

### Rules for every value

Only literal values are written. A value that is a CSS `var()`, a `theme()` call, a Sass function
(`darken()`), another function or anything else that is not a literal value is resolved to its
literal when the source makes that certain (a Sass colour function with literal inputs, such as
`darken(#0F766E, 8%)` or `mix()`, may be computed: write the result with the comment
`# computed from <path>: <raw value>`); otherwise the starter value stays and gets a comment
`# TODO: from <path>: <raw value>`. Every extracted value gets a comment `# from <path>`. A value
counts as **unset** while it is still equal to the starter value in
this plugin's template `reference/design.md` (with or without a `# TODO` comment) or is a
`<TODO: …>`; extraction replaces unset values only. A value that differs from the template was set
by someone and is never replaced. Prose sections are only filled where they still hold a
`<TODO: …>`; the `<TODO: …>` sentence is replaced, the rest of the section is kept.

Names and files for brand.md: the project name in the project manifest, the Rails module name in
`config/application.rb`, `spring.application.name`, the `<title>` of the base layout; logo and favicon files in the static or public folders listed above. Same rules:
only replace `<TODO: …>` values.

## Deriving personas (/fogue:init)

Read-only, like the extraction, and only when personas.md still holds the template's `<TODO: …>`
persona. Sources, nothing else:

- the project instructions already loaded in this session (what the app is, for whom)
- the README at the top of the repo
- the route files of the stack (the same files "Fixing a page" step 1 lists): the route paths and
  names say what users do

Write exactly **one typical user** (`id: user`): role and goals from the instructions and the
README, `tasks` from the main user-facing routes (by name, e.g. "create and send invoices"),
`routes` with their prefixes. Guess `frequency`, `devices` and `skill` only when a source says so;
otherwise keep the `<TODO: …>`.

Add **one admin** (`id: admin`, after `user`) when the app has an admin area, found by reading:

- a route whose first path segment is `admin` (`/admin`, `/admin/users`)
- Laravel Nova (its service provider or configured path) or a Filament panel (the path set in its
  panel provider)
- Django's admin site (`admin.site.urls` in `urls.py`, wherever it is mounted)
- ActiveAdmin (its routes in `config/routes.rb`)
- a route under `/backoffice` or `/dashboard/admin`

The admin persona's `routes` hold the admin prefix found. Never run a framework command to list
routes; read the files. Fill the matching `###` prose and the `<TODO: …>` in Admin & Roles from
the same sources; everything else stays a placeholder.

## Fixing a page (/fogue:fix and /fogue:autofix)

Both commands take one target and bring it closer to the rules; `fix` asks which changes to make,
`autofix` makes the safe ones without asking. The procedure is the same:

1. **Find the code behind the target.** The target is a URL (`https://app.test/settings`), a route
   path (`/settings`), a route name, or a file. Strip scheme, host and query to get the path, then
   find what serves it by reading the route files:
   - Laravel: `routes/web.php` and the route files it loads (controller, Livewire or Volt
     component), then the Blade views, components and layout it renders
   - Next.js / Nuxt / SvelteKit: the file under `app/`, `pages/`, `src/routes/` that matches the
     path, its layouts and the components it imports
   - Remix / React Router 7: the module in `app/routes/` (flat-file naming, `_index`, dynamic segments) or
     the entry in `app/routes.ts`, plus `app/root.tsx`
   - Express / Sinatra: the `app.get`/`router.get` (Express) or `get '/path' do` (Sinatra) handler,
     then the view it renders (`res.render`, `erb :name`) and its layout
   - Flask: the `@app.route`/`@bp.route` decorator; the `render_template` target
   - Django: `urls.py`
     (`path()`/`re_path()`, following `include()`), the view, its template and the templates it extends
   - FastAPI: the `@app.get`/`@router.get` decorator; its `TemplateResponse` template, or the SPA
     route in the separate frontend
   - Spring: the `@GetMapping`/`@RequestMapping` method, the view name it returns, and the
     Thymeleaf template, its layout and fragments
   - Vaadin: the `@Route("path")` view class, its `layout = MainLayout.class`, and the components it adds
   - Rails: `config/routes.rb`, controller action, views and partials, ViewComponents
   - Vue or React router: the route table, then the component
   - Other: search the route definitions for the path

   Follow the page's own components and stylesheets one level deep (shared layout and design-system
   components are reported, not changed, unless the target is that component itself). Work from
   the source files only: do not open or load the page itself.
2. **Compare with the rules.** Read the rule files the page touches (as the `rules` skill does) and
   list every deviation, each tied to one rule:
   - **tokens:** hard-coded colours, font families, sizes, weights, radii, spacing, shadows or
     transition timings that are not the design.md token (or the app's variable or Tailwind class
     holding it); off-scale values (`text-[15px]`, `p-[13px]`, `#2564EB` next to `#2563EB`)
   - **components:** a button, input or card styled by hand instead of with the component's tokens
     or the app's shared component
   - **behaviour:** patterns that contradict interactions.md (a Save button for toggles, an "Are you
     sure?" dialog where hold-to-confirm or undo is the rule, a spinner where a skeleton is the rule,
     validation timing, focus rings, touch targets)
   - **words:** names, spelling and terms that contradict brand.md, labels that break design.md's
     Voice & Content Strategy
   - **outputs:** when the route sends an email or produces an export, the rules of email.md or
     exports.md for that output
   - **personas:** the persona whose `routes` prefix matches the target best (the longest prefix;
     `user` when none matches). Labels, jargon, density or flows that do not fit that persona's
     `skill`, `devices`, `goals` or `accessibility`; admin pages are judged against the admin
     persona, not the user. Persona findings are always **needs a decision**
3. **Write each finding** as: number, `file:line`, the rule (`<rule file> › <section or key>`), what
   is there now → what it becomes, and a class:
   - **safe:** a local, mechanical change with one obvious result (swap a literal for its token,
     fix a spelling, use the existing shared component with the same behaviour)
   - **needs a decision:** more than one reasonable result, a visible behaviour change (replace a
     dialog by hold-to-confirm), a change in a shared component or layout, a missing token, or
     anything that needs new copy or a new asset
   Leave out matters of taste no rule covers. When a rule is missing for something the page does,
   say so as a note and suggest `/fogue:add`, never invent the rule.
4. **Apply** the chosen findings (fix: what the user picked; autofix: every safe one). Change only
   the files of the target, keep the app's own conventions (its CSS variables, Tailwind classes,
   component library), and never edit `docs/design/`. Afterwards run the project's own quick
   checks when they exist (the linter or formatter for the touched files, the tests for that page),
   and fix what the change broke.
5. **Report** what changed (file, finding numbers), what was left and why, the checks that ran and
   their result, and the notes about missing rules. Never commit.

## How audit reports

One line per finding, grouped by file: `<file>:<line> <severity> <rule>: <message>` (line when
known). Severities: **error** (a broken reference, a duplicate section,
a duplicate top-level key), **warning** (sections out of order, an unknown or invalid value, a
missing `colors.primary`, an orphaned token), **info** (counts, missing sections, `<TODO: …>` and
`# TODO` left). End with a summary line: `N errors, N warnings, N infos`.

## What audit checks

design.md follows Google's DESIGN.md format (spec "alpha"). Claude checks it by reading it:

- **error:** frontmatter that is not valid YAML; a duplicate top-level key; a duplicate `##`
  section; a token reference (`{colors.primary}`) that points at no token
- **warning:** `##` sections out of the fixed order; a colour that is not a hex value; a size,
  radius or spacing value without a unit; a missing `colors.primary`; a token nothing refers to
  where the format expects one (an orphaned component token)
- **info:** token counts per group, missing sections, `<TODO: …>` and `# TODO` left

The other rule files are reviewed against this file in the same way. In personas.md, also: every
persona has a unique `id`, every `###` under Personas matches an `id`, and every `routes` entry
starts with `/`.

## Rules for every skill

- Work from the top of the repo. If `docs/design/` is missing, say
  "/fogue:init creates it" and stop (except init).
- Never overwrite a file in `docs/design/` wholesale; edit the key or section that changes.
- After editing design.md, check the edited part as audit does.
- Never commit; say which files changed.
