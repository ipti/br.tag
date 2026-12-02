---
id: R3-API-06
title: "Foods: remover endpoints públicos legados do br-nham (updateAcceptedFoods/updateReceivedFoods) e Bearer fixo"
release: R3
module: foods
type: api
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R3-API-05]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B4, piloto M2M) e R3-API-05 Passo 7"
write_scope:
  - app/modules/foods/controllers/FoodrequestController.php
  - app/modules/foods/FoodsRoutes.php
  - app/config/public-routes/foods.php
  - app/config/csrf-exempt.php
  - docker-compose.yml
  - app/modules/api/openapi/v1.yaml
  - tests/Api/Foods/**
  - tests/Integration/Foods/GoldenMaster/**
  - tests/Integration/Shared/CsrfValidationTest.php
  - tests/_data/foods/golden/**
read_only:
  - app/modules/api/controllers/v1/FoodrequestsController.php
  - app/src/Foods/**
  - app/modules/foods/controllers/FoodnoticeController.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - app/models/**
  - .github/workflows/**
acceptance:
  - "npm run api:lint"
  - "composer test:api -- --filter Foods"
  - "composer test:unit -- --filter Foods"
  - "composer test:integration -- --filter \"CsrfValidationTest|AccessPolicyCoverageTest|ApiConfigTest\""
  - "composer analyse"
---

# R3-API-06: Foods: remover endpoints públicos legados do br-nham (`updateAcceptedFoods`/`updateReceivedFoods`) e Bearer fixo

## Contexto
O card `R3-API-05` entregou os endpoints M2M `POST /api/v1/food-requests/{id}/accepted-items` e `POST /api/v1/food-requests/{id}/received-items` com JWT (`client_credentials`), escopo `foods.requests:write`, restrição por `allowed_schools` e paridade de banco comprovada contra o fluxo legado.

Em `2026-12-02`, o responsável confirmou que não há usuários ativos consumindo as duas actions públicas legadas (`foods/foodrequest/updateAcceptedFoods` e `foods/foodrequest/updateReceivedFoods`), autorizando o desligamento imediato (Passos 6–7 de `R3-API-05`).

**Atenção:** `FOODS_API_TOKEN_OUT` permanece inalterado, pois `FoodnoticeController` ainda envia editais de saída para a Cloud Function do br-nham.

## Objetivo
Eliminar a superfície pública legada autenticada por Bearer fixo (`FOODS_API_TOKEN_IN`): apagar as duas actions e seus auxiliares privados do `FoodrequestController`, esvaziar as exceções de `app/config/public-routes/foods.php` e `app/config/csrf-exempt.php`, remover `FOODS_API_TOKEN_IN` de `docker-compose.yml` e retirar os testes acoplados exclusivamente às actions removidas, mantendo a cobertura completa via `tests/Api/Foods/FoodRequestsContractTest.php` e `FoodsStateReader`.

## Passos
1. Remover `actionUpdateAcceptedFoods`, `actionUpdateReceivedFoods`, os auxiliares privados exclusivos do fluxo legado (`requireNhamToken`, `respondNham`, `discardStrayOutput`, `respondNhamSuccess`, `nhamContext`, `renderNhamError`), os `use` não utilizados e as entradas em `accessRules()` de `app/modules/foods/controllers/FoodrequestController.php`.
2. Remover as constantes `FOODREQUEST_UPDATEACCEPTEDFOODS` e `FOODREQUEST_UPDATERECEIVEDFOODS` de `app/modules/foods/FoodsRoutes.php`.
3. Esvaziar as rotas em `app/config/public-routes/foods.php` e `app/config/csrf-exempt.php` (mantendo o comentário explicativo sobre o desligamento no `R3-API-06`).
4. Remover `FOODS_API_TOKEN_IN` de `docker-compose.yml` (preservando `FOODS_API_TOKEN_OUT`).
5. Retirar os testes exclusivos das actions legadas (`tests/Integration/Foods/GoldenMaster/FoodsGoldenMasterTest.php`, `FoodsKnownBugsTest.php`, `FoodsHttpServer.php`, `README.md`, `tests/_data/foods/golden/*.json` e `tests/Api/Foods/FoodRequestsParityTest.php`), desacoplando `tests/Api/Foods/FoodRequestsContractTest.php` de `FoodsHttpServer::connectPdo()` e mantendo `FoodsStateReader` para validar o estado persistido nas tabelas de `foods` após as chamadas à API v1.
6. Atualizar `tests/Integration/Shared/CsrfValidationTest.php` para confirmar que `app/config/csrf-exempt.php` não isenta mais as rotas legadas removidas e verificar `AccessPolicyCoverageTest`.
7. Validar `npm run api:lint`, `php-cs-fixer`, `phpstan`, `phpunit` (Unit, Api, Integration) e `scripts/check-task-scope --validate-cards`.

## Fora de escopo
- Remover `FOODS_API_TOKEN_OUT` ou alterar `FoodnoticeController`.
- Alterar regras de negócio em `app/src/Foods/` ou o contrato da API v1 em `FoodrequestsController`.

## Critérios de aceite
- [ ] `FoodrequestController` não expõe mais `updateAcceptedFoods`/`updateReceivedFoods` nem lê `FOODS_API_TOKEN_IN`.
- [ ] `app/config/public-routes/foods.php` e `app/config/csrf-exempt.php` retornam `[]` e `CsrfValidationTest` + `AccessPolicyCoverageTest` passam.
- [ ] `FOODS_API_TOKEN_IN` removido de `docker-compose.yml` (`FOODS_API_TOKEN_OUT` preservado).
- [ ] `FoodRequestsContractTest` valida contrato OpenAPI + estado no banco (`FoodsStateReader`) sem depender de `FoodsHttpServer`.
- [ ] Gates (`api:lint`, `php-cs-fixer`, `phpstan`, `Unit`, `Api`, `Integration`) verdes.

## Como verificar
```bash
npm run api:lint && composer test:api -- --filter Foods && composer test:unit -- --filter Foods && composer analyse
docker exec tag-app ./vendor/bin/phpunit --testsuite Integration --filter "CsrfValidationTest|AccessPolicyCoverageTest|ApiConfigTest"
```

## Handoff
_Preenchido por quem executar._
