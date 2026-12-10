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

## Ambiente: sempre a stack descartável

Nunca rode o seed nem a suíte contra o ambiente de desenvolvimento da pessoa. O `scripts/e2e-seed.sh` aponta por padrão para o container `mysql` e o banco `demo.tag.ong.br` (o banco de desenvolvimento): use a stack paralela do `scripts/e2e-stack.sh` (`up`, `seed`, `test [args]`, `sync`, `status`, `down`; containers `tag-e2e-*`, MySQL em `tmpfs`, sem portas publicadas, alias de rede `demo`, senha descartável em `tests/e2e/.stack/password`). O script tem uma trava que só aceita nomes `tag-e2e*`; não a contorne. As armadilhas que ele cobre (`vendor` velho, `build/` velho, tenant pelo primeiro rótulo do host) e a forma de classificar falhas estão no agente `tag-e2e-env` (`.agents/agents/tag-e2e-env.md`). Delegue a ele a montagem e a execução.

## Ao validar uma mudança de seed ou de dados

- Rode primeiro a suíte contra a **base** (linha de base): é o que separa falha da mudança de falha do ambiente.
- Veja se algum spec ou snapshot fora do `write_scope` do card depende do que mudou (por exemplo, um spec que afirma "o seed não tem calendário"). Se depender, pare e peça a ampliação do escopo; não edite por conta própria.
- Rode os testes visuais **duas vezes seguidas** sem atualizar: instável não é regressão.
- Snapshot só muda com aprovação de uma pessoa; liste cada um no Handoff com o motivo.

## Do not touch

- Do not run interactive browser tests or the Playwright suite before receiving URL, credentials, preconditions, and explicit approval.
- Do not modify production code while executing test validation.

## Verify / Report format

- state each test as pass or fail
- include failure notes
- mention blocked scenarios explicitly
- include screenshots when the testing tool supports them
- distinguish between interactive browser validation and automated Playwright execution (`tests/e2e/`) when both are relevant
