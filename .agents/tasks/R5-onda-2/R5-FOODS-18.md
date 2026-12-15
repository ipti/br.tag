---
id: R5-FOODS-18
title: "foods (SVC-7): serviços de estoque e de alertas de validade em app/src/Foods, com a escola da sessão no Domain"
release: R5
module: foods
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-17, R5-FOODS-11]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3 e B4, services e porta do Firestore) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/Foods/Domain/Inventory/**
  - app/src/Foods/Domain/Alert/**
  - app/src/Foods/Application/Inventory/**
  - app/src/Foods/Application/Alert/**
  - app/src/Foods/Infrastructure/Yii/Inventory/**
  - app/src/Foods/Infrastructure/Yii/Alert/**
  - app/modules/foods/controllers/FoodinventoryController.php
  - app/modules/foods/controllers/FoodalertController.php
  - app/modules/foods/views/foodinventory/admin.php
  - app/modules/foods/views/foodinventory/_search.php
  - app/modules/foods/views/foodinventory/_view.php
  - app/modules/foods/views/foodinventory/view.php
  - app/modules/foods/views/foodinventory/update.php
  - app/modules/foods/FoodsRoutes.php
  - frontend/routes/foods.js
  - phpstan/baseline/foods.neon
  - metrics/baseline/foods.json
  - tests/Unit/Foods/Inventory/**
  - tests/Unit/Foods/Alert/**
  - tests/Integration/Foods/ServiceParity/FoodInventoryParityTest.php
  - tests/Integration/Foods/ServiceParity/FoodAlertParityTest.php
  - tests/Integration/Foods/Security/FoodsAccessRulesTest.php
  - tests/_data/foods-golden-master/inventory.accepted-divergences.json
  - tests/_data/foods-golden-master/alert.accepted-divergences.json
read_only:
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Shared/Auth/UserContext.php
  - app/src/Shared/Auth/SchoolScope.php
  - app/src/Shared/Exception/**
  - app/src/Foods/Application/RegisterAcceptedItemService.php
  - app/src/Foods/Infrastructure/Yii/FoodsModels.php
  - app/models/**
  - tests/Integration/Foods/GoldenMaster/**
  - tests/_data/foods-golden-master/inventory/**
  - tests/_data/foods-golden-master/alert/**
  - app/modules/foods/models/FoodExpirationAlert*.php
  - app/modules/foods/models/FoodInventory*.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer lint && composer analyse   (app/src/Foods no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Foods && composer test:integration -- --filter \"FoodInventoryGoldenMaster|FoodAlertGoldenMaster|FoodInventoryParity|FoodAlertParity|FoodsAccessRules\""
  - "cobertura >= 80% em app/src/Foods/{Domain,Application}/{Inventory,Alert} (pcov)"
  - "git grep -n \"createCommand\\|CDbCriteria\" -- app/modules/foods/controllers   (sem resultados)"
  - "php scripts/inventory-actions.php --module=foods   (actionsWithRawSql 0 e actionsWithDynamicSql 0 no módulo todo)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-18 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-18: foods (SVC-7): serviços de estoque e de alertas de validade em app/src/Foods, com a escola da sessão no Domain

## Contexto
Último card SVC: o estoque (`FoodinventoryController`, 403 linhas) e os alertas de validade (`FoodalertController`, 240 linhas, com `createCommand()->delete/insert` no `assignFoods` ≈L164–200). Já têm golden master (card 11) e a escola da sessão conferida no controller (card 05). Alvo:
- **Estoque:** `Domain\Inventory\StockEntry`, `StockBalance` e `StockStatus` (`Disponivel`, `Acabando`, `Emfalta`), `Domain\Inventory\InventorySchoolPolicy` (o lote precisa ser da escola do usuário; o `loadStockOfSession` do card 05 vira regra de domínio testada); `Application\Inventory\SaveStockService` (lote novo por item, transacional, com o `FoodInventoryReceived`), `SpendStockService`, `ChangeStockStatusService`, `ListSchoolStockService` (com `daysUntilExpiration` e `isNearExpiration`, **com o "hoje" vindo de um `Clock`**), `ListStockMovementsService`; repositório Yii.
- **Alertas:** `Domain\Alert\AlertGroup` e `ExpirationAlertPolicy` (prazo do grupo → prazo padrão da escola → nenhum), `Application\Alert\SaveAlertGroupService` (incluindo a reatribuição de alimentos entre grupos da mesma escola), `DeleteAlertGroupService`, `SaveDefaultAlertDaysService`; repositório com a regra de um alimento em um grupo só por escola.
- **Preservar** (decisão pendente, pergunta 8, e divergência aceita do card 11): `saveStockSpent` grava sempre `Emfalta`, aceita saldo negativo e maior que o estoque; `status` livre; `strtotime` inválido vira `1970-01-01`. A correção, se aprovada, muda o snapshot em commit dedicado que cita a decisão.
- **Actions e views sem chamador** (gii): `view`, `create`, `update`, `delete`, `admin`, `saveStockReceived`, `deleteStockSpent` e as views `admin.php`, `_search.php`, `_view.php`, `view.php`, `update.php` (a `admin.php` ainda tem `registerScript` e `style=` na baseline). **Com a pergunta 3 aprovada**, apague as actions e as views e regere as rotas; sem ela, ficam negadas (card 05) e o Handoff lista o resíduo para os cards de JS e CSS. `getIsNutritionist` fica (o JS o usa).

Anel `app/src` (seção 3 do plano): `Domain` sem Yii, `$_POST`, `$_GET`, `Yii::app()` nem SQL; `Application` com `handle(Input, UserContext): Result` e as exceções de `Tag\Shared\Exception\*`; `Infrastructure/Yii` com os repositórios (nenhum ActiveRecord sai dessa camada, como no R3-FOODS-02) e `FoodsModels::load()` para os models do módulo. Novas pastas por assunto (`Menu`, `Notice`, `Request`, `Inventory`, `Alert`, `Port`) dentro de `app/src/Foods/{Domain,Application,Infrastructure}/`, para os cards da cadeia SVC não cruzarem `write_scope` (o R3-FOODS-04, ainda `rascunho`, edita as pastas planas `Application/` e `Infrastructure/Yii/`: se ele mergear no meio, **rebase antes do PR**).

## Objetivo
Estoque e alertas têm regra testada em `app/src/Foods`, a escola da sessão é regra de domínio, e os controllers ficam sem consulta nem SQL.

## Passos
1. Leia os golden masters do card 11 e as divergências aceitas; registre no Handoff o que é preservado.
2. Domain com testes unitários (política de escola; status; alerta com prazo por grupo, padrão e ausente, com `Clock` fixo).
3. Services e repositórios Yii; as actions passam a ser entrada → service → resposta com os mesmos formatos JSON (`getFoodInventory`, `getStockMovement`) e as mesmas mensagens de erro (400 com `error`).
4. `assignFoods` e os dois `createCommand` do alerta passam a repositório (continuam com bind).
5. Teste de **paridade** em `tests/Integration/Foods/ServiceParity/`: roda o `Legacy...Runner` do golden master e o service novo sobre o mesmo dataset e compara estado e resposta; as divergências aceitas do golden master (`tests/_data/foods-golden-master/*.accepted-divergences.json`) são exatamente as únicas diferenças permitidas, e cada uma é decidida no card (preservar sem decisão).
6. Com a pergunta 3 aprovada, remova as actions e views sem chamador; senão, registre a lista. `phpstan/baseline/foods.neon` e `metrics/baseline/foods.json`: só remoções (**`metrics/baseline/foods.json` é compartilhado com os cards de JS e CSS: rebase antes do PR**).

## Fora de escopo
- Corrigir saldo negativo, `Emfalta` fixo e data inválida sem decisão.
- Nutricionista somente leitura no servidor (pergunta 9).
- JS do estoque (card 23) e CSS (card 29).
- Migrations: nenhuma tabela muda neste card.

## Critérios de aceite
- [ ] `FoodinventoryController` e `FoodalertController` sem `createCommand`, `CDbCriteria` nem model de negócio; actions de escrita com no máximo 25 linhas.
- [ ] Os golden masters do card 11 seguem verdes **sem regravar snapshot** e a paridade prova serviço = runner legado.
- [ ] `php scripts/inventory-actions.php --module=foods` dá `actionsWithRawSql` 0 e `actionsWithDynamicSql` 0 no módulo todo.
- [ ] PHPStan nível máximo sem baseline em `app/src/Foods` (a baseline `phpstan/baseline/foods.neon` só guarda o que é de model com dono ou do que os cards de JS e CSS ainda não tocam); cobertura >= 80% em `Inventory` e `Alert`.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Foods
composer test:integration -- --filter "FoodInventoryGoldenMaster|FoodAlertGoldenMaster|FoodInventoryParity|FoodAlertParity|FoodsAccessRules"
git status --short tests/_data/foods-golden-master        # esperado: vazio
php scripts/inventory-actions.php --module=foods          # esperado: actionsWithRawSql 0
```

## Handoff
_Preenchido por quem executar._
