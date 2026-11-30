---
name: tag-e2e-testing
description: >-
  Planeja, pede aprovação e reporta testes E2E de navegador no TAG sem executar antes de receber
  URL, credenciais e dados de teste. Use quando uma mudança afetar comportamento visível ao usuário.
---

# Skill: E2E Testing (`tag-e2e-testing`)

## When to use

Use this when a change affects user-visible behavior (forms, views, routes, JavaScript/AJAX flows, CSS/SASS behavior, or user-visible reporting output; see `.agents/rules/e2e-testing.md`).

## Inputs (Ask first)

Do not execute browser tests before asking the user for:
- base URL
- credentials
- test data or preconditions
- approval of the test plan

If the user gives no better environment hint, point to the automated Playwright suite in `tests/e2e/` (see its README for the base URL and the seed script) and still ask before running it against any environment.

## Test plan template

```md
### Plano de Testes E2E

**Alteracoes feitas**: [resumo]

**Testes diretos**:
1. [ ] [descricao] - URL: [rota]

**Testes correlatos**:
1. [ ] [descricao] - URL: [rota]

**Pre-requisitos**: [URL base, credenciais, dados]
```

## What to include

- direct flow changed by the task
- nearby listing/detail/report flows
- key regressions for AJAX, validation, and navigation

## Do not touch

- Do not run interactive browser tests or the Playwright suite before receiving URL, credentials, preconditions, and explicit approval.
- Do not modify production code while executing test validation.

## Verify / Report format

- state each test as pass or fail
- include failure notes
- mention blocked scenarios explicitly
- include screenshots when the testing tool supports them
- distinguish between interactive browser validation and automated Playwright execution (`tests/e2e/`) when both are relevant
