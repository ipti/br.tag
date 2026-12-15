---
id: R5-FOODS-22
title: "foods (JS-2): migrar os componentes do formulário do cardápio (menuComponents.js) e apagar o JS legado do cardápio"
release: R5
module: foods
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-21]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, pacote JS)"
write_scope:
  - frontend/pages/foods/menu-form.js
  - frontend/pages/foods/menu-form.test.js
  - frontend/pages/foods/menu-form/**
  - frontend/pages/foods/shared/**
  - frontend/types/plugins.d.ts
  - app/modules/foods/views/foodmenu/_form.php
  - app/modules/foods/resources/menuComponents.js
  - app/modules/foods/resources/components.js
  - metrics/baseline/foods.json
  - eslint-suppressions.json
  - tests/Integration/Foods/Security/FoodsAccessRulesTest.php
  - tests/e2e/specs/foods-flows.spec.ts
  - tests/e2e/specs/__snapshots__/foods-menu-*
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/foods.js
  - frontend/pages/macete/**
  - frontend/pages/classroom/**
  - app/components/utils/TFrontend.php
  - tests/e2e/specs/foods.spec.ts
  - tests/e2e/specs/foods-flows.spec.ts
  - tests/e2e/specs/foods-inventory-flows.spec.ts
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
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "Playwright (com URL, credenciais e aprovação): os fluxos e as telas desta página passam como antes, sem pageerror nem console.error, visual sem diferença não aprovada"
  - "php scripts/frontend-metrics --module=foods   (route_literal 1 a menos, js_toplevel de menuComponents.js zerado)"
  - "ls app/modules/foods/resources   (sem _initialization.js, functions.js, menuComponents.js e components.js)"
  - "git grep -nE \"window\\.[A-Za-z]+ *=|\\?r=\" -- frontend/pages/foods/menu-form frontend/pages/foods/menu-form.js   (sem resultados, salvo a ponte justificada no Handoff)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-22 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-22: foods (JS-2): migrar os componentes do formulário do cardápio (menuComponents.js) e apagar o JS legado do cardápio

## Contexto
Segunda metade do formulário do cardápio. `menuComponents.js` (**739 linhas**, o maior arquivo do módulo) monta o HTML do formulário por funções-componente que devolvem strings: `DateComponent` (≈L46), `PlateComponent(plate)` (≈L94–533, 440 linhas: prato, ingredientes, nutrição `total_kcal`/`total_cho`/`total_lip`, select2 de alimentos, o `$.ajax` de `foodmenu/getFood` ≈L238) e `MealsComponent(meal, day)` (≈L534–739), mais `initializeMealAccordion`, `initializeSelect2` e `parseDOM`, e 8 globais no topo (`var meals`, `idMeals`, `idplates`, `idIgredientes`, `accordionMeals`, `total_lip`, `total_cho`, `total_kcal`). O `components.js` (286) é uma **versão antiga** das mesmas funções que nenhuma view registra (código morto).

Depende do [R5-FOODS-21](R5-FOODS-21.md) (entry e ponte de globais) e fecha o cardápio: ao terminar, `resources/_initialization.js`, `functions.js`, `menuComponents.js` e `components.js` não existem mais.

## Objetivo
Os componentes do formulário viram módulos de `frontend/pages/foods/menu-form/`, sem globais, e o JS legado do cardápio é removido (com aprovação).

## Passos
1. Divida `menuComponents.js` em módulos (`date-component.js`, `plate-component.js`, `meal-component.js`, `nutrition.js`, `accordion.js`) importados por `menu-form.js`. O estado (`meals`, `idMeals`, `idplates`, `idIgredientes`, totais) vira um objeto de estado do módulo; **remova a ponte de globais do card 21** (`shared/legacy-globals.js`).
2. Os componentes que montam HTML a partir de nomes de alimento e observações escapam com `core/html.js` (hoje `description` e `observation` entram no HTML por template string): registre cada ponto no Handoff.
3. O `$.ajax` de `foodmenu/getFood` (≈L238) vira `http.get` com a rota gerada; o cálculo de nutrição (`kcal`, `pt`, `lip`, `cho` por ingrediente e total por prato) vira função pura com teste Vitest de casos de borda (quantidade 0, medida sem valor, alimento sem nutrientes, arredondamento de 2 casas).
4. **Aprovação humana explícita para apagar:** liste `menuComponents.js`, `components.js` e (se ainda existirem) `_initialization.js` e `functions.js` com o resultado do `git grep` de quem os referencia; só apague depois da aprovação registrada. `components.js` está morto (nenhuma view o registra).
5. `_form.php`: tire o último `registerScriptFile`. Se `FoodsModule` ainda publicar `resources/` para o inventário, o edital, o pedido e o almoço, **não** mexa nele (o card 26 fecha).
6. Rede antes: confirme que os fluxos Playwright dos cards 19 e 20 para esta página passam **contra o código atual** (com URL, credenciais e aprovação, `.agents/rules/e2e-testing.md`); sem isso o card não começa.
7. Crie o entry e os módulos em `frontend/pages/foods/` seguindo o piloto do MACETE (`frontend/pages/macete/`): `onPage`, `jsonScript` para os dados que hoje são `var` inline, `core/http` (que já manda `X-CSRF-Token`), rotas geradas de `frontend/routes/foods.js` no lugar dos `?r=` literais, `ui/` e `components/` (datepicker, select2, datatable, dialog) no lugar dos plugins soltos. **Sem mudar o comportamento.**
8. Testes Vitest ao lado do entry (`*.test.js`): o que for lógica pura (formatação de quantidade, cálculo de nutrição, montagem de payload) com casos de borda; o DOM só nos pontos de integração.
9. Atualize `metrics/baseline/foods.json` (`php scripts/frontend-metrics --module=foods --update`, conferir o comando no README do script), `eslint-suppressions.json` e `frontend/types/plugins.d.ts` **só no que este card mexeu**. **Arquivos compartilhados** (`eslint-suppressions.json`, `frontend/types/plugins.d.ts`, `metrics/baseline/foods.json`, `tests/e2e/seed/**`, `tests/e2e/specs/__snapshots__/`): outros épicos também os editam; **rebase antes do PR** e os cards de JS e CSS do foods rodam em série.

## Fora de escopo
- Mudar a regra de nutrição, per capita ou o formato do JSON enviado ao servidor.
- CSS do formulário (card 27).
- O restante de `resources/` (estoque, edital, pedido, almoço) e a publicação do `FoodsModule` (cards 23 a 26).

## Critérios de aceite
- [ ] Criar e editar cardápio com refeições, componentes e ingredientes funciona como antes (fluxos do card 19 verdes), e o JSON enviado ao servidor é idêntico ao de antes (comparado num teste com a mesma entrada).
- [ ] Nenhum `var` global novo e `shared/legacy-globals.js` removido.
- [ ] Os quatro arquivos legados do cardápio foram apagados **depois da aprovação humana registrada** (ou o Handoff diz que a aprovação está pendente).
- [ ] `php scripts/frontend-metrics --module=foods`: `js_toplevel` e `jquery_legacy` das duas linhas do cardápio em zero.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run entries:check
php scripts/frontend-metrics --module=foods
ls app/modules/foods/resources
```
Playwright: `cd tests/e2e && npx playwright test --project=smoke foods && npx playwright test --project=visual foods` (peça URL, credenciais e aprovação).

## Handoff
_Preenchido por quem executar._
