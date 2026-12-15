---
id: R5-GRADES-22
title: "grades (testes E2E, 2): fluxos da estrutura de notas e do conceito no navegador e baseline visual, antes de migrar o JS e o CSS"
release: R5
module: grades
type: testes
skill: tag-e2e-testing
agents: [tag-qa, tag-e2e-env, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-21, R5-GRADES-03, R5-GRADES-04]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (rede de proteção antes de migrar JS e CSS) e seção 8.6 (onda 2)"
write_scope:
  - tests/e2e/specs/grades.spec.ts
  - tests/e2e/specs/grades-structure-flows.spec.ts
  - tests/e2e/specs/grades-concept-flows.spec.ts
  - tests/e2e/specs/__snapshots__/grades-structure-*
  - tests/e2e/specs/__snapshots__/grades-concept-*
  - tests/e2e/support/noise-allowlist.ts
  - tests/e2e/jqmigrate/jqmigrate.spec.ts
  - tests/e2e/seed/generate-fixtures.mjs
  - tests/e2e/seed/fixtures.sql
  - tests/e2e/seed/ids.json
read_only:
  - tests/e2e/support/define-pages.ts
  - tests/e2e/support/guard.ts
  - tests/e2e/specs/macete-flows.spec.ts
  - tests/e2e/specs/classroom-flows.spec.ts
  - app/modules/grades/views/**
  - frontend/pages/grades/**
  - frontend/routes/grades.js
  - scripts/e2e-stack.sh
  - scripts/e2e-seed.sh
  - tests/e2e/specs/grades-flows.spec.ts
  - tests/e2e/specs/grades-screen-flows.spec.ts
  - js/admin/grades-structure.js
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/**
  - js/**
acceptance:
  - "cd tests/e2e && npx playwright test --project=smoke grades   (com URL, credenciais e aprovação): telas e fluxos verdes contra o JS e o CSS atuais"
  - "cd tests/e2e && npx playwright test --project=visual grades   (snapshots-base gerados com o código atual, duas execuções seguidas sem diferença)"
  - "cd tests/e2e && npm run typecheck"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-22 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-22: grades (testes E2E, 2): fluxos da estrutura de notas e do conceito no navegador e baseline visual, antes de migrar o JS e o CSS

## Contexto
Segundo card de E2E do [R5-GRADES](R5-GRADES.md), para os cards 23, 24 e 28 (JS e CSS da estrutura e do conceito). Hoje **nenhum spec** abre `grades/structure/*` nem `grades/concept/*`. As telas:
- **Índice de estruturas** (`structure/index.php`): `CGridView` com nome, ano, etapas e as ações copiar (modal), editar e excluir (POST depois do SEC-3); inline `<script>` do modal de cópia.
- **Formulário de estrutura** (`structure/gradesStructure.php`, `js/admin/grades-structure.js` com 1152 linhas): carrega por `getunities` (`?id=`), cria e edita unidades e modalidades, fórmulas (`Média`, `Soma`, `Maior`, `Menor`, `Peso`, `Média Semestral`), recuperação parcial e final, regra por nota ou conceito, `reply` (replicar para outras etapas), validações em tela, salvar (`saveunities`) e o `history.pushState` com o id novo.
- **Conceitos** (`concept/index.php` e `_form.php`, `resources/_initialization.js`): criar, editar e excluir. O `_form.php` registra `functions.js`, que não existe (404 no navegador): o smoke precisa tolerar esse 404 conhecido **até o card 24** (use o `noise-allowlist` do suporte, com `removedBy: R5-GRADES-24`, ou `knownIssue`, conforme o padrão do suporte).

Como o stack é descartável, os fluxos de estrutura e conceito podem usar **gravação real** (criar `ZZ-E2E-*`, copiar para outro ano e excluir), sem simular; o ano da sessão é o do seed.


**Arquivos compartilhados (rebase antes do PR e serialize):** `tests/e2e/seed/**` (`fixtures.sql`, `generate-fixtures.mjs`, `ids.json`), `tests/e2e/jqmigrate/jqmigrate.spec.ts`, `eslint-suppressions.json`, `frontend/types/plugins.d.ts` e `metrics/baseline/grades.json` são editados por cards de outros módulos; faça merge da base antes do PR e não rode dois cards que os tocam ao mesmo tempo.

## Objetivo
Spec de navegador com os fluxos de estrutura e conceito e baseline visual das telas, verdes contra o JS e o CSS atuais.

## Passos
1. **Plano de teste** (apresente e peça aprovação): diretos, correlatos e pré-requisitos; a estrutura de seed de notas do card 21 é reaproveitada.
2. **`grades-structure-flows.spec.ts`:** índice (lista, nome com HTML escapado depois do SEC-3), criar estrutura numérica com 2 unidades e modalidades (`Média`, `Peso` com pesos), por conceito, com recuperação parcial e final, regras de validação (nome vazio, peso sem valor, duplicidade), salvar (real), reabrir e conferir o carregamento, copiar para outro ano, excluir (`ZZ-E2E-*`) e a recusa de excluir estrutura com turma (a do seed).
3. **`grades-concept-flows.spec.ts`:** índice, criar, editar e excluir (`ZZ-E2E-*`), e o erro de validação.
4. **`grades.spec.ts` e `jqmigrate.spec.ts`:** inclua `grades-structure-index`, `grades-structure-form`, `grades-concept-index` e `grades-concept-form` com os mesmos ids. Snapshots-base com o código atual, **duas execuções seguidas** sem diferença (mascarar ano e ids gerados).
5. **Handoff:** por teste, passou ou falhou, bloqueios, capturas e o que o seed ganhou.

## Fora de escopo
- Alterar `app/**` ou `js/**`.
- A tela Notas e o fechamento (card 21).
- Rodar a stack sem URL, credenciais e aprovação.

## Critérios de aceite
- [ ] Os fluxos do passo 2 e 3 passam no smoke e no visual contra o código atual, duas vezes seguidas.
- [ ] O 404 conhecido de `functions.js` está marcado com o card que o remove.
- [ ] O Handoff lista o que o seed ganhou e o que ficou bloqueado.

## Como verificar
```bash
cd tests/e2e && npm ci && npm run typecheck && npx playwright test --list    # esperado: sem erro, com os testes novos
# Com URL, credenciais e aprovação (stack descartável via tag-e2e-env, uma por vez; imagem oficial do Playwright):
npx playwright test --project=smoke grades        # esperado: verde
npx playwright test --project=visual grades       # esperado: verde, duas execuções seguidas sem diferença
```
Relate por teste: passou ou falhou, o que ficou bloqueado e as capturas (`.agents/rules/e2e-testing.md`). Antes de rodar, peça URL, credenciais, dados de teste e a aprovação do plano.

## Handoff
_Preenchido por quem executar._
