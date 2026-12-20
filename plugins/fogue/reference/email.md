---
name: "<TODO: product name> emails"
# Exact values for emails. Colours and fonts refer to design.md, logos to brand.md.
layout:
  max-width: 600px
  padding: 24px
  background: "{design.colors.neutral}"
  content-background: "{design.colors.light.surface}"
header:
  logo: "{brand.logos.email}"
  logo-height: 32px
typography:
  font-stack: "<TODO: web font>, Arial, Helvetica, sans-serif"   # email clients need safe fallbacks
  body-size: 16px
  line-height: 1.5
buttons:
  background: "{design.colors.primary}"
  text: "{design.colors.on-primary}"
  radius: 6px
  min-height: 44px
plain-text: always                  # always | never
dark-mode: supported                # supported | forced-light
footer:
  address: "<TODO: company address>"
  unsubscribe: marketing-only       # marketing-only | always
generation: "<TODO: tool, e.g. MJML, Laravel Markdown mail, React Email>"
---

# Email

How the app's emails look and are built.

## Overview

<TODO: which emails exist (transactional, notifications, marketing) and how they should feel.>

## Layout & Width

One column, at most `max-width` wide, centred on the `background` colour. Content sits in a block
of `content-background` with `padding` on all sides.

## Header & Footer

The header holds only the logo (`header.logo`, `logo-height` high), leading to the app when clicked. The footer
holds the company name from `brand.md`, the postal address and, where required, the unsubscribe option.

## Typography

Use `font-stack`: web fonts are not loaded by every client, so the fallbacks must look acceptable.
Body text is `body-size`; headings are bold body text, at most two sizes.

## Colors

Only colours from `design.md`. Never put text on an image: many clients block images.

## Images & Logo

Every image has width, height and alt text. Logos come from `brand.md` as PNG (not SVG: not all
clients show it), at twice the display size for sharp screens.

## Buttons

One primary button per email, built as a table cell (not an image), at least `min-height` high.
Every button also works when the email client shows no styling.

## Plain-text Version

Every email has a plain-text part with the same content and every button target written out in full.

## Dark Mode

<TODO: how the email looks in dark mode: logo variant for dark backgrounds, colours that survive inversion.>

## Client Compatibility

Tables for layout, inline styles, no JavaScript, no forms. Test in Gmail, Outlook (desktop and
web) and Apple Mail.

## Legal & Unsubscribe

<TODO: legal lines (from `brand.md`), privacy notice, unsubscribe rules per email type.>

## Generation

Emails are built with `generation`. <TODO: where the templates live and how to preview them.>

## Do's and Don'ts

- Do keep the subject under 50 characters and say what happened.
- Do send from a named sender (`brand.md`), never "noreply" alone.
- Don't rely on images, web fonts or background images.
- Don't put more than one call to action in a transactional email.
