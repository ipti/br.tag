---
id: R5-FOODS-27
title: "foods (CSS-1): levar o estilo da lista de cardápios, do formulário, do almoço da semana e das alergias para _foods.scss e trocar o Bootstrap 2"
release: R5
module: foods
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-26, R5-FOODS-15]
size: M
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS por módulo) e seção 8.6 (onda 2, pacote CSS)"
write_scope:
  - sass/scss/pages/_foods.scss
  - app/modules/foods/views/foodmenu/index.php
  - app/modules/foods/views/foodmenu/_form.php
  - app/modules/foods/views/foodmenu/viewlunch.php
  - app/modules/foods/views/foodmenu/studentAllergies.php
  - app/modules/foods/views/default/_form.php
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
  - themes/default/views/layouts/reportsclean.php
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
  - "php scripts/frontend-metrics --module=foods   (inline_style e bs2_* das quatro views em zero, sem violação)"
  - "git grep -nE \"style=|<style|\\b(span[0-9]+|row-fluid|widget)\\b\" -- app/modules/foods/views/foodmenu   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-27 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-27: foods (CSS-1): levar o estilo da lista de cardápios, do formulário, do almoço da semana e das alergias para _foods.scss e trocar o Bootstrap 2

## Contexto
Primeiro card de CSS do [R5-FOODS](R5-FOODS.md). **O módulo não tem nenhum arquivo CSS**: `sass/scss/pages/_foods.scss` tem só o cabeçalho (escopo obrigatório `.tag-m-foods`; o `@forward 'foods'` já está em `sass/scss/pages/_index.scss`). Os quatro cards de CSS dividem a parcial e o `metrics/baseline/foods.json`, por isso rodam em série (27 → 28 → 29 → 30), e todos esperam o JS (as mesmas views).

**Estado hoje** (catraca `metrics/baseline/foods.json`; **confira** com `php scripts/frontend-metrics --module=foods` antes de começar):
- `foodmenu/index.php` (121 linhas): `bs2_row_fluid` 1, `bs2_span` 1, `bs2_widget` 1.
- `foodmenu/_form.php` (190): `inline_style` 4, incluindo o bloco `<style>` de ≈L177; `style=` em ≈L42, ≈L129 e ≈L163.
- `foodmenu/viewlunch.php` (136): `inline_style` 4 (quatro `style="margin-right:10px;"` nos botões, ≈L49–58).
- `foodmenu/studentAllergies.php` (52): `bs2_row_fluid` 1, `bs2_span` 1, `bs2_widget` 1.
- `default/_form.php`: `inline_style` 1 (`<style>` ≈L111): **só se o `DefaultController` não foi removido no card 12**; senão o arquivo nem existe.
- O corpo da página já recebe `tag-m-foods tag-p-foods-foodmenu-<ação>` (`TFrontend::bodyClass()`); confira no HTML.
- O `CButtonColumn` de `index.php` (`template '{update}{delete}{report}'`, `deleteButtonOptions` com `style`, ≈L94–111) gera `style` no HTML que a catraca **não** conta: leve-o para a parcial se a troca por classe for possível.

## Objetivo
As quatro telas do cardápio ficam sem `<style>`, sem `style=` e sem Bootstrap 2, com o estilo em `_foods.scss`.

## Passos
1. Antes de mexer: rode `php scripts/frontend-metrics --module=foods` e anote os números das views do card; gere os snapshots visuais **atuais** (`--project=visual`, duas execuções sem diferença).
2. Mova cada `<style>` e `style=` das views do card para `sass/scss/pages/_foods.scss`, **dentro do seletor `.tag-m-foods`** (o `body` recebe `tag-m-foods tag-p-foods-<controller>-<action>` por `TFrontend::bodyClass()`; confira no HTML renderizado). `@use '../abstracts' as *;` no topo e os tokens (`$tokens`) em vez de cor e medida soltas. O `@forward 'foods'` e o escopo já estão preparados em `sass/scss/pages/_index.scss`; **não edite `sass/scss/main.scss`**.
3. Troque cada classe de Bootstrap 2 (`row-fluid`, `span*`, `widget`, `btn`) por classes do design system **que já existam** (procure uso real com `git grep` antes de escolher, como diz `.agents/rules/design-system-usage.md`), sem inventar mapeamento.
4. **O visual é o árbitro:** o CSS efetivo da página é o que o **layout** carrega (`themes/default/views/layouts/fullmenu.php` e `reportsclean.php` trazem os `template*.css` e o build do Vite), não só o Bootstrap. Meça no navegador o estilo computado dos elementos trocados e compare com o snapshot de antes; ajuste o SCSS até não haver diferença não aprovada.
5. `composer run sass:build` sem avisos; `npm run css:report` e revise o que ficou sem uso (não falha o CI). Atualize `metrics/baseline/foods.json` só no que este card mexeu. **Arquivos compartilhados** (`eslint-suppressions.json`, `frontend/types/plugins.d.ts`, `metrics/baseline/foods.json`, `tests/e2e/seed/**`, `tests/e2e/specs/__snapshots__/`): outros épicos também os editam; **rebase antes do PR** e os cards de JS e CSS do foods rodam em série.

## Fora de escopo
- As views de edital, pedido, estoque, alerta e relatórios (cards 28 a 30).
- O JS das telas (cards 21 a 26) e o conteúdo das views.
- `sass/scss/main.scss` e os layouts (têm dono).

## Critérios de aceite
- [ ] `php scripts/frontend-metrics --module=foods`: `inline_style` e `bs2_*` das quatro views em zero e nenhuma violação.
- [ ] Lista, formulário, almoço da semana e alergias visualmente iguais (snapshots-base do card 19 sem diferença não aprovada); cada diferença aprovada está no Handoff com antes e depois.
- [ ] Toda regra nova está dentro de `.tag-m-foods` e usa tokens.

## Como verificar
```bash
composer run sass:build
npm run css:report
php scripts/frontend-metrics --module=foods
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid|widget)\b" -- app/modules/foods/views/foodmenu
```
Playwright visual (peça URL, credenciais e aprovação): `cd tests/e2e && npx playwright test --project=visual foods` duas vezes seguidas, sem diferença.

## Handoff
_Preenchido por quem executar._
