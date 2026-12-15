---
id: R5-FOODS-24
title: "foods (JS-4): migrar o formulário do edital e a tela de ativar edital para frontend/pages/foods (notice-form e notice-activate)"
release: R5
module: foods
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-23, R5-FOODS-20, R5-FOODS-16]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, pacote JS)"
write_scope:
  - frontend/pages/foods/notice-form.js
  - frontend/pages/foods/notice-form.test.js
  - frontend/pages/foods/notice-activate.js
  - frontend/pages/foods/notice-activate.test.js
  - frontend/pages/foods/notice/**
  - frontend/types/plugins.d.ts
  - app/modules/foods/views/foodnotice/_form.php
  - app/modules/foods/views/foodnotice/create.php
  - app/modules/foods/views/foodnotice/update.php
  - app/modules/foods/views/foodnotice/activateNotice.php
  - app/modules/foods/views/foodnotice/index.php
  - app/modules/foods/resources/notice/_initialization.js
  - app/modules/foods/resources/notice/functions.js
  - app/modules/foods/resources/notice/validations.js
  - app/modules/foods/resources/notice/activateNotice.js
  - metrics/baseline/foods.json
  - eslint-suppressions.json
  - tests/Integration/Foods/Security/FoodsAccessRulesTest.php
  - tests/e2e/specs/foods-inventory-flows.spec.ts
  - tests/e2e/specs/__snapshots__/foods-notice-*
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
  - "php scripts/frontend-metrics --module=foods   (notice: zero route_literal, register_script_file, jquery_legacy e js_toplevel)"
  - "ls app/modules/foods/resources/notice   (diretório inexistente)"
  - "git grep -nE \"\\?r=\" -- app/modules/foods/views/foodnotice frontend/pages/foods/notice-form.js frontend/pages/foods/notice-activate.js   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-24 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-24: foods (JS-4): migrar o formulário do edital e a tela de ativar edital para frontend/pages/foods (notice-form e notice-activate)

## Contexto
Duas páginas do edital, um card (somam ≈355 linhas): o **formulário** (`foodnotice/create.php` e `update.php` renderizam `_form.php`, 222 linhas) e a tela **ativar edital** (`activateNotice.php`, 69 linhas).

- `_form.php` registra três arquivos **com barra invertida** (`$baseScriptUrl . '\notice\functions.js'`, `validations.js` e `_initialization.js`, ≈L8–10): confirmar em produção (ponto do épico).
- `notice/_initialization.js` (82): `DataTable` dos itens (`let table = $('table').DataTable({...})` ≈L4), `getTacoFoods` (≈L53) e `getNotice&id=` (≈L72, preenche o formulário na edição).
- `notice/functions.js` (244): lê `id` da URL (≈L1–2), monta o `FormData` com o `notice` (JSON) e o `noticePdf` e envia por `$.ajax` para `create` (≈L84) e `update&id=` (≈L73), com `window.location.href = '?r=foods/foodnotice/index'` (≈L79 e ≈L91); `getNoticePdfUrl` (≈L136, abre o PDF) e `getShoppingList` (≈L158, tabela da lista de compras). **6 `?r=`** no arquivo.
- `notice/validations.js` (11 linhas): validação mínima.
- `notice/activateNotice.js` (17): clique em `#js-change-notice-status` → POST de `toggleNoticeStatus` (≈L8, 2 `?r=`) e `window.location.href` (≈L15). `activateNotice.php` ≈L10 registra com `baseScriptUrl . '/notice/activateNotice.js'`.
- `foodnotice/index.php` ≈L79: `'afterDelete' => 'window.location.href = "?r=foods/foodnotice/index";'` do `CButtonColumn` (1 `?r=` fora dos arquivos de JS): troque pela rota gerada (`createUrl`) ou pelo entry.
- Quatro `style=` e um `<style>` (≈L213) são do CSS-2 (card 28).

**Ponto de atenção:** `getNoticePdfUrl` faz o servidor chamar o br-nham; o E2E (card 20) intercepta a rota do navegador. O upload do PDF validado (card 04: PDF, 10 MB) deve continuar funcionando (o `FormData` não muda).

## Objetivo
O formulário e a tela de ativação do edital viram entries em `frontend/pages/foods/`, sem `?r=` literal, caminho de barra invertida nem global, e `resources/notice/` é apagado (com aprovação).

## Passos
1. Rede antes: confirme que os fluxos Playwright dos cards 19 e 20 para esta página passam **contra o código atual** (com URL, credenciais e aprovação, `.agents/rules/e2e-testing.md`); sem isso o card não começa.
2. Crie o entry e os módulos em `frontend/pages/foods/` seguindo o piloto do MACETE (`frontend/pages/macete/`): `onPage`, `jsonScript` para os dados que hoje são `var` inline, `core/http` (que já manda `X-CSRF-Token`), rotas geradas de `frontend/routes/foods.js` no lugar dos `?r=` literais, `ui/` e `components/` (datepicker, select2, datatable, dialog) no lugar dos plugins soltos. **Sem mudar o comportamento.**
3. Na view, troque `registerScriptFile` por `TFrontend::registerEntry('pages/foods/<entry>.js')` e os `<script>` com `var` por `TFrontend::jsonScript('<id>', [...])`. As views que usam caminho com barra invertida (`'app\modules\foods\resources\...'`) deixam de registrar arquivo nenhum.
4. Se o código legado montar HTML com `innerHTML` ou template string a partir de dado do usuário (nome, fornecedor, descrição), escape com `core/html.js` (`escapeHtml`) ou monte com `textContent`/`.text()`. Cada ponto corrigido vai para o Handoff (pode mudar o HTML renderizado de texto com `<`, `&` ou aspas: é correção de segurança, não de comportamento).
5. Testes Vitest ao lado do entry (`*.test.js`): o que for lógica pura (formatação de quantidade, cálculo de nutrição, montagem de payload) com casos de borda; o DOM só nos pontos de integração.
6. **Apagar os arquivos legados é um passo com aprovação humana explícita:** liste no Handoff os arquivos e quem os referencia (`git grep`) e só apague depois da aprovação registrada; sem ela, deixe-os e diga isso.
7. Atualize `metrics/baseline/foods.json` (`php scripts/frontend-metrics --module=foods --update`, conferir o comando no README do script), `eslint-suppressions.json` e `frontend/types/plugins.d.ts` **só no que este card mexeu**. **Arquivos compartilhados** (`eslint-suppressions.json`, `frontend/types/plugins.d.ts`, `metrics/baseline/foods.json`, `tests/e2e/seed/**`, `tests/e2e/specs/__snapshots__/`): outros épicos também os editam; **rebase antes do PR** e os cards de JS e CSS do foods rodam em série.
8. Dois entries: `notice-form.js` (create e update compartilham o módulo; o upload usa `FormData` com o token CSRF do `core/http`) e `notice-activate.js` (o clique usa `data-*` já escapados pelo card 04). A `DataTable` usa `frontend/components/datatable.js`.
9. `foodnotice/index.php`: troque o `afterDelete` com `?r=` pela rota gerada.

## Fora de escopo
- O servidor do edital, o upload e a integração com o br-nham (cards 04 e 16).
- CSS do edital (`<style>`, `style=` e Bootstrap 2: card 28).
- A lista de compras do servidor (card 15).

## Critérios de aceite
- [ ] Criar, editar, ativar e inativar edital e ver o PDF funcionam como antes (fluxos do card 20 verdes), sem pageerror nem console.error.
- [ ] Nenhum caminho com barra invertida sobra nas views do edital e `resources/notice/` foi apagado (depois da aprovação humana registrada).
- [ ] `php scripts/frontend-metrics --module=foods`: as linhas do edital zeradas em `route_literal`, `jquery_legacy`, `js_toplevel` e `register_script_file`.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run entries:check
php scripts/frontend-metrics --module=foods
git grep -nE "\?r=" -- app/modules/foods/views/foodnotice frontend/pages/foods   # esperado: sem resultados
```
Playwright: `cd tests/e2e && npx playwright test --project=smoke foods && npx playwright test --project=visual foods` (peça URL, credenciais e aprovação; com `FOODS_API_TOKEN_OUT` vazio nada sai ao br-nham).

## Handoff
_Preenchido por quem executar._
