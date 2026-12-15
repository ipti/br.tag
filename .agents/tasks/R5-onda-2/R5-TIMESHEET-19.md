---
id: R5-TIMESHEET-19
title: "timesheet (CSS-2): levar o estilo da tela do substituto para _timesheet.scss e trocar o Bootstrap 2"
release: R5
module: timesheet
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-18]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, CSS)"
write_scope:
  - sass/scss/pages/_timesheet.scss
  - app/modules/timesheet/views/timesheet/substituteInstructor.php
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
  - "npm run css:report   (revisar; não falha o CI)"
  - "php scripts/frontend-metrics --module=timesheet   (zero inline_style e bs2_* no módulo, sem violação)"
  - "git grep -nE \"style=|<style|\\b(span[0-9]+|row-fluid)\\b\" -- app/modules/timesheet/views   (sem resultados, salvo o justificado no Handoff)"
  - "Playwright visual (com URL, credenciais e aprovação): tela do substituto sem diferença não aprovada, duas execuções seguidas sem diferença"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-19 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-19: timesheet (CSS-2): levar o estilo da tela do substituto para _timesheet.scss e trocar o Bootstrap 2

## Contexto
Segundo e último card de CSS do [R5-TIMESHEET](R5-TIMESHEET.md): a tela do professor substituto (`substituteInstructor.php`, 129 linhas). Depende do [R5-TIMESHEET-18](R5-TIMESHEET-18.md) (mesma parcial e mesma baseline, em série) e do [R5-TIMESHEET-17](R5-TIMESHEET-17.md) (último a editar esta view).

**Estado hoje (catraca):** `inline_style` 3 (`style="min-width: 185px"` ≈L72, `style="min-width: 185px;"` ≈L109 e `style="margin: 10px 20px;"` ≈L116), `bs2_row_fluid` 3 e `bs2_span` 3. A página **não registra o `layout.css`** (só o `index.php`), então depende só do template, do Bootstrap legado e do que o card 18 colocar em `_timesheet.scss`: **não herde** regra da parcial do quadro sem escopo de página (a parcial é escopada por módulo, `.tag-m-timesheet`; as duas telas compartilham o corpo, então seletores do quadro **não podem vazar** para esta tela: prefixe por `.tag-p-timesheet-timesheet-substituteinstructor`, conferido no HTML renderizado). O visual do Playwright é o árbitro; meça o CSS efetivo carregado pelo layout.

## Objetivo
`substituteInstructor.php` sem `style=` nem Bootstrap 2, com o estilo na parcial `_timesheet.scss` (escopada na página), sem diferença visual não aprovada.

## Passos
1. **Meça antes** (`composer front:metrics -- --module=timesheet`) e confirme o visual `timesheet-substitute-instructor` verde antes de mexer.
2. **Parcial:** acrescente em `_timesheet.scss` o bloco da tela, escopado na classe de página, com tokens (sem valor avulso: `min-width` e margem vão a variáveis ou tokens; se faltar token, pare e abra card de contrato).
3. **View:** troque `row-fluid`/`span*` por classes verificadas do design system, e mova os 3 `style=`; preserve ids e classes que o JS usa (`#classrooms`, `#month`, `#instructor`, `#disciplines`, `.table-frequency`, `.instructors-field`, `.month-field`, `.disciplines-field`, `.loading-frequency`).
4. **Meça depois** e baixe a catraca (`composer front:metrics:update -- --module=timesheet`; commite `metrics/baseline/timesheet.json`). **Snapshots** só mudam por decisão de uma pessoa.
5. **Handoff:** catraca (antes e depois), o CSS movido e a cascata, trocas de classe e o uso que as justificou, o visual, o PurgeCSS e o rollback.

## Fora de escopo
- O quadro (`index.php`, card 18) e o JS (16 e 17).
- `sass/scss/main.scss` (arquivo com dono).

## Critérios de aceite
- [ ] Nenhum `style=` nem Bootstrap 2 nas duas views do módulo, salvo o justificado.
- [ ] O visual da tela do substituto sem diferença não aprovada; duas execuções seguidas sem diferença.
- [ ] A catraca do módulo baixou a zero nas métricas de CSS e foi commitada; `composer run sass:build` sem avisos.

## Como verificar
```bash
composer run sass:build                                  # esperado: 0 avisos
php scripts/frontend-metrics --module=timesheet          # esperado: sem violação
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid)\b" -- app/modules/timesheet/views   # esperado: sem resultados
npm run css:report
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
