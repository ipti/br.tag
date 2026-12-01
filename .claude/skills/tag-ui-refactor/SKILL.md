---
name: tag-ui-refactor
description: >-
  Refatora views legadas com Bootstrap e estilos inline para o design system TAG e SASS,
  validando classes existentes no repositório e rodando sass:build. Use ao atualizar UI legada.
---

# Skill: UI Refactor to TAG Design System (`tag-ui-refactor`)

## When to use

Use this when touching legacy Bootstrap-heavy views or repeated inline styles.

## Inputs

- Target view(s) and related SASS partials under `sass/scss/`.
- Existing TAG design system usage verified in the repository (`.agents/rules/design-system-usage.md`).

## Steps

1. Search the target view for Bootstrap classes and inline styles.
2. Look for existing TAG class usage in nearby modules or views.
3. Search whether the page also depends on Bootstrap-like table or grid JS behavior before changing markup classes.
4. Replace with verified TAG classes instead of guessed mappings.
5. If styles repeat or are non-trivial, move them into SASS (if adding a new partial under `sass/scss/components/`, add a `@use` to `sass/scss/main.scss` before `helpers`; if the partial uses tokens or mixins, start it with `@use '../abstracts' as *;`; `@extend` only a selector from the same file or a loaded module; see the module rule in `.agents/rules/design-system-usage.md`).
6. If SASS changed, run `composer run sass:build`.

## Verified class families

- Buttons: `t-button-*` (e.g. `t-button-primary`, `t-button-secondary`)
- Tables: `tag-table-*` (e.g. `tag-table-primary`, `tag-table-secondary`)
- Cards: `t-cards`
- Badges: `t-badge-*` (e.g. `t-badge-info`, `t-badge-success`, `t-badge-warning`, `t-badge-critical`)

## Important correction

- Do not assume `form-control -> t-field-default`.
- Search for verified TAG classes in the repo before mapping legacy markup.

## Do not touch / Avoid

- introducing new Bootstrap classes
- assuming a field class exists without searching the repo first
- leaving large inline style blocks in views after a refactor
- breaking JS initializers that depend on specific table or selector classes such as `js-tag-table`
- editing `sass/scss/main.scss` outside an authorized card scope

## Verify

- behavior preserved first before visual cleanup
- `composer run sass:build` executed if any `.scss` file changed
- impacted pages validated (following `tag-e2e-testing` / `.agents/rules/e2e-testing.md` before any browser E2E run)
