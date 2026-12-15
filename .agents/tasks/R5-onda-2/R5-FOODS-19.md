---
id: R5-FOODS-19
title: "foods (testes E2E 1): fluxos do cardápio, do almoço da semana, dos relatórios e dos alertas, e baseline visual, antes de migrar o JS e o CSS"
release: R5
module: foods
type: testes
skill: tag-e2e-testing
agents: [tag-qa, tag-e2e-env, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-06]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, rede antes da migração) e seção 8.6 (onda 2, testes E2E)"
write_scope:
  - tests/e2e/specs/foods.spec.ts
  - tests/e2e/specs/foods-flows.spec.ts
  - tests/e2e/specs/__snapshots__/foods-*
  - tests/e2e/seed/generate-fixtures.mjs
  - tests/e2e/seed/fixtures.sql
  - tests/e2e/seed/ids.json
  - tests/e2e/jqmigrate/jqmigrate.spec.ts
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
  - "php scripts/check-task-scope --branch=task/R5-FOODS-19 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-19: foods (testes E2E 1): fluxos do cardápio, do almoço da semana, dos relatórios e dos alertas, e baseline visual, antes de migrar o JS e o CSS

## Contexto
O `tests/e2e/specs/foods.spec.ts` de hoje tem **uma** página (`foods/foodmenu/index`, 154 bytes) e não há nenhum fluxo de escrita (o README do E2E diz o mesmo). A seção 7 do plano e a skill `tag-js-page-migration` (passo 2) mandam pôr a rede **antes** da migração do JS e do CSS. Este card cobre a metade "cardápio" do módulo; a metade "estoque, edital e pedido" é o [R5-FOODS-20](R5-FOODS-20.md), e os dois dividem o seed (`tests/e2e/seed/**`), por isso rodam em série.

Depende do SEC-6 (card 06): o E2E entra logado como um papel do mapa (o `foodmenu/create` e as outras telas respondem 403 para quem está fora dele), e só faz sentido depois que o controle de acesso do módulo estiver estável. **O E2E só roda com URL, credenciais e aprovação** (`.agents/rules/e2e-testing.md`); a stack é a descartável do `tag-e2e-env`, nunca a de desenvolvimento.

O que existe e serve de modelo: `macete-flows.spec.ts` e `classroom-flows.spec.ts` (fluxos pela tela, dados criados e apagados pelo próprio teste, `page.route` para o que o seed não alimenta, select2 com `selectOption(..., { force: true })`), `tests/e2e/support/define-pages.ts` e o seed (`generate-fixtures.mjs` ≈L190 já cria **um cardápio** de segunda a sexta com uma refeição e um componente, usado por `reports.spec.ts` e `not-found.spec.ts`).

Telas e pontos que dependem de JS e CSS:
- **Cardápio** (`foodmenu/_form.php`, `create.php`, `update.php`): acordeão de dias e refeições, select2 de alimentos, datepicker, abas, `include_saturday`. O JS (`menuComponents.js` 739 linhas, `_initialization.js`, `functions.js`) monta o formulário e envia por AJAX (POST `create`/`update` com `foodMenu[...]`, resposta 201/200).
- **Lista** (`foodmenu/index.php`, DataTable, `{update}{delete}{report}`), **almoço da semana** (`viewlunch.php`, com `mealsOfWeek/_initialization.js`), **alergias** (`studentAllergies.php`).
- **Relatórios** (`reports/FoodMenuReport.php` e `ShoppingListReport.php`, layout `reportsclean`, com `<style>`, `onclick="imprimirPagina()"` e script inline); `reports.spec.ts` já tem um smoke de cada.
- **Alertas** (`foodalert/index.php` e `_form.php`).

**O que fica de fora do E2E, de propósito:** o envio a serviços externos. O edital sem `FOODS_API_TOKEN_OUT` não chama o br-nham (o código ignora o envio), mas a criação de **pedido** chama o Firestore (card 20 explica); aqui não há integração externa.

## Objetivo
As telas e os fluxos de escrita do cardápio, do almoço da semana, dos relatórios e dos alertas têm teste Playwright e snapshot visual-base **contra o código atual**.

## Passos
1. Seed: acrescente em `generate-fixtures.mjs` (e regere `fixtures.sql` e `ids.json` com o procedimento do README do E2E) o que falta: públicos-alvo, etapas, tipos de refeição, medidas, 3 alimentos canônicos, 1 turma com matrículas ativas por turno, 1 aluno com alergia (uma do tipo `OTHER`) e 1 grupo de alerta. **Não mude os ids já usados** pelos outros specs (`reports.spec.ts`, `not-found.spec.ts`, `jqmigrate.spec.ts`). `tests/e2e/seed/**` é compartilhado: **rebase antes do PR**.
2. `foods.spec.ts`: acrescente as páginas (`definePages`) `foodmenu/create`, `foodmenu/update` (com o id do seed), `foodmenu/viewlunch`, `foodmenu/studentAllergies`, `foodalert/index` e `foodalert/create`, cada uma com smoke de erros de JS e snapshot visual.
3. `foods-flows.spec.ts`: criar cardápio pela tela (datas, público-alvo, etapa, uma refeição, um componente, um ingrediente) e ver a resposta 201 e a linha na lista; editar o mesmo cardápio e salvar (200); excluir pela lista (o clique do `CButtonColumn` faz POST: confirme o `X-CSRF-Token`); criar e excluir um grupo de alerta; abrir o relatório do cardápio e a lista de compras (conteúdo e botão de impressão presentes). Cada teste cria e apaga os próprios dados.
4. Valide o **acesso** pela tela: logado como `teste_guardian` (fora do mapa) as páginas do módulo mostram a página 403 (não o conteúdo) e como `teste_nutritionist` abrem.
5. Gere os snapshots-base **com o código atual**, duas execuções seguidas sem diferença; commite só `foods-*`. `jqmigrate.spec.ts` já cobre `foodmenu/index`: acrescente as páginas novas se o padrão do arquivo pedir.

## Fora de escopo
- Estoque, edital e pedido (card 20).
- Qualquer mudança em `app/**`, `js/**` ou `frontend/**`.
- Correção de bug que o teste revelar (abra issue; marque o teste `fixme` com a referência).
- Rodar a stack ou os testes sem a aprovação da pessoa (URL, credenciais e plano).

## Critérios de aceite
- [ ] Smoke e visual das 6 páginas novas verdes e estáveis (duas execuções seguidas).
- [ ] Fluxos de criar, editar e excluir cardápio e de criar e excluir alerta passam contra o código atual, sem `pageerror` nem `console.error`.
- [ ] O seed novo não altera nenhum snapshot de outro módulo (`git status --short tests/e2e/specs/__snapshots__` mostra só `foods-*`).
- [ ] O Handoff traz a matriz de resultado por teste e o que ficou bloqueado.

## Como verificar
```bash
cd tests/e2e
npx playwright test --project=smoke foods
npx playwright test --project=visual foods
npx playwright test --project=visual foods     # repetir: sem diferença
npm run typecheck
git status --short specs/__snapshots__         # esperado: só foods-*
```
Antes de rodar, peça a URL, as credenciais e a aprovação do plano de teste; a stack é a do `tag-e2e-env` (descartável).

## Handoff
_Preenchido por quem executar._
