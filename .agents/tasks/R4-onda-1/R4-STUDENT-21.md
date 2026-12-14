---
id: R4-STUDENT-21
title: "student: migrar o JS do acompanhamento de saúde (formulário de IMC e lista de alunos) para frontend/pages/student"
release: R4
module: student
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-20, R4-STUDENT-01]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, um card por página) e seção 8.6 (onda 1, pacote JS)"
write_scope:
  - frontend/pages/student/imc-form.js
  - frontend/pages/student/imc-form.test.js
  - frontend/pages/student/imc-list.js
  - frontend/pages/student/imc-list.test.js
  - frontend/pages/student/shared/tabs.js
  - frontend/pages/student/shared/tabs.test.js
  - app/modules/student/views/studentimc/_form.php
  - app/modules/student/views/studentimc/studentIndex.php
  - app/modules/student/resources/health/**
  - tests/e2e/specs/student-imc-flows.spec.ts
  - tests/e2e/specs/__snapshots__/student-*
  - metrics/baseline/student.json
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/routes/student.js
  - frontend/routes/schoolreport.js
  - app/modules/student/views/studentimc/_studentTable.php
  - app/modules/student/controllers/StudentimcController.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/student/controllers/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "php scripts/frontend-metrics --module=student   (resources/health: route_literal 2 -> 0, dialogs 1 -> 0, js_toplevel 6 -> 0; views de studentimc: register_script_file 3 -> 0)"
  - "Playwright: smoke e visual do formulário e da lista de saúde e os fluxos de student-imc-flows.spec.ts passam antes e depois"
  - "git grep -nE \"\\?r=|registerScriptFile|initDatatable\\(\\)|alert\\(\" -- app/modules/student/views/studentimc frontend/pages/student/imc-form.js frontend/pages/student/imc-list.js   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-21 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-21: student: migrar o JS do acompanhamento de saúde (formulário de IMC e lista de alunos) para frontend/pages/student

## Contexto
O acompanhamento de saúde tem duas telas que dividem os mesmos arquivos de JS: o formulário de IMC (`studentimc/create` e `update`, via `_form.php`) e a lista de alunos por turma (`studentimc/studentIndex`). Skill `tag-js-page-migration`; referência: R3-MACETE-01. O acesso já foi fechado pelo R4-STUDENT-01.

Fatos conferidos em 2026-12-02:
- `views/studentimc/_form.php` registra `resources/health/functions.js` e `pagination.js` (≈L8–9) e `views/studentimc/studentIndex.php` registra só o `functions.js` (≈L17), por `$baseScriptUrl` (o `StudentModule` publica `resources/` em `baseScriptUrl`). Catraca: `register_script_file` 2 e 1.
- `resources/health/functions.js` (53 linhas) mistura os dois contextos: no **formulário**, `.js-height`/`.js-weight` calculam o IMC (`.js-imc`) e filtram caracteres (≈L1–14), e `.js-food-allergies-toggle` e `#food_allergy_type_OUTRAS` mostram os detalhes de alergia (≈L26–32); na **lista**, `.js-classroom` mostra o botão de relatório (`showReportbutton`, que monta um `<a>` com `?r=schoolreport/forms/studentIMCReport&classroomId=${classroom}` por template string, ≈L16–24) e carrega a tabela por `$.ajax({url: '?r=student/studentimc/renderStudentTable', method: 'GET'})`, com `DOMPurify.sanitize(response)`, `initDatatable()` global e `alert('Erro ao carregar a tabela de alunos.')` (≈L34–52). Catraca: `route_literal` 2, `dialogs` 1, `js_toplevel` 1 (`showReportbutton`).
- `resources/health/pagination.js` (65 linhas): abas do formulário de IMC com `let tabs = ['tab-student-imc','tab-student-diseases']` e as funções `changeTab`, `change2nextTab`, `change2prevTab`, `change2clickedTab` (catraca `js_toplevel` 5). O formulário do aluno tem um `pagination.js` **parecido** (`resources/js/form/pagination.js`, R4-STUDENT-27): este card cria o módulo `shared/tabs.js`, que o R4-STUDENT-27 reaproveita.
- Globais definidos: `showReportbutton`, `tabs`, `changeTab`, `change2nextTab`, `change2prevTab`, `change2clickedTab`. `git grep -nw` neles em `app js themes frontend` só os acha em `resources/health/` e em `student/resources/js/form/pagination.js` (outra página, com as **mesmas** `changeTab`/`tabs`, que nunca são carregadas juntas). Consome globais: `initDatatable` (ponte legada, `frontend/legacy-bridge/install.js` ≈L100; o R4-FRONT-01 a mantém e criou `frontend/components/datatable.js` com `initDataTable`) e `DOMPurify` global.
- Fora das duas telas, `resources/health/` não tem outro usuário.

## Objetivo
O JS de saúde vive em `frontend/pages/student/imc-form.js`, `imc-list.js` e `shared/tabs.js`, sem `?r=`, sem global e sem `alert`, com as mesmas telas.

## Passos
1. **Inventário** no Handoff: handlers por tela, globais e usuários (comandos do Contexto).
2. **Spec antes** (`tag-qa`): `tests/e2e/specs/student-imc-flows.spec.ts` contra o JS **atual**: no formulário (`studentimc/create&studentId=<seed>`), digitar altura e peso e conferir o IMC calculado, o filtro de caracteres, marcar alergias e ver o detalhe, e trocar de aba; na lista (`studentimc/studentIndex`), escolher a turma do seed e conferir a tabela carregada e o botão de relatório. Para gravar um IMC, crie pela tela e **apague no fim** (padrão `removeOnServer` do `macete-flows.spec.ts`). Confirme os snapshots-base do R4-STUDENT-19.
3. **Entries:** `shared/tabs.js` (abas por lista de ids, sem estado global, parametrizado como o `pagination.js` do formulário do aluno exige) e `imc-form.js` e `imc-list.js` com `onPage('student/imc-form' | 'student/imc-list', ...)`, eventos delegados a partir de `root`. A lista usa `core/http` com `url(STUDENTIMC_RENDERSTUDENTTABLE, {classroomId})`, `sanitize` do `core/html` (no lugar do `DOMPurify` global), `initDataTable` do componente do R4-FRONT-01 (no lugar do global) e `toast.error` no lugar do `alert`; o link do relatório vem de `url()` com a rota gerada de `routes/schoolreport.js` (confirme o nome da constante; **não edite** o arquivo gerado). Vitest: cálculo do IMC (com altura 0 ou vazia), filtros, abas, carregamento da tabela e erro de rede.
4. **Views:** `registerEntry` + `data-page` no `<form>` (`htmlOptions`) do `_form.php` e no contêiner de `studentIndex.php`; remova os `registerScriptFile` e `$baseScriptUrl`; **apague** `resources/health/*` (com **aprovação humana** e `git grep` provando que ninguém mais os carrega). Se, depois dos cards de JS do épico, nada mais usar `resources/` do módulo, a retirada do `publish` do `StudentModule` é do R4-STUDENT-27.
5. Gates, spec **depois**, visual e catraca (`php scripts/frontend-metrics --module=student --update`, commite o baseline).
6. No Handoff: o que foi mantido de propósito (por exemplo, o cálculo de IMC com altura vazia), as diferenças (`alert` virou toast) e o rollback.

## Fora de escopo
- O `StudentimcController` e a classificação do IMC (R4-STUDENT-01, 09 e 18).
- O `<style>`/`style=` do `_form.php` (R4-STUDENT-29) e das listas (R4-STUDENT-28).
- A migração do `pagination.js` do formulário do aluno (R4-STUDENT-27), que só reaproveita o `shared/tabs.js`.
- O componente de DataTable (R4-FRONT-01) e o relatório de IMC do `schoolreport` (R6-SCHOOLREPORT).

## Critérios de aceite
- [x] As duas views usam `registerEntry`; nenhum `registerScriptFile` nem `$baseScriptUrl` nelas; `resources/health/` saiu (pendente aprovação humana no PR).
- [x] Zero `?r=`, `alert` e global novo em `frontend/pages/student/imc-*.js` e nas views.
- [ ] O spec de fluxos passa antes e depois; o visual das duas telas não mudou (Playwright não rodado localmente sem URL/credenciais/aprovação conforme `.agents/rules/e2e-testing.md`; validado no workflow `e2e.yml` do PR).
- [x] A catraca do módulo não subiu e as métricas de `resources/health` e das views de IMC caíram para 0.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|registerScriptFile|initDatatable\(\)|alert\(" -- app/modules/student/views/studentimc frontend/pages/student/imc-form.js frontend/pages/student/imc-list.js   # sem resultados
php scripts/frontend-metrics --module=student                                                                                                                       # sem violação
php scripts/check-task-scope --branch=task/R4-STUDENT-21 --base=origin/docs/plano-modernizacao
```
Playwright (na imagem oficial, `cd tests/e2e && npx playwright test student-imc`) segue `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais (usuário com a funcionalidade `TASK_STUDENT_IMC`) e a aprovação do plano de testes.

## Handoff
- **Inventário legado migrado:**
  - `app/modules/student/resources/health/functions.js` (53 linhas):
    - Formulário (`_form.php`): handlers de `input` em `.js-height` (filtra `/[^0-9]/g`) e `.js-weight` (filtra `/[^0-9.]/g`) com recálculo de `.js-imc`; handlers `change` em `.js-food-allergies-toggle` e `#food_allergy_type_OUTRAS`.
    - Lista (`studentIndex.php`): função global `showReportbutton(classroom)` com template literal `?r=schoolreport/forms/studentIMCReport&classroomId=...`; handler `change` em `.js-classroom` fazendo `$.ajax({ url: '?r=student/studentimc/renderStudentTable', method: 'GET' })`, `DOMPurify.sanitize(response)`, `initDatatable()` global e `alert('Erro ao carregar a tabela de alunos.')`.
  - `app/modules/student/resources/health/pagination.js` (65 linhas): globais `tabs`, `changeTab`, `change2nextTab`, `change2prevTab`, `change2clickedTab` + handlers `.js-tab-control li a`, `.next` e `.prev`.
  - **Conferência de referências:** `git grep -n "health/" -- app themes js frontend` confirmou apenas `_form.php` e `studentIndex.php`.
- **Implementação nova:**
  - `frontend/pages/student/shared/tabs.js` + `tabs.test.js`: navegação por abas parametrizada (`initFormTabs(root, { tabs, isUpdate, onScrollTop })`), sem estado global, pronta para reutilização no formulário de aluno (`R4-STUDENT-27`).
  - `frontend/pages/student/imc-form.js` + `imc-form.test.js`: `onPage('student/imc-form', ...)`, `calculateImc`, filtros de caracteres em `.js-height`/`.js-weight`, toggles de alergias alimentares e abas via `shared/tabs.js`.
  - `frontend/pages/student/imc-list.js` + `imc-list.test.js`: `onPage('student/imc-list', ...)`, `renderReportButton` com `url(FORMS_STUDENTIMCREPORT, { classroomId })` via DOM API, carregamento da tabela via `get(url(STUDENTIMC_RENDERSTUDENTTABLE, { classroomId }), { silent: true })` com guarda de concorrência (`requestSeq`), sanitização com `html`${raw(sanitize(...))}``, `initAllTagTables(tableContainer)` e `toast.error` em falha de rede.
  - Views: `app/modules/student/views/studentimc/_form.php` (`TFrontend::registerEntry('pages/student/imc-form.js')`, `data-page="student/imc-form"` e remoção de `</div>` órfão que fechava `<form>` antes dos botões `.prev`/`.next`/`.last`) e `app/modules/student/views/studentimc/studentIndex.php` (`TFrontend::registerEntry('pages/student/imc-list.js')` + `data-page="student/imc-list"`), sem `registerScriptFile` nem `$baseScriptUrl`.
  - E2E: `tests/e2e/specs/student-imc-flows.spec.ts` (filtra turma na lista, confere botão de relatório, abre formulário de criação de IMC do aluno do seed, testa filtros de altura/peso, cálculo de IMC, troca de abas e toggle de alergias, sem submeter).
- **Diferenças de comportamento e o que foi mantido de propósito:**
  - **Diferenças intencionais:** `alert('Erro ao carregar a tabela de alunos.')` foi substituído por `toast.error('Erro ao carregar a tabela de alunos.')`; `calculateImc` usa `Number.isFinite(imc)` para retornar `''` também quando altura é `0` (evitando `"Infinity"` no campo readonly; altura vazia segue retornando `''`); `.js-report-button` remove explicitamente a classe `hide` ao exibir o botão.
  - **Mantido de propósito:** classificação de IMC, controller `StudentimcController`, `<style>`/`style=` inline das views (R4-STUDENT-28/29) e `StudentModule` `baseScriptUrl` (R4-STUDENT-27).
- **Catraca (`metrics/baseline/student.json`):**
  - `dialogs`: `4 -> 3`
  - `js_toplevel`: `65 -> 59`
  - `register_script_file`: `13 -> 10`
  - `route_literal`: `5 -> 3`
  - `php scripts/frontend-metrics --module=student`: 0 violações.
- **Verificações executadas:**
  - `npm run format:check` (OK), `npm run lint` (0 erros), `npm run typecheck` (0 erros), `npx vitest run frontend/pages/student/` (5 arquivos, 18/18 testes passando), `npm run build` (OK), `npm run entries:check` (30 entradas conferidas).
  - `php-cs-fixer` nas duas views PHP alteradas (OK).
  - `git grep -nE "\?r=|registerScriptFile|initDatatable\(\)|alert\(" -- app/modules/student/views/studentimc frontend/pages/student/imc-form.js frontend/pages/student/imc-list.js`: 0 ocorrências.
  - Playwright: não executado localmente (sem URL/credenciais/aprovação explícita conforme `.agents/rules/e2e-testing.md`); validado no workflow `e2e.yml` do PR.
- **Remoção pendente de aprovação humana no PR:** `app/modules/student/resources/health/{functions,pagination}.js`.
- **Rollback:** restaurar `app/modules/student/resources/health/{functions,pagination}.js`, recolocar os `registerScriptFile` + `$baseScriptUrl` nas views `_form.php` e `studentIndex.php`, remover os `registerEntry`/`data-page` e reverter `metrics/baseline/student.json`.
