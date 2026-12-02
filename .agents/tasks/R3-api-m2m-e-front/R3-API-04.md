---
id: R3-API-04
title: "API: POST /api/v1/oauth/token (client_credentials), rate limit, OpenAPI e testes de contrato"
release: R3
module: plataforma
type: api
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R3-API-03]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B4: M2M, limite de tentativas, documentação e contrato) e seção 14 (B4/B5)"
write_scope:
  - app/modules/api/controllers/v1/OauthController.php
  - app/modules/api/openapi/**
  - app/src/Shared/Auth/**
  - app/config/api.php
  - docker/nginx/default.conf
  - .github/workflows/**
  - composer.json
  - composer.lock
  - package.json
  - package-lock.json
  - tests/Api/**
  - tests/Integration/Api/ApiConfigTest.php
  - tests/Unit/Shared/Auth/**
read_only:
  - api.php
  - instance.php
  - app/src/Shared/Infrastructure/Yii/ApiWebApplication.php
  - app/modules/api/controllers/ApiController.php
forbidden:
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - app/models/**
acceptance:
  - "npm run api:lint   (lint do app/modules/api/openapi/v1.yaml)"
  - "composer test:api   (contrato contra o OpenAPI, com servidor embutido do PHP)"
  - "composer analyse"
  - "curl: 11ª tentativa no mesmo minuto → 429 com Retry-After"
---

# R3-API-04: API: POST /api/v1/oauth/token (client_credentials), rate limit, OpenAPI e testes de contrato

## Contexto
**Card do coordenador:** altera `docker/nginx/default.conf`, `.github/workflows/` (passo de lint do OpenAPI e execução de `tests/Api` no CI) e `composer.json`/`package.json` (script `test:api`, dependência de teste de contrato, `api:lint`). Os demais arquivos são do módulo `api`.

É o primeiro endpoint de verdade e fixa o padrão da skill `tag-add-api-endpoint`: **spec OpenAPI antes do código**, DTO, controller magro e teste de contrato. O M2M usa `client_credentials` (RFC 6749 §4.4), sem refresh token. Emissão e validação de JWT, `api_client` e `api_auth_attempt` vêm do R3-API-03.

Fatos que moldam o desenho:
- `ApiController` (R3-API-02) nunca chama `Yii::app()->end()`; o `OauthController` devolve a resposta pelo retorno.
- Erros do endpoint de token seguem o formato do RFC 6749 §5.2 (`{"error":"invalid_client","error_description":"…"}`), que as bibliotecas OAuth esperam. Os demais endpoints usam `application/problem+json`. Registre a exceção no OpenAPI. Toda resposta de token leva `Cache-Control: no-store` e `Pragma: no-cache`.
- `invalid_client` volta com 401 e `WWW-Authenticate: Basic`. Cliente inexistente e segredo errado têm a mesma resposta e o mesmo custo: rode `password_verify` contra um hash fictício quando o cliente não existe.
- O limite de tentativas é em duas camadas. No PHP: upsert atômico em `api_auth_attempt` (`INSERT … ON DUPLICATE KEY UPDATE attempts = attempts + 1`, chave `bucket` + `window_start`, janela de 60 s) e consulta do contador. No nginx: `limit_req` na rota do token. Atrás de proxy, `$binary_remote_addr` e `REMOTE_ADDR` são o IP do proxy; **confirmar** como o ingress entrega o IP real (`real_ip`/`X-Forwarded-For`) e só confiar em proxy conhecido.
- **Armadilha do servidor embutido:** `instance.php` só cai no tenant `demo` se o host for exatamente `localhost` (≈L14–L21: `explode(".", $_SERVER['HTTP_HOST'])` e `$domain == "localhost"`). Com `localhost:8080` ou `127.0.0.1:8080` o banco vira `localhost:8080.tag.ong.br` ou `127.tag.ong.br`. O router de teste precisa fixar `$_SERVER['HTTP_HOST'] = 'localhost'` antes de incluir `api.php`.
- O banco de teste, as variáveis `HOST_DB_TAG`/`USER_DB_TAG`/`PWD_DB_TAG` e o tenant `demo` vêm do R1-TEST-01 (**confirmar** como o servidor embutido os enxerga).

## Objetivo
`POST /api/v1/oauth/token` emite um access token de 15 minutos para um `api_client`, com limite de tentativas, especificação OpenAPI validada no CI e testes de contrato.

## Passos
1. Escreva `app/modules/api/openapi/v1.yaml` (OpenAPI 3.1) primeiro: `securitySchemes` (`basicAuth` para o token, `bearerAuth`), o schema do problema e do erro OAuth, `POST /oauth/token` e `GET /ping` do R3-API-02. Lint no CI (por exemplo `@redocly/cli`, fixado em `package.json`).
2. Regra no `app/config/api.php`: `POST api/v1/oauth/token` com `verb`. Controller `Tag\Api\Controllers\v1\OauthController::actionToken`, magro.
3. Serviço `Tag\Shared\Auth\IssueClientCredentialsTokenService::handle(Input, UserContext)`: lê o Basic (`client_id:secret`), exige `grant_type=client_credentials` (corpo `application/x-www-form-urlencoded`), valida `scope` pedido ⊆ `api_client.scopes` (padrão: todos), confere `active`, atualiza `last_used_at`, emite JWT com `sub=client:<id>`, sem `school`/`year` e sem papéis, e devolve `access_token`, `token_type=Bearer`, `expires_in=900`, `scope`. Registre a emissão no `TLog` sem o token.
4. Limite: `RateLimiter` no PHP (padrão sugerido: 10 tentativas por minuto por IP + `client_id`, 30 por IP; confirmar números com o coordenador) devolvendo 429 com `Retry-After`; limpeza das janelas com mais de 1 dia. No nginx: `limit_req_zone` e `limit_req` na rota, com `limit_req_status 429`.
5. `tests/Api` (PHPUnit): servidor embutido (`php -S` com `tests/Api/router.php`, que fixa o host e despacha `/api/*` para `api.php`) subido e derrubado pelo `bootstrap`. Valide cada resposta contra o OpenAPI (biblioteca de validação PSR-7; validar com `composer require --dev --dry-run`). Script `composer test:api`.
6. Casos: token válido (JWT verificado com o `JwtVerifier`: `aud`, `sub`, `scope`, `exp - iat = 900`, sem `roles`); segredo errado; cliente inexistente (mesma resposta); cliente inativo; `grant_type` ausente ou não suportado; `invalid_scope`; sem `Authorization`; `GET` → 405; excesso de tentativas → 429; `GET /api/v1/ping` com o token → 200 e sem token → 401 `problem+json`.

## Fora de escopo
- `authorization_code`, `password` e refresh para o app (R4-API-01).
- Os endpoints de foods (R3-API-05) e o painel de gestão de clientes.
- Rate limit de qualquer outra rota.

## Critérios de aceite
- [x] O OpenAPI passa no lint e descreve o token, os erros, o 429 e o ping.
- [x] Toda resposta dos testes de contrato é válida contra o OpenAPI.
- [x] Cliente inexistente e segredo errado são indistinguíveis (corpo, status e cabeçalhos).
- [x] O token carrega `aud=INSTANCE`, `sub=client:<id>`, `exp` de 15 min e nenhum papel.
- [x] Excesso de tentativas devolve 429 no PHP e no nginx; a tabela não cresce sem limite.
- [x] O CI roda o lint do OpenAPI e `composer test:api`.

## Como verificar
```bash
npm run api:lint
composer test:api
curl -i -u "<client_id>:<segredo>" -d "grant_type=client_credentials&scope=foods.requests:write" "http://localhost/api/v1/oauth/token"   # 200
curl -i -u "inexistente:x" -d "grant_type=client_credentials" "http://localhost/api/v1/oauth/token"                                       # 401 invalid_client
for i in $(seq 1 12); do curl -s -o /dev/null -w "%{http_code}\n" -u "x:y" -d "grant_type=client_credentials" "http://localhost/api/v1/oauth/token"; done   # termina em 429
composer analyse
```

## Handoff

### Feito
- **OpenAPI 3.0.3 primeiro (`app/modules/api/openapi/v1.yaml` + `package.json` + `package-lock.json`):**
  - Especificação completa com `securitySchemes` (`basicAuth` e `bearerAuth`), `TokenResponse`, `OAuthError` (exceção RFC 6749 §5.2 documentada), `ProblemDetails` (RFC 9457), `POST /oauth/token` (200, 400, 401, 429 com `Retry-After`, 500, `Cache-Control: no-store`, `Pragma: no-cache`, `WWW-Authenticate`) e `GET /ping` (200, 401, 500).
  - Adicionado `@redocly/cli` em `devDependencies` e script `npm run api:lint` (0 erros, 0 avisos).
- **Serviço de emissão M2M, Rate Limit e Autenticador Bearer JWT (`app/src/Shared/Auth/**`):**
  - `IssueClientCredentialsTokenService` (`handle(IssueClientCredentialsTokenInput, UserContext)`), `IssueClientCredentialsTokenInput`, `IssueClientCredentialsTokenResult`, `OAuthErrorException`, `AuthAuditLogger` + `Infrastructure\Yii\YiiTLogAuthAuditLogger` (`TLog::info` sem expor o token nem o segredo).
  - `ApiClientCredentials` + `ApiClientRepository::findCredentialsByClientId()` e `touchLastUsedAt()` em `YiiApiClientRepository` (mantendo `ApiClientSummary`/`list()` sem `secret_hash`).
  - Cliente inexistente e segredo errado executam ambos `password_verify` (custo bcrypt 10 via hash público de timing pad) e retornam resposta 401 `invalid_client` + `WWW-Authenticate: Basic realm="TAG API"` 100% indistinguível.
  - `RateLimit\ClientIpResolver` (confia nas faixas privadas RFC 1918 + loopback por padrão, sobrescrevível via `API_TRUSTED_PROXIES`), `RateLimit\AuthRateLimiter` (10 req/min por IP+`client_id`, 30 req/min por IP, janela fixa de 60 s em UTC, `Retry-After`, limpeza automática de janelas > 1 dia), `RateLimit\AuthAttemptRepository` + `Infrastructure\Yii\YiiAuthAttemptRepository` (upsert atômico `INSERT ... ON DUPLICATE KEY UPDATE attempts = attempts + 1` em `api_auth_attempt`).
  - `Jwt\JwtApiAuthenticator` (`implements ApiAuthenticator`) + `PrincipalResolver` / `Infrastructure\Yii\YiiPrincipalResolver`: valida Bearer JWT derivado por tenant (`JwtVerifier`) e confere se o `api_client` ou `users` ainda está ativo no banco (sem `Authorization`, devolve `null` para 401 sem exigir `JWT_KEYS`; com `Authorization` e `JWT_KEYS` ausente, falha fechado 500).
- **Controller, rotas e nginx:**
  - `app/modules/api/controllers/v1/OauthController.php`: controller magro (`$requireAuth = false`), `actionToken()` e `actionMethodNotAllowed()` (405 `Allow: POST` `application/problem+json`), sem `echo`/`exit`/`Yii::app()->end()`.
  - `app/config/api.php`: registradas regras `POST api/v1/oauth/token` e `GET, PUT, PATCH, DELETE, HEAD api/v1/oauth/token` → 405, além do `JwtApiAuthenticator` no módulo `api`. Atualizado `tests/Integration/Api/ApiConfigTest.php`.
  - `docker/nginx/default.conf`: `limit_req_zone` (`30r/m`), `location ~* ^/api/v1/oauth/token/?$` aninhado em `location ^~ /api/` (`limit_req burst=10 nodelay; limit_req_status 429;`), e `set_real_ip_from` para faixas privadas RFC 1918 + loopback com `real_ip_header X-Forwarded-For; real_ip_recursive on;`.
- **Suíte de contrato OpenAPI e testes (`tests/Api/**`, `tests/Unit/Shared/Auth/**`, `composer.json`, `composer.lock`):**
  - Adicionado `league/openapi-psr7-validator:^0.24` (`require-dev`) e scripts `composer test:api` / `composer ci:test:api`.
  - `tests/Api/{phpunit.xml,bootstrap.php,router.php,ApiTestServer.php,OauthTokenContractTest.php}`: sobe e derruba `php -S` roteado para `api.php` com `HTTP_HOST` normalizado (sem `:porta`), valida todas as respostas contra `app/modules/api/openapi/v1.yaml` via PSR-7 validator, e cobre token válido + verificação JWT (`exp - iat = 900`, sem `roles`/`school`/`year`), `GET /api/v1/ping` (200, 401 sem token e 401 após revogação), segredo errado vs cliente inexistente indistinguíveis, cliente inativo, `grant_type` ausente/não suportado, `invalid_scope`, sem `Authorization`, `GET` → 405, 11ª tentativa → 429 com `Retry-After` e diretivas do nginx.
  - Unitários: `ClientIpResolverTest`, `AuthRateLimiterTest`, `IssueClientCredentialsTokenServiceTest`, `JwtApiAuthenticatorTest`.
- **CI (`.github/workflows/ci.yml` e `.github/workflows/frontend.yml`):**
  - Adicionado `npm run api:lint` em `frontend.yml` e `ci.yml` (`frontend-coverage`), e `composer ci:test:api` em `ci.yml` (`integration`, após aplicar migrations no MySQL 8.0).

### Decisões aprovadas pelo coordenador
1. **Escopo (`write_scope`):** adicionados `composer.lock`, `package-lock.json` e `tests/Integration/Api/ApiConfigTest.php` ao `write_scope` do card (necessários para `composer install`, `npm ci` e o `assertSame` das regras de `app/config/api.php`).
2. **OpenAPI `3.0.3`:** escolhida versão `3.0.3` em `v1.yaml` para compatibilidade nativa com `league/openapi-psr7-validator ^0.24` e `@redocly/cli`.
3. **Limites de rate limit:** mantidos `10 req/min` por IP+`client_id`, `30 req/min` por IP e `limit_req` equivalente no nginx (`30r/m`, `burst=10`, `429`).
4. **Proxies confiáveis:** faixas privadas RFC 1918 (`10/8`, `172.16/12`, `192.168/16`) e loopback (`127.0.0.1`, `::1`) no nginx (`set_real_ip_from` + `real_ip_header X-Forwarded-For` + `real_ip_recursive on`) e no PHP (`ClientIpResolver`, sobrescrevível via `API_TRUSTED_PROXIES`).

### Gates executados
- `npm run api:lint` → OK (0 erros, 0 avisos).
- `docker exec -u root tag-app nginx -t` com `docker/nginx/default.conf` → `syntax is ok / test is successful`.
- `php-cs-fixer` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php app/config/api.php`) → OK (0 diffs).
- `phpstan/run-src.sh` (nível `max`, sem baseline) e `phpstan.legacy.neon` (`OauthController.php`, `app/config/api.php`) → `[OK] No errors`.
- `phpunit --testsuite Unit --filter "Auth|SmokeTest"` → `OK (34 tests, 234 assertions)` (suíte completa `Unit`: `489 tests`, `1293 assertions`, `4 incomplete`).
- `phpunit --testsuite Integration --filter "Api|Auth"` → `OK (52 tests, 360 assertions)`.
- `composer test:api` (`phpunit -c tests/Api/phpunit.xml`) → `OK (5 tests, 186 assertions)`.
- `git grep -n -E 'Yii::app\(\)->end|\becho\b|\bexit\b' -- app/modules/api` → 0 ocorrências em código.
- Revisão `tag-plan-guardian` (Rodada 2 após commit `af0bc5dd5`) → **APROVADO** (0 bloqueantes, 0 importantes).

### Pendências / riscos
- **Pré-requisitos de deploy:** configurar `JWT_KEYS` (>= 32 bytes por `kid`), `JWT_ACTIVE_KID`, `API_CORS_ORIGINS` e (se houver proxy reverso fora das faixas RFC 1918) `API_TRUSTED_PROXIES` em homologação e produção, além de reconstruir a imagem com `docker/nginx/default.conf` atualizado.
- **Política de `hardfoot` na API:** `YiiPrincipalResolver` mantém postura fail-closed (`hardfoot: true` para clientes M2M e para usuários sem papel irrestrito em `auth_assignment`); em `R3-API-05` a autorização por escola de clientes M2M usará `api_client.allowed_schools` explicitamente.
- **ContainerFactory (próximo card):** `OauthController::actionToken()` instancia `IssueClientCredentialsTokenService` diretamente por estar fora do `write_scope` tocar `ContainerFactory.php`; um card futuro pode registrar os bindings de `Auth` no container PHP-DI.
- **Qualidade de `tests/Api`:** incluir `tests/Api` em `.php-cs-fixer.src.php` (atualmente fora de `write_scope`) caso deseje formatação automática dedicada à nova suíte no CI.

### Rollback
- Reverter o PR remove as rotas de `/api/v1/oauth/token`, o `OauthController`, o `limit_req` do nginx e os passos de CI; nenhuma tabela ou rota web existente é alterada.
