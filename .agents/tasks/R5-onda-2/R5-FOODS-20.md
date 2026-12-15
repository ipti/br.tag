---
id: R5-FOODS-20
title: "foods (testes E2E 2): fluxos do estoque, do edital e do pedido (sem o envio ao Firestore) e baseline visual, antes de migrar o JS e o CSS"
release: R5
module: foods
type: testes
skill: tag-e2e-testing
agents: [tag-qa, tag-e2e-env, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-19, R5-FOODS-06]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, rede antes da migração) e seção 8.6 (onda 2, testes E2E)"
write_scope:
  - tests/e2e/specs/foods.spec.ts
  - tests/e2e/specs/foods-inventory-flows.spec.ts
  - tests/e2e/specs/__snapshots__/foods-*
  - tests/e2e/seed/generate-fixtures.mjs
  - tests/e2e/seed/fixtures.sql
  - tests/e2e/seed/ids.json
  - tests/e2e/seed/files/**
read_only:
  - tests/e2e/support/**
  - tests/e2e/specs/macete-flows.spec.ts
  - tests/e2e/specs/classroom-flows.spec.ts
  - tests/e2e/specs/reports.spec.ts
  - tests/e2e/specs/not-found.spec.ts
  - tests/e2e/README.md
  - docs/seed_usuarios_teste.md
  - app/modules/foods/**
  - app/src/Foods/**
  - tests/e2e/specs/foods-flows.spec.ts
  - app/modules/farmer/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/**
  - js/**
  - frontend/**
acceptance:
  - "cd tests/e2e && npx playwright test --project=smoke foods   (com URL, credenciais e aprovação): telas e fluxos verdes contra o JS e o CSS atuais"
  - "cd tests/e2e && npx playwright test --project=visual foods   (snapshots-base gerados com o código atual, duas execuções seguidas sem diferença)"
  - "cd tests/e2e && npm run typecheck"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-20 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-20: foods (testes E2E 2): fluxos do estoque, do edital e do pedido (sem o envio ao Firestore) e baseline visual, antes de migrar o JS e o CSS

## Contexto
Segunda metade da rede de testes (a primeira é o [R5-FOODS-19](R5-FOODS-19.md), do qual este depende pelo seed compartilhado). Cobre as telas que mais usam JS legado: **estoque** (`foodinventory/_form.php`, `resources/inventory/_initialization.js` 431 linhas e `functions.js` 351, 10 `?r=` literais, modais de lançamento, status e movimentações, `innerHTML` com `food.supplier`), **edital** (`foodnotice/_form.php`, `index.php`, `activateNotice.php`, com upload de PDF e `DataTable`) e **pedido** (`foodrequest/index.php` e `_form.php`, `resources/request/_initialization.js`, que também chama `farmer/default/getFoodNotice`).

**Integrações externas: o que o E2E não faz de propósito.**
- **Edital:** sem `FOODS_API_TOKEN_OUT` (a stack E2E o deixa vazio, `docker-compose.e2e.yml`) o controller **ignora** o envio ao br-nham (`nhamAuthorization()` devolve `null`), então criar e editar edital pela tela é seguro. A leitura do PDF (`getNoticePdfUrl`, `fetchPdfUrl`) **tenta** uma chamada HTTP ao Cloud Function: o teste **intercepta** a rota (`page.route`) e nunca depende do serviço real.
- **Pedido:** `foodrequest/create` chama o **Firestore** depois de gravar. Sem credencial a chamada falha, e com credencial toca um serviço real. O E2E cobre **a lista, os dados da tela e o formulário até o botão de enviar**, e **não** envia o pedido (ou envia interceptando a rota do POST com `page.route`, só para ver o payload montado). A cobertura do envio é o golden master do card 10.

Telas e pontos que dependem de JS e CSS: estoque (lista de lotes, ordenação por status, badge de validade, modal "Novo lançamento", modal de baixa, modal de status, modal de movimentações); edital (tabela de itens, upload do PDF, DataTable de `index`, ativar e inativar por clique em `#js-change-notice-status`); pedido (tabela de pedidos, escolha de edital, lista de itens e agricultores).

## Objetivo
As telas e os fluxos do estoque, do edital e do pedido têm teste Playwright e snapshot visual-base **contra o código atual**, sem tocar nenhum serviço externo.

## Passos
1. Seed: acrescente (sem mudar ids existentes) 3 lotes de estoque na escola do teste (um vencido, um a vencer, um sem validade), 2 editais (um `Ativo`, um `Inativo`) com itens, 2 agricultores e 1 pedido com item aceito. Um PDF pequeno em `tests/e2e/seed/files/` para o upload. `tests/e2e/seed/**` é compartilhado: **rebase antes do PR**.
2. Páginas em `foods.spec.ts`: `foodinventory/index`, `foodnotice/index`, `foodnotice/create`, `foodnotice/update`, `foodnotice/activateNotice`, `foodrequest/index`, cada uma com smoke e snapshot. Intercepte com `page.route` toda chamada que sairia do navegador para fora do servidor do teste.
3. `foods-inventory-flows.spec.ts`: lançar estoque (modal, fornecedor, validade, unidade) e ver o lote na lista; dar baixa parcial; mudar o status; abrir as movimentações e conferir entradas e saídas. **Inclua um lote com fornecedor `<b>x</b>`** e confira como a tela o mostra **hoje** (ponto da correção de XSS do card 23: o snapshot-base registra o comportamento atual e o card 23 o atualiza de forma aprovada).
4. Edital: criar com PDF e dois itens (token de saída vazio) e ver na lista; editar e salvar; ativar e inativar pela tela de ativação; o PDF (URL) interceptado. Pedido: abrir a lista com o pedido do seed e o formulário até o botão, sem enviar.
5. Gere os snapshots-base **com o código atual**, duas execuções seguidas sem diferença. Cada teste cria e apaga os próprios dados.

## Fora de escopo
- Cardápio, relatórios, almoço e alertas (card 19).
- Chamar o Firestore ou o br-nham reais em qualquer ponto.
- Qualquer mudança em `app/**`, `js/**` ou `frontend/**`.
- Enviar o pedido de verdade (golden master do card 10).

## Critérios de aceite
- [ ] Smoke e visual das 6 páginas verdes e estáveis (duas execuções seguidas).
- [ ] Os fluxos de lançar, dar baixa e mudar status do estoque, criar, editar, ativar e inativar edital, e listar e abrir o formulário de pedido passam contra o código atual, sem `pageerror` nem `console.error`.
- [ ] Nenhum teste aberto faz requisição de rede para fora da stack (conferido pelo log do `page.route`).
- [ ] O Handoff traz a matriz de resultado por teste e o que ficou bloqueado.

## Como verificar
```bash
cd tests/e2e
npx playwright test --project=smoke foods
npx playwright test --project=visual foods
npx playwright test --project=visual foods     # repetir: sem diferença
npm run typecheck
```
Peça URL, credenciais e aprovação antes de rodar (`.agents/rules/e2e-testing.md`); use a stack do `tag-e2e-env` com `FOODS_API_TOKEN_OUT`, `PWD_FIREBASE` e as `FIREBASE_*` **vazios**.

## Handoff
_Preenchido por quem executar._
