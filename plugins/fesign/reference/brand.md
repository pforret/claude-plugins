---
name: "<TODO: product name> brand"
# Names, files and words. Paths are relative to the repo root.
names:
  company: "<TODO: company name, exact spelling>"
  brand: "<TODO: brand name>"
  product: "<TODO: product name, exact capitalisation>"
  sender: "<TODO: email sender name, e.g. Product team>"
logos:
  primary: "<TODO: path, e.g. public/img/logo.svg>"
  on-dark: "<TODO: path to the variant for dark backgrounds>"
  mark: "<TODO: path to the icon-only mark>"
  email: "<TODO: path to a PNG at 2x, for emails>"
  min-width: 80px
icons:
  favicon: "<TODO: path, e.g. public/favicon.ico>"
  apple-touch: "<TODO: path, e.g. public/apple-touch-icon.png>"
  app: "<TODO: path to the app icon set>"
taglines:
  main: "<TODO: the baseline under the logo>"
legal:
  copyright: "© {year} <TODO: company name>"
  trademark: "<TODO: trademark line, or none>"
---

# Brand

Names, logos, icons and words. Colours and fonts are in `design.md`.

## Overview

<TODO: what the company and product are, in one or two sentences, as the app should describe itself.>

## Names

Write the names exactly as in `names`, with this capitalisation, in UI text, emails and exports.
<TODO: when to use the company name and when the product name; short forms that are allowed.>

## Logos

Use the files in `logos`, never a recreation. `primary` on light backgrounds, `on-dark` on dark
ones, `mark` where space is tight. Never narrower than `min-width`; keep clear space around it of
at least the height of the mark.

## App Icons & Favicons

The files in `icons` are the only icons for the app itself. <TODO: sizes and where they are generated from.>

## Taglines & Baselines

<TODO: the main baseline (`taglines.main`) and where it appears; other approved short texts.>

## Terminology

| Use | Not | Meaning |
|---|---|---|
| <TODO: term> | <TODO: words to avoid> | <TODO: what it means in this app> |

## Legal

Footers of emails and exports use `legal.copyright` with the current year. <TODO: trademark and
other required lines.>

## Do's and Don'ts

- Do spell every name exactly as in `names`.
- Do use one word per concept, as in Terminology.
- Don't stretch, recolour or redraw a logo.
- Don't invent taglines or slogans in UI text.
