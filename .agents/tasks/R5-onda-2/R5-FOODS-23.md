---
id: R5-FOODS-23
title: "foods (JS-3): migrar o estoque (lançamento, baixa, status e movimentações) para frontend/pages/foods/inventory e escapar o HTML montado"
release: R5
module: foods
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-22, R5-FOODS-20, R5-FOODS-18]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, pacote JS)"
write_scope:
  - frontend/pages/foods/inventory.js
  - frontend/pages/foods/inventory.test.js
  - frontend/pages/foods/inventory/**
  - frontend/types/plugins.d.ts
  - app/modules/foods/views/foodinventory/_form.php
  - app/modules/foods/views/foodinventory/create.php
  - app/modules/foods/resources/inventory/_initialization.js
  - app/modules/foods/resources/inventory/functions.js
  - metrics/baseline/foods.json
  - eslint-suppressions.json
  - tests/Integration/Foods/Security/FoodsAccessRulesTest.php
  - tests/e2e/specs/foods-inventory-flows.spec.ts
  - tests/e2e/specs/__snapshots__/foods-inventory-*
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
  - "php scripts/frontend-metrics --module=foods   (inventory: zero route_literal, register_script_file, inline_script e js_toplevel)"
  - "ls app/modules/foods/resources/inventory   (diretório inexistente)"
  - "git grep -nE \"\\?r=|innerHTML *\\+?=|\\.html\\(\" -- frontend/pages/foods/inventory.js frontend/pages/foods/inventory   (sem resultados com dado do usuário sem escape)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-23 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-23: foods (JS-3): migrar o estoque (lançamento, baixa, status e movimentações) para frontend/pages/foods/inventory e escapar o HTML montado

## Contexto
A tela do estoque: `foodinventory/index` renderiza o `create.php` → `_form.php` (209 linhas) e registra `inventory/_initialization.js` (**431 linhas**) e `inventory/functions.js` (**351**) com **caminho de barra invertida** (`'app\modules\foods\resources\inventory\_initialization.js?v='`, ≈L10–11; em URL funciona por conversão do navegador, mas depende de o diretório estar exposto e é frágil: **confirmar em produção**, ponto do épico). Mais um `<script type="text/javascript"></script>` **vazio** em ≈L208.

**O que o JS faz** (`_initialization.js`): tabela de lotes (`#foodStockTable`) alimentada por `getFoodInventory` (≈L45), movimentações por `getStockMovement` (≈L76), alimentos canônicos por `getFoodAlias` (≈L22 e ≈L112, **duas vezes**), e os POST de `saveStock` (≈L208), `saveStockSpent` (≈L259, ≈L296, ≈L355: três vezes), `updateFoodInventoryStatus` (≈L323 e ≈L382). `functions.js`: ordenação por status (`Disponivel`, `Acabando`, `Emfalta`), totais por alimento, badge de validade (`isNearExpiration`, tooltip), formatação de quantidade; o `$.ajax` de `getIsNutritionist` (≈L20) decide, **só no navegador**, se o botão de status fica desabilitado (o servidor não impede).

**Segurança no HTML montado (corrigir aqui):** `functions.js` ≈L25–54 monta o cartão de cada lote com template string e `innerHTML` incluindo `${food.supplier}` (fornecedor é **texto livre** digitado pelo usuário e salvo) e ≈L228–232 injeta `data-foodInventoryFoodName="${foodDescription}"` e `stock.expiration_date` por `.html(...)` sem escape: um fornecedor com `<` quebra a tela e é **XSS armazenado**. O E2E do card 20 grava o comportamento atual (lote com `<b>x</b>`); este card passa a **escapar** e atualiza esse snapshot **de forma aprovada** (diferença registrada no Handoff).

Dependem de [R5-FOODS-18](R5-FOODS-18.md) (os controllers do estoque e dos alertas já estão finais; as rotas geradas não mudam depois).

## Objetivo
O estoque vira o entry `frontend/pages/foods/inventory.js`, sem `?r=` literal nem global, com fornecedor e nomes escapados, e o diretório legado `resources/inventory/` é apagado (com aprovação).

## Passos
1. Rede antes: confirme que os fluxos Playwright dos cards 19 e 20 para esta página passam **contra o código atual** (com URL, credenciais e aprovação, `.agents/rules/e2e-testing.md`); sem isso o card não começa.
2. Crie o entry e os módulos em `frontend/pages/foods/` seguindo o piloto do MACETE (`frontend/pages/macete/`): `onPage`, `jsonScript` para os dados que hoje são `var` inline, `core/http` (que já manda `X-CSRF-Token`), rotas geradas de `frontend/routes/foods.js` no lugar dos `?r=` literais, `ui/` e `components/` (datepicker, select2, datatable, dialog) no lugar dos plugins soltos. **Sem mudar o comportamento.**
3. Na view, troque `registerScriptFile` por `TFrontend::registerEntry('pages/foods/<entry>.js')` e os `<script>` com `var` por `TFrontend::jsonScript('<id>', [...])`. As views que usam caminho com barra invertida (`'app\modules\foods\resources\...'`) deixam de registrar arquivo nenhum.
4. Se o código legado montar HTML com `innerHTML` ou template string a partir de dado do usuário (nome, fornecedor, descrição), escape com `core/html.js` (`escapeHtml`) ou monte com `textContent`/`.text()`. Cada ponto corrigido vai para o Handoff (pode mudar o HTML renderizado de texto com `<`, `&` ou aspas: é correção de segurança, não de comportamento).
5. Testes Vitest ao lado do entry (`*.test.js`): o que for lógica pura (formatação de quantidade, cálculo de nutrição, montagem de payload) com casos de borda; o DOM só nos pontos de integração.
6. **Apagar os arquivos legados é um passo com aprovação humana explícita:** liste no Handoff os arquivos e quem os referencia (`git grep`) e só apague depois da aprovação registrada; sem ela, deixe-os e diga isso.
7. Atualize `metrics/baseline/foods.json` (`php scripts/frontend-metrics --module=foods --update`, conferir o comando no README do script), `eslint-suppressions.json` e `frontend/types/plugins.d.ts` **só no que este card mexeu**. **Arquivos compartilhados** (`eslint-suppressions.json`, `frontend/types/plugins.d.ts`, `metrics/baseline/foods.json`, `tests/e2e/seed/**`, `tests/e2e/specs/__snapshots__/`): outros épicos também os editam; **rebase antes do PR** e os cards de JS e CSS do foods rodam em série.
8. Remova a chamada duplicada de `getFoodAlias` e o `$.ajax` de `getIsNutritionist` por `http.get` (preservando o booleano); **não** mude a regra de o botão de status do nutricionista ficar desabilitado (decisão da pergunta 9).
9. Troque a montagem por `innerHTML` por funções que criam nós ou escapam com `escapeHtml`; o texto `Esse alimento não está no estoque` e os `data-*` seguem iguais.
10. `foodinventory/_form.php` e `create.php`: um `registerEntry`, o `jsonScript` dos dados que houver, nenhum caminho de barra invertida e o `<script>` vazio removido.

## Fora de escopo
- Mudar o saldo, o `Emfalta` fixo ou qualquer regra de estoque (servidor, card 18).
- CSS do `_form.php` (`style=` e blocos, card 29).
- O servidor do estoque e a permissão do nutricionista (pergunta 9).

## Critérios de aceite
- [ ] Os fluxos do card 20 (lançar, dar baixa, mudar status, movimentações) passam; só o snapshot do lote com `<b>x</b>` muda, e a diferença está aprovada no Handoff.
- [ ] Um fornecedor `<img src=x onerror=alert(1)>` aparece como texto e não executa (teste Vitest e passo manual).
- [ ] `resources/inventory/` não existe mais (depois da aprovação humana registrada) e nenhuma view usa caminho com barra invertida para o estoque.
- [ ] `php scripts/frontend-metrics --module=foods`: as linhas do estoque zeradas em `route_literal`, `js_toplevel`, `jquery_legacy` e `register_script_file`.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run entries:check
php scripts/frontend-metrics --module=foods
git grep -nE "resources.inventory|\\\\inventory" -- app/modules/foods/views   # esperado: sem resultados
```
Playwright: `cd tests/e2e && npx playwright test --project=smoke foods && npx playwright test --project=visual foods` (peça URL, credenciais e aprovação). Teste manual: lançar um lote com fornecedor `<b>teste</b>` e ver o texto literal.

## Handoff
_Preenchido por quem executar._
