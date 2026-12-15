---
id: R5-FOODS-26
title: "foods (JS-6): migrar as páginas pequenas (almoço da semana, relatórios e confirmação do alerta) e fechar resources/ e a publicação do FoodsModule"
release: R5
module: foods
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-25, R5-FOODS-19, R5-FOODS-15]
size: M
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, pacote JS)"
write_scope:
  - frontend/pages/foods/lunch.js
  - frontend/pages/foods/lunch.test.js
  - frontend/pages/foods/reports.js
  - frontend/pages/foods/reports.test.js
  - frontend/pages/foods/alert-index.js
  - frontend/pages/foods/alert-index.test.js
  - frontend/types/plugins.d.ts
  - app/modules/foods/views/foodmenu/viewlunch.php
  - app/modules/foods/views/reports/FoodMenuReport.php
  - app/modules/foods/views/reports/ShoppingListReport.php
  - app/modules/foods/views/foodalert/index.php
  - app/modules/foods/resources/mealsOfWeek/_initialization.js
  - app/modules/foods/FoodsModule.php
  - metrics/baseline/foods.json
  - eslint-suppressions.json
  - tests/Integration/Foods/Security/FoodsAccessRulesTest.php
  - tests/e2e/specs/foods.spec.ts
  - tests/e2e/specs/foods-flows.spec.ts
  - tests/e2e/specs/reports.spec.ts
  - tests/e2e/specs/__snapshots__/foods-*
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
  - "php scripts/frontend-metrics --module=foods   (route_literal, inline_script, inline_handler, register_script_file e js_toplevel zerados no módulo)"
  - "ls app/modules/foods/resources   (diretório inexistente) e git grep -n baseScriptUrl -- app/modules/foods   (sem resultados)"
  - "git grep -nE \"onclick=|<script\" -- app/modules/foods/views   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-26 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-26: foods (JS-6): migrar as páginas pequenas (almoço da semana, relatórios e confirmação do alerta) e fechar resources/ e a publicação do FoodsModule

## Contexto
Três páginas pequenas, um card, e o fechamento do JS do módulo:
- **Almoço da semana** (`foodmenu/viewlunch.php`, 136 linhas, é a `defaultAction` do módulo): registra `mealsOfWeek/_initialization.js` (**163 linhas**: `GetMealsOfWeek` ≈L6, cartões por dia e refeição, `renderMeals` ≈L65 e `createCard` ≈L111; 1 `?r=` literal, globais `mealsOfWeek`, `mealsOfWeekFiltered`, `igredients`, `containerCards`).
- **Relatórios** (`reports/FoodMenuReport.php` ≈L65 e ≈L252, `ShoppingListReport.php` ≈L47 e ≈L102): cada um tem `onclick="imprimirPagina()"` e um `<script>` inline com a função de impressão (`inline_handler` 1 e `inline_script` 1 por arquivo na catraca). O layout é `reportsclean` (`optionalJquery`).
- **Alerta de validade** (`foodalert/index.php` ≈L87): `onclick="return confirm('Excluir o grupo...')"` num botão de formulário POST (1 `inline_handler`).

Depois deste card **nenhum arquivo de `app/modules/foods/resources/` existe**, então o `FoodsModule` (`app/modules/foods/FoodsModule.php`, ≈L15–18) deixa de publicar `resources/` e a propriedade `baseScriptUrl` sai, **se** o `git grep -n baseScriptUrl -- app` mostrar que nada fora do foods a usa (confirmar: nenhuma view dos outros módulos usa `controller->module->baseScriptUrl` do foods; as 7 views do foods que usavam já foram migradas).

Os `<style>` e `style=` destas mesmas views são do CSS (cards 27 e 30).

## Objetivo
O almoço da semana, a impressão dos relatórios e a confirmação do alerta viram entries; `resources/` e a publicação de assets do `FoodsModule` saem.

