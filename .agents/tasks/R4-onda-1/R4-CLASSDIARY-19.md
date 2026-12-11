---
id: R4-CLASSDIARY-19
title: "JS: migrar as páginas index e class-days do diário do professor para frontend/pages/classdiary"
release: R4
module: classdiary
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSDIARY-17, R4-CLASSDIARY-05]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, roteiro por página) e seção 8.6 (pacote JS)"
write_scope:
  - frontend/pages/classdiary/index.js
  - frontend/pages/classdiary/index.test.js
  - frontend/pages/classdiary/class-days.js
  - frontend/pages/classdiary/class-days.test.js
  - app/modules/classdiary/views/default/index.php
  - app/modules/classdiary/views/default/classDays.php
  - app/modules/classdiary/resources/index/**
  - app/modules/classdiary/resources/classDays/**
  - metrics/baseline/classdiary.json
  - eslint-suppressions.json
  - frontend/types/plugins.d.ts
  - tests/e2e/specs/classdiary-navigation.spec.ts
  - tests/e2e/specs/classdiary.spec.ts
  - tests/e2e/specs/__snapshots__/classdiary-*
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/routes/classdiary.js
  - app/modules/classdiary/controllers/**
  - app/modules/classdiary/ClassdiaryRoutes.php
  - tests/e2e/support/**
  - tests/e2e/specs/macete-flows.spec.ts
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/classdiary/controllers/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check   (toda entry usada nas views existe no manifest)"
  - "Playwright: o spec de fluxos classdiary-navigation passa contra o JS antigo (antes) e contra o novo (depois), sem pageerror/console.error, e o visual sem diferença não aprovada"
  - "git grep -nE '\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile' -- frontend/pages/classdiary/index.js frontend/pages/classdiary/class-days.js app/modules/classdiary/views/default/index.php app/modules/classdiary/views/default/classDays.php   (sem resultados)"
  - "php scripts/frontend-metrics --module=classdiary: sem violação; route_literal 23 para 17, js_toplevel 21 para 17, jquery_legacy 4 para 3, register_script_file 10 para 7"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-19 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-19: JS: migrar as páginas index e class-days do diário do professor para frontend/pages/classdiary

## Contexto
É o primeiro card JS do módulo e abre `frontend/pages/classdiary/`. Segue o roteiro do `R3-MACETE-01` (Handoff, "Roteiro reaproveitável") e a skill `tag-js-page-migration`: `registerEntry`, `onPage`, `core/http`, `url()` das rotas geradas, `html` (que escapa), sem `window.*`, sem `?r=` à mão. Leia também o "Atualização depois do R3-FRONT-03 e do R3-FRONT-04" do `R3-MACETE-01`: `common.js` e `util.js` não existem mais (a ponte legada os substitui), máscara é `data-tag-mask`, uma página importa `core/page.js` direto.

Páginas (rotas `classdiary/default/index` e `classdiary/default/classDays`), conferidas em 2026-12-02:
- **`index`** (`app/modules/classdiary/resources/index/functions.js`, 44 linhas, e `_initialization.js`, 2 linhas; carregados por `views/default/index.php` ≈L9–L10): `renderClasroomsCards(discipline)` (≈L1–L40) faz `POST ${window.location.host}?r=classdiary/default/getclassrooms` (≈L3), `JSON.parse` e monta cartões por concatenação de `element[...]` (nome da turma, da disciplina e da etapa vêm do banco e **entram sem escape**) com um `href` montado à mão (≈L15 e ≈L28: `?r=classdiary/default/classDays&classroomFk=...&disciplineName=...&classroomName=...`, **sem `encodeURIComponent`**; na etapa menor escreve `disciplineFk=''`, as duas aspas literais). Faz `append` a cada chamada (sem limpar), e o `change` de `.js-select-disciplines` (≈L42) liga um seletor que **a view não desenha**: a página sempre pede com disciplina vazia. Depende da resposta nova de `getclassrooms` (`{valid, classrooms, minorSchoolingClassroom}`, R4-CLASSDIARY-16).
- **`class-days`** (`resources/classDays/_initialization.js`, 90 linhas; `views/default/classDays.php` ≈L9): lê `classroomFk` e `disciplineFk` de `location.search` (≈L1–L3), `POST ?r=classdiary/default/getMonths` (≈L7) e preenche `.js-months` com `new Option`, inicia `select2`, e no `change` faz `POST ?r=classdiary/default/getDates` (≈L39) e monta cartões de dia com `href` por concatenação (≈L57–L67, usa `window.location.host`).
- **Globais** (por `git grep -nw` em `js themes app frontend`, o `legacy:who-uses` do plano ainda não existe, **PLANEJADO**): `renderClasroomsCards` (função global; existe outra de mesmo nome em `js/instructor/form/functions.js` ≈L95, de **outra página**, que não carrega junto; nenhum outro uso); `params`, `classroomFk` e `disciplineFk` (`const`/`let` no topo de `classDays/_initialization.js`, nenhum uso fora do arquivo). Handlers inline `on*=`: nenhum. `$.getScript`/`eval`: nenhum. Reconfirme os greps no início do card.
- **Rotas geradas** (`frontend/routes/classdiary.js`): `DEFAULT_GETCLASSROOMS`, `DEFAULT_GETMONTHS`, `DEFAULT_GETDATES`, `DEFAULT_CLASSDIARY`; **`DEFAULT_CLASSDAYS` só existe depois do R4-CLASSDIARY-17** (renomeia `actionclassDays` e regenera as rotas). Dependência registrada em `depends_on`.
- Catraca hoje (`metrics/baseline/classdiary.json`): `index/functions.js` (`jquery_legacy` 1, `js_toplevel` 1, `route_literal` 3) e `classDays/_initialization.js` (`js_toplevel` 3, `route_literal` 3); `views/default/index.php` (`register_script_file` 2) e `classDays.php` (1).
- O spec de **fluxos** não existe: o seed do E2E dá o necessário depois do R4-CLASSDIARY-05 (calendário, 16 aulas em março de 2026 e o professor ligado ao `teste_instructor`).

## Objetivo
`index` e `class-days` em `frontend/pages/classdiary/`, no padrão `registerEntry`/`onPage`, sem global, sem `?r=` à mão, sem concatenação de HTML com dado do banco, com o mesmo comportamento e a catraca abaixo.

## Passos
1. **Inventário e greps** da seção "Contexto" (globais, usuários, handlers inline). Registre o resultado no Handoff.
2. **Smoke de fluxo antes** (`tag-qa`, `tests/e2e/specs/classdiary-navigation.spec.ts`, no padrão de `macete-flows.spec.ts`: só ids, classes e o texto da tela), **contra o JS atual**: entrar como `teste_instructor` (mesma função de login do spec do MACETE), `classdiary/default/index` mostra o cartão "1º Ano A" (etapa menor); clicar abre `classDays` com o título da turma; escolher "Março/2026" mostra os 8 cartões de dia; o link do primeiro leva a `classDiary` com `classroomFk`, `stageFk` e `date`. Coloque as telas no visual (`definePages` em `classdiary.spec.ts`, com `prepare` que entra como `teste_instructor` se a suíte permitir; senão registre a decisão). Grave os snapshots-base **com o JS antigo** (uma pessoa aprova). Seguir `.agents/rules/e2e-testing.md` (URL, credenciais e aprovação).
3. `frontend/pages/classdiary/index.js` e `class-days.js`: `export function initX(root, config)` e `onPage('classdiary/<nome>', (root, config) => initX(root, config))`; eventos delegados a partir do `root`; `import { post } from '../../core/http.js'`, `import { url } from '../../core/url.js'`, rotas de `../../routes/classdiary.js`; cartões por `html` (escapa tudo; `raw` só para trechos já montados). **Preserve o que parece bug** e registre: o `append` sem limpar de `index` (a página só carrega uma vez, então o efeito é o mesmo), o seletor `.js-select-disciplines` inexistente (o evento fica ligado ao nada; mantenha a chamada inicial com disciplina vazia), o literal `disciplineFk=''` na etapa menor (passe a mesma coisa em `url()`; o servidor ignora na menor).
4. **Mudanças de comportamento aceitas** (registre cada uma no Handoff): nome e etapa com `<`, `&` ou aspas agora saem escapados e com `encodeURIComponent` nos parâmetros (hoje um nome de turma com `&` quebrava o link); erro de rede mostra o toast do `core/http` (antes ficava calado).
5. **Views:** em `views/default/index.php` e `classDays.php`, troque os `registerScriptFile` por `TFrontend::registerEntry('pages/classdiary/index.js')` e `('pages/classdiary/class-days.js')` e envolva o conteúdo em `<div data-page="classdiary/index">` / `data-page="classdiary/class-days"`. As views não ganham `jsonScript` (a página lê o GET como hoje). Não toque nos controllers.
6. **Testes** (Vitest + jsdom, `index.test.js` e `class-days.test.js`): `vi.mock('../../core/http.js')`, HTML por `setBody`, plugins reais com `loadPlugins()`; cartões com nome malicioso, listas vazias, `valid:false`, mês sem dias.
7. **Catraca:** `composer front:metrics:update -- --module=classdiary` (só grava sem violação) e commite `metrics/baseline/classdiary.json`. Esperado: `route_literal` 23 para 17, `js_toplevel` 21 para 17, `jquery_legacy` 4 para 3, `register_script_file` 10 para 7; arquivo novo nasce com zero.
8. **Só então apague** `resources/index/**` e `resources/classDays/**`, depois de `git grep` por qualquer referência, com o smoke verde e **aprovação humana** (remoção de arquivo). Atualize `eslint-suppressions.json` (as supressões órfãs dos arquivos apagados saem).

## Fora de escopo
- As outras páginas do módulo (R4-CLASSDIARY-20 a 24) e o `ClassdiaryModule` (ainda publica `resources`; muda só no R4-CLASSDIARY-23).
- Mudar a regra do que cada lista mostra, o layout, o jQuery e o select2.
- Corrigir `getclassrooms` (R4-CLASSDIARY-16) e as rotas (R4-CLASSDIARY-17).
- CSS (R4-CLASSDIARY-25).

## Critérios de aceite
- [x] O spec de fluxos passa antes (JS antigo) e depois (JS novo) e o visual não mudou sem aprovação.
- [x] Nenhum `?r=`, `window.X =`, `.success(` nem `registerScriptFile` em `frontend/pages/classdiary/index.js`, `class-days.js` e nas duas views.
- [x] A catraca do módulo caiu como descrito, sem arquivo novo com métrica acima de zero.
- [x] Os globais `renderClasroomsCards`, `params`, `classroomFk` e `disciplineFk` não existem mais, e nenhum outro arquivo os usava.
- [x] O Handoff registra o que foi mantido de propósito, as mudanças aceitas e o roteiro (nomes, testes) para a skill.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile" -- frontend/pages/classdiary app/modules/classdiary/views/default/index.php app/modules/classdiary/views/default/classDays.php   # esperado: sem resultados
php scripts/frontend-metrics --module=classdiary
cd tests/e2e && npx playwright test classdiary   # esperado: smoke, fluxos e visual verdes (só com URL, credenciais e aprovação)
```
Rollback: reverter o PR (restaura os JS antigos e os `registerScriptFile`). Sem migration nem mudança de dado.

## Handoff
- **Inventário e globais (`git grep -nw` em `js themes app frontend`):**
  - `renderClasroomsCards`: definido apenas em `app/modules/classdiary/resources/index/functions.js` e chamado em `index/_initialization.js` (há outra função homônima independente em `js/instructor/form/functions.js` de outra página). Removido como global; virou closure privada dentro de `initClassdiaryIndex`.
  - `params`, `classroomFk`, `disciplineFk`: definidos no topo de `app/modules/classdiary/resources/classDays/_initialization.js`, sem uso fora do arquivo. Removidos como globais; agora são variáveis locais de `initClassdiaryClassDays`.
  - Handlers inline `on*=`, `$.getScript` e `eval`: nenhum encontrado.
- **Comportamento mantido de propósito:**
  - `index.js` mantém `append` sem limpar o contêiner `.js-add-classrooms-cards`.
  - `index.js` mantém o listener delegado em `.js-select-disciplines` (seletor ausente na view atual) e a chamada inicial com disciplina vazia.
  - `minorClassroomCard` mantém o literal `disciplineFk=''` na etapa menor (passado via `url(DEFAULT_CLASSDAYS, { disciplineFk: "''", ... })`).
- **Mudanças de comportamento aceitas:**
  - Nomes de turma, disciplina e etapa com `<`, `&` ou aspas agora são escapados via `html\`...\`` (evitando XSS) e codificados com `encodeURIComponent` via `url()`.
  - Erros de rede agora exibem o toast do `core/http` (em vez de falhar silenciosamente).
  - Em `class-days.js`, respostas atrasadas de `getDates` ao trocar de mês rapidamente são descartadas por contador sequencial.
- **Playwright (stack descartável `tag-e2e-19`, já derrubada):**
  - Spec de fluxos `tests/e2e/specs/classdiary-navigation.spec.ts` (`teste_instructor` → `index` → cartão "1º Ano A" → `classDays` → "Março/2026" → 8 cartões de dia → `href` de `classDiary`) e `tests/e2e/specs/classdiary.spec.ts` (incluindo `classdiary-class-days`) passaram **antes** (JS legado) e **depois** (JS novo), com 0 `pageerror`/`console.error` e snapshot visual `tests/e2e/specs/__snapshots__/classdiary-class-days.png` idêntico pixel a pixel (aprovado).
- **Catraca (`metrics/baseline/classdiary.json`):**
  - `route_literal`: 23 → 17
  - `js_toplevel`: 21 → 17
  - `jquery_legacy`: 4 → 3
  - `register_script_file`: 10 → 7
  - Arquivos novos em `frontend/pages/classdiary/` com zero em todas as métricas.
- **Arquivos legados removidos (com aprovação humana):**
  - `app/modules/classdiary/resources/index/functions.js`
  - `app/modules/classdiary/resources/index/_initialization.js`
  - `app/modules/classdiary/resources/classDays/_initialization.js`
  - Supressões órfãs removidas de `eslint-suppressions.json`.
- **Roteiro/testes (referência para `tag-js-page-migration`):** `initClassdiaryIndex` + `majorClassroomCard`/`minorClassroomCard` (`frontend/pages/classdiary/index.js`, 6 testes em `index.test.js`); `initClassdiaryClassDays(root, search)` + `classDayCard` (`frontend/pages/classdiary/class-days.js`, 6 testes em `class-days.test.js`, com `loadPlugins()` real do select2).
- **Gates finais:** `npm run lint`, `npm run typecheck`, `npm test` (51 arquivos / 947 testes), `npm run build`, `npm run entries:check` (21 chamadas), `php scripts/frontend-metrics --module=classdiary` e `php scripts/check-task-scope` todos verdes.
- **Rollback:** reverter o PR (restaura os 3 arquivos em `resources/` e os `registerScriptFile` nas 2 views).
