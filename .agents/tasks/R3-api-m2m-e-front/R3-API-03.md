---
id: R3-API-03
title: "API: JWT por tenant, refresh rotativo, tabelas de autenticação e comando apiclient"
release: R3
module: plataforma
type: api
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R3-API-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B4: JWT e credenciais) e seção 14 (B4/B5)"
write_scope:
  - app/src/Shared/Auth/**
  - app/commands/ApiClientCommand.php
  - app/migrations/*/v*_api_auth_tables.sql
  - composer.json
  - composer.lock
  - tests/Unit/Shared/Auth/**
  - tests/Integration/Shared/Auth/**
read_only:
  - app/src/Shared/Infrastructure/Yii/ApiWebUser.php
  - app/commands/SqlMigrationCommand.php
  - app/components/PasswordHasher.php
  - app/components/UserIdentity.php
  - app/models/Users.php
  - app/config/console.php
forbidden:
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer require lcobucci/jwt:^5 --dry-run   (resolve com o composer.lock atual) e composer validate --strict"
  - "composer migrate:dry app/migrations/<versão>/v<versão>_api_auth_tables.sql -- --dry-run   (sem erro; rodar duas vezes após aplicar: idempotente)"
  - "composer analyse"
  - "composer test:unit -- --filter Auth"
  - "composer test:integration -- --filter Auth"
---

# R3-API-03: API: JWT por tenant, refresh rotativo, tabelas de autenticação e comando apiclient

## Contexto
**Card do coordenador:** altera `composer.json` e `composer.lock` (`lcobucci/jwt`, hoje ausente) e pede variáveis de ambiente no deploy. Mexe em autenticação, tokens e migration: revisão humana obrigatória.

Decisões do plano (B4), todas a implementar aqui:
- HS256 com chave **derivada por tenant**: `hash_hkdf('sha256', $master[$kid], 32, 'tag-jwt:' . INSTANCE)`. `INSTANCE` vem de `instance.php` (≈L42) e muda por subdomínio, então token de um tenant não valida em outro.
- Chaves no env: `JWT_KEYS` (mapa `kid` → segredo mestre, ≥ 32 bytes) e `JWT_ACTIVE_KID`. Rotação por `kid`: assina com o ativo e valida com qualquer um listado. Sem chave ou chave curta, falha fechada (500), nunca um padrão embutido.
- Claims: `iss` = host, `aud` = `INSTANCE`, `sub` = `user:<id>` ou `client:<id>`, `jti` (`ramsey/uuid` já está instalado), `iat`/`nbf`/`exp` (15 min), `scope`, `sid`, e `school`/`year` só em token de pessoa. **Papéis não vão no token** (o `ApiController` os consulta no `authManager`).
- Refresh: opaco de 256 bits, guardado como SHA-256, rotaciona a cada uso; reuso de token já trocado **revoga a família**; expira em 30 dias de ociosidade ou 90 dias absolutos; revoga se o usuário trocar a senha ou for desativado.
- Cada `api_client` tem um usuário de serviço (senha inutilizável, sem papel RBAC) para registrar a autoria.

Fatos do código a considerar:
- `config.php` fixa `date_default_timezone_set('America/Sao_Paulo')` (≈L40). Use relógio em UTC (`DateTimeImmutable` com `UTC`) e injete o relógio (`Psr\Clock\ClockInterface`) para testar expiração.
- `UserIdentity` só aceita senha por `password_verify` (≈L27) e trata hash MD5 de 32 hex como legado (`isMd5`, ≈L5 e ≈L15). A senha do usuário de serviço não pode ser nenhum dos dois formatos válidos. `app/components/PasswordHasher.php` tem `bcriptHash()` (≈L9) para o segredo do cliente, ou use `password_hash` direto.
- A tabela `users` (`app/models/Users.php`, colunas `id`, `name`, `username`, `password`, `active`) é a do usuário de serviço. **Confirmar** o tipo de `users.id` e as colunas `NOT NULL` no schema de teste do R1-TEST-01.
- O console (`app/config/console.php` ≈L3–L8) fixa o banco `demo.tag.ong.br` e não define `INSTANCE`. O comando precisa de `--tenant=<subdominio>` e abrir a conexão do tenant como o `SqlMigrationCommand` faz (PDO em `getTagDatabases()`/`executeSqlOnDatabase()`).
- O `SqlMigrationCommand` roda em todos os bancos `%.tag.ong.br`, divide o arquivo por `;` fora de aspas e **não** usa transação. Comentário SQL com apóstrofo, aspas ou `;` quebra a divisão.
- Convenção de pasta: `app/migrations/<versão>/v<versão>_<nome>.sql`; `TAG_VERSION` está em `config.php` (≈L11). **Confirmar a versão do release R3** com o coordenador.

## Objetivo
Emitir e validar JWT por tenant, rotacionar refresh tokens, ter as três tabelas em todos os tenants e permitir criar clientes M2M pelo console.

## Passos
1. `composer require lcobucci/jwt:^5` (validar antes com `--dry-run`; o projeto tem `minimum-stability: dev` e Guzzle 6).
2. Migration SQL idempotente (`CREATE TABLE IF NOT EXISTS`, `utf8mb4`, InnoDB, chaves únicas):
   - `api_client`: `id`, `client_id` (UUID, único), `name`, `secret_hash`, `scopes`, `allowed_schools` (nulo = todas), `service_user_fk` (→ `users.id`), `active`, `created_at`, `last_used_at`;
   - `api_refresh_token`: `id`, `token_hash` (SHA-256, único), `family_id`, `user_fk`, `sid`, `school_fk`, `year`, `created_at`, `last_used_at`, `idle_expires_at`, `absolute_expires_at`, `used_at`, `revoked_at`, `replaced_by_fk`, `credential_fingerprint`;
   - `api_auth_attempt`: `bucket` (hash do IP + client), `window_start`, `attempts`; chave única (`bucket`, `window_start`) para o upsert atômico do R3-API-04.
3. `Tag\Shared\Auth\Jwt\{KeyRing, JwtIssuer, JwtVerifier, AccessToken}`: o `KeyRing` lê o env e deriva a chave por tenant; o `JwtVerifier` só aceita HS256, exige `kid` conhecido, `aud == INSTANCE`, `iss` do host, `nbf`/`exp` com tolerância de 30 s e rejeita `alg: none`.
4. `Tag\Shared\Auth\RefreshToken\*`: serviço de aplicação (sem Yii) com repositório em `Infrastructure/Yii`. Rotação em transação (`TransactionManager`), detecção de reuso, expirações e revogação. Troca de senha e desativação: grave `credential_fingerprint = HMAC(users.password)` com a chave do tenant e compare no refresh; divergência ou `active = 0` revoga a família. Registre no Handoff se a pessoa responsável prefere outro mecanismo.
5. `app/commands/ApiClientCommand.php` (`yiic apiclient create --name= --scopes= [--allowed-schools=] --tenant=`): cria o usuário de serviço (`username` `api-client-<uuid curto>`, senha `'!' . bin2hex(random_bytes(32))`, `active=1`, sem `auth_assignment` nem `users_school`), gera `client_id` e segredo de 256 bits, grava `password_hash` e **exibe o segredo uma única vez**. Comandos `list` e `revoke` (desativa cliente e usuário).
6. `tag-qa`: testes unitários (derivação por tenant, token do tenant A rejeitado no B, `exp`/`nbf`, `kid` rotacionado, `alg` trocado, reuso de refresh revoga a família, expirações ociosa e absoluta) com relógio falso; de integração (repositório e migration aplicada duas vezes sem erro).

## Fora de escopo
- Os endpoints HTTP `oauth/token`, `auth/login`, `auth/refresh` (R3-API-04 e R4-API-01) e o limite de tentativas.
- Gancho nos fluxos web de troca de senha (`app/models/**` e o systemadmin ficam intocados).
- Colocar segredos no repositório ou no `docker-compose.yml`.

## Critérios de aceite
- [x] Token emitido para o tenant `DEMO` não valida com `INSTANCE=OUTRO` (teste unitário).
- [x] Refresh reutilizado revoga a família inteira (teste).
- [x] A migration roda duas vezes sem erro; `--dry-run` lista todos os tenants.
- [x] O segredo do cliente só aparece na saída de `create` e só o `password_hash` fica no banco.
- [x] Nenhum segredo, chave ou token literal no repositório (`git grep`).
- [x] `composer validate --strict` e `composer analyse` verdes; `app/src` em nível max, sem baseline. _(Ver nota no Handoff sobre avisos pré-existentes do `composer.json` raiz no modo `--strict`.)_

## Como verificar
```bash
composer validate --strict && composer analyse
composer migrate:dry app/migrations/<versão>/v<versão>_api_auth_tables.sql -- --dry-run
docker exec tag-app php /app/app/yiic apiclient create --name=teste --scopes=foods.requests:write --tenant=demo   # imprime o segredo uma vez
composer test:unit -- --filter Auth && composer test:integration -- --filter Auth
```

## Handoff

### Feito
- **Dependência Composer (`composer.json`, `composer.lock`):**
  - Adicionado `lcobucci/jwt:^5` (`5.6.2`) e sua dependência transitiva `psr/clock` (`1.0.0`) após validação com `--dry-run` (0 atualizações/remoções de pacotes existentes, 0 avisos de segurança).
- **Migration SQL idempotente (`app/migrations/3.15.6/v3.15.6_api_auth_tables.sql`):**
  - Alinhada a `TAG_VERSION = '3.15.6'` em `config.php`; comentários sem apóstrofos, aspas ou `;` para compatibilidade com o divisor de statements do `SqlMigrationCommand`.
  - Cria `api_client`, `api_refresh_token` e `api_auth_attempt` (`CREATE TABLE IF NOT EXISTS`, `InnoDB`, `utf8mb4_unicode_ci`, FKs `INT` compatíveis com `users.id` em `utf8mb3`, índices únicos em `client_id`, `token_hash` e `(bucket, window_start)`).
- **Relógio UTC e JWT por tenant (`app/src/Shared/Auth/`):**
  - `SystemUtcClock` (`Psr\Clock\ClockInterface` sempre em `UTC`, isolando o `date_default_timezone_set('America/Sao_Paulo')` de `config.php`).
  - `Jwt\KeyRing` + `Jwt\KeyRingException`: lê `JWT_KEYS` (JSON `{"kid":"secret"}` ou lista `kid:secret`, com suporte a `base64:`) e `JWT_ACTIVE_KID`; exige segredos >= 32 bytes; falha fechada com `RuntimeException` (500 via `ApiExceptionMapper`) se ausente/curto; deriva chave por tenant com `hash_hkdf('sha256', $master[$kid], 32, 'tag-jwt:' . $tenant)`; calcula e verifica `credential_fingerprint` suportando rotação de `kid`.
  - `Jwt\AccessToken`, `Jwt\JwtIssuer`, `Jwt\JwtVerifier`: HS256 exclusivamente (rejeita `alg: none` e outros algoritmos), `kid` obrigatório e conhecido no `KeyRing`, `iss` = host, `aud` = tenant (`INSTANCE`), `sub` = `user:<id>` ou `client:<id>`, `jti` via `ramsey/uuid`, `iat`/`nbf`/`exp` (15 min em UTC, tolerância 30 s), `scope`, `sid`, `school`/`year` somente em token de usuário e **sem papéis RBAC** no token.
- **Refresh token rotativo (`app/src/Shared/Auth/RefreshToken/`):**
  - `RefreshTokenService`, `RefreshTokenRecord`, `UserCredentialState`, `IssuedRefreshToken`, `RefreshTokenRepository`: token opaco de 256 bits persistido apenas como SHA-256; rotação em transação (`TransactionManager`); expira em 30 dias de ociosidade ou 90 dias absolutos; detecção de reuso, troca de senha (`credential_fingerprint`) ou desativação do usuário revogam toda a família e confirmam a transação antes de lançar `AccessDeniedException(..., 401)`.
  - Infraestrutura Yii: `Infrastructure\Yii\YiiRefreshTokenRepository` sobre `CDbConnection` (`SELECT ... FOR UPDATE`, timestamps UTC, resolvendo `Yii::app()->getDb()` por padrão como o `YiiTransactionManager` já existente).
- **Gestão de clientes M2M e comando CLI (`app/src/Shared/Auth/ApiClient/` e `app/commands/ApiClientCommand.php`):**
  - `ApiClientManager`, `ApiClientRepository`, `ApiClientSummary`, `CreatedApiClient`, `Infrastructure\Yii\YiiApiClientRepository` (sobre `CDbConnection`, reutilizando `Tag\Shared\Infrastructure\Yii\YiiTransactionManager`).
  - `yiic apiclient create|list|revoke --tenant=<subdominio>`: usa actions nativas do `CConsoleCommand` (`actionIndex`, `actionCreate`, `actionList`, `actionRevoke`) com normalização das opções kebab-case em `resolveRequest()`, conexão por tenant via `CDbConnection`, cria usuário de serviço (`api-client-<16 hex>`, senha `'!' . bin2hex(random_bytes(32))` incompatível com bcrypt e MD5, `active = 1`, sem `auth_assignment` nem `users_school`), gera `client_id` (UUID v4) e segredo de 256 bits armazenado apenas como `password_hash(..., PASSWORD_BCRYPT, ['cost' => 10])`, imprime o segredo uma única vez no `create` e desativa cliente + usuário de serviço no `revoke`.
  - `ApiClientCommand::init()` lê `HOST_DB_TAG`, `USER_DB_TAG` e `PWD_DB_TAG` diretamente do ambiente (sem abrir `Yii::app()->db` de `demo.tag.ong.br`), funcionando em qualquer servidor/ambiente de tenants.
- **Testes (`tests/Unit/Shared/Auth/` e `tests/Integration/Shared/Auth/`):**
  - Unitários (sem Yii): `FixedClock`, `KeyRingTest`, `JwtIssuerAndVerifierTest`, `RefreshTokenServiceTest`, `ApiClientManagerTest`.
  - Integração (MySQL de teste `test.tag.ong.br` via `YiiTestBootstrapper` + `Yii::app()->getDb()` + `YiiTransactionManager`): `ApiAuthMigrationAndRepositoriesTest` (idempotência da migration executada duas vezes, rotação/reuso/revogação de refresh no banco, `create`/`list`/`revoke` de `api_client` e isolamento do usuário de serviço) e `ApiClientCommandTest` (`resolveRequest` kebab-case e validação fail-closed das opções).

### Decisões técnicas e pontos para revisão humana (`human_review: obrigatoria`)
1. **Mecanismo de invalidação por troca de senha (`credential_fingerprint`):** implementado exatamente conforme o Passo 4 (`HMAC-SHA256(users.password)` com a chave derivada do tenant, verificada contra todos os `kid` ativos/anteriores do `KeyRing` para não derrubar sessões durante rotação de chave). Caso a pessoa responsável prefira coluna dedicada (`password_changed_at` / versão de credencial em `users`), isso exigiria alterar `app/models/**` (fora de escopo aqui) e pode ser trocado em card futuro sem mudar o contrato do `RefreshTokenService`.
2. **Versão da pasta da migration:** usada `app/migrations/3.15.6/v3.15.6_api_auth_tables.sql` por corresponder ao `TAG_VERSION` atual em `config.php`. Confirmar com o coordenador se o release R3 manterá `3.15.6` ou será promovido de pasta antes do deploy.
3. **Alocação dos repositórios Yii em `app/src/Shared/Auth/*/Infrastructure/Yii/`:** mantidos dentro de `app/src/Shared/Auth/**` para respeitar estritamente o `write_scope` do card, usando `CDbConnection` (`Yii::app()->getDb()` por padrão) e reutilizando o `YiiTransactionManager` existente em `app/src/Shared/Infrastructure/Yii/`, prontos para autowiring no `ContainerFactory` em `R3-API-04`.
4. **Commit antes da exceção 401 no reuso de refresh:** `RefreshTokenService::rotate()` retorna o resultado da transação após gravar `revoked_at` na família inteira e só lança `AccessDeniedException(..., 401)` fora de `TransactionManager::transactional()`, impedindo que um rollback desfaça a revogação de segurança.
5. **Variáveis de ambiente exigidas no deploy:** `JWT_KEYS` (mapa JSON ou pares `kid:secret`, cada segredo >= 32 bytes; aceita prefixo `base64:`) e `JWT_ACTIVE_KID`. Sem elas, o sistema falha fechado (HTTP 500).
6. **`composer validate --strict`:** `composer validate --no-check-publish --no-check-lock` passa sem erros; o modo `--strict` retorna código 2 apenas por pendências pré-existentes no `composer.json` raiz (`name` e `description` ausentes, `license` ausente, constraints exatas em `jms/serializer` e `yiisoft/yii`), não introduzidas por este card.

### Gates executados
- `docker exec tag-app composer require lcobucci/jwt:^5 --dry-run` → OK (0 updates/removals).
- `docker exec tag-app composer validate --no-check-publish --no-check-lock` → OK (apenas avisos pré-existentes).
- `docker exec tag-app php /app/app/yiic sqlmigration run /app/app/migrations/3.15.6/v3.15.6_api_auth_tables.sql --dry-run` → OK (lista tenants `%.tag.ong.br`).
- Execução da migration 2x seguidas em `test.tag.ong.br` → OK (idempotente, coberto também por `ApiAuthMigrationAndRepositoriesTest`).
- Smoke CLI real (`yiic apiclient create`, `list`, `revoke` contra `mysql-test` com `--tenant=test`) → OK (segredo exibido apenas no `create`, hash bcrypt salvo no banco, `revoke` desativa cliente e usuário de serviço; registro de smoke removido ao final).
- `php-cs-fixer --config=.php-cs-fixer.src.php --dry-run --diff` e `.php-cs-fixer.dist.php --dry-run --diff app/commands/ApiClientCommand.php` → OK (0 diffs; `.php-cs-fixer.dist.php` global sofre erro de I/O do mount Windows em `app/gii/.../semantic/dist/themes/basic/assets`, não relacionado).
- `composer run analyse` (`phpstan.src.neon` nível `max` sem baseline + `phpstan.legacy.neon`) → `[OK] No errors`.
- `composer test:unit -- --filter Auth` → `OK (18 tests, 101 assertions)` (e com `SmokeTest`: `21 tests, 119 assertions`).
- `composer test:integration -- --filter Auth` → `OK (17 tests, 149 assertions)`.
- `git grep` por segredos/chaves/JWTs literais em `app/src/Shared/Auth`, `app/commands/ApiClientCommand.php`, `app/migrations/3.15.6` → 0 ocorrências.
- Revisão `tag-plan-guardian` (Rodada 2 após ajustes do commit `1ad82e047`) → **APROVADO** (0 bloqueantes, 0 importantes, 0 sugestões).

### Pendências / próximos passos
- `R3-API-04` conectará `KeyRing`, `JwtIssuer`, `JwtVerifier`, `RefreshTokenService`, `ApiClientManager` e `api_auth_attempt` aos endpoints HTTP (`oauth/token`, `auth/login`, `auth/refresh`, `auth/logout`) e ao `Authenticator` do módulo `api`.
- Configurar `JWT_KEYS` e `JWT_ACTIVE_KID` nos ambientes de homologação e produção antes de habilitar endpoints da API.
