---
id: R5-FOODS-25
title: "foods (JS-5): migrar a tela de pedidos (lista e formulário) para frontend/pages/foods/request"
release: R5
module: foods
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-24, R5-FOODS-20, R5-FOODS-17]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, pacote JS)"
write_scope:
  - frontend/pages/foods/request.js
  - frontend/pages/foods/request.test.js
  - frontend/pages/foods/request/**
  - frontend/types/plugins.d.ts
  - app/modules/foods/views/foodrequest/_form.php
  - app/modules/foods/views/foodrequest/index.php
  - app/modules/foods/views/foodrequest/create.php
  - app/modules/foods/resources/request/_initialization.js
  - app/modules/foods/resources/request/functions.js
  - metrics/baseline/foods.json
  - eslint-suppressions.json
  - tests/Integration/Foods/Security/FoodsAccessRulesTest.php
  - tests/e2e/specs/foods-inventory-flows.spec.ts
  - tests/e2e/specs/__snapshots__/foods-request-*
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
  - frontend/routes/farmer.js
  - app/modules/farmer/**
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
  - "php scripts/frontend-metrics --module=foods   (request: zero route_literal, register_script_file e js_toplevel)"
  - "ls app/modules/foods/resources/request   (diretório inexistente)"
  - "git grep -nE \"\\?r=\" -- frontend/pages/foods/request.js frontend/pages/foods/request app/modules/foods/views/foodrequest   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-25 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-25: foods (JS-5): migrar a tela de pedidos (lista e formulário) para frontend/pages/foods/request

## Contexto
A tela de pedidos: `foodrequest/index.php` (105 linhas) e `create.php` → `_form.php` (133 linhas). **As duas views registram os mesmos dois arquivos** (`request/_initialization.js` 303 linhas e `request/functions.js` 102), com caminho `'app\modules\foods\resources\request\...'` de **barra invertida** (`index.php` ≈L13–14 e `_form.php` ≈L9–10; confirmar em produção).

`_initialization.js`: lista de pedidos por `getFoodRequest` (≈L13), alimentos por `getFoodAlias` (≈L23), **editais por `farmer/default/getFoodNotice` (≈L45, rota de OUTRO módulo, o `farmer`)**, itens do edital por `getFoodNoticeItems` (≈L243, POST) e o envio do pedido por `create` (≈L195 → `window.location.href = '?r=foods/foodRequest/index'` ≈L208). `functions.js`: `renderRequestTable` (≈L1), `renderFoodsTable` (≈L67) e `amountCalculation` (≈L90, soma e conversão de unidade). 6 `?r=` literais.

**Rota do `farmer`:** use a constante gerada de `frontend/routes/farmer.js` (leitura aqui). **Se ela não existir ou o módulo `farmer` mudar de nome ou de action no R6-FARMER**, o card avisa no Handoff e liga a rota certa na consolidação (a action `farmer/default/getFoodNotice` e a mais simples `foods/foodrequest/getFoodNotice`, hoje sem chamador, fazem a mesma coisa: a pergunta 3 decide qual fica).

**O que o E2E não cobre:** o envio do pedido chama o Firestore (card 20); a migração mantém o payload do `create` byte a byte, e a prova é o teste Vitest do montador do payload (itens, escolas, agricultores, título), comparado com o formato que o golden master do card 10 consome.

O `DataTable`/tabelas montadas por string aceitam texto do banco (nome de alimento, agricultor, edital): escape com `core/html.js` (ver passos comuns).

## Objetivo
A tela de pedidos vira o entry `frontend/pages/foods/request.js`, sem `?r=` literal, caminho de barra invertida nem global, com o payload de criação idêntico, e `resources/request/` é apagado (com aprovação).

## Passos
1. Rede antes: confirme que os fluxos Playwright dos cards 19 e 20 para esta página passam **contra o código atual** (com URL, credenciais e aprovação, `.agents/rules/e2e-testing.md`); sem isso o card não começa.
2. Crie o entry e os módulos em `frontend/pages/foods/` seguindo o piloto do MACETE (`frontend/pages/macete/`): `onPage`, `jsonScript` para os dados que hoje são `var` inline, `core/http` (que já manda `X-CSRF-Token`), rotas geradas de `frontend/routes/foods.js` no lugar dos `?r=` literais, `ui/` e `components/` (datepicker, select2, datatable, dialog) no lugar dos plugins soltos. **Sem mudar o comportamento.**
3. Na view, troque `registerScriptFile` por `TFrontend::registerEntry('pages/foods/<entry>.js')` e os `<script>` com `var` por `TFrontend::jsonScript('<id>', [...])`. As views que usam caminho com barra invertida (`'app\modules\foods\resources\...'`) deixam de registrar arquivo nenhum.
4. Se o código legado montar HTML com `innerHTML` ou template string a partir de dado do usuário (nome, fornecedor, descrição), escape com `core/html.js` (`escapeHtml`) ou monte com `textContent`/`.text()`. Cada ponto corrigido vai para o Handoff (pode mudar o HTML renderizado de texto com `<`, `&` ou aspas: é correção de segurança, não de comportamento).
5. Testes Vitest ao lado do entry (`*.test.js`): o que for lógica pura (formatação de quantidade, cálculo de nutrição, montagem de payload) com casos de borda; o DOM só nos pontos de integração.
6. **Apagar os arquivos legados é um passo com aprovação humana explícita:** liste no Handoff os arquivos e quem os referencia (`git grep`) e só apague depois da aprovação registrada; sem ela, deixe-os e diga isso.
7. Atualize `metrics/baseline/foods.json` (`php scripts/frontend-metrics --module=foods --update`, conferir o comando no README do script), `eslint-suppressions.json` e `frontend/types/plugins.d.ts` **só no que este card mexeu**. **Arquivos compartilhados** (`eslint-suppressions.json`, `frontend/types/plugins.d.ts`, `metrics/baseline/foods.json`, `tests/e2e/seed/**`, `tests/e2e/specs/__snapshots__/`): outros épicos também os editam; **rebase antes do PR** e os cards de JS e CSS do foods rodam em série.
8. Um entry `request.js` carregado pelas duas views (`index.php` e `_form.php`); extraia o montador do payload (`buildFoodRequestPayload`) e `amountCalculation` como funções puras com teste de caso de borda (unidades diferentes, soma, item repetido).
9. A rota `farmer/default/getFoodNotice` vem de `frontend/routes/farmer.js`; registre no Handoff o nome da constante e deixe a ligação com o R6-FARMER escrita.

## Fora de escopo
- Enviar um pedido de verdade (Firestore): só montagem e conferência do payload.
- Mudar o módulo `farmer` ou o contrato do `create` (card 17).
- CSS da tela de pedidos (card 28).

## Critérios de aceite
- [ ] A lista de pedidos e o formulário até o botão abrem e se comportam como antes (card 20 verde, sem pageerror nem console.error).
- [ ] O payload de `create` é idêntico ao anterior (teste Vitest com a mesma entrada).
- [ ] `resources/request/` não existe mais (depois da aprovação humana registrada), e as duas views não registram arquivo com barra invertida.
- [ ] `php scripts/frontend-metrics --module=foods`: linhas do pedido zeradas.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run entries:check
php scripts/frontend-metrics --module=foods
git grep -nE "\?r=" -- frontend/pages/foods app/modules/foods/views/foodrequest     # esperado: sem resultados
```
Playwright: `cd tests/e2e && npx playwright test --project=smoke foods && npx playwright test --project=visual foods` (peça URL, credenciais e aprovação). **Não envie um pedido real** em nenhum ambiente que tenha credencial do Firestore.

## Handoff
_Preenchido por quem executar._
