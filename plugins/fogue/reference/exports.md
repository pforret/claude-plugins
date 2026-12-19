---
name: "<TODO: product name> exports"
# Exact values per export format. Colours and fonts refer to design.md, logos to brand.md.
file-naming:
  pattern: "{product}-{subject}-{yyyy-mm-dd}.{ext}"   # lowercase, hyphens, no spaces
pdf:
  paper: A4                         # TODO: replace; A4 | Letter
  orientation: portrait
  margins: 20mm
  font: "{design.typography.body-md}"
  logo: "{brand.logos.primary}"
  page-numbers: "Page {page} of {pages}"
  watermark: none                   # none | draft | confidential | custom text
  generation: "<TODO: tool, e.g. Browsershot, DomPDF, wkhtmltopdf, Playwright>"
csv:
  encoding: UTF-8
  bom: true                         # true helps Excel open UTF-8 correctly
  delimiter: ","                    # TODO: replace; "," | ";" (";" where the decimal separator is ",")
  decimal-separator: "."
  date-format: YYYY-MM-DD
  header-row: true
excel:
  sheet-name: "{subject}"
  header-style: bold, frozen
  number-format: "#,##0.00"
  date-format: yyyy-mm-dd
  values: values                    # values | formulas
image:
  format: png                       # png for UI and charts, jpg for photos, webp for the web
  scale: 2
  background: "{design.colors.light.surface}"
svg:
  fonts: outlined                   # outlined | embedded
  title-and-desc: true
charts:
  palette: ["{design.colors.primary}", "{design.colors.tertiary}", "{design.colors.secondary}"]
---

# Exports

How every file the app produces looks: PDF, CSV, Excel, images and SVG.

## Overview

<TODO: which exports exist (reports, invoices, data downloads, charts) and who uses them.>

## File Naming

Every exported file follows `file-naming.pattern`: lowercase, hyphens, the date last before the
extension, never spaces or the user's name.

## PDF

### Page Setup

`pdf.paper`, `pdf.orientation`, `pdf.margins` on all sides.

### Typography

Body text uses `pdf.font`; headings follow the type scale of `design.md`.

### Images

<TODO: resolution, how images are sized and whether they may break across pages.>

### Charts

Charts use `charts.palette`, the same as on screen, as vector graphics where the tool allows it.

### Tables

Header rows repeat on every page; rows never split across pages. Numbers align right.

### Headers & Footers

The header shows the logo (`pdf.logo`); the footer shows `pdf.page-numbers` and the
`legal.copyright` line from `brand.md`.

### Watermark

`pdf.watermark`. <TODO: when a watermark is used (drafts, previews) and how it looks.>

### Page Breaks

Every main section starts on a new page. <TODO: what may never be split (a chart and its caption,
a signature block).>

## CSV

`csv.encoding` with a BOM when `csv.bom`, `csv.delimiter` between fields, every text field quoted
when it contains the delimiter, a quote or a line break. One header row with readable column names.
Numbers use `csv.decimal-separator` and no thousands separator; dates use `csv.date-format`.

## Excel

One sheet per subject, named after it. The header row is `excel.header-style`; columns are wide
enough for their content; numbers and dates use `excel.number-format` and `excel.date-format` as
real cell formats, not as text.

## Images

`image.format` at `image.scale`× the display size, on `image.background` unless a transparent
background is asked for.

## SVG

A `viewBox`, no fixed width and height. Fonts are `svg.fonts`; colours come from `design.md`; a
`<title>` and `<desc>` describe the image when `svg.title-and-desc`.

## Charts

One palette for charts in every format and on screen: `charts.palette`, in that order.
<TODO: axis, grid and label conventions.>

## Generation

PDF with `pdf.generation`. <TODO: library or tool for CSV, Excel, images and SVG, and where the
export code lives.>

## Do's and Don'ts

- Do use the same names, logos and colours as the app (`brand.md`, `design.md`).
- Do put the export date in every file.
- Don't export numbers as text.
- Don't make the user rename files.
