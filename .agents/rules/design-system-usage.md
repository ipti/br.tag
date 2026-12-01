---
trigger: always_on
---

# TAG Design System

Prefer the TAG design system over Bootstrap for new or refactored UI work.

## Verified usage in this repo

Common classes already present:
- `t-button-primary`
- `t-button-secondary`
- `tag-table-primary`
- `tag-table-secondary`
- `t-cards`
- `t-badge-info`
- `t-badge-success`
- `t-badge-warning`
- `t-badge-critical`

Do not invent mappings blindly. Search existing usage before choosing a replacement class.

## Build rule

The design system is compiled by Vite (`frontend/styles/main.scss`); the compiled CSS is no longer committed.
After editing `.scss` files, run:
- `composer run sass:build` (alias of `composer run front:build`; output goes to `build/`, outside git)

Use `composer run sass:watch` (alias of `front:dev`) for live reload. See `docs/sass_commands.md`.

## Module rule (`@use` / `@forward`)

The design system uses the Sass module system. `@import` is not allowed (only the plain-CSS `@import url()` of the fonts in `_base.scss`), and the Vite build no longer silences Sass deprecations.

- New partial: create it and add a `@use` to `sass/scss/main.scss`, before `helpers`. The order of the `@use` lines is the order of the compiled CSS, and each module emits its CSS once, at its first load.
- Tokens and mixins: a partial that uses `$tokens` or `@include device/spacings` starts with `@use '<path>/abstracts' as *;` (for example `'../abstracts'` under `components/`). No namespace prefix on the uses. A new token or mixin goes in `_tokens.scss` or `_functions.scss`, which `abstracts/_index.scss` forwards.
- Page CSS: `pages/_<module>.scss`, forwarded by `pages/_index.scss` (one `@forward` per module, alphabetical order).
- `@extend` does not cross modules: extend only a selector defined in the same file or in a module the file loads with `@use`. Otherwise, write the selector out in the rule that needs it.
- Do not silence a deprecation in `vite.config.js`; fix the code.

## Legacy caution

Legacy Bootstrap classes still exist in some views. Treat them as refactor targets, not as preferred patterns for new work.

## Refactor behavior

When replacing Bootstrap:
1. preserve behavior first
2. map to verified TAG classes
3. move repeated inline styles into SASS when the change is more than trivial

