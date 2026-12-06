---
id: R4-API-01
title: "API v1: criar auth/login, auth/refresh, auth/logout e auth/context com o PasswordAuthenticator extraído do UserIdentity"
release: R4
module: plataforma
type: api
skill: tag-add-api-endpoint
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-andamento
depends_on: [R3-API-04]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B4, JWT e credenciais; B5, auth/login) e seção 3 (arquitetura alvo)"
write_scope:
  - app/src/Shared/Auth/**
  - app/modules/api/controllers/v1/AuthController.php
  - app/modules/api/openapi/v1.yaml
  - app/config/api.php
  - app/components/UserIdentity.php
  - tests/Unit/Shared/Auth/**
  - tests/Integration/Shared/Auth/**
  - tests/Integration/Api/ApiConfigTest.php
  - tests/Api/Auth/**
read_only:
  - app/models/LoginForm.php
  - app/components/PasswordHasher.php
  - app/components/utils/TagUtils.php
  - app/controllers/SiteController.php
forbidden:
  - composer.json
  - app/config/main.php
  - app/models/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "Testes unitários do PasswordAuthenticator com cobertura de pelo menos 80%"
  - "Testes de contrato de auth/login, auth/refresh, auth/logout e auth/context verdes contra o v1.yaml"
  - "O login web (site/login) continua funcionando e o upgrade MD5 para bcrypt continua acontecendo"
---

# R4-API-01: API v1: criar auth/login, auth/refresh, auth/logout e auth/context com o PasswordAuthenticator extraído do UserIdentity

## Contexto
O app mobile precisa autenticar pessoas na API v1 (seção 6, B5). O que já existe na base (R3-API-01 a 04, todos concluídos):
- **R3-API-02 e R3-API-03:** `ApiWebApplication`, `ApiWebUser`, emissão e verificação de JWT (`Jwt\JwtIssuer`, `Jwt\JwtVerifier`, claims com `sub=user:<id>`, `sid`, `school` e `year` só em token de pessoa), `app/src/Shared/Auth/RefreshToken/` e as tabelas `api_client`, `api_refresh_token` e `api_auth_attempt` (migration `app/migrations/3.15.6/v3.15.6_api_auth_tables.sql`).
- **R3-API-04:** `v1.yaml` (OpenAPI **3.0.3**, `npm run api:lint`), a suíte de contrato `composer test:api` (servidor embutido, `tests/Api/`), o `RateLimit\AuthRateLimiter` (10 por minuto por IP + `client_id`, 30 por IP, janela de 60 s, 429 com `Retry-After`; reutilize-o no `auth/login`), o `JwtApiAuthenticator` (que confere no banco se o `users` ainda está ativo) e o `OauthController`, que serve de modelo de controller magro. **O R3-API-04 não cria refresh token nem define escopo de pessoa.**
- **Pendência de escopo (decisão do coordenador):** nenhum card fixou o nome do escopo que o token de pessoa carrega (o único nome em uso é `foods.requests:write`, do M2M). Este card o define no `v1.yaml` e o `R4-API-02` (e o `R5-API-01`) o exigem.
- **Política de `hardfoot` (R3-API-04):** o `YiiPrincipalResolver` trata como `hardfoot: true` o usuário sem papel irrestrito em `auth_assignment`. O `auth/login` e o `auth/context` devem manter essa postura.

Este card entrega os quatro endpoints de pessoa. Como o `app/config/api.php` usa `useStrictParsing` com uma regra por rota, o card **registra as regras** `POST api/v1/auth/login`, `/auth/refresh`, `/auth/logout` e `/auth/context` (e as de `405`, como o R3-API-04 fez para `oauth/token`) e atualiza `tests/Integration/Api/ApiConfigTest.php`. Isso toca um arquivo com dono: trate-o como **card do coordenador**, como o R3-API-04 e o R3-API-05.

A regra de senha está em `app/components/UserIdentity.php`, acoplada ao `CUserIdentity` e à sessão:
- **Bug do `$record`: já corrigido no R2-SEC-04.** O `authenticate()` agora testa `$record === null` logo no início (usuário inexistente responde `ERROR_USERNAME_INVALID`, sem o aviso do PHP). Mantenha essa guarda e o teste ao extrair o authenticator.
- **Upgrade MD5 para bcrypt (≈L15–23):** se o hash é MD5 e confere, regrava com `PasswordHasher::bcriptHash` e dá `save()`, até para usuário inativo (o teste de `active` vem depois). Se o MD5 não confere, grava `ERROR_PASSWORD_INVALID` e o fluxo segue.
- **Escolas (≈L30–40):** quem tem `admin`, `nutritionist`, `reader`, `guardian` ou `superuser` enxerga **todas as escolas ativas** (`situation = '1'`, `hardfoot = false`). Os demais ficam com as escolas de `$record->usersSchools`, e a escola inicial é a primeira.
- **Sessão (R2-SEC-01 e R2-SEC-05):** `loginInfos` é o `LoginInfo{id, username, name}` (`LoginInfoFactory`, sem hash) e `usersSchools` é `list<SchoolRef>{inep, name}` (`SchoolRefFactory`), nos dois formatos de origem (`SchoolIdentification` e `UsersSchool`). O `AuthenticatedUser` deve entregar `list<SchoolRef>` para o `UserIdentity` continuar gravando o mesmo. Nada disso vai para o JWT.

O `LoginForm` exige `username`, `password` e `year` (≈L26); o ano vai de 2014 até o corrente, e do ano seguinte a partir de novembro (`SiteController` ≈L117–126). **Atenção:** `SiteController::actionChangeSchool` hoje valida a escola contra `usersSchools` (R0-SQL-01 e R2-SEC-05: lista de `SchoolRef`, 403 se não estiver) e `actionChangeYear` só aceita ano inteiro de 2014 até o ano seguinte (`validateYearParam`); o `auth/context` deve seguir o mesmo critério, não o de antes dessas correções.

## Objetivo
Login, renovação, logout e troca de contexto por JWT, sobre um `Tag\Shared\Auth\Application\PasswordAuthenticator` que o login web também usa, sem mudar o comportamento atual.

## Passos
1. **Spec primeiro.** No `v1.yaml`: `POST /auth/login`, `/auth/refresh`, `/auth/logout` e `/auth/context`, schemas e erros `application/problem+json` (401, 403, 422, 429).
2. **Extraia o `PasswordAuthenticator`** para `app/src/Shared/Auth/Application/`:
   - entrada `username` e `password`; saída um DTO `AuthenticatedUser` (id, nome, papéis, escolas permitidas, escola inicial), sem ActiveRecord e com o `Users` lido por repositório em `Infrastructure/Yii`;
   - **mantenha a guarda de `$record === null`** (R2-SEC-04) e inclua `!$record->active` antes de olhar o hash; o upgrade MD5 só para usuário ativo e depois de o MD5 conferir (hoje o `UserIdentity` regrava o hash até de usuário inativo);
   - a mesma resposta de erro para usuário inexistente, senha errada e inativo.
3. **O `UserIdentity::authenticate()` delega** ao authenticator e mantém os mesmos `setState` (`hardfoot`, `loginInfos`, `usersSchools`, `school`). O login web não muda.
4. **`auth/login`:** `username`, `password`, `year` (mesma faixa da tela). Emita o access token de 15 minutos (claims da B4, com `school` e `year`, sem papéis) e o refresh token opaco. Registre a tentativa em `api_auth_attempt` e responda 429 acima do limite.
5. **`auth/refresh`:** rotaciona a cada uso; o reuso de um token já trocado revoga **toda a família** (`sid`) e responde 401. **`auth/logout`:** revoga a família do `sid` (204, idempotente).
6. **`auth/context`:** recebe `school` e `year`. A escola precisa estar nas permitidas pelo **mesmo** critério do login (senão 403); o ano na faixa do login (senão 422). Reemita o access token e mantenha a família do refresh.
7. **Testes:** unitários do authenticator com repositório falso (inexistente, inativo, senha errada, bcrypt, MD5 certo e errado, papéis com todas as escolas e com `usersSchools`); integração do upgrade MD5 no MySQL de teste, com transação desfeita; contrato dos quatro endpoints, incluindo rotação, reuso e escola inválida.

## Fora de escopo
- Recuperação de senha, SSO e fluxo de responsáveis (`guardian`).
- Corrigir `actionChangeSchool` e `actionChangeYear` (abrir issue com a evidência).
- A cópia do `UserIdentity` em `app/modules/schoolreport/components/` e o `LoginForm::login()` (usa `_identity` ≈L66 antes do teste ≈L67): registrar no Handoff.
- `GET /me` e `GET /me/classrooms` (R4-API-02) e papéis dentro do token.

## Critérios de aceite
- [x] Usuário inexistente recebe 401 sem aviso nem exceção do PHP.
- [x] Hash MD5 correto vira bcrypt para usuário ativo, e nunca para inativo.
- [x] O login web continua entrando, com escolas e `hardfoot` iguais aos de antes.
- [x] O JWT não carrega senha, hash nem papéis; o refresh token é guardado como SHA-256.
- [x] Reuso de refresh token trocado revoga a família (401); `auth/context` com escola fora do conjunto responde 403.
- [x] O `v1.yaml` passa no lint e os contratos validam as respostas contra ele.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter PasswordAuthenticator        # confirmar o nome do script no R1-TEST-01
composer test:integration -- --filter Auth && composer test:api -- --filter Auth
curl -i -X POST "http://localhost/api/v1/auth/login" -H "Content-Type: application/json" \
  -d '{"username":"<usuário de teste>","password":"<senha de teste>","year":2026}'
# esperado: 200 com access_token e refresh_token; senha errada: 401 problem+json
```
Confira no banco de teste que o usuário com hash MD5 passou a ter bcrypt. Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff

### Feito
- **OpenAPI 3.0.3 (`app/modules/api/openapi/v1.yaml`):** especificados `POST /auth/login`, `POST /auth/refresh`, `POST /auth/logout` e `POST /auth/context`, fixando o escopo de pessoa **`app:user`** (papéis RBAC permanecem fora do JWT), schemas (`AuthLoginRequest`, `AuthRefreshRequest`, `AuthContextRequest`, `AuthSessionContext`, `UserTokenResponse`, `UserContextTokenResponse`) e respostas `application/problem+json` (`400`, `401`, `403`, `405` com `Allow: POST`, `415`, `422`, `429` com `Retry-After`, `500`), além de `Cache-Control: no-store` e `Pragma: no-cache` nas respostas com tokens.
- **Domínio, `PasswordAuthenticator` e casos de uso (`app/src/Shared/Auth/`):**
  - `Domain/`: `UserScopes` (`app:user`), `AcademicYearPolicy` (`2014` até ano corrente, liberando ano seguinte a partir de novembro), `UserPasswordRecord` e `AuthenticatedUser` (`allowsSchool()`).
  - `Application/`: `PasswordAuthenticator` (guarda de usuário inexistente e `!active` antes de tocar no hash; upgrade MD5 → bcrypt apenas para usuário ativo após comparação `hash_equals`; mesma política de `hardfoot` e escolas permitidas com papéis irrestritos `admin`, `nutritionist`, `reader`, `guardian`, `superuser`), `UserAccountRepository`, `PasswordHashGenerator` e `BcryptPasswordHashGenerator`.
  - `UserAuth/`: `LoginWithPassword*`, `RefreshUserToken*`, `LogoutSession*` e `SwitchUserContext*` (seguindo o mesmo padrão de `IssueClientCredentialsTokenService` e `RefreshTokenService`, mantendo `ContainerServicesTest` verde sem alterar `ContainerFactory.php`, fora do `write_scope`), mais `RateLimitExceededException`.
  - `RefreshToken/` & `Infrastructure/Yii/`: `YiiUserAccountRepository` (SQL parametrizado + herança de papéis irrestritos via `authManager`), `UserAuthServiceFactory`, extensão de `RefreshTokenRepository`/`YiiRefreshTokenRepository`/`RefreshTokenService` com `revokeSession(userId, sid)` e `updateSessionContext(userId, sid, school, year)`, e alinhamento de `YiiPrincipalResolver` para retornar todas as escolas ativas quando `hardfoot = false`.
- **Login web (`app/components/UserIdentity.php`):** `authenticate()` delega integralmente ao `PasswordAuthenticator`, preservando `isMd5()`, `errorCode` e os mesmos estados de sessão (`hardfoot`, `version`, `loginInfos`, `usersSchools`, `school`).
- **Controller e rotas (`app/modules/api/controllers/v1/AuthController.php`, `app/config/api.php`, `tests/Integration/Api/ApiConfigTest.php`):** controller magro estendendo `ApiController` (`login` e `refresh` públicos; `logout` e `context` autenticados com `requireScope('app:user')` e rejeição 403 para tokens M2M), regras explícitas `POST` + `405` para os 4 endpoints em `app/config/api.php` e asserções correspondentes em `ApiConfigTest.php`.
- **Testes:**
  - Unitários (`tests/Unit/Shared/Auth/`): `PasswordAuthenticatorTest` (usuário inexistente, vazio, inativo sem upgrade MD5, senha errada bcrypt/MD5, bcrypt válido, upgrade MD5 ativo, perfis restritos e os 5 papéis irrestritos, usuário sem escola, `resolveActiveUser`), `UserAuthInputsTest` (`AcademicYearPolicy` out/nov e validação por campo), `UserAuthServicesTest` (`LoginWithPasswordService`, `RefreshUserTokenService` incluindo revogação da família no 403 por escola removida e 429, `LogoutSessionService` e `SwitchUserContextService`) e `RefreshTokenServiceTest` (`revokeSession` e `updateSessionContext`).
  - Integração (`tests/Integration/Shared/Auth/UserIdentityPasswordTest.php`): upgrade MD5 → bcrypt no MySQL de teste em transação desfeita, garantia de não-upgrade para inativo, herança RBAC (`auth_item_child`) e estados de sessão do `UserIdentity`.
  - Contrato OpenAPI PSR-7 (`tests/Api/Auth/AuthContractTest.php`): ciclo completo login → `/ping` → `/auth/context` (escola válida, 403 escola inválida, 422 ano/campos) → `/auth/refresh` (rotação preservando contexto atualizado) → reuso de refresh revogando toda a família (401) → `/auth/logout` (204 idempotente revogando refresh), upgrade MD5 no login, erros 401 indistinguíveis, 400/415/422, 429 com `Retry-After` e 403 para token M2M / 405 para `GET`.

### Decisões aprovadas pelo coordenador
1. **Escopo de pessoa:** fixado em **`app:user`** (`UserScopes::APP_USER`), documentado em `v1.yaml` para uso em `R4-API-02` (`/me`, `/me/classrooms`) e `R5-API-01`. Papéis RBAC continuam fora do JWT.
2. **Usuário sem escola vinculada, `auth/logout` e `auth/context`:** login permite `school: null` (espelhando `UserIdentity`); `auth/logout` exige Bearer de pessoa (`app:user`) e revoga toda a família do `sid` (204 idempotente); `auth/context` exige Bearer de pessoa (`app:user`), valida escola/ano, atualiza `school_fk`/`year` no refresh ativo da família e reemite o access token com o mesmo `sid`.

### Pendências e achados fora de escopo (registrados conforme o card)
- **Cópia duplicada de `UserIdentity` no módulo `schoolreport`:** `app/modules/schoolreport/components/UserIdentity.php` mantém lógica própria de autenticação legada (fora do `write_scope`; tratar em card futuro do módulo `schoolreport`).
- **Bug latente em `app/models/LoginForm.php` (L66–L71):** `LoginForm::login()` chama `$this->_identity->setState('year', $this->year)` na L66 **antes** de verificar `if ($this->_identity === null)` na L67 (fora do `write_scope` / `app/models/**` em `forbidden`; registrar issue para corrigir no épico web).
- **Rate limit nginx para `/api/v1/auth/login` e `/api/v1/auth/refresh`:** `AuthRateLimiter` em PHP/MySQL já protege ambos os endpoints (10/min por IP+usuário e 30/min por IP); espelhar `limit_req` no `docker/nginx/default.conf` (fora do `write_scope`) pode ser tratado em card de infra.

### Gates executados
- `npm run api:lint` → 0 erros, 0 avisos (`v1.yaml` válido e parseável por `league/openapi-psr7-validator`).
- `php-cs-fixer` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php` nos arquivos alterados) → 0 diffs.
- `phpstan/run-src.sh` (`max`, baseline zero) → `[OK] No errors`.
- `phpstan.legacy.neon` (`AuthController.php`, `UserIdentity.php`, `app/config/api.php`) → `[OK] No errors`.
- `phpunit --testsuite Unit --filter Auth` → **55 tests, 346 assertions OK** (e suíte `Unit` completa: 517 tests, 0 falhas).
- `phpunit -c tests/Api/phpunit.xml` (OAuth + Foods + Auth) → **14 tests, 612 assertions OK**.
- `phpunit --testsuite Integration --filter "ContainerServicesTest|UserIdentity|ApiConfigTest|ApiAuth"` → **15 tests, 184 assertions OK**.

### Rollback
- Reverter o PR `task/R4-API-01` remove `AuthController`, as regras `api/v1/auth/*` de `app/config/api.php`, os novos arquivos em `app/src/Shared/Auth/` e restaura `app/components/UserIdentity.php` ao estado anterior sem alterações de schema no banco.
