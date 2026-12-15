---
id: R5-FOODS-11
title: "foods (GM-5): golden master do estoque e dos alertas de validade (lançar, dar baixa, status, movimentações, grupos de alerta)"
release: R5
module: foods
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-07, R5-FOODS-06]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Foods/GoldenMaster/FoodInventoryGoldenMasterTest.php
  - tests/Integration/Foods/GoldenMaster/FoodAlertGoldenMasterTest.php
  - tests/Integration/Foods/GoldenMaster/LegacyFoodInventoryRunner.php
  - tests/Integration/Foods/GoldenMaster/LegacyFoodAlertRunner.php
  - tests/Support/Builders/FoodsInventoryDatasetBuilder.php
  - tests/_data/foods-golden-master/inventory/**
  - tests/_data/foods-golden-master/alert/**
  - tests/_data/foods-golden-master/inventory.accepted-divergences.json
  - tests/_data/foods-golden-master/alert.accepted-divergences.json
read_only:
  - app/modules/foods/**
  - app/src/Foods/**
  - tests/Integration/Foods/GoldenMaster/FoodsStateReader.php
  - tests/Support/Builders/FoodsGoldenMasterDataset.php
  - tests/Support/Builders/FoodsGoldenMasterDatasetBuilder.php
  - tests/_data/schema.sql
  - app/models/**
  - tests/Integration/Foods/GoldenMaster/FoodsMenuGoldenMasterTestCase.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer test:integration -- --filter \"FoodInventoryGoldenMaster|FoodAlertGoldenMaster\" (duas vezes seguidas, mesmo resultado)"
  - "git status --short tests/_data/foods-golden-master   (vazio depois de rodar)"
  - "git diff --stat -- app   (vazio)"
  - "composer lint"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-11 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-11: foods (GM-5): golden master do estoque e dos alertas de validade (lançar, dar baixa, status, movimentações, grupos de alerta)

## Contexto
Caracteriza o estoque (`FoodinventoryController`) e os alertas de validade (`FoodalertController`) **depois** dos SEC-5 e SEC-6 (cards 05 e 06: escola da sessão e papéis). São os dois fluxos com regra de **quantidade** do módulo.

Estoque (`app/modules/foods/controllers/FoodinventoryController.php`):
- **`saveStock`** (≈L89–142): para cada item de `foodsOnStock` cria **sempre um lote novo** (nunca soma), com a escola da sessão, `expiration_date` convertida por `strtotime(str_replace('/', '-', ...))` e `supplier` opcional; cria também o `FoodInventoryReceived`. Transacional; erro de validação responde 400 com `error` e desfaz tudo.
- **`saveStockSpent`** (≈L162–183): subtrai `amount` do lote, **grava sempre `status = 'Emfalta'`** (≈L170, mesmo que sobre saldo), salva e cria `FoodInventorySpent`. Aceita valor negativo e maior que o saldo.
- **`updateFoodInventoryStatus`** (≈L265), **`saveStockReceived`** (≈L149) e **`deleteStockSpent`** (≈L185, apaga todas as saídas do lote): se o card R5-FOODS-18 removê-las (pergunta 3), os cenários saem junto; caracterize-as mesmo assim, porque a decisão é posterior.
- **Leituras:** `getFoodInventory` (≈L227–263, dias até o vencimento e `isNearExpiration`, usando o prazo do **grupo do alimento**, ou o padrão da escola, ou nenhum), `getStockMovement` (≈L197–225, entradas e saídas do alimento **na escola da sessão**), `getFoodAlias` (≈L70–87).

Alertas (`app/modules/foods/controllers/FoodalertController.php` e `models/FoodExpirationAlertGroup.php`, `FoodExpirationAlertSchoolConfig.php`): criar, editar e excluir grupo (nome, dias, alimentos por `assignFoods` ≈L164–200, que **tira o alimento de outro grupo da mesma escola**), `saveDefaultDays` (`default_days` mínimo 1, `save(false)`), `getFoodAlertDaysMap` e `getDefaultAlertDays` (models).

Atenção ao tempo: `getFoodInventory` usa `date('Y-m-d')` e `strtotime`: o teste **fixa a data** (cenários com vencimento em datas absolutas relativas a um "hoje" injetado no runner) para os snapshots não envelhecerem.

Dataset: 2 escolas, 3 alimentos canônicos (com alias), 4 lotes (um vencido, um a vencer, um sem validade, um zerado), 2 grupos de alerta e `default_days` na escola 1.

Padrão: skill `tag-golden-master`. As actions legadas não são chamáveis em teste (`render`, `redirect`, `echo`, `Yii::app()->end()`), então cada golden master usa um **runner** que copia, literal e comentado, a orquestração da action (como o `LegacyCreateClassroomRunner` do classroom e o `LegacyGradesRunner` do R2-GRADES-01), com a aplicação Yii mínima (`db` compartilhada, `user` com `school` e `year`), dataset anonimizado mínimo e **snapshot JSON** em `tests/_data/foods-golden-master/<fluxo>/`. Regravar snapshot só com `GM_UPDATE=1` e aprovação humana registrada no Handoff. **Bugs preservados** (o que parece defeito) vão para `tests/_data/foods-golden-master/<fluxo>.accepted-divergences.json`, nunca para o snapshot, cada um com a issue sugerida. O R3-FOODS-01 usou servidor HTTP embutido porque as actions eram públicas por Bearer; agora as actions exigem sessão, então o runner é o caminho (a base de dados e o `FoodsStateReader` do R3 são reaproveitados, somente leitura).

## Objetivo
Lançar, dar baixa, mudar status, listar movimentações e configurar alertas têm snapshot, com a data fixada.

## Passos
1. Crie `FoodsInventoryDatasetBuilder` (novo), `LegacyFoodInventoryRunner` e `LegacyFoodAlertRunner` (copiam a orquestração das actions, sem `echo`, `redirect` nem `render`). Reaproveite o caso de teste do card 07.
2. Estoque, escrita: `saveStock` com 1 e 3 itens, com e sem validade, data inválida, fornecedor ausente, item que falha a validação (rollback do lote inteiro); `saveStockSpent` parcial, total, maior que o saldo, valor negativo; `updateFoodInventoryStatus` com status válido e livre; `saveStockReceived` e `deleteStockSpent`.
3. Estoque, leitura: `getFoodInventory` com alerta por grupo, por padrão da escola e sem alerta; `getStockMovement` com entradas e saídas, **escola 1 não enxerga a escola 2**; `getFoodAlias`.
4. Alertas: criar e editar grupo com 0, 1 e 3 alimentos; alimento que já estava em outro grupo da escola passa para o novo; excluir; `saveDefaultDays` com 0 (erro), 7 e escola sem configuração; grupo de outra escola (404).
5. Registre em `inventory.accepted-divergences.json` e `alert.accepted-divergences.json`, com issue sugerida: `Emfalta` fixo, saldo negativo e maior que o estoque, `status` livre, `strtotime` inválido (`1970-01-01`), `FoodInventoryReceived` sem checagem de `save()` em `saveStockReceived`, `save(false)` do `default_days`.

## Fora de escopo
- Corrigir qualquer regra de saldo ou de status.
- Services de estoque e de alerta (R5-FOODS-18).
- JS do estoque (R5-FOODS-23) e o visual (cards 20 e 29).

## Critérios de aceite
- [ ] Há snapshot de cada action de escrita e de leitura do estoque e dos alertas, com `app/**` intocado e a data fixada (nenhum snapshot depende do dia da execução).
- [ ] O cenário de duas escolas prova o isolamento de `getFoodInventory` e `getStockMovement`.
- [ ] `inventory` e `alert` `.accepted-divergences.json` registram os defeitos preservados, com a issue sugerida.

## Como verificar
```bash
composer test:integration -- --filter "FoodInventoryGoldenMaster|FoodAlertGoldenMaster"
composer test:integration -- --filter "FoodInventoryGoldenMaster|FoodAlertGoldenMaster"   # repetir
git status --short tests/_data/foods-golden-master      # vazio
git diff --stat -- app                                  # vazio
```

## Handoff
_Preenchido por quem executar._
