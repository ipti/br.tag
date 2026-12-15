---
id: R5-FOODS-29
title: "foods (CSS-3): levar o estilo do estoque e dos alertas de validade para _foods.scss e trocar o Bootstrap 2"
release: R5
module: foods
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-28, R5-FOODS-23, R5-FOODS-18]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS por módulo) e seção 8.6 (onda 2, pacote CSS)"
write_scope:
  - sass/scss/pages/_foods.scss
  - app/modules/foods/views/foodinventory/_form.php
  - app/modules/foods/views/foodinventory/admin.php
  - app/modules/foods/views/foodalert/index.php
  - app/modules/foods/views/foodalert/_form.php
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
  - "php scripts/frontend-metrics --module=foods   (inline_style e bs2_* de foodinventory e foodalert em zero, sem violação)"
  - "git grep -nE \"style=|<style|\\b(span[0-9]+|row-fluid|widget)\\b\" -- app/modules/foods/views/foodinventory app/modules/foods/views/foodalert   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-29 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-29: foods (CSS-3): levar o estilo do estoque e dos alertas de validade para _foods.scss e trocar o Bootstrap 2

## Contexto
Terceiro card de CSS. Depende do [R5-FOODS-28](R5-FOODS-28.md) (parcial e baseline em série), do JS do estoque (card 23) e do SVC final (card 18, que decide se as views gii mortas do estoque ainda existem).

**Estado hoje** (`metrics/baseline/foods.json`; confira antes):
- `foodinventory/_form.php` (209): `inline_style` 3, nos modais (≈L114 `position: relative`, ≈L115 o overlay de carregamento `display:none; position:absolute; ...`, ≈L178 `margin-bottom: 0px`).
- `foodinventory/admin.php` (57): `inline_style` 1 (`display:none` do `search-form`, ≈L37) e `inline_script` 1: é **tela morta do gii** (a action `admin` não tem chamador). **Se o card 18 a apagou (pergunta 3), este item não existe mais**; senão, o card **não** a estiliza, só registra no Handoff que o resíduo depende da decisão.
- `foodalert/index.php` (101): `bs2_widget` 1 e `inline_style` 1 (≈L86 e o `style` de `CHtml::form`); o `inline_handler` já saiu no card 26.
- `foodalert/_form.php`: nenhum item na catraca; confira o HTML.
- Corpo: `tag-m-foods tag-p-foods-foodinventory-index` (a action `index` renderiza `create`) e `tag-p-foods-foodalert-<ação>`.
- O overlay de carregamento (`.loading-save-food`) é mostrado e escondido por JS: o card 23 já usa a classe; **a regra de visibilidade vai para a parcial como classe de estado** (`is-loading`), sem `display:none` inline.

## Objetivo
O estoque e os alertas de validade ficam sem `style=` e sem Bootstrap 2 nas views, com o estilo em `_foods.scss`.

## Passos
1. Antes de mexer: rode `php scripts/frontend-metrics --module=foods` e anote os números das views do card; gere os snapshots visuais **atuais** (`--project=visual`, duas execuções sem diferença).
2. Mova cada `<style>` e `style=` das views do card para `sass/scss/pages/_foods.scss`, **dentro do seletor `.tag-m-foods`** (o `body` recebe `tag-m-foods tag-p-foods-<controller>-<action>` por `TFrontend::bodyClass()`; confira no HTML renderizado). `@use '../abstracts' as *;` no topo e os tokens (`$tokens`) em vez de cor e medida soltas. O `@forward 'foods'` e o escopo já estão preparados em `sass/scss/pages/_index.scss`; **não edite `sass/scss/main.scss`**.
3. Troque cada classe de Bootstrap 2 (`row-fluid`, `span*`, `widget`, `btn`) por classes do design system **que já existam** (procure uso real com `git grep` antes de escolher, como diz `.agents/rules/design-system-usage.md`), sem inventar mapeamento.
4. **O visual é o árbitro:** o CSS efetivo da página é o que o **layout** carrega (`themes/default/views/layouts/fullmenu.php` e `reportsclean.php` trazem os `template*.css` e o build do Vite), não só o Bootstrap. Meça no navegador o estilo computado dos elementos trocados e compare com o snapshot de antes; ajuste o SCSS até não haver diferença não aprovada.
5. `composer run sass:build` sem avisos; `npm run css:report` e revise o que ficou sem uso (não falha o CI). Atualize `metrics/baseline/foods.json` só no que este card mexeu. **Arquivos compartilhados** (`eslint-suppressions.json`, `frontend/types/plugins.d.ts`, `metrics/baseline/foods.json`, `tests/e2e/seed/**`, `tests/e2e/specs/__snapshots__/`): outros épicos também os editam; **rebase antes do PR** e os cards de JS e CSS do foods rodam em série.

## Fora de escopo
- As outras views do módulo (cards 27, 28 e 30).
- Estilizar as views mortas do gii.
- O JS que mostra e esconde o overlay (entry do card 23): se precisar de classe de estado, **peça a inclusão** do arquivo no escopo.

## Critérios de aceite
- [ ] `php scripts/frontend-metrics --module=foods`: `inline_style` e `bs2_*` de `foodinventory` e `foodalert` em zero (as exceções do gii mortas, justificadas no Handoff).
- [ ] Estoque (com os três modais abertos) e alertas visualmente iguais aos snapshots-base do card 20 e 19; diferenças aprovadas no Handoff.
- [ ] Toda regra nova dentro de `.tag-m-foods`, com tokens.

## Como verificar
```bash
composer run sass:build
npm run css:report
php scripts/frontend-metrics --module=foods
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid|widget)\b" -- app/modules/foods/views/foodinventory app/modules/foods/views/foodalert
```
Playwright visual (peça URL, credenciais e aprovação): `cd tests/e2e && npx playwright test --project=visual foods` duas vezes seguidas, sem diferença.

## Handoff
_Preenchido por quem executar._
