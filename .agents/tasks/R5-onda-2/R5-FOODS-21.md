---
id: R5-FOODS-21
title: "foods (JS-1): migrar o formulário do cardápio, parte 1 (dados, datas, abas, validação e envio) para frontend/pages/foods/menu-form"
release: R5
module: foods
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-20, R5-FOODS-18, R5-FOODS-12, R3-MACETE-01]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, pacote JS)"
write_scope:
  - frontend/pages/foods/menu-form.js
  - frontend/pages/foods/menu-form.test.js
  - frontend/pages/foods/shared/**
  - frontend/types/plugins.d.ts
  - app/modules/foods/views/foodmenu/_form.php
  - app/modules/foods/views/foodmenu/create.php
  - app/modules/foods/views/foodmenu/update.php
  - app/modules/foods/views/default/_form.php
  - app/modules/foods/resources/_initialization.js
  - app/modules/foods/resources/functions.js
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
  - app/modules/foods/resources/menuComponents.js
  - app/modules/foods/resources/components.js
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
  - "php scripts/frontend-metrics --module=foods   (route_literal e inline_script das views de cardápio em queda, sem violação)"
  - "git grep -nE \"\\?r=|registerScriptFile\" -- frontend/pages/foods/menu-form.js app/modules/foods/views/foodmenu/_form.php   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-21 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-21: foods (JS-1): migrar o formulário do cardápio, parte 1 (dados, datas, abas, validação e envio) para frontend/pages/foods/menu-form

## Contexto
Primeiro card de JS do [R5-FOODS](R5-FOODS.md) e o maior bloco do módulo: o formulário de criar e editar cardápio (`foodmenu/create.php` e `update.php` renderizam `_form.php`, 190 linhas; **o `default/_form.php` do `DefaultController` removido no card 12 também registrava estes mesmos arquivos**: se a remoção não foi aprovada, ele entra aqui). Segue o padrão do MACETE ([R3-MACETE-01](../R3-api-m2m-e-front/R3-MACETE-01.md)), com `frontend/pages/classroom/` como segunda referência.

**Arquivos** (`app/modules/foods/resources/`, publicados em `baseScriptUrl` pelo `FoodsModule`; registrados por `_form.php` ≈L8–10 com `registerScriptFile`, `POS_END`):
- `_initialization.js` (357): `url`/`menuId` globais (≈L1–2), `var idIgredientes`, `idplates`, `idMeals` (≈L3–5, **redeclaradas** em `menuComponents.js`), o acordeão `#js-accordion` (jQuery UI), `$.ajax` GET de `foodmenu/getPublicTarget` (≈L13, `JSON.parse(response)` e `select.append`), e a inicialização dos componentes (datepicker, select2, o botão de salvar).
- `functions.js` (214): `getMealsByDay` (≈L135), `getFoodIngredients` (≈L169), `showErros` (≈L194) e o envio (≈L68–85: POST AJAX para `foodmenu/update&id=` ou `create`, 4 `?r=` literais, e `window.location.href = '?r=foods/foodmenu/index'`).
- **`menuComponents.js` (739) e `components.js` (286) ficam para o card 22.** `components.js` **não é registrado por nenhuma view** (código morto). O `menuComponents.js` fica registrado por `registerScriptFile` neste card, e as globais que ele compartilha com os dois arquivos migrados (`meals`, `idMeals`, `idplates`, `idIgredientes`, `total_*`) passam por uma ponte explícita e documentada em `frontend/pages/foods/shared/legacy-globals.js` que o card 22 remove.
- **Dados inline** em `create.php` ≈L21–25 e `update.php` ≈L24–29: `var mealTypeList`, `tacoFoodList`, `foodMeasurementList` e `var menuUpdate = <?= CJSON::encode($model) ?>` (o `FoodMenuObject`): viram **um** `TFrontend::jsonScript('foods-menu-form-config', [...])`; o JSON de `menuUpdate` mantém formato e ordem (`R5-FOODS-15` garante com teste).
- `_form.php` tem `<style>` (≈L177) e 4 `style=` que são do CSS-1 (card 27), **não deste**.

**Se o acoplamento por globais impedir a divisão** (o Handoff registra o motivo), junte os cards 21 e 22 num único PR: o card passa a `G` e o 22 vira `concluido` junto.

## Objetivo
`_initialization.js` e `functions.js` do cardápio viram o entry `frontend/pages/foods/menu-form.js`, sem mudar o comportamento, com o `menuComponents.js` ainda legado atrás de uma ponte de globais documentada.

## Passos
1. Rede antes: confirme que os fluxos Playwright dos cards 19 e 20 para esta página passam **contra o código atual** (com URL, credenciais e aprovação, `.agents/rules/e2e-testing.md`); sem isso o card não começa.
2. Crie o entry e os módulos em `frontend/pages/foods/` seguindo o piloto do MACETE (`frontend/pages/macete/`): `onPage`, `jsonScript` para os dados que hoje são `var` inline, `core/http` (que já manda `X-CSRF-Token`), rotas geradas de `frontend/routes/foods.js` no lugar dos `?r=` literais, `ui/` e `components/` (datepicker, select2, datatable, dialog) no lugar dos plugins soltos. **Sem mudar o comportamento.**
3. Na view, troque `registerScriptFile` por `TFrontend::registerEntry('pages/foods/<entry>.js')` e os `<script>` com `var` por `TFrontend::jsonScript('<id>', [...])`. As views que usam caminho com barra invertida (`'app\modules\foods\resources\...'`) deixam de registrar arquivo nenhum.
4. Se o código legado montar HTML com `innerHTML` ou template string a partir de dado do usuário (nome, fornecedor, descrição), escape com `core/html.js` (`escapeHtml`) ou monte com `textContent`/`.text()`. Cada ponto corrigido vai para o Handoff (pode mudar o HTML renderizado de texto com `<`, `&` ou aspas: é correção de segurança, não de comportamento).
5. Testes Vitest ao lado do entry (`*.test.js`): o que for lógica pura (formatação de quantidade, cálculo de nutrição, montagem de payload) com casos de borda; o DOM só nos pontos de integração.
6. **Apagar os arquivos legados é um passo com aprovação humana explícita:** liste no Handoff os arquivos e quem os referencia (`git grep`) e só apague depois da aprovação registrada; sem ela, deixe-os e diga isso.
7. Atualize `metrics/baseline/foods.json` (`php scripts/frontend-metrics --module=foods --update`, conferir o comando no README do script), `eslint-suppressions.json` e `frontend/types/plugins.d.ts` **só no que este card mexeu**. **Arquivos compartilhados** (`eslint-suppressions.json`, `frontend/types/plugins.d.ts`, `metrics/baseline/foods.json`, `tests/e2e/seed/**`, `tests/e2e/specs/__snapshots__/`): outros épicos também os editam; **rebase antes do PR** e os cards de JS e CSS do foods rodam em série.
8. Entry `menu-form.js` (config via `jsonScript`, `onPage`, datepicker e select2 de `frontend/components/`, acordeão e abas com `ui/` ou jQuery UI já tipado em `plugins.d.ts`): carrega os dados, inicializa a página, valida (`showErros` → `ui/form-errors`, **diferença visual aceita no Handoff** se o marcado das mensagens mudar) e envia por `core/http` (POST com `X-CSRF-Token`).
9. Troque `window.location.href = '?r=foods/foodmenu/index'` por `url('foods/foodmenu/index')` (rotas geradas) e o `getPublicTarget` por `http.get`. Preserve os códigos de resposta que a tela espera (201 em `create`, 200 em `update`).
10. `_form.php`, `create.php` e `update.php`: um `registerEntry`, um `jsonScript`, mais o `registerScriptFile` **só** de `menuComponents.js` (resíduo contado na catraca até o card 22); nenhum `<script>` com `var`. Os testes de texto que leem a view (`FoodsAccessRulesTest`, se citar `foodmenu/_form.php`) e o spec de fluxos (`foods-flows.spec.ts`, seletor que mudar) estão no `write_scope`.

## Fora de escopo
- `menuComponents.js` e `components.js` (card 22).
- CSS: `<style>` e `style=` (card 27).
- Mudar o formato do JSON do `menuUpdate` ou a regra de cardápio.
- Qualquer mudança em controllers ou `app/src` (as consultas do formulário são do card 15).

## Critérios de aceite
- [ ] O cardápio cria, edita e salva como antes: os fluxos do card 19 passam sem pageerror nem console.error, e o visual do formulário não muda de forma não aprovada.
- [ ] `_initialization.js` e `functions.js` (e a cópia de `default/_form.php`, se existir) deixam de ser registrados e, com a aprovação humana do Handoff, são apagados.
- [ ] `git grep -nE "\?r=" -- frontend/pages/foods/menu-form.js` e `registerScriptFile` de `_initialization.js`/`functions.js` em `foodmenu/_form.php` sem resultados.
- [ ] A ponte de globais para o `menuComponents.js` está listada num único arquivo com comentário de remoção pelo card 22.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run entries:check
php scripts/frontend-metrics --module=foods
git grep -nE "\?r=|registerScriptFile" -- frontend/pages/foods/menu-form.js app/modules/foods/views/foodmenu/_form.php
```
Playwright: `cd tests/e2e && npx playwright test --project=smoke foods && npx playwright test --project=visual foods` (peça URL, credenciais e aprovação).

## Handoff
_Preenchido por quem executar._