## Passos
1. Rede antes: confirme que os fluxos Playwright dos cards 19 e 20 para esta página passam **contra o código atual** (com URL, credenciais e aprovação, `.agents/rules/e2e-testing.md`); sem isso o card não começa.
2. Crie o entry e os módulos em `frontend/pages/foods/` seguindo o piloto do MACETE (`frontend/pages/macete/`): `onPage`, `jsonScript` para os dados que hoje são `var` inline, `core/http` (que já manda `X-CSRF-Token`), rotas geradas de `frontend/routes/foods.js` no lugar dos `?r=` literais, `ui/` e `components/` (datepicker, select2, datatable, dialog) no lugar dos plugins soltos. **Sem mudar o comportamento.**
3. Na view, troque `registerScriptFile` por `TFrontend::registerEntry('pages/foods/<entry>.js')` e os `<script>` com `var` por `TFrontend::jsonScript('<id>', [...])`. As views que usam caminho com barra invertida (`'app\modules\foods\resources\...'`) deixam de registrar arquivo nenhum.
4. Se o código legado montar HTML com `innerHTML` ou template string a partir de dado do usuário (nome, fornecedor, descrição), escape com `core/html.js` (`escapeHtml`) ou monte com `textContent`/`.text()`. Cada ponto corrigido vai para o Handoff (pode mudar o HTML renderizado de texto com `<`, `&` ou aspas: é correção de segurança, não de comportamento).
5. Testes Vitest ao lado do entry (`*.test.js`): o que for lógica pura (formatação de quantidade, cálculo de nutrição, montagem de payload) com casos de borda; o DOM só nos pontos de integração.
6. **Apagar os arquivos legados é um passo com aprovação humana explícita:** liste no Handoff os arquivos e quem os referencia (`git grep`) e só apague depois da aprovação registrada; sem ela, deixe-os e diga isso.
7. Atualize `metrics/baseline/foods.json` (`php scripts/frontend-metrics --module=foods --update`, conferir o comando no README do script), `eslint-suppressions.json` e `frontend/types/plugins.d.ts` **só no que este card mexeu**. **Arquivos compartilhados** (`eslint-suppressions.json`, `frontend/types/plugins.d.ts`, `metrics/baseline/foods.json`, `tests/e2e/seed/**`, `tests/e2e/specs/__snapshots__/`): outros épicos também os editam; **rebase antes do PR** e os cards de JS e CSS do foods rodam em série.
8. Três entries pequenos: `lunch.js` (cartões; escapar `meal_component.name` e o nome do alimento ao montar o HTML), `reports.js` (`data-print` no botão e `window.print()` no clique; o relatório de cardápio tem lógica própria no script inline: leia-o e migre **o que ele faz**, não o texto) e `alert-index.js` (`data-confirm` no botão e `confirm` no entry; o `form` continua POST com token).
9. Tire o último `registerScriptFile` e todo `onclick`/`<script>` das views do card. Confirme que o layout `reportsclean` carrega o entry (o `reports.spec.ts` já abre as duas páginas).
10. Se o `git grep` confirmar, remova de `FoodsModule.php` o `publish` de `resources/`, `$baseScriptUrl` e o diretório vazio. Registre o resultado no Handoff.

## Fora de escopo
- O CSS das três páginas (cards 27, 29 e 30).
- Mudar o conteúdo ou o cálculo dos relatórios e do almoço da semana (card 15).
- Layouts (`themes/default/views/layouts/**` tem dono).

## Critérios de aceite
- [ ] O almoço da semana lista as refeições como antes; imprimir os dois relatórios funciona; excluir grupo de alerta pede confirmação e só exclui depois do OK (fluxos do card 19 verdes).
- [ ] Nenhum `onclick=` nem `<script>` inline nas views do foods; `resources/` e `baseScriptUrl` do foods não existem mais.
- [ ] `php scripts/frontend-metrics --module=foods`: `route_literal`, `inline_script`, `inline_handler`, `register_script_file` e `js_toplevel` em zero em todo o módulo.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run entries:check
php scripts/frontend-metrics --module=foods
git grep -nE "onclick=|<script|baseScriptUrl|registerScriptFile" -- app/modules/foods
ls app/modules/foods/resources     # esperado: diretório inexistente
```
Playwright: `cd tests/e2e && npx playwright test --project=smoke foods reports && npx playwright test --project=visual foods` (peça URL, credenciais e aprovação). Teste manual: imprimir (Ctrl+P) os dois relatórios.

## Handoff
_Preenchido por quem executar._
