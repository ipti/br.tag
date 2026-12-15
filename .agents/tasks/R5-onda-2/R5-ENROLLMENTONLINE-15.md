---
id: R5-ENROLLMENTONLINE-15
title: "enrollmentonline (JS-2): migrar o JS da lista de pedidos por situação e apagar app/modules/enrollmentonline/resources/"
release: R5
module: enrollmentonline
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-14]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4) e seção 8.6 (onda 2, pacote JS)"
write_scope:
  - frontend/pages/enrollmentonline/pre-enrollment-list.js
  - frontend/pages/enrollmentonline/pre-enrollment-list.test.js
  - frontend/types/plugins.d.ts
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/index.php
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/_form.php
  - app/modules/enrollmentonline/EnrollmentonlineModule.php
  - app/modules/enrollmentonline/resources/functions.js
  - app/modules/enrollmentonline/resources/validations.js
  - app/modules/enrollmentonline/resources/pagination.js
  - metrics/baseline/enrollmentonline.json
  - eslint-suppressions.json
  - tests/Integration/EnrollmentOnline/Security/PublicFormCsrfTest.php
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/legacy-bridge/**
  - frontend/routes/enrollmentonline.js
  - frontend/pages/enrollmentonline/form.js
  - frontend/pages/student/**
  - app/components/utils/TFrontend.php
  - tests/e2e/specs/enrollmentonline.spec.ts
  - tests/e2e/specs/enrollmentonline-flows.spec.ts
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/enrollmentonline/controllers/**
acceptance:
  - "npm run test (Vitest de pre-enrollment-list.test.js verde)"
  - "npm run lint && npm run typecheck (sem erros; eslint-suppressions.json só diminui)"
  - "php scripts/frontend-metrics --module=enrollmentonline: route_literal 0, js_toplevel 0, register_script_file 0, sem violação"
  - "git grep -n \"enrollmentonline/resources\\|baseScriptUrl\\|functions.js\" -- app/modules/enrollmentonline   (sem resultados)"
  - "Playwright smoke e visual de enrollmentonline (com URL, credenciais e aprovação): sem diferença não aprovada nem pageerror"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-15 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-15: enrollmentonline (JS-2): migrar o JS da lista de pedidos por situação e apagar app/modules/enrollmentonline/resources/

## Contexto
Segundo e último card de JS do [R5-ENROLLMENTONLINE](R5-ENROLLMENTONLINE.md). Depois do [card 14](R5-ENROLLMENTONLINE-14.md) só **uma** tela ainda registra o legado: a lista de pedidos da gestão (`views/enrollmentonlinestudentidentification/index.php`, ≈L6: `registerScriptFile(... '/functions.js')`). Na lista, o único comportamento usado do `functions.js` é o filtro de situação (≈L206–223): `select.js-filter-enrollment-status` troca, POST `?r=enrollmentonline/Enrollmentonlinestudentidentification/renderStudentTable` com `status`, `DOMPurify.sanitize` da resposta HTML em `.js-student-table-container` e **`initDatatable()`** (global da ponte, com guarda para layouts sem DataTables, R4-FRONT-01). O restante do arquivo (máscaras, abas, confirmar etc.) já está em `form.js`.

Este card migra esse filtro para `frontend/pages/enrollmentonline/pre-enrollment-list.js` e **apaga** `app/modules/enrollmentonline/resources/` (os três arquivos), a publicação em `EnrollmentonlineModule::init` (`baseScriptUrl`, ≈L11) e o `baseScriptUrl` das views. **Apagar arquivo legado exige aprovação humana registrada** (passo 5), e o `_form.php` e o `index.php`, que registram os scripts, entram no `write_scope` (lição da onda 1: o arquivo que registra o legado muda no mesmo card).

## Objetivo
A lista de pedidos roda de um módulo ES com `url()` gerado, e o módulo deixa de ter JS legado e de publicar a pasta `resources/`.

## Passos
1. **Meça antes:** `php scripts/frontend-metrics --module=enrollmentonline`; guarde no Handoff.
2. **Rede:** confirme que o fluxo "gestão filtra por situação" do card 13 passa **antes** de mexer.
3. **Entry** `pre-enrollment-list.js` com `onPage` (padrão de `frontend/pages/student/student-list.js`): no `change` do select, `core/http` (POST com o token), `url()` da rota `renderStudentTable`, sanitização com o mesmo `DOMPurify` do layout (ou o módulo equivalente que o `form.js` usou) e `initDatatable()` por `window.initDatatable` (tipado em `frontend/types/plugins.d.ts`, se faltar; arquivo **compartilhado**: rebase antes do PR). Trate o erro 4xx (o servidor responde 403/400 depois do card 01) mostrando o `.alert` da tela. Teste Vitest com `core/http` simulado: troca de situação monta a tabela, chama o `initDatatable`, trata erro.
4. **Views:** `index.php` troca o `registerScriptFile` por `TFrontend::registerEntry('pages/enrollmentonline/pre-enrollment-list.js')`; `_form.php`: se ainda houver referência a `$baseScriptUrl`/`resources`, remova (o card 14 já tirou os `registerScriptFile`). `EnrollmentonlineModule.php`: tire o `baseScriptUrl` e a publicação da pasta (**antes** de apagar a pasta, senão o `publish` falha). O `baseUrl` (usado por quem?) **fica**: confira com `git grep -n "module->baseUrl\|->baseUrl" -- app/modules/enrollmentonline`.
5. **Apagar `resources/` (aprovação humana explícita):** registre no Handoff **quem aprovou e quando** e só então remova `functions.js`, `validations.js` e `pagination.js`. Antes, confirme com `git grep -nE "enrollmentonline/resources|baseScriptUrl|functions\.js|validations\.js|pagination\.js" -- app themes frontend js` que nada fora do módulo os cita (os arquivos de outros módulos com o mesmo nome, como `js/classroom/form/functions.js` — apagado no R4 — e `app/modules/courseplan/resources/`, **não** são deste card). A pasta `app/modules/enrollmentonline/resources/` deve deixar de existir.
6. **Catraca:** `composer front:metrics:update -- --module=enrollmentonline`; `route_literal` e `js_toplevel` chegam a 0 e `register_script_file` a 0 (os arquivos saem da baseline). `eslint-suppressions.json`: só diminui, **rebase antes do PR**.
7. **Handoff:** catraca (antes e depois), a aprovação da exclusão, resultado do Vitest e do Playwright e o rollback (reverter o commit restaura a pasta e a publicação).

## Fora de escopo
- O formulário (card 14); o HTML da lista e do `_studentTable.php`; o CSS (cards 16 a 18).
- Reescrever o DataTables ou o `CGridView` (R4-FRONT-01).
- Mudar a regra de listagem (card 12).

## Critérios de aceite
- [ ] `app/modules/enrollmentonline/resources/` não existe mais e nenhuma view ou módulo o cita; o módulo não publica asset.
- [ ] O filtro de situação funciona como antes (E2E do card 13) e trata o 4xx.
- [ ] Zero `?r=` literal, zero global novo e `register_script_file` 0 no módulo.
- [ ] A aprovação humana da exclusão está registrada no Handoff.

## Como verificar
```bash
npm run test -- frontend/pages/enrollmentonline && npm run lint && npm run typecheck   # esperado: verde
php scripts/frontend-metrics --module=enrollmentonline                                  # esperado: sem violação
git grep -nE "enrollmentonline/resources|baseScriptUrl|functions\.js" -- app/modules/enrollmentonline   # esperado: sem resultados
ls app/modules/enrollmentonline                                                         # esperado: sem a pasta resources
composer run front:build                                                                # esperado: build sem aviso
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-15 --base=origin/docs/plano-modernizacao
```
Playwright (`smoke` e `visual`, filtro `enrollmentonline`): peça URL, credenciais e aprovação (`.agents/rules/e2e-testing.md`).

## Handoff
_Preenchido por quem executar._
