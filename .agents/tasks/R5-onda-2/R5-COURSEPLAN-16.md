---
id: R5-COURSEPLAN-16
title: "courseplan (CSS-1): levar o estilo da lista e dos pendentes para sass/scss/pages/_courseplan.scss e trocar o Bootstrap 2"
release: R5
module: courseplan
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-15]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, CSS)"
write_scope:
  - sass/scss/pages/_courseplan.scss
  - app/modules/courseplan/views/courseplan/index.php
  - app/modules/courseplan/views/courseplan/pendingPlans.php
  - app/modules/courseplan/views/courseplan/_table.php
  - app/modules/courseplan/views/courseplan/_table_pendingPlans.php
  - metrics/baseline/courseplan.json
  - tests/e2e/specs/__snapshots__/courseplan-*
  - tests/Integration/CoursePlan/Security/CoursePlanViewsTest.php
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - themes/default/css/template.css
  - tests/e2e/specs/courseplan.spec.ts
  - tests/e2e/specs/courseplan-flows.spec.ts
  - .agents/rules/design-system-usage.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/courseplan/controllers/**
  - themes/default/css/**
acceptance:
  - "composer run sass:build   (0 avisos do Sass)"
  - "npm run css:report   (revisar o que a mudança deixou sem uso; não falha o CI)"
  - "php scripts/frontend-metrics --module=courseplan   (inline_style e bs2_* de index.php e pendingPlans.php em queda, sem violação)"
  - "git grep -nE \"style=|<style|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b\" -- app/modules/courseplan/views/courseplan/index.php app/modules/courseplan/views/courseplan/pendingPlans.php   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "Playwright visual (com URL, credenciais e aprovação): courseplan-list e courseplan-pending sem diferença não aprovada, duas execuções seguidas sem diferença"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-16 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-16: courseplan (CSS-1): levar o estilo da lista e dos pendentes para sass/scss/pages/_courseplan.scss e trocar o Bootstrap 2

## Contexto
Primeiro card de CSS do [R5-COURSEPLAN](R5-COURSEPLAN.md), depois de **todo** o JS ([R5-COURSEPLAN-15](R5-COURSEPLAN-15.md)): os cards de JS e de CSS dividem as views e `metrics/baseline/courseplan.json`, então a ordem é linear (13 → 14 → 15 → 16 → 17 → 18).

**Estado das telas da lista** (catraca de hoje, `metrics/baseline/courseplan.json`; confira com `php scripts/frontend-metrics --module=courseplan` antes de começar): `index.php` com `inline_style` 3, `bs2_row_fluid` 1, `bs2_span` 1 e `bs2_widget` 1; `pendingPlans.php` com `inline_style` 4, `bs2_row_fluid` 1, `bs2_span` 1 e `bs2_widget` 1. Fora da catraca: as opções `'style' => 'font-size: 20px; padding-right: 3 3 0 0;'` (e `padding: 3 3 0 0`, **CSS inválido, sem unidade**: o navegador ignora) dos botões da grade em `_table.php` (≈L45–62), e as classes `table`, `table-condensed`, `table-striped`, `table-hover` e `checkboxs` do `itemsCssClass` (Bootstrap 2 que a catraca não conta; avalie).

**Escopo e catraca.** `sass/scss/pages/_courseplan.scss` já existe, só com o cabeçalho (a regra é: toda regra dentro de `.tag-m-courseplan`, o body do módulo; tokens e mixins por `@use '../abstracts' as *;`) e já está no `@forward` de `pages/_index.scss`: **nenhum arquivo com dono precisa mudar** (`main.scss` e `_index.scss` ficam como estão). O CSS que a página carrega de fato vem do layout (`themes/default/css/template.css`, que o `fullmenu.php` registra), não só do Bootstrap: **meça o CSS efetivo**, e o visual (Playwright) é o árbitro.

**Regras do tema que o módulo usa e que não se movem aqui:** `themes/default/css/template.css` (≈L8823–8912) tem `.courseplan-ability-container`, `.courseplan-abilities-selected`, `.courseplan-abilities-selected .ability-panel-option`, `.courseplan-type-container` e `.form-horizontal .control-group.objective-input`; o `classdiary` usa `.courseplan-abilities-selected` (`frontend/pages/classdiary/class-diary.js` ≈L213 e ≈L250). Elas ficam no tema (arquivo fora do `write_scope`); se mover alguma for necessário, registre no Handoff e na pergunta 10 do épico.

## Objetivo
`index.php`, `pendingPlans.php` e as duas tabelas sem `style=` nem classes do Bootstrap 2, com o estilo em `_courseplan.scss` e a tela visualmente igual.

## Passos
1. **Rede:** os snapshots `courseplan-list` e `courseplan-pending` (card 12) verdes contra o código atual, duas vezes.
2. **Medir antes:** liste os `style=` e as classes do Bootstrap 2 das quatro views e, no navegador, o CSS efetivo carregado (o `template.css` do layout, não só o Bootstrap); registre no Handoff.
3. **Troque** `row-fluid`, `span*` e `widget` por classes do design system já em uso (procure no repositório antes: `t-cards`, `tag-table-primary`, `t-buttons-container`, `t-button-primary`; `.agents/rules/design-system-usage.md`); mova o que sobrar para `_courseplan.scss`, escopado por `.tag-m-courseplan`, com os tokens; os botões da grade ganham classe, e o `padding` inválido vira o valor que o navegador efetivamente aplica hoje (nenhum): **preserve o visual, não "corrija"**.
4. **Build e relatório:** `composer run sass:build` sem aviso e `npm run css:report`; descreva no Handoff o que ficou sem uso.
5. **Visual:** rode `courseplan-list` e `courseplan-pending`; diferença só com aprovação da pessoa revisora (regrave o snapshot **só** depois).
6. **Catraca:** `composer front:metrics:update -- --module=courseplan` e commite o baseline. **Compartilhado com os outros cards do módulo: rebase antes do PR.**
7. **`CoursePlanViewsTest`:** atualize se ele citar as views.

## Fora de escopo
- `_form.php` e `formValidate.php` (cards 17 e 18).
- JS, rotas e controllers; `template.css`.
- Trocar o `CGridView`.

## Critérios de aceite
- [ ] Nenhum `style=`, `<style>` ou classe do Bootstrap 2 contada pela catraca em `index.php` e `pendingPlans.php`.
- [ ] Visual da lista e dos pendentes sem diferença não aprovada, duas execuções iguais.
- [ ] `sass:build` sem aviso.

## Como verificar
```bash
composer run sass:build && npm run css:report
php scripts/frontend-metrics --module=courseplan
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/courseplan/views/courseplan/index.php app/modules/courseplan/views/courseplan/pendingPlans.php   # esperado: sem resultados
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-16 --base=origin/docs/plano-modernizacao
```
Playwright visual: `.agents/rules/e2e-testing.md` (URL, credenciais e aprovação antes de rodar).

## Handoff
_Preenchido por quem executar._
