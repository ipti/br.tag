---
id: R5-TIMESHEET-18
title: "timesheet (CSS-1): levar o layout.css e o estilo do quadro (index.php) para _timesheet.scss e trocar o Bootstrap 2"
release: R5
module: timesheet
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-16, R5-TIMESHEET-17]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, CSS)"
write_scope:
  - sass/scss/pages/_timesheet.scss
  - app/modules/timesheet/views/timesheet/index.php
  - app/modules/timesheet/resources/common/css/layout.css
  - metrics/baseline/timesheet.json
  - tests/Integration/Timesheet/Security/TimesheetAccessRulesTest.php
  - tests/e2e/specs/timesheet.spec.ts
  - tests/e2e/specs/timesheet-flows.spec.ts
  - tests/e2e/specs/__snapshots__/timesheet-*
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - themes/default/css/template.css
  - .agents/rules/design-system-usage.md
  - frontend/pages/timesheet/**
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
  - "composer run sass:build   (0 avisos do Sass)"
  - "npm run css:report   (revisar o que a mudança deixou sem uso; não falha o CI)"
  - "php scripts/frontend-metrics --module=timesheet   (inline_style e bs2_* do index.php em queda, sem violação)"
  - "git grep -nE \"style=|<style|\\b(span[0-9]+|row-fluid)\\b\" -- app/modules/timesheet/views/timesheet/index.php   (sem resultados, salvo o justificado no Handoff)"
  - "Playwright visual (com URL, credenciais e aprovação): quadro e fluxos sem diferença não aprovada, duas execuções seguidas sem diferença"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-18 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-18: timesheet (CSS-1): levar o layout.css e o estilo do quadro (index.php) para _timesheet.scss e trocar o Bootstrap 2

## Contexto
Primeiro card de CSS do [R5-TIMESHEET](R5-TIMESHEET.md): `index.php` (o quadro) e o `layout.css`. O segundo ([R5-TIMESHEET-19](R5-TIMESHEET-19.md)) cuida da tela do substituto. Os dois dividem `sass/scss/pages/_timesheet.scss` e `metrics/baseline/timesheet.json`, por isso rodam em série; este depende do [R5-TIMESHEET-16](R5-TIMESHEET-16.md) (último a editar o `index.php`) e do [R5-TIMESHEET-17](R5-TIMESHEET-17.md) (os dois dividem a baseline, os specs e `TimesheetAccessRulesTest`, então não rodam juntos).

**Estado hoje (catraca `metrics/baseline/timesheet.json` e leitura):**
- A parcial `sass/scss/pages/_timesheet.scss` **existe** com só o cabeçalho (escopo obrigatório `.tag-m-timesheet`; o `@forward 'timesheet'` já está em `sass/scss/pages/_index.scss`, ≈L36). `main.scss` é arquivo com dono: **não precisa tocar**.
- **`resources/common/css/layout.css` (7,1 KB)** é registrado só pelo `index.php` (≈L12, `?v=1.1`). **Ele tem seletores globais**: `form { margin: 0 !important }`, `.modal, .modal-dialog, .modal-content, .modal-header { border-radius ... !important }`, `.text-right/.text-left/.text-center` com `!important`, `.divider`, `.menu`, `.available`, `.unavailable`, `.table-container { display: none }` e `.display-hide`. Como a folha só carrega nesta página, escopar tudo em `.tag-m-timesheet` **muda a especificidade e a cascata** (o `!important` global hoje vence regras do template): **meça o CSS efetivo carregado pelo layout (`themes/default/css/template*.css` e o do Vite), não só o do Bootstrap**, e deixe o **visual do Playwright como árbitro**.
- `index.php` (323 linhas): `inline_style` **17** (≈L65, e outros; confira com a catraca), `bs2_btn` 16, `bs2_row_fluid` 13, `bs2_span` 22 (os 41 do README são `bs2_row_fluid` 16 + `bs2_span` 25 do módulo inteiro); `<script>` inline e `registerScriptFile` saem no card 16 (já zerados aqui). O corpo da página recebe `tag-m-timesheet tag-p-timesheet-timesheet-index` (`TFrontend::bodyClass()`); confira no HTML renderizado.
- **Markup morto no `index.php` (≈L147–323):** o `<form id="add-instructors-disciplines-form" action="timesheet/addInstructorsDisciplines">` e os `<form>` de ≈L211, L246, L271 e L308 com campos de CSRF e modais do antigo cadastro de professores; **sem JS vivo e sem action**. Se o visual confirmar que não há nada visível, **remova o markup morto neste card** (com a aprovação registrada); senão, mantenha e justifique.

Classes do design system verificadas (`.agents/rules/design-system-usage.md`): `t-button-primary`, `t-button-secondary`, `tag-table-primary`, `tag-table-secondary`, `t-cards`, `t-badge-*`. **Não há tabela Bootstrap 2 → TAG completa**: cada troca (`row-fluid`, `span*`, `btn`, `table table-bordered table-striped table-hover` do quadro, `alert alert-error`) é verificada por `git grep` do uso já existente do TAG antes de aplicar.

## Objetivo
`index.php` sem `style=` nem classe Bootstrap 2 (salvo o justificado), o `layout.css` dissolvido em `_timesheet.scss` escopado, sem diferença visual não aprovada.

## Passos
1. **Meça antes:** `composer front:metrics -- --module=timesheet` e guarde por métrica e arquivo no Handoff.
2. **Rede visual:** o quadro está no `timesheet.spec.ts` e no `timesheet-flows.spec.ts` (card 15). Confirme verdes **antes** de mexer (`--project=visual`, com URL, credenciais e aprovação).
3. **Parcial:** em `sass/scss/pages/_timesheet.scss`, tudo dentro de `.tag-m-timesheet { ... }`, com `@use '../abstracts' as *;` e os tokens (sem cor ou espaçamento avulso; **se faltar token, pare e abra card de contrato**: `_tokens.scss` é compartilhado). Mova o conteúdo de `layout.css` regra a regra: o que é global e genérico (`.text-*`, `form`, `.modal*`) **só vai se o visual provar que a página depende**; senão, não leve (o template já cobre). Use `!important` só onde a cascata exigir e registre o motivo. **A ordem da cascata muda** (o CSS da view entrava depois do template): compare a página inteira.
4. **Views, um bloco por vez:** `row-fluid`/`span*` por classes do design system; botões `btn ...` por `t-button-*`; as tabelas do quadro (`table-timesheet table-month table table-bordered ...`, geradas **pelo JS**, `frontend/pages/timesheet/shared/render`) são classes que o JS e o `layout.css` usam: **não troque** as que o JS monta sem mudar o JS (decisão: registre no Handoff e deixe como estão, ou mude a classe nos dois lados com o spec verde); `style=` para a parcial. **Preserve** ids e `data-*` que o JS usa.
5. **`layout.css`:** quando a parcial cobrir tudo e o visual passar, apague o arquivo e o `registerCssFile` do `index.php` (aprovação humana para apagar, `git grep` por `layout.css` antes).
6. **PurgeCSS** (`npm run css:report`): só relatório; não remova regra sem `git grep` do nome e dos fragmentos montados por concatenação.
7. **Catraca:** `composer front:metrics:update -- --module=timesheet` e commite `metrics/baseline/timesheet.json`.
8. **Snapshots** só mudam por decisão de uma pessoa (`npm run update-snapshots`, na imagem oficial, com revisão do diff). **Handoff:** catraca por arquivo (antes e depois), o CSS movido e a mudança de cascata, trocas de classe e o uso que as justificou, o resultado do visual, o relatório do PurgeCSS e o rollback.

## Fora de escopo
- `substituteInstructor.php` (card 19) e os JS (16 e 17).
- Remover o CSS de vendor do layout (R8-CSS-01) e `sass/scss/main.scss` (arquivo com dono; a parcial já está no `@forward`).
- Trocar as classes que só o JS monta, sem mexer no JS.

## Critérios de aceite
- [ ] Nenhum `style=` nem `row-fluid`/`span*` no `index.php`, salvo o justificado.
- [ ] O visual do quadro e dos fluxos não tem diferença não aprovada; duas execuções seguidas dão diferença zero.
- [ ] `layout.css` dissolvido na parcial (ou mantido com motivo) e a catraca caiu e foi commitada.
- [ ] `composer run sass:build` sem avisos.

## Como verificar
```bash
composer run sass:build                                  # esperado: 0 avisos
php scripts/frontend-metrics --module=timesheet          # esperado: sem violação
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid)\b" -- app/modules/timesheet/views/timesheet/index.php   # esperado: sem resultados
npm run css:report
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
