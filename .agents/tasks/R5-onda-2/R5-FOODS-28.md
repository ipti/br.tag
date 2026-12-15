---
id: R5-FOODS-28
title: "foods (CSS-2): levar o estilo das telas do edital e do pedido para _foods.scss e trocar o Bootstrap 2"
release: R5
module: foods
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-27, R5-FOODS-24, R5-FOODS-25]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS por módulo) e seção 8.6 (onda 2, pacote CSS)"
write_scope:
  - sass/scss/pages/_foods.scss
  - app/modules/foods/views/foodnotice/_form.php
  - app/modules/foods/views/foodnotice/activateNotice.php
  - app/modules/foods/views/foodnotice/index.php
  - app/modules/foods/views/foodrequest/index.php
  - app/modules/foods/views/foodrequest/_form.php
  - metrics/baseline/foods.json
  - tests/Integration/Foods/Security/FoodsAccessRulesTest.php
  - tests/e2e/specs/__snapshots__/foods-*
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - .agents/rules/design-system-usage.md
  - tests/e2e/specs/foods.spec.ts
  - tests/e2e/specs/foods-flows.spec.ts
  - tests/e2e/specs/foods-inventory-flows.spec.ts
  - themes/default/views/layouts/fullmenu.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/foods/controllers/**
  - app/src/**
acceptance:
  - "composer run sass:build   (0 avisos do Sass)"
  - "npm run css:report   (revisar o que a mudança deixou sem uso; não falha o CI)"
  - "Playwright visual (com URL, credenciais e aprovação): telas do card sem diferença não aprovada, duas execuções seguidas sem diferença"
  - "php scripts/frontend-metrics --module=foods   (inline_style e bs2_* de foodnotice e foodrequest em zero, sem violação)"
  - "git grep -nE \"style=|<style|\\b(span[0-9]+|row-fluid|widget)\\b\" -- app/modules/foods/views/foodnotice app/modules/foods/views/foodrequest   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-28 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-28: foods (CSS-2): levar o estilo das telas do edital e do pedido para _foods.scss e trocar o Bootstrap 2

## Contexto
Segundo card de CSS. Depende do [R5-FOODS-27](R5-FOODS-27.md) (parcial e baseline compartilhados) e dos JS do edital e do pedido (as mesmas views).

**Estado hoje** (`metrics/baseline/foods.json`; confira antes):
- `foodnotice/_form.php` (222): `inline_style` 1 (o bloco `<style>` de ≈L213).
- `foodnotice/activateNotice.php` (69): `inline_style` 4 (≈L47, ≈L54, ≈L58 e ≈L59: `text-align:center`, `cursor:pointer`).
- `foodnotice/index.php` (95): `bs2_row_fluid` 1 e `bs2_widget` 1; o `CButtonColumn` (≈L70–81) tem `deleteButtonOptions` com `style` (fora da catraca).
- `foodrequest/index.php` e `_form.php`: **nenhum** item de CSS na catraca (só `register_script_file`, que o card 25 já zerou); confira o HTML renderizado antes de dar o card por feito (a tela de pedidos é toda montada por JS e pode ter estilo inline escondido em strings: relate o que achar em `frontend/pages/foods/request/**`, que **não** está no escopo; abra issue ou peça a inclusão).
- Corpo da página: `tag-m-foods tag-p-foods-foodnotice-<ação>` e `tag-p-foods-foodrequest-<ação>`.

## Objetivo
Edital e pedido ficam sem `<style>`, `style=` e Bootstrap 2 nas views, com o estilo em `_foods.scss`.

## Passos
1. Antes de mexer: rode `php scripts/frontend-metrics --module=foods` e anote os números das views do card; gere os snapshots visuais **atuais** (`--project=visual`, duas execuções sem diferença).
2. Mova cada `<style>` e `style=` das views do card para `sass/scss/pages/_foods.scss`, **dentro do seletor `.tag-m-foods`** (o `body` recebe `tag-m-foods tag-p-foods-<controller>-<action>` por `TFrontend::bodyClass()`; confira no HTML renderizado). `@use '../abstracts' as *;` no topo e os tokens (`$tokens`) em vez de cor e medida soltas. O `@forward 'foods'` e o escopo já estão preparados em `sass/scss/pages/_index.scss`; **não edite `sass/scss/main.scss`**.
3. Troque cada classe de Bootstrap 2 (`row-fluid`, `span*`, `widget`, `btn`) por classes do design system **que já existam** (procure uso real com `git grep` antes de escolher, como diz `.agents/rules/design-system-usage.md`), sem inventar mapeamento.
4. **O visual é o árbitro:** o CSS efetivo da página é o que o **layout** carrega (`themes/default/views/layouts/fullmenu.php` e `reportsclean.php` trazem os `template*.css` e o build do Vite), não só o Bootstrap. Meça no navegador o estilo computado dos elementos trocados e compare com o snapshot de antes; ajuste o SCSS até não haver diferença não aprovada.
5. `composer run sass:build` sem avisos; `npm run css:report` e revise o que ficou sem uso (não falha o CI). Atualize `metrics/baseline/foods.json` só no que este card mexeu. **Arquivos compartilhados** (`eslint-suppressions.json`, `frontend/types/plugins.d.ts`, `metrics/baseline/foods.json`, `tests/e2e/seed/**`, `tests/e2e/specs/__snapshots__/`): outros épicos também os editam; **rebase antes do PR** e os cards de JS e CSS do foods rodam em série.

## Fora de escopo
- As outras views do módulo (cards 27, 29 e 30).
- Estilo gerado dentro de JS (entries do card 24 e 25): relate, não mexa.
- `sass/scss/main.scss` e layouts.

## Critérios de aceite
- [ ] `php scripts/frontend-metrics --module=foods`: `inline_style` e `bs2_*` das views do edital e do pedido em zero, sem violação.
- [ ] Telas do edital e do pedido iguais aos snapshots-base do card 20; diferenças aprovadas no Handoff.
- [ ] Toda regra nova dentro de `.tag-m-foods`, com tokens.

## Como verificar
```bash
composer run sass:build
npm run css:report
php scripts/frontend-metrics --module=foods
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid|widget)\b" -- app/modules/foods/views/foodnotice app/modules/foods/views/foodrequest
```
Playwright visual (peça URL, credenciais e aprovação): `cd tests/e2e && npx playwright test --project=visual foods` duas vezes seguidas, sem diferença.

## Handoff
_Preenchido por quem executar._
