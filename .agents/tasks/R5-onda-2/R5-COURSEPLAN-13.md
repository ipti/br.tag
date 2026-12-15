---
id: R5-COURSEPLAN-13
title: "courseplan (JS-1): migrar a lista e os planos pendentes para frontend/pages/courseplan"
release: R5
module: courseplan
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-12, R3-MACETE-01, R4-FRONT-01]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, JS-n)"
write_scope:
  - frontend/pages/courseplan/index.js
  - frontend/pages/courseplan/index.test.js
  - frontend/pages/courseplan/pending-plans.js
  - frontend/pages/courseplan/pending-plans.test.js
  - frontend/pages/courseplan/shared/**
  - frontend/types/plugins.d.ts
  - app/modules/courseplan/views/courseplan/index.php
  - app/modules/courseplan/views/courseplan/pendingPlans.php
  - app/modules/courseplan/resources/_initialization.js
  - metrics/baseline/courseplan.json
  - eslint-suppressions.json
  - tests/Integration/CoursePlan/Security/CoursePlanViewsTest.php
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/courseplan.js
  - frontend/pages/macete/**
  - app/components/utils/TFrontend.php
  - tests/e2e/specs/courseplan.spec.ts
  - tests/e2e/specs/courseplan-flows.spec.ts
  - app/modules/courseplan/views/courseplan/_table.php
  - app/modules/courseplan/views/courseplan/_table_pendingPlans.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/courseplan/controllers/**
  - tests/e2e/seed/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "Playwright (com URL, credenciais e aprovação): lista e pendentes (filtros, excluir, liberar edição, validar) passam como antes, sem pageerror nem console.error, visual sem diferença não aprovada"
  - "php scripts/frontend-metrics --module=courseplan   (zero register_script_file em index.php e pendingPlans.php; route_literal e js_toplevel em queda)"
  - "git grep -nE \"\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile\" -- frontend/pages/courseplan app/modules/courseplan/views/courseplan/index.php app/modules/courseplan/views/courseplan/pendingPlans.php   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-13 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-13: courseplan (JS-1): migrar a lista e os planos pendentes para frontend/pages/courseplan

## Contexto
Primeiro card de JS do [R5-COURSEPLAN](R5-COURSEPLAN.md). Hoje as quatro views (`index.php`, `pendingPlans.php`, `_form.php` e `formValidate.php`) registram, cada uma, **os mesmos quatro arquivos** de `app/modules/courseplan/resources/` (`_initialization.js` 650 linhas, `functions.js` 675, `validations.js` 92 e `pagination.js` 67; 14 `?r=` literais, `js_toplevel` 36), publicados pelo `CourseplanModule` (`baseScriptUrl`). A pasta antiga `js/courseplan/` já saiu (R1-FRONT-04): **não existe mais**. Este card cobre só as duas listas; o formulário é o card 14 e a validação o 15, e o legado só é apagado no 15.

**O que as listas usam do legado** (`_initialization.js`): os handlers de `#stage`, `#instructor` e `#discipline` (≈L571–612), `concatenateHtmlOptions` (≈L615), `updatePendingPlanTable` (≈L621) e `updateCoursePlanTable` (≈L637), que recarregam a tabela por POST em `courseplan/courseplan/index` e `pendingPlans`, sanitizam com `DOMPurify` e chamam o global `initDatatable()` (agora provido pela ponte legada a partir de `frontend/components/datatable.js`: `initAllTagTables`, R4-FRONT-01); mais o handler `.js-courseplan-post` que o card 01 acrescentou para os botões da grade (excluir e liberar edição por POST com o token). `getDisciplines` é chamado por `#stage` nos dois lugares.

**Atenção:** o `_initialization.js` é carregado pelo formulário e pela validação também; o card remove dele só o que migra, **depois** de conferir por `git grep` que nenhuma outra view usa a função.

## Objetivo
`index.php` e `pendingPlans.php` carregam só os entries novos de `frontend/pages/courseplan/`, sem `?r=` literal, global nem `registerScriptFile`, com o mesmo comportamento.

## Passos
1. **Rede:** confirme os specs do card 12 verdes contra o código atual (lista, pendentes, filtros, botões da grade).
2. **Estrutura** (convenção do MACETE: `shared/` e `*.test.js` não são entradas do Vite): `frontend/pages/courseplan/index.js` (`onPage('courseplan/index', ...)`), `pending-plans.js` (`onPage('courseplan/pending-plans', ...)`) e `shared/`: filtros (etapa, disciplina e professor), recarga da tabela (`core/http` com `url(COURSEPLAN_INDEX)` de `frontend/routes/courseplan.js`, `core/html.js` no lugar do `DOMPurify` global, `initAllTagTables(root)` no lugar do `initDatatable()`) e o handler dos botões por POST (migrado do card 01).
3. **Views:** `TFrontend::registerEntry('pages/courseplan/index.js')` (e `pending-plans.js`) no lugar dos quatro `registerScriptFile`; `data-page` no `#mainPage`; os textos e as rotas que o JS precisa num `TFrontend::jsonScript('courseplan-list', [...])`. **Não** apague os `style=` (card 16).
4. **Troque, uma categoria por vez** (rode o spec a cada uma): `$.ajax(...).success` por `await` do `core/http`; HTML por concatenação por `new Option`/`html`; os 14 `?r=` das listas pelo `url()` gerado.
5. **Preserve o que parece defeito** (registre no Handoff): `discipline` só vai no POST quando a opção selecionada não é a primeira e o select não está escondido; `pendingPlans` com `stage` e sem `instructor` devolve as disciplinas (o JS chama `getDisciplines` direto, mas o servidor ainda delega); o filtro "instrutor" some da lista de planos do próprio instrutor.
6. **Testes (Vitest + jsdom)** ao lado do código: filtro de etapa e disciplina recarregando a tabela (`core/http` simulado), reinicialização da tabela depois da recarga, handler do POST dos botões (com o token). Padrão de `frontend/pages/macete/*.test.js`.
7. **Remova do legado** (`_initialization.js`) o que migrou, depois de `git grep` por qualquer outro chamador. **Não apague arquivo** neste card.
8. **Catraca:** `composer front:metrics:update -- --module=courseplan` e commite `metrics/baseline/courseplan.json` (queda por métrica no Handoff); `npm run lint:prune` para as supressões. **`eslint-suppressions.json`, `metrics/baseline/courseplan.json` e `frontend/types/plugins.d.ts` são compartilhados: rebase antes do PR.**
9. **`CoursePlanViewsTest`:** ele lê as views; atualize-o se citar os `registerScriptFile` que saíram.

## Fora de escopo
- O formulário e a validação (cards 14 e 15) e apagar arquivos de `resources/` (card 15).
- CSS, `style=`, `<style>` e Bootstrap 2 (cards 16 a 18).
- Rotas, controllers e o `DOMPurify` do servidor.
- Corrigir os defeitos que o spec revelar (issue).

## Critérios de aceite
- [ ] Lista e pendentes se comportam como antes (filtros, tabela, excluir, liberar edição, abrir validação).
- [ ] Nenhum `window.*`, `?r=` ou `registerScriptFile` em `frontend/pages/courseplan` e nas duas views.
- [ ] A catraca do módulo caiu e a queda está no Handoff.
- [ ] Os cards 14 e 15 continuam encontrando no legado tudo de que precisam.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile" -- frontend/pages/courseplan app/modules/courseplan/views/courseplan/index.php app/modules/courseplan/views/courseplan/pendingPlans.php   # esperado: sem resultados
php scripts/frontend-metrics --module=courseplan                       # esperado: sem violação
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-13 --base=origin/docs/plano-modernizacao
```
Testes de navegador: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação).

## Handoff
_Preenchido por quem executar._
