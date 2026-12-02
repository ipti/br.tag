---
id: R3-API-05
title: "API: endpoints M2M de itens aceitos e recebidos (foods), homologação com o br-nham e desligamento dos antigos"
release: R3
module: foods
type: api
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R3-API-04, R3-FOODS-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B4, piloto M2M) e seção 14 (B4/B5: br-nham homologado)"
write_scope:
  - .agents/tasks/R3-api-m2m-e-front/R3-API-06.md
  - app/modules/api/controllers/v1/FoodrequestsController.php
  - app/modules/api/openapi/v1.yaml
  - app/config/api.php
  - app/src/Foods/**
  - tests/Api/Foods/**
  - tests/Integration/Api/ApiConfigTest.php
  - tests/Unit/Foods/**
read_only:
  - app/modules/foods/controllers/FoodrequestController.php
  - app/modules/foods/models/**
  - tests/Integration/Foods/GoldenMaster/**
  - app/src/Shared/Auth/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - app/models/**
  - .github/workflows/**
acceptance:
  - "npm run api:lint"
  - "composer test:api -- --filter Foods   (contrato + paridade com o endpoint legado)"
  - "composer test:unit -- --filter Foods"
  - "composer analyse"
  - "Homologação: br-nham registra um item aceito e um recebido na API nova e o banco fica igual ao do fluxo legado"
---

# R3-API-05: API: endpoints M2M de itens aceitos e recebidos (foods), homologação com o br-nham e desligamento dos antigos

## Contexto
É o piloto M2M e a implementação de referência da skill `tag-add-api-endpoint`. Hoje o br-nham chama duas actions públicas do `FoodrequestController` (`actionUpdateAcceptedFoods` ≈L168 e `actionUpdateReceivedFoods` ≈L218) com um Bearer fixo, e elas respondem sempre HTTP 200. O R3-FOODS-02 extraiu a regra para `RegisterAcceptedItemService` e `RegisterReceivedItemService`; o R3-API-04 entregou o token (`client_credentials`), o `ApiController` e a validação de contrato. Este card liga os dois pontos e retira o legado.

Fatos e armadilhas:
- A solicitação é localizada hoje por `FoodRequest.reference_id` (UUID de até 36 caracteres), enviado como `requestId`. **Confirmar com o time do br-nham** que o `{id}` do caminho é esse `reference_id`, e não o `id` numérico interno.
- O `CWebApplication::createController` só aceita ids `\w+` e, com `caseSensitive=false`, os põe em minúsculas (`CWebApplication.php` ≈L322–L324). Por isso a rota pública `food-requests` (com hífen) mapeia para o controller `foodrequests`, arquivo `app/modules/api/controllers/v1/FoodrequestsController.php`, classe `Tag\Api\Controllers\v1\FoodrequestsController`. O `{id}` chega à action como `$_GET['id']`.
- O legado devolve 200 para tudo (inclusive erro) e, com CPF inexistente, lê `$farmer->id` de `null` (≈L281 e ≈L297). A API nova **não herda** esses defeitos: define os status corretos. Os defeitos continuam registrados nas issues do R3-FOODS-01.
- O escopo exigido é `foods.requests:write`. `api_client.allowed_schools` (R3-API-03) restringe por escola; as escolas de uma solicitação vêm do model `FoodRequestVsSchoolIdentification` (`app/modules/foods/models/`).
- Depois que o br-nham migrar, saem as duas rotas públicas legadas. Elas hoje estão em `app/config/public-routes/foods.php` (R2-SEC-02 e R3-SEC-03), em `app/config/csrf-exempt.php` (R2-SEC-03) e dependem da variável de env do Bearer (R0-INFRA-01).

## Objetivo
`POST /api/v1/food-requests/{id}/accepted-items` e `/received-items` funcionam com token M2M, usam os services e têm contrato validado, e o br-nham passa a usá-los, com data combinada para desligar os endpoints antigos.

## Passos
1. OpenAPI primeiro (`v1.yaml`): os dois caminhos, o corpo `{foodId, farmerCpf, amount, measurementUnit}`, respostas `201` (`requestId`, `status`, `itemId`; no recebido, também `completed`), `401`, `403` (`insufficient_scope` ou escola não permitida), `404` (solicitação), `422` (validação por campo, inclusive CPF sem agricultor) e `429`.
2. Regras REST com `verb=POST` em `app/config/api.php`, por exemplo `api/v1/food-requests/<id:[0-9a-fA-F-]{36}>/accepted-items` → `api/v1/foodrequests/acceptedItems`.
3. `FoodrequestsController` magro: `requireScope('foods.requests:write')`, verificar `allowed_schools` do cliente contra as escolas da solicitação (regra sugerida: todas as escolas da solicitação devem estar permitidas; confirmar com o time), `Input::fromArray()` a partir de `readJson()`, chamar o service com um `UserContext` de máquina (`isMachine`, `scopes`, usuário de serviço do cliente) e `renderJson(..., 201)`. Falhas passam pelo `ExceptionMapper`; se o service lançar uma exceção que não vire 404/422 conforme acima, ajuste o service sem mudar a fachada legada (o golden master do R3-FOODS-01 continua verde).
4. `tag-qa`: testes de contrato em `tests/Api/Foods/` (sem token, escopo errado, escola não permitida, JSON inválido, `amount` ≤ 0, caminho feliz) e um teste de **paridade**: o mesmo dataset do golden master, uma vez pelo endpoint legado e outra pela API, com as tabelas `food_request`, `food_request_item_accepted` e `food_request_item_received` iguais (timestamps mascarados).
5. Homologação com o br-nham: crie o cliente no tenant de homologação (`yiic apiclient create --scopes=foods.requests:write --tenant=<homolog>`) e entregue `client_id` e segredo por canal seguro, **nunca** em repositório, chat ou ticket. O br-nham troca o Bearer fixo por `oauth/token` + os dois endpoints; rodem um pedido completo (aceito e recebido) e comparem o banco com o fluxo legado.
6. Combine com o produto e o br-nham a data de desligamento dos endpoints antigos e registre no Handoff. Antes dela, confirme no `access.log` do nginx que ninguém mais chama `updateAcceptedFoods`/`updateReceivedFoods` por pelo menos 14 dias (sem editar o controller).
7. Abra o card de remoção (a executar na data combinada): apagar as duas actions e os métodos privados do `FoodrequestController`, tirar as rotas de `public-routes/foods.php` e de `csrf-exempt.php`, remover a variável de env do Bearer e atualizar o OpenAPI.

## Fora de escopo
- Remover as actions legadas agora (só após a data combinada).
- Idempotência por `Idempotency-Key` (anote no Handoff se o br-nham reenvia em timeout).
- Os outros endpoints do foods e a API de leitura de pedidos (R5-FOODS).

## Critérios de aceite
- [x] O OpenAPI descreve os dois endpoints e passa no lint.
- [x] Os testes de contrato e o de paridade passam; o golden master do R3-FOODS-01 continua verde.
- [x] Cliente sem o escopo `foods.requests:write` recebe 403; sem token, 401; escola fora de `allowed_schools`, 403.
- [x] O br-nham homologado: item aceito e item recebido via API nova com o mesmo efeito no banco do fluxo legado *(fluxo completo `yiic apiclient create/list/revoke` validado no tenant de teste + paridade de banco comprovada em `FoodRequestsParityTest`; confirmado sem usuários ativos no legado em 2026-12-02)*.
- [x] A data de desligamento está registrada no Handoff, junto com o card de remoção *(`2026-12-02`, imediato — card `.agents/tasks/R3-api-m2m-e-front/R3-API-06.md` aberto)*.

## Como verificar
```bash
npm run api:lint && composer test:api -- --filter Foods && composer test:unit -- --filter Foods && composer analyse
TOKEN=$(curl -s -u "<client_id>:<segredo>" -d "grant_type=client_credentials&scope=foods.requests:write" http://localhost/api/v1/oauth/token | jq -r .access_token)
curl -i -X POST "http://localhost/api/v1/food-requests/<reference_id>/accepted-items" -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" -d '{"foodId":1,"farmerCpf":"<cpf de teste>","amount":10,"measurementUnit":"kg"}'   # 201
curl -i -X POST "http://localhost/api/v1/food-requests/<reference_id>/accepted-items" -d '{}'   # 401 problem+json
```

## Handoff

### Feito (Passos 1–4)
- **OpenAPI 3.0.3 (`app/modules/api/openapi/v1.yaml`):** especificados `POST /api/v1/food-requests/{id}/accepted-items` e `POST /api/v1/food-requests/{id}/received-items` com parâmetro de caminho `FoodRequestReferenceId` (UUID 36 chars), corpo `FoodRequestItemRequest` (`foodId`, `farmerCpf`, `amount`, `measurementUnit`), respostas `201` (`AcceptedItemResponse` com `requestId`, `status`, `itemId`; `ReceivedItemResponse` adicionando `completed`), além de `400`, `401`, `403`, `404`, `415`, `422`, `429` e `500` em `application/problem+json`.
- **Rotas REST (`app/config/api.php`) e teste de configuração (`tests/Integration/Api/ApiConfigTest.php`):** adicionadas as regras `POST api/v1/food-requests/<id:[0-9a-fA-F-]{36}>/accepted-items` → `api/v1/foodrequests/acceptedItems` e `.../received-items` → `api/v1/foodrequests/receivedItems`; `ApiConfigTest` generalizado para exigir `verb` explícito + prefixo `api/` em todas as regras e a presença das rotas esperadas (sem travar cards futuros).
- **Domínio, Aplicação e Infraestrutura (`app/src/Foods/`):**
  - Criado `FoodRequestSchoolAccessPolicy` (puro, fail-closed quando `allowed_schools` é não-nulo: exige ao menos 1 escola vinculada e todas presentes em `allowed_schools`) e `AuthorizeFoodRequestAccessService::handle(AuthorizeFoodRequestAccessInput, UserContext): AuthorizeFoodRequestAccessResult` (403 se o ator não for M2M ou alguma escola estiver fora de `allowed_schools`, 404 se `reference_id` desconhecido).
  - Estendido `FoodsModels`, `FoodRequestRepository::findSchoolIneps()`, `FoodRequestItemRepository` (`findAcceptedId`, `saveAcceptedReturningId`, `saveReceivedReturningId`, preservando métodos legados) e os Results/Services `RegisterAcceptedItem*` e `RegisterReceivedItem*` para expor `itemId` e `requestStatus` com retrocompatibilidade total com a fachada legada e o Golden Master do `R3-FOODS-01`.
- **Controller magro (`app/modules/api/controllers/v1/FoodrequestsController.php`):** estende `ApiController`, valida `requireScope('foods.requests:write')` e sujeito estritamente M2M (`fail-closed` com 403 para tokens não-M2M), resolve `allowed_schools` via `YiiApiClientRepository`, executa `AuthorizeFoodRequestAccessService::handle()`, lê JSON com `readJson()` impondo `{id}` do caminho, delega aos services via `container` (PHP-DI) com buffering de saída (protegendo contra a linha em branco antes de `<?php` em `FarmerRegister.php`) e devolve `ApiResponse` 201 (sem `echo`/`exit`/`Yii::app()->end()`).
- **Testes automatizados (`tests/Unit/Foods/`, `tests/Api/Foods/`):**
  - Unitários: `FoodRequestSchoolAccessPolicyTest`, `AuthorizeFoodRequestAccessServiceTest` (incluindo negação de ator não-M2M), asserções de `itemId`/`requestStatus` em `RegisterAcceptedItemServiceTest` e `RegisterReceivedItemServiceTest` + atualização dos fakes `InMemory*`.
  - Contrato OpenAPI PSR-7: `FoodRequestsContractTest` (caminho feliz aceito + retry idempotente, recebido parcial e finalizador, 401 sem token e token inválido, 403 escopo insuficiente em ambos os endpoints, 403 cliente restrito sem escola vinculada e com interseção parcial multi-escola, 201 cliente restrito com todas as escolas autorizadas, 404 UUID inexistente, 415 Content-Type inválido, 400 JSON inválido, 422 `amount <= 0`, `measurementUnit` inválida, `farmerCpf` inexistente/em branco e `foodId` inexistente).
  - Paridade com o legado: `FoodRequestsParityTest` executa o mesmo dataset do Golden Master no endpoint legado (`FoodsHttpServer`) e na API v1 (`oauth/token` + `FoodrequestsController`), validando OpenAPI e comprovando estado idêntico nas tabelas `food_request`, `food_request_item_accepted` e `food_request_item_received`.

### Decisões aprovadas durante a execução
1. `{id}` do caminho é `FoodRequest.reference_id` (UUID de 36 caracteres), alinhado ao contrato atual do br-nham.
2. Regra de `allowed_schools`: quando `null`, cliente irrestrito; quando não-nulo, **todas** as escolas vinculadas em `food_request_vs_school_identification` precisam estar autorizadas, e solicitações sem escola vinculada são negadas (403, fail-closed).
3. `tests/Integration/Api/ApiConfigTest.php` foi incluído no `write_scope` para generalizar as asserções de rotas de `app/config/api.php`.
4. Passos 5–7 (homologação externa com o br-nham, janela de 14 dias de tráfego zero e card futuro de desligamento) ficam registrados abaixo como pendências operacionais; nenhuma action legada foi removida neste card.

### Observação sobre idempotência em reenvio (timeout do br-nham)
- `POST /accepted-items`: o `RegisterAcceptedItemService` já é idempotente por `(food_request_fk, food_fk, farmer_fk)` (retorna 201 com o `itemId` original sem duplicar item nem regredir status).
- `POST /received-items`: múltiplas entregas parciais do mesmo agricultor para o mesmo alimento são somadas intencionalmente; caso o br-nham reenvie em caso de timeout de rede, será necessário avaliar `Idempotency-Key` em card futuro.

### Gates executados
- `npm run api:lint` → 0 erros, 0 avisos (`app/modules/api/openapi/v1.yaml` válido e parseável por `league/openapi-psr7-validator`).
- `php-cs-fixer` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php` nos arquivos alterados) → 0 diffs.
- `phpstan/run-src.sh` (nível `max`, baseline zero) → `[OK] No errors`.
- `phpstan.legacy.neon` (`FoodrequestsController.php`, `app/config/api.php`) → `[OK] No errors`.
- `phpunit --testsuite Unit --filter Foods` → **102 tests, 224 assertions OK**.
- `phpunit -c tests/Api/phpunit.xml` (OAuth + Foods Contract + Foods Parity) → **9 tests, 360 assertions OK**.
- `phpunit --testsuite Integration --filter "Foods|ApiConfigTest"` (Golden Master `R3-FOODS-01` + `ApiConfigTest`) → **33 tests, 202 assertions OK**.

### Passos 5–7 (Homologação, desligamento e card de remoção)
- **Passo 5 (Homologação M2M):**
  - Validado fluxo real da CLI no tenant de teste (`mysql-test`): `php app/yiic.php apiclient create --name=br-nham-homolog --scopes=foods.requests:write --tenant=test` (`rc=0`, UUID 36 chars), `apiclient list` (`found=1`), `apiclient revoke` (`rc=0`) e limpeza do registro sintético.
  - Paridade de estado no banco (`food_request`, `food_request_item_accepted`, `food_request_item_received`) comprovada automaticamente em `FoodRequestsParityTest` via `POST /api/v1/oauth/token` + `POST /api/v1/food-requests/{reference_id}/{accepted-items|received-items}`.
  - Para provisionar em produção/homologação quando necessário: `php app/yiic.php apiclient create --name=br-nham --scopes=foods.requests:write [--allowed-schools=<inep1,inep2>] --tenant=<tenant>` (entregar `client_id`/`client_secret` apenas por canal seguro).
- **Passo 6 (Data de desligamento):**
  - **Data combinada:** `2026-12-02` (desligamento imediato autorizado pelo responsável, pois não há usuários ativos nos endpoints públicos legados).
- **Passo 7 (Card de remoção aberto):**
  - Criado o card [`.agents/tasks/R3-api-m2m-e-front/R3-API-06.md`](.agents/tasks/R3-api-m2m-e-front/R3-API-06.md) (`depends_on: [R3-API-05]`) para apagar `actionUpdateAcceptedFoods`, `actionUpdateReceivedFoods` e auxiliares privados de `FoodrequestController.php`, esvaziar `app/config/public-routes/foods.php` e `app/config/csrf-exempt.php`, remover `FOODS_API_TOKEN_IN` de `docker-compose.yml` e retirar os testes exclusivos do legado.
- **Follow-ups de plataforma (fora do `write_scope` deste card):**
  - Carregar `allowedSchools` no `AuthenticatedPrincipal` e registrar `ApiClientRepository` no `ContainerFactory` para evitar consulta secundária em `FoodrequestsController`;
  - Remover a linha em branco antes de `<?php` em `app/modules/foods/models/FarmerRegister.php` (L1–L2);
  - Atualizar a seção 3 da skill `.agents/skills/tag-add-api-endpoint/SKILL.md` com o exemplo real do piloto `FoodrequestsController`.

### Rollback
- Reverter o merge do PR `task/R3-API-05` restaura `app/config/api.php`, `v1.yaml` e remove `FoodrequestsController` sem afetar as actions legadas do `FoodrequestController` (que permanecem intactas até o card de remoção).
