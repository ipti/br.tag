---
id: R3-API-06
title: "Foods: remover endpoints públicos legados do br-nham (updateAcceptedFoods/updateReceivedFoods) e Bearer fixo"
release: R3
module: foods
type: api
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R3-API-05]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B4, piloto M2M) e R3-API-05 Passo 7"
write_scope:
  - app/modules/foods/controllers/FoodrequestController.php
  - app/modules/foods/FoodsRoutes.php
  - frontend/routes/foods.js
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
- [x] `FoodrequestController` não expõe mais `updateAcceptedFoods`/`updateReceivedFoods` nem lê `FOODS_API_TOKEN_IN`.
- [x] `app/config/public-routes/foods.php` e `app/config/csrf-exempt.php` retornam `[]` e `CsrfValidationTest` + `AccessPolicyCoverageTest` passam.
- [x] `FOODS_API_TOKEN_IN` removido de `docker-compose.yml` (`FOODS_API_TOKEN_OUT` preservado).
- [x] `FoodRequestsContractTest` valida contrato OpenAPI + estado no banco (`FoodsStateReader`) sem depender de `FoodsHttpServer`.
- [x] Gates (`api:lint`, `php-cs-fixer`, `phpstan`, `Unit`, `Api`, `Integration`) verdes.

## Como verificar
```bash
npm run api:lint && composer test:api -- --filter Foods && composer test:unit -- --filter Foods && composer analyse
docker exec tag-app ./vendor/bin/phpunit --testsuite Integration --filter "CsrfValidationTest|AccessPolicyCoverageTest|ApiConfigTest"
```

## Handoff

### Feito
- **`app/modules/foods/controllers/FoodrequestController.php`:** removidas `actionUpdateAcceptedFoods`, `actionUpdateReceivedFoods`, as entradas correspondentes em `accessRules()`, os 6 métodos privados exclusivos do fluxo legado (`requireNhamToken`, `respondNham`, `discardStrayOutput`, `respondNhamSuccess`, `nhamContext`, `renderNhamError`) e os `use` não utilizados.
- **`app/modules/foods/FoodsRoutes.php` e `frontend/routes/foods.js`:** removidas as constantes/exports `FOODREQUEST_UPDATEACCEPTEDFOODS` e `FOODREQUEST_UPDATERECEIVEDFOODS`.
- **`app/config/public-routes/foods.php` e `app/config/csrf-exempt.php`:** listas esvaziadas (`return [];`) com comentário registrando a migração para a API v1 (`R3-API-05`) e remoção no `R3-API-06`.
- **`docker-compose.yml`:** removida a variável `FOODS_API_TOKEN_IN` (mantida `FOODS_API_TOKEN_OUT`, ainda usada em `FoodnoticeController`).
- **Testes:**
  - Removidos os testes acoplados exclusivamente às actions legadas (`FoodRequestsParityTest.php`, `FoodsGoldenMasterTest.php`, `FoodsKnownBugsTest.php`, `FoodsHttpServer.php`, `README.md` e os 13 snapshots em `tests/_data/foods/golden/*.json`).
  - `tests/Api/Foods/FoodRequestsContractTest.php` desacoplado de `FoodsHttpServer::connectPdo()` e ampliado com validação detalhada do estado persistido no banco via `FoodsStateReader` (`status`, `food`, `farmer`, `amount`, `measurementUnit`, incluindo normalização `'kg'` → `'Kg'`).
  - `tests/Integration/Foods/GoldenMaster/FoodsStateReader.php` atualizado no PHPDoc para refletir o uso em `FoodRequestsContractTest`.
  - `tests/Integration/Shared/CsrfValidationTest.php` atualizado (`testTheRealExemptFileHasNoRetiredBrNhamEndpoints`) para garantir que `csrf-exempt.php` não isenta mais as rotas desligadas.

### Decisões
- Em `2026-12-02`, o responsável confirmou ausência de usuários ativos nas actions públicas legadas e autorizou o desligamento imediato (sem janela de 14 dias).
- `frontend/routes/foods.js` e `FoodsRoutes.php` tiveram apenas as 2 rotas removidas (diff mínimo, sem misturar drift não relacionado de `FoodalertController` / `FOODMENU_STUDENTALLERGIES`).
- `FOODS_API_TOKEN_OUT` permanece intacto em `docker-compose.yml` porque `FoodnoticeController::nhamAuthorization()` continua enviando editais de saída ao `br-nham`.

### Pendências
- **Ordem de merge obrigatória:** aprovar e mergear PR `#1343` (`task/R3-API-05`, marcando `status: concluido`) em `docs/plano-modernizacao` **antes** de reapontar/rebasar e mergear `task/R3-API-06` em `docs/plano-modernizacao` (o job `scope` do CI compara contra `origin/docs/plano-modernizacao`).
- **Infraestrutura / segredos de deploy:** remover/revogar `FOODS_API_TOKEN_IN` dos arquivos `.env` e cofres de segredos de homologação/produção (fora do repositório).
- **Documentação histórica:** `R3-SEC-03` e `docs/arquitetura/csrf-inventario.md` (fora do `write_scope`) ainda citam as duas rotas removidas como isenções; atualizar quando esses documentos forem revisados.

### Riscos
- Qualquer integração externa legada ainda apontando para `?r=foods/foodrequest/updateAcceptedFoods` ou `updateReceivedFoods` passará a receber 404/401 (mitigado pela confirmação de zero usuários ativos e pela disponibilidade da API v1 entregue no `R3-API-05`).

### Gates executados
- `npm run api:lint` → 0 erros, 0 avisos.
- `npm run lint && npm run typecheck && npm test` (front) → verdes após edição em `frontend/routes/foods.js`.
- `php-cs-fixer` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php` nos arquivos alterados) → 0 diffs.
- `phpstan/run-src.sh` (`max`, baseline zero) → `[OK] No errors`.
- `phpstan.legacy.neon` (`FoodrequestController.php`, `FoodsRoutes.php`, `public-routes/foods.php`, `csrf-exempt.php`) → `[OK] No errors`.
- `phpunit --testsuite Unit --filter Foods` → **102 tests, 224 assertions OK**.
- `phpunit -c tests/Api/phpunit.xml` → **8 tests, 347 assertions OK**.
- `phpunit --testsuite Integration --filter "CsrfValidationTest|AccessPolicyCoverageTest|ApiConfigTest"` → **32 tests, 134 assertions OK**.
- `phpunit --testsuite Integration` (completa) → **215 tests, 896 assertions** (0 falhas, 0 erros; 5 incomplete pré-existentes).
- `php scripts/check-task-scope --validate-cards` → `OK: 133 cards validados com sucesso.`
- `git grep` em `app/`, `frontend/`, `scripts/`, `docker-compose.yml` → zero referências executáveis a `updateAcceptedFoods`, `updateReceivedFoods` ou `FOODS_API_TOKEN_IN`.

### Rollback
- Reverter o PR de `task/R3-API-06` restaura as duas actions legadas, suas exceções em `public-routes/foods.php` e `csrf-exempt.php`, a env `FOODS_API_TOKEN_IN` e os testes de Golden Master/paridade.
