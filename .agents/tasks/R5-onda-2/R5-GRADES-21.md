---
id: R5-GRADES-21
title: "grades (testes E2E, 1): fluxos da tela Notas e do fechamento de turma no navegador e baseline visual, antes de migrar o JS e o CSS"
release: R5
module: grades
type: testes
skill: tag-e2e-testing
agents: [tag-qa, tag-e2e-env, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-20]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (rede de proteção antes de migrar JS e CSS) e seção 8.6 (onda 2)"
write_scope:
  - tests/e2e/specs/grades.spec.ts
  - tests/e2e/specs/grades-screen-flows.spec.ts
  - tests/e2e/specs/grades-batch-close-flows.spec.ts
  - tests/e2e/specs/__snapshots__/grades-screen-*
  - tests/e2e/specs/__snapshots__/grades-batch-close*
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
  - app/modules/grades/resources/legacy/grades/**
  - js/enrollment/grades/**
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
  - "php scripts/check-task-scope --branch=task/R5-GRADES-21 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-21: grades (testes E2E, 1): fluxos da tela Notas e do fechamento de turma no navegador e baseline visual, antes de migrar o JS e o CSS

## Contexto
Os cards de JS ([R5-GRADES-25](R5-GRADES-25.md) e [R5-GRADES-26](R5-GRADES-26.md)) e de CSS (27 e 28) mexem em telas que o E2E de hoje cobre só até a metade. O R4-GRADES-01 deixou `tests/e2e/specs/grades.spec.ts` (smoke e visual das telas vazias) e `grades-flows.spec.ts` (fluxos de **gradesRelease e reportCard** nas duas rotas, com salvamentos simulados), mas **não há fluxo da tela "Notas"** (`grades/default/grades`, a que o menu abre e o `legacy/grades` alimenta) nem do fechamento de turma (`grades/default/batchClassClose`); a `grades-entry` só tem smoke e visual da tela vazia. Este card vem **depois** do R5-GRADES-20 porque a decisão sobre a rota `entry` (manter, unificar ou remover) define quais telas existem.

Telas e pontos que dependem de JS e CSS:
- **Notas por unidade** (`default/grades`, JS `legacy/grades/functions.js` 451 linhas e `_initialization.js` 237): turma, disciplina (`getDisciplines`), etapa (`getClassroomStages`, turma multietapa), unidade (`getUnities`), carregar (`getGrades`), digitar nota ou conceito, recuperação parcial, salvar (`saveGrades`), "Calc. média anual" (`calculateFinalMedia`), imprimir (`js-print-grades`), mensagens (`js-grades-alert`, `js-grades-alert-multi`). 17 `?r=` e 16 globais da catraca vêm daqui, de `js/enrollment/grades/` e dos outros JS do módulo.
- **Notas plana** (`entry/grades`, `js/enrollment/grades/_initialization.js` 257 linhas): só se o card 20 mantiver a rota.
- **Fechamento em lote** (`default/batchclose.php`): lista das turmas abertas (`classClosureList`), fechar uma turma (`classClosure`, POST), remoção do item, mensagem de erro.
O fechamento real altera dados: **simule a resposta do POST** com `page.route` e confira o corpo e o token (`X-CSRF-Token`), como o `grades-flows.spec.ts` faz com o salvamento.

**Seed:** a turma `9001` do seed (`tests/e2e/seed/ids.json`) precisa de estrutura de notas (regra, unidades com modalidades e o vínculo com a turma e a etapa) para a leitura real de `getUnities` e `getGrades`; confira em `fixtures.sql` o que já existe antes de acrescentar (o R4-CLASSDIARY-05 e o R4-CLASSROOM-17 ampliaram o seed).


**Arquivos compartilhados (rebase antes do PR e serialize):** `tests/e2e/seed/**` (`fixtures.sql`, `generate-fixtures.mjs`, `ids.json`), `tests/e2e/jqmigrate/jqmigrate.spec.ts`, `eslint-suppressions.json`, `frontend/types/plugins.d.ts` e `metrics/baseline/grades.json` são editados por cards de outros módulos; faça merge da base antes do PR e não rode dois cards que os tocam ao mesmo tempo.

## Objetivo
Spec de navegador com os fluxos da tela Notas e do fechamento em lote, e baseline visual, verdes contra o JS e o CSS atuais.

## Passos
1. **Plano de teste** (apresente e peça aprovação, como em `.agents/rules/e2e-testing.md`): testes diretos (o que muda nos cards 25 a 28), correlatos (gradesRelease e reportCard do R4) e pré-requisitos (URL, credenciais, seed).
2. **Seed:** acrescente a estrutura de notas da turma `9001` em `generate-fixtures.mjs` e regere `fixtures.sql` (sem dado real); mantenha os ids existentes.
3. **`grades-screen-flows.spec.ts`:** carregar turma, disciplina, etapa e unidade; digitar notas com vírgula e ponto; conceito; recuperação parcial; salvar (POST simulado, corpo conferido); calcular média anual; 403 ao salvar (mensagem de `showSaveError` do R4); turma sem estrutura (mensagem). Rota `entry` só se o card 20 a manteve.
4. **`grades-batch-close-flows.spec.ts`:** lista, fechar (POST simulado e item removido), falha do POST (**comportamento atual**: o item não sai, o texto "Loading..." fica; registre).
5. **`grades.spec.ts` e `jqmigrate.spec.ts`:** inclua `grades-batch-close` e as telas novas com os mesmos ids. Snapshots-base gerados com o código atual, **duas execuções seguidas** sem diferença.
6. **Handoff:** por teste, passou ou falhou, o que ficou bloqueado, as capturas e o que o seed ganhou.

## Fora de escopo
- Alterar `app/**` ou `js/**` (os cards de JS e CSS).
- Estrutura e conceito (card 22).
- Rodar a stack sem URL, credenciais e aprovação.

## Critérios de aceite
- [ ] Os fluxos do passo 3 e do passo 4 passam no smoke e no visual contra o código atual, duas vezes seguidas.
- [ ] O corpo e o token (`X-CSRF-Token`) dos POST estão conferidos nos specs.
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
