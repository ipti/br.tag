---
id: R5-FOODS-17
title: "foods (SVC-6): CreateFoodRequestService (pedido de alimentos aos agricultores) e as consultas da tela, com o Firestore pela porta"
release: R5
module: foods
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-16, R5-FOODS-13, R5-FOODS-10]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3 e B4, services e porta do Firestore) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/Foods/Domain/FoodRequestDraft/**
  - app/src/Foods/Application/FoodRequestDraft/**
  - app/src/Foods/Infrastructure/Yii/FoodRequestDraft/**
  - app/modules/foods/controllers/FoodrequestController.php
  - app/modules/foods/usecases/CreateFoodRequest.php
  - app/modules/foods/views/foodrequest/view.php
  - app/modules/foods/views/foodrequest/_view.php
  - app/modules/foods/FoodsRoutes.php
  - frontend/routes/foods.js
  - phpstan/baseline/foods.neon
  - tests/Unit/Foods/FoodRequestDraft/**
  - tests/Integration/Foods/ServiceParity/FoodRequestParityTest.php
  - tests/Integration/Foods/Security/FoodsAccessRulesTest.php
  - tests/_data/foods-golden-master/request.accepted-divergences.json
read_only:
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Shared/Auth/UserContext.php
  - app/src/Shared/Auth/SchoolScope.php
  - app/src/Shared/Exception/**
  - app/src/Foods/Application/RegisterAcceptedItemService.php
  - app/src/Foods/Infrastructure/Yii/FoodsModels.php
  - app/models/**
  - tests/Integration/Foods/GoldenMaster/**
  - tests/_data/foods-golden-master/request/**
  - app/src/Foods/Application/Port/**
  - app/src/Foods/Application/RegisterAcceptedItemService.php
  - app/modules/foods/views/foodrequest/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer lint && composer analyse   (app/src/Foods no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Foods && composer test:integration -- --filter \"FoodRequestGoldenMaster|FoodRequestParity|FoodsAccessRules\""
  - "cobertura >= 80% em app/src/Foods/{Domain,Application}/FoodRequestDraft (pcov)"
  - "wc -l app/modules/foods/controllers/FoodrequestController.php   (abaixo de 200 linhas)"
  - "php scripts/inventory-actions.php --module=foods   (nenhuma action de FoodrequestController com superglobal ou SQL cru)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-17 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-17: foods (SVC-6): CreateFoodRequestService (pedido de alimentos aos agricultores) e as consultas da tela, com o Firestore pela porta

## Contexto
O que sobrou no `FoodrequestController` depois do R3 (449 linhas; 11 actions): a **criação do pedido** (`actionCreate` ≈L326–375 e os três `saveRequest*` ≈L119–164, gravação local sem transação seguida da chamada ao Firestore) e as **consultas da tela** (`getFoodRequest` ≈L166–205 com cinco métodos de montagem ≈L207–324, `getFoodNoticeItems`, `getFoodAlias`). Os services de itens aceitos e recebidos já estão em `app/src/Foods` (R3-FOODS-02, `RegisterAcceptedItemService`/`RegisterReceivedItemService`, e a API do R3-API-05): **não os toque**.

Alvo: `Domain\FoodRequestDraft\FoodRequestDraft` (título, edital, escolas, agricultores, itens; regras de validação que o card 02 já exige no controller passam para cá) e `FoodRequestItemDraft`; `Application\FoodRequestDraft\CreateFoodRequestService` (grava o pedido e publica no Firestore pela porta `FarmerAppGateway` do card 13), `ListFoodRequestsService` (a mesma estrutura de `getFoodRequest`, com **uma consulta por relação em vez de uma por pedido**, ver abaixo), `ListNoticeItemsService`, `ListCanonicalFoodsService`; repositórios Yii que importam só os models usados por `FoodsModels::load()`.

**Pontos que o golden master do card 10 registrou como divergência aceita (preservar sem decisão):** gravação local sem transação com silêncio quando um `save()` falha, Firestore chamado só depois da gravação local (um pedido sem `reference_id` se o Firestore falhar), e `getFoodRequest` com uma consulta por pedido e por relação (N+1: 5 consultas × N pedidos). O N+1 **é** otimizável sem mudar o resultado (carregar por `IN (ids)`): é a única mudança permitida aqui, com teste de paridade provando a mesma saída.

**Decisão pendente (pergunta 6):** gravar o pedido local numa transação e compensar se o Firestore falhar (apagar o pedido local ou marcá-lo como não publicado). Sem decisão, preserve. A decisão aprovada muda o snapshot do card 10 em commit dedicado.

Se a pergunta 3 aprovar a remoção das actions mortas, apague aqui `update`, `delete`, `admin`, `getFarmerRegister` e `getFoodNotice` (as quatro últimas e `update` não têm view nem chamador; `view` fica se a tela `view.php` ainda for usada, senão sai com `_view.php`) e regere as rotas.

Anel `app/src` (seção 3 do plano): `Domain` sem Yii, `$_POST`, `$_GET`, `Yii::app()` nem SQL; `Application` com `handle(Input, UserContext): Result` e as exceções de `Tag\Shared\Exception\*`; `Infrastructure/Yii` com os repositórios (nenhum ActiveRecord sai dessa camada, como no R3-FOODS-02) e `FoodsModels::load()` para os models do módulo. Novas pastas por assunto (`Menu`, `Notice`, `Request`, `Inventory`, `Alert`, `Port`) dentro de `app/src/Foods/{Domain,Application,Infrastructure}/`, para os cards da cadeia SVC não cruzarem `write_scope` (o R3-FOODS-04, ainda `rascunho`, edita as pastas planas `Application/` e `Infrastructure/Yii/`: se ele mergear no meio, **rebase antes do PR**).

## Objetivo
O pedido de alimentos tem regra testada em `app/src/Foods`, o Firestore entra pela porta, e o `FoodrequestController` fica com entrada, service e resposta.

## Passos
1. Leia o golden master do card 10 e as divergências aceitas; registre no Handoff o que é preservado e a decisão da pergunta 6.
2. Domain `FoodRequestDraft` com testes unitários (validação de itens, escolas e agricultores obrigatórios, quantidade positiva, unidade do ENUM `MeasurementUnit`).
3. `CreateFoodRequestService` com repositório Yii e o `InMemoryFarmerAppGateway` do card 13 nos testes; **o service nunca instancia o Firestore real**.
4. `ListFoodRequestsService` com carga por `IN (ids)` e teste de paridade com o JSON do runner legado (mesmas chaves, mesma ordem por data decrescente).
5. Reescreva `create`, `getFoodRequest`, `getFoodNoticeItems` e `getFoodAlias` como entrada → service → resposta; `CreateFoodRequest` (usecase) vira fachada da porta (o `farmer` não o usa, conferir).
6. Teste de **paridade** em `tests/Integration/Foods/ServiceParity/`: roda o `Legacy...Runner` do golden master e o service novo sobre o mesmo dataset e compara estado e resposta; as divergências aceitas do golden master (`tests/_data/foods-golden-master/*.accepted-divergences.json`) são exatamente as únicas diferenças permitidas, e cada uma é decidida no card (preservar sem decisão).
7. Com a pergunta 3 aprovada, remova as actions e views mortas; regere as rotas, atualize o `FoodsAccessRulesTest` e `phpstan/baseline/foods.neon`. **Passo humano:** a pessoa responsável cria um pedido real num ambiente de desenvolvimento com as variáveis do card 01 e confirma que ele aparece no app do agricultor; só então o card vai a `concluido`.

## Fora de escopo
- Itens aceitos e recebidos e a API M2M (R3).
- O índice único do aceite (R3-FOODS-04, migration, rascunho).
- Mudar o cadastro de agricultores (R6-FARMER) ou os documentos do Firestore.
- JS e CSS da tela de pedidos (cards 25 e 28).

## Critérios de aceite
- [ ] `actionCreate` e as consultas têm no máximo 25 linhas cada; o controller tem menos de 200 linhas e nenhum `CDbCriteria`.
- [ ] O golden master do card 10 segue verde **sem regravar snapshot** (ou regravado só em commit que cita a decisão da pergunta 6).
- [ ] Nenhum teste instancia o `FireBaseService` real nem abre rede.
- [ ] PHPStan nível máximo sem baseline em `app/src/Foods`; cobertura >= 80% nas pastas `FoodRequestDraft`.
- [ ] Confirmação humana do pedido real em ambiente de desenvolvimento registrada no Handoff.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Foods
composer test:integration -- --filter "FoodRequestGoldenMaster|FoodRequestParity|FoodsAccessRules"
git status --short tests/_data/foods-golden-master        # esperado: vazio
wc -l app/modules/foods/controllers/FoodrequestController.php
```

## Handoff
_Preenchido por quem executar._
