---
id: R5-FOODS-30
title: "foods (CSS-4): levar o estilo dos dois relatórios (impressão) para _foods.scss, no layout reportsclean"
release: R5
module: foods
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-29, R5-FOODS-26]
size: P
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS por módulo) e seção 8.6 (onda 2, pacote CSS)"
write_scope:
  - sass/scss/pages/_foods.scss
  - app/modules/foods/views/reports/FoodMenuReport.php
  - app/modules/foods/views/reports/ShoppingListReport.php
  - metrics/baseline/foods.json
  - tests/Integration/Foods/Security/FoodsAccessRulesTest.php
  - tests/e2e/specs/__snapshots__/foods-*
  - tests/e2e/specs/__snapshots__/reports-*
  - tests/e2e/specs/reports.spec.ts
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - .agents/rules/design-system-usage.md
  - tests/e2e/specs/foods.spec.ts
  - tests/e2e/specs/foods-flows.spec.ts
  - tests/e2e/specs/foods-inventory-flows.spec.ts
  - themes/default/views/layouts/reportsclean.php
  - tests/e2e/specs/body-class.spec.ts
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
  - "php scripts/frontend-metrics --module=foods   (inline_style do módulo em zero, bs2_* em zero)"
  - "git grep -nE \"style=|<style\" -- app/modules/foods/views   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "Impressão: o PDF gerado pelo navegador (Playwright `page.pdf`) dos dois relatórios sem diferença não aprovada"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-30 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-30: foods (CSS-4): levar o estilo dos dois relatórios (impressão) para _foods.scss, no layout reportsclean

## Contexto
Último card de CSS e do épico. Os dois relatórios usam o layout `reportsclean` (`themes/default/views/layouts/reportsclean.php`, 1,4 KB; **layout com dono, só leitura aqui**) e têm um bloco `<style>` cada (`FoodMenuReport.php` ≈L8 e `ShoppingListReport.php` ≈L4; `inline_style` 1 por arquivo) com o estilo de **impressão**. O `body-class.spec.ts` já confirma `tag-m-foods tag-p-foods-reports-shoppinglistreport` para esse layout, então o escopo `.tag-m-foods` vale também aqui.

**Cuidado próprio dos relatórios (lição da onda 1):** a diferença que importa é a da **impressão**. As regras `@media print` e os tamanhos de página (`@page`) precisam ir para a parcial **sem perder** o efeito; o CSS efetivo é o que o layout carrega (o `reportsclean` **não** carrega o mesmo conjunto que o `fullmenu`: meça no navegador, não presuma). Compare a tela **e** o PDF gerado (`page.pdf`) antes e depois. `FoodMenuReport.php` (256 linhas) tem tabela semanal por dia e totais nutricionais; `ShoppingListReport.php` (106) tem lista e cabeçalho com escola e cidade.

Os `onclick` e os `<script>` inline já saíram no card 26.

## Objetivo
Os dois relatórios ficam sem `<style>` e `style=`, com o estilo (inclusive o de impressão) em `_foods.scss`, sem diferença na tela nem no PDF.

## Passos
1. Antes de mexer: rode `php scripts/frontend-metrics --module=foods` e anote os números das views do card; gere os snapshots visuais **atuais** (`--project=visual`, duas execuções sem diferença).
2. Mova cada `<style>` e `style=` das views do card para `sass/scss/pages/_foods.scss`, **dentro do seletor `.tag-m-foods`** (o `body` recebe `tag-m-foods tag-p-foods-<controller>-<action>` por `TFrontend::bodyClass()`; confira no HTML renderizado). `@use '../abstracts' as *;` no topo e os tokens (`$tokens`) em vez de cor e medida soltas. O `@forward 'foods'` e o escopo já estão preparados em `sass/scss/pages/_index.scss`; **não edite `sass/scss/main.scss`**.
3. Troque cada classe de Bootstrap 2 (`row-fluid`, `span*`, `widget`, `btn`) por classes do design system **que já existam** (procure uso real com `git grep` antes de escolher, como diz `.agents/rules/design-system-usage.md`), sem inventar mapeamento.
4. **O visual é o árbitro:** o CSS efetivo da página é o que o **layout** carrega (`themes/default/views/layouts/fullmenu.php` e `reportsclean.php` trazem os `template*.css` e o build do Vite), não só o Bootstrap. Meça no navegador o estilo computado dos elementos trocados e compare com o snapshot de antes; ajuste o SCSS até não haver diferença não aprovada.
5. `composer run sass:build` sem avisos; `npm run css:report` e revise o que ficou sem uso (não falha o CI). Atualize `metrics/baseline/foods.json` só no que este card mexeu. **Arquivos compartilhados** (`eslint-suppressions.json`, `frontend/types/plugins.d.ts`, `metrics/baseline/foods.json`, `tests/e2e/seed/**`, `tests/e2e/specs/__snapshots__/`): outros épicos também os editam; **rebase antes do PR** e os cards de JS e CSS do foods rodam em série.
6. Gere, **antes e depois**, o PDF de cada relatório (`page.pdf` no Playwright, em A4, com `printBackground`), e compare. Registre no Handoff as dimensões da página e o resultado; `@page` e `@media print` ficam **dentro de `.tag-m-foods`** quando o Sass permitir, ou em bloco próprio justificado (o `@page` não aceita aninhamento: documente a exceção).

## Fora de escopo
- O conteúdo, o cálculo e o layout dos relatórios (`reportsclean` tem dono).
- Outras views do módulo (cards 27 a 29).
- O JS de impressão (card 26).

## Critérios de aceite
- [ ] `php scripts/frontend-metrics --module=foods`: `inline_style` zero em todo o módulo e `bs2_*` zero.
- [ ] Os dois relatórios iguais na tela e na impressão (PDF) antes e depois, ou com a diferença aprovada no Handoff.
- [ ] Toda regra nova dentro de `.tag-m-foods` (exceção do `@page` justificada).

## Como verificar
```bash
composer run sass:build
npm run css:report
php scripts/frontend-metrics --module=foods                     # esperado: inline_style 0, bs2_* 0
git grep -nE "style=|<style" -- app/modules/foods/views         # esperado: sem resultados
```
Playwright visual e PDF (peça URL, credenciais e aprovação): `cd tests/e2e && npx playwright test --project=visual foods reports` duas vezes seguidas, sem diferença.

## Handoff
_Preenchido por quem executar._
