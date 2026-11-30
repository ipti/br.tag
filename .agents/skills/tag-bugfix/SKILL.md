---
name: tag-bugfix
description: >-
  Executa correções de bugs e ajustes pontuais no TAG na menor camada correta,
  preservando rotas, assets e fluxos adjacentes. Use para defeitos ou ajustes normais de funcionalidade.
---

# Skill: Bugfix (`tag-bugfix`)

## When to use

Use this for normal feature or defect work in TAG.

## Inputs

- Bug report, reproduction steps, or task card (`.agents/tasks/`).
- Affected module/controller/view and surrounding flow in the repository.

## Steps

1. Reproduce or localize the bug from code and surrounding flow.
2. Search for similar behavior in the same module.
3. Fix the smallest correct layer:
   - model/service for business rules
   - controller for flow wiring
   - view/JS only for presentation or interaction issues
4. Run the relevant checklist (`.agents/checklists/task-done.md`) and quality steps (`tag-code-quality`).

## Do not touch

- Outside the task card `write_scope` or files listed in `forbidden`.
- Owned files (`composer.json`, `app/config/main.php`, `themes/default/views/layouts/`, `sass/scss/main.scss`, `.github/workflows/`, `app/models/`) unless explicitly authorized in a coordinator card.
- Unrelated bugs discovered along the way (register them instead of fixing silently).

## Verify

- direct scenario fixed
- adjacent flow reviewed
- no obvious route or asset regressions introduced
- if the bug touched legacy routing or assets, layout/menu references were checked too (`.agents/rules/legacy-routing-and-assets.md`)
- relevant PHP verification commands run when applicable: `composer run lint`, `composer run analyse`, `composer run mess`, `composer run test` (reporting anything that could not be run)
