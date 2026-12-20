---
name: "<TODO: product name> personas"
# Who uses the app. Each persona is an archetype, never a real person: no real names, emails or
# customer data. Add as many as the app needs; `id` is how other text refers to a persona.
# `routes` lists the route prefixes this persona mostly uses; /fogue:fix uses it to pick the
# persona of a page. Replace each value marked TODO.
personas:
  - id: user
    name: "<TODO: a short label, e.g. Freelance designer>"
    role: "<TODO: what they do and why they use the app>"
    goals:
      - "<TODO: the main thing they want to get done>"
    tasks:
      - "<TODO: the screens or actions they use most>"
    frequency: "<TODO: daily | weekly | monthly | occasionally>"
    devices: "<TODO: desktop | mobile | both>"
    skill: "<TODO: novice | intermediate | expert, with computers and with this domain>"
    accessibility: "<TODO: needs to design for, or none known>"
    routes:
      - /
---

# Personas

Who the app is for. Visual rules are in `design.md`, behaviour in `interactions.md`, words in
`brand.md`.

## Overview

<TODO: who the app serves in one or two sentences, and which persona matters most when two
conflict.>

## Personas

One `###` per persona id in `personas`, in the same order.

### user

<TODO: their context (where and when they use the app), what they need from each screen, what
frustrates them, which words they know and which they don't.>

## Admin & Roles

<TODO: which roles exist (user, admin, …), what each can see and do, and how admin screens may
differ from user screens: denser tables, technical terms allowed, bulk actions.>

## Do's and Don'ts

- Do check a new screen, label or empty state against the persona of its route.
- Do use the words a persona knows; explain the ones they don't.
- Don't design user screens for the admin persona, or the other way round.
- Don't put real people or customer data in a persona.
