---
id: R5-TIMESHEET-16
title: "timesheet (JS-1): migrar o quadro de horário (timesheet.js) para frontend/pages/timesheet/index"
release: R5
module: timesheet
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-15, R5-TIMESHEET-14, R3-MACETE-01]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, JS-n)"
write_scope:
  - frontend/pages/timesheet/index.js
  - frontend/pages/timesheet/index.test.js
  - frontend/pages/timesheet/shared/**
  - frontend/types/plugins.d.ts
  - app/modules/timesheet/views/timesheet/index.php
  - app/modules/timesheet/resources/common/js/timesheet.js
  - metrics/baseline/timesheet.json
  - eslint-suppressions.json
  - tests/Integration/Timesheet/Security/TimesheetAccessRulesTest.php
  - tests/e2e/specs/timesheet.spec.ts
  - tests/e2e/specs/timesheet-flows.spec.ts
  - tests/e2e/specs/__snapshots__/timesheet-*
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/timesheet.js
  - frontend/pages/macete/**
  - frontend/pages/classroom/**
  - app/components/utils/TFrontend.php
  - app/modules/timesheet/resources/common/js/substituteInstructors.js
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/timesheet/controllers/**
  - app/src/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "Playwright (com URL, credenciais e aprovação): fluxos do quadro passam como antes, sem pageerror nem console.error, visual sem diferença não aprovada"
  - "php scripts/frontend-metrics --module=timesheet   (zero js_toplevel e zero inline_script em index.php; jquery_legacy em queda)"
  - "git grep -nE \"\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile|var [a-zA-Z]+URL\" -- frontend/pages/timesheet app/modules/timesheet/views/timesheet/index.php   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-16 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-16: timesheet (JS-1): migrar o quadro de horário (timesheet.js) para frontend/pages/timesheet/index

## Contexto
Maior card de JS do [R5-TIMESHEET](R5-TIMESHEET.md): o quadro de horário (`index.php`, 323 linhas) com o `timesheet.js` (583 linhas; no módulo, publicado por `assetManager` em `resources/common/js/`). Segue o padrão do MACETE ([R3-MACETE-01](../R3-api-m2m-e-front/R3-MACETE-01.md), com o "Roteiro reaproveitável") e a rede do [R5-TIMESHEET-15](R5-TIMESHEET-15.md). Depende também do [R5-TIMESHEET-14](R5-TIMESHEET-14.md): a **resposta das consultas já saiu do controller** e a tela não pode mudar com ela. **As páginas do módulo (quadro e substituto) dividem a catraca e `eslint-suppressions.json`**: este card e o 17 rodam em série e fazem rebase.

**Como o JS chega hoje:** `index.php` ≈L8–23 registra `layout.css` (CSS: cards 18 e 19), `timesheet.js` (`POS_END`) e um `registerScript` que define **seis globais** `var xURL = '<?= createUrl(...) ?>'` (`getTimesheetURL`, `removeScheduleURL`, `addScheduleURL`, `generateTimesheetURL`, `changeSchedulesURL`, `changeUnavailableScheduleURL`). Catraca (`metrics/baseline/timesheet.json`): `timesheet.js` `jquery_legacy` 6 e `js_toplevel` 9; `index.php` `inline_script` 1 e `register_script_file` 1 (confira com `php scripts/frontend-metrics --module=timesheet` antes de começar). **`timesheet.js` não tem `?r=` literal**: as rotas chegam pelas globais.

**Estrutura do arquivo (leia inteiro antes):** seleção de turma (`#classroom_fk`, ≈L1–50) → `getTimesheet(data)` monta as tabelas por mês e preenche as aulas, ícones de calendário e a carga (`calculateWorkload`); `generateTimesheet` (≈L53); seleção, remoção (≈L332 `removeScheduleURL`), adição (≈L395 `addScheduleURL`, modal de disciplina), troca (≈L452 `changeSchedulesURL`) e indisponibilidade (≈L528). Usa `$.ajax(...).success(...).complete(...)` (jQuery antigo, **cinco `.complete`** e seis `.success`; ver R8-FRONT-01), `JSON.parse(data)` em respostas que o servidor devolve como texto, concatenação de HTML com `<option value='...'>` + `disciplineName` **sem escape** (≈L23; o nome vem do cadastro, mas passe pelo `core/html`), seletores montados por concatenação (`table[year=...][month=...]`).

**Dependências e riscos:** (1) o `index.php` também tem **cinco `<form>` mortos** e modais do antigo cadastro de professores (≈L147–323), sem JS vivo: **não apague** neste card (a limpeza de markup é do CSS-1, depois de o visual confirmar); (2) o `substituteInstructors.js` **não** usa nada deste arquivo (globais próprias `data` e `disciplines`): confira por `git grep` que não há dependência cruzada de globais antes de apagar; (3) o `?v=1.4` do `registerScriptFile` some com o `registerEntry`.

## Objetivo
Todo o JS do quadro em `frontend/pages/timesheet/`, no padrão `registerEntry`/`onPage`/`jsonScript`, sem global nem `var xURL`, com `index.php` sem `registerScriptFile` nem `<script>` inline, e o `timesheet.js` legado apagado (com aprovação).

## Passos
1. **Rede:** os fluxos do quadro do card 15 verdes contra o código atual (guarde no Handoff). Meça: `php scripts/frontend-metrics --module=timesheet`.
2. **Estrutura:** `frontend/pages/timesheet/index.js` (`onPage('timesheet/index', (root, config) => ...)`) e módulos em `shared/`: `state` (quadro, cargas, aula selecionada; sem global), `render` (tabelas por mês e ícones), `actions` (gerar, adicionar, remover, trocar, indisponibilidade, com `core/http`), `workload` (`calculateWorkload`, testável) e `selection` (aulas selecionadas, modo de replicação). Eventos **delegados** a partir de `root`.
3. **View:** `TFrontend::registerEntry('pages/timesheet/index.js')` no lugar do `registerScriptFile` e do `registerScript('vars')`; `data-page="timesheet/index"` no contêiner da página (`root` precisa conter o quadro **e** os modais); as seis URLs vêm de `url(ROTA)` de `frontend/routes/timesheet.js` (`TIMESHEET_GETTIMESHEET`, `..._GENERATETIMESHEET`, `..._ADDSCHEDULE`, `..._REMOVESCHEDULE`, `..._CHANGESCHEDULES`, `..._CHANGEUNAVAILABLESCHEDULE`), **sem `jsonScript` de URL**; dados do servidor, se houver, por `TFrontend::jsonScript` (nunca `CHtml::script`).
4. **Troque, uma categoria por vez** (rode o spec a cada uma): `$.ajax().success().complete()` por `await core/http` com `try/finally`; `JSON.parse` por guarda (o corpo é texto; confirme em `core/http`); HTML por concatenação por montagem com `core/html` (escape do nome da disciplina); seletores de atributo por `data-*` quando possível, sem mudar o markup; o jQuery fica onde o plugin (select2, tooltips) o exige.
5. **Preserve o que parece defeito** (registre no Handoff): o sorteio e a ordem das disciplinas vêm do servidor; a carga é recalculada no cliente a cada mudança; o primeiro `option` "Selecione uma disciplina" sem `value`.
6. **Testes (Vitest + jsdom)** ao lado do código: montar o quadro a partir do JSON de `getTimesheet` (com meses, calendário e indisponibilidade), cálculo de carga, seleção e troca de duas aulas, adição com e sem replicação (com `core/http` simulado). Padrão de `frontend/pages/macete/*.test.js`.
7. **Remova do legado** `resources/common/js/timesheet.js` (aprovação humana **explícita** para apagar; antes, `git grep` por qualquer referência, inclusive `getScript` e caminhos concatenados, e spec verde). O `index.php` que o registra entra no `write_scope` deste card por isso.
8. **Catraca:** `composer front:metrics:update -- --module=timesheet`, commite `metrics/baseline/timesheet.json` e `npm run lint:prune` limitado às entradas de `timesheet.js` em `eslint-suppressions.json` (**arquivo compartilhado: rebase antes do PR e só mexa nas suas entradas**; o mesmo para `frontend/types/plugins.d.ts`).
9. Se o snapshot do quadro mudar por causa do markup (ex.: ordem de scripts), a diferença é aprovada por pessoa; o card regrava só os `timesheet-*` aprovados.
10. **Handoff:** globais removidas e quem as usava, código morto, diferenças de comportamento, smoke antes e depois, catraca, arquivo apagado com a aprovação e o rollback (voltar o `registerScriptFile` e restaurar o arquivo).

## Fora de escopo
- A tela do substituto (card 17) e o CSS e o Bootstrap 2 do `index.php` (cards 18 e 19).
- Controller, rotas e o formato das respostas (cards 02 a 14).
- Apagar os `<form>` e modais mortos do `index.php` (card 18).
- Trocar select2 ou o jQuery da página (R8-FRONT-01).

## Critérios de aceite
- [ ] Os fluxos do quadro e o visual passam como antes (diferença só aprovada).
- [ ] Nenhum `window.*`, `?r=`, `var xURL` ou `registerScriptFile` em `frontend/pages/timesheet` e no `index.php`.
- [ ] O `index.php` não tem `<script>` inline (`inline_script` de 1 para 0) e `timesheet.js` foi apagado, com aprovação registrada.
- [ ] A catraca do módulo caiu (`js_toplevel` do `timesheet.js`: 9 para 0).

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile|var [a-zA-Z]+URL" -- frontend/pages/timesheet app/modules/timesheet/views/timesheet/index.php   # esperado: sem resultados
php scripts/frontend-metrics --module=timesheet                     # esperado: sem violação
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
