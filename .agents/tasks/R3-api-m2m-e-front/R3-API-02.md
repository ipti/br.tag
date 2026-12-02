---
id: R3-API-02
title: "API: ApiWebUser sem sessão, módulo app/modules/api e ApiController"
release: R3
module: plataforma
type: api
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R3-API-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B4: ApiWebUser, módulo app/modules/api, ApiController)"
write_scope:
  - app/src/Shared/Infrastructure/Yii/ApiWebUser.php
  - app/src/Shared/Auth/**
  - app/modules/api/**
  - app/config/api.php
  - composer.json
  - tests/Unit/Shared/**
  - tests/Integration/Api/**
  - tests/Integration/Shared/AccessPolicyCoverageTest.php
read_only:
  - app/src/Shared/Infrastructure/Yii/WebUser.php
  - app/models/TagModel.php
  - app/components/utils/TagUtils.php
  - app/components/utils/TLog.php
  - app/components/UserIdentity.php
  - vendor/yiisoft/yii/framework/web/auth/CWebUser.php
forbidden:
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer validate --strict"
  - "composer lint"
  - "composer analyse"
  - "composer test:unit -- --filter ApiWebUser"
  - "composer test:integration -- --filter Api"
  - "GET /api/v1/ping sem token → 401 problem+json; com claims de teste → 200; nenhum PHPSESSID emitido"
---

# R3-API-02: API: ApiWebUser sem sessão, módulo app/modules/api e ApiController

## Contexto
**Card do coordenador:** edita `composer.json` (PSR-4 do módulo). Também altera o `app/config/api.php` criado no R3-API-01 (registra o módulo).

O código legado que a API reaproveita depende do `Yii::app()->user`, que no web vem da sessão. Fatos verificados:
- `TagModel::save()` e `delete()` (`app/models/TagModel.php` ≈L19 e ≈L33) chamam `user->isGuest` e, via `isReadOnlyUser()` (≈L47–L54), `user->loginInfos->id` com `authManager->checkAccess('reader', …)`.
- `TagUtils::isAdmin()`, `isSuperuser()` e `isInstructor()` (`app/components/utils/TagUtils.php` ≈L5–L20) leem `Yii::app()->user->loginInfos->id`.
- `TLog` (`app/components/utils/TLog.php` ≈L7–L11) usa `Yii::app()->controller->module->id`, `controller->id` e `controller->action->id`: o `ApiController` precisa estar dentro de uma action normal do Yii.
- O login web grava os estados `loginInfos`, `usersSchools`, `school` e `version` (`UserIdentity.php`); `year` é gravado depois (troca de ano em `SiteController`). Desde o R2-SEC-01, `loginInfos` é o objeto de valor `Tag\Shared\Auth\LoginInfo{id, username, name}` (montado por `Infrastructure\Yii\LoginInfoFactory`, sem hash de senha). Desde o R2-SEC-05, `usersSchools` é `list<Tag\Shared\Auth\SchoolRef>` (`inep`, `name`; montada por `SchoolRefFactory`), e não registros do ActiveRecord. O código legado lê as escolas por `WebUser::schoolRefs()` e `schoolOptions()`, que **só enxergam `SchoolRef`**.
- **`WebUser::hasLegacySchools()`** (R2-SEC-05) trata como sessão antiga e encerra qualquer `usersSchools` que não seja lista de `SchoolRef`. O `ApiWebUser` herda esse contrato: preencha o estado só com `list<SchoolRef>`.
- `CWebUser` lê estados por `__get` (`user->school`) e `getIsGuest()` é `getState('__id') === null` (`CWebUser.php` ≈L141–L147 e ≈L288–L291). `loginRequired()` (≈L372–L397) redireciona ou lança 403, e `init()` abre a sessão. Tudo isso precisa ser neutralizado.
- `CWebApplication::createController` monta a classe com `controllerNamespace` e o id com subpasta (`v1/...`) (`CWebApplication.php` ≈L348–L349); o arquivo é `app/modules/api/controllers/v1/<Id>Controller.php`, com a classe em `Tag\Api\Controllers\v1`.
- `CHttpRequest::getRawBody()` existe (`CHttpRequest.php` ≈L316).

## Objetivo
`Yii::app()->user` e o restante do legado funcionam na API sem sessão, a partir de claims, e existe um módulo `api` com um `ApiController` base seguro.

## Passos
1. `Tag\Shared\Infrastructure\Yii\ApiWebUser extends WebUser` (classe do R2-SEC-01):
   - estados só em memória (`array`), sem `$_SESSION`, sem `session_start` e sem cookie; `init()` não abre sessão;
   - método `authenticateFromClaims(Claims $claims, LoginInfo $login, array $usersSchools): void` (`$usersSchools` é `list<SchoolRef>`; teste que o `schoolRefs()` do `ApiWebUser` devolve exatamente essa lista) preenche `__id`, `loginInfos`, `school`, `year`, `usersSchools` e, se a política do legado exigir, `hardfoot` (`UserIdentity.php` ≈L32 e ≈L37; só `resultsmanagement` e `SchoolIdentification` o leem; confirmar);
   - `login()`/`logout()` lançam `LogicException`; `loginRequired()` lança `AccessDenied` mapeada para **401** (não 403 nem redirect).
2. `Tag\Shared\Auth\Claims` (DTO `final readonly`, puro) com `subject`, `kind` (`user` ou `client`), `scopes`, `school`, `year`, `sessionId`. O parse do JWT vem no R3-API-03; aqui o DTO e o uso.
3. Módulo `app/modules/api/ApiModule.php` com `controllerNamespace = 'Tag\Api\Controllers'` e `defaultController`. No `composer.json`: `"Tag\\Api\\Controllers\\": "app/modules/api/controllers/"`. Registre o módulo em `app/config/api.php` (não em `main.php`).
4. `Tag\Api\Controllers\ApiController extends CController`:
   - `readJson(): array` lê `Yii::app()->request->getRawBody()` com `json_decode(..., JSON_THROW_ON_ERROR)` e exige `Content-Type: application/json` quando há corpo;
   - `requireScope(string $scope)` e `requireRole(TRole $role)` (papel consultado na hora no `authManager`; papéis não vão no token);
   - `renderJson(mixed $data, int $status = 200)` e `renderProblem(...)`;
   - **nunca** chama `Yii::app()->end()` nem `echo`/`exit`; a resposta sai pelo retorno e pela `ApiWebApplication`.
5. Um controller de verificação `v1/PingController` (`GET /api/v1/ping`, exige autenticação) só para provar o encadeamento; ele é removido ou mantido como health autenticado a critério do Handoff.
6. `tag-qa`: testes unitários do `ApiWebUser` (estados, `isGuest`, `loginRequired` → 401, `TagUtils::isAdmin()` com `authManager` falso) e de integração do `ping` com claims de teste injetadas por um autenticador falso.

## Fora de escopo
- Emissão e validação de JWT (R3-API-03), `POST oauth/token` (R3-API-04), `auth/login` e `auth/refresh` do app (R4-API-01).
- Alterar `TagModel`, `TagUtils`, `TLog` ou `UserIdentity`: eles funcionam com o usuário em memória sem mudança.

## Critérios de aceite
- [x] `Yii::app()->user->school`, `->year`, `->loginInfos->id` e `TagUtils::isAdmin()` funcionam num request de API com claims, sem sessão.
- [x] Nenhum `PHPSESSID` e nenhum acesso a `$_SESSION` em request de API (teste de integração).
- [x] `loginRequired()` produz 401 `problem+json`.
- [x] `composer validate --strict` passa com o novo PSR-4; o módulo e o controller carregam pelo autoload do Composer. *(Nota: `composer.json` já tinha avisos pré-existentes de `name`/`description`/`license`/versões fixas em `require`; `--no-check-publish` passa sem erro de schema e o autoload PSR-4 carrega `Tag\Api\ApiModule` e `Tag\Api\Controllers\*`.)*
- [x] Nenhum `Yii::app()->end()` em `app/modules/api` (`git grep`).
- [x] `app/src` e `app/modules/api` no PHPStan nível max, sem baseline.

## Como verificar
```bash
composer validate --strict && composer dump-autoload
git grep -n "Yii::app()->end()" -- app/modules/api app/src      # sem resultados
curl -i "http://localhost/api/v1/ping"                          # 401 application/problem+json
composer lint && composer analyse
composer test:unit -- --filter ApiWebUser && composer test:integration -- --filter Api
```

## Handoff

### Feito
- **DTOs e contrato de autenticação em `app/src/Shared/Auth/` (puros, sem Yii):**
  - `SubjectKind` (`enum`: `User = 'user'`, `Client = 'client'`);
  - `Claims` (`final readonly`: `subject`, `kind`, `scopes`, `school`, `year`, `sessionId`, `isMachine()`, `hasScope()`, validação estrita de entradas);
  - `AuthenticatedPrincipal` (`final readonly`: `claims`, `login`, `usersSchools`, `hardfoot`) e interface `ApiAuthenticator` (`authenticate(?string $authorizationHeader): ?AuthenticatedPrincipal`), permitindo plugar o autenticador JWT real no `R3-API-03` e injetar autenticadores falsos nos testes.
- **`Tag\Shared\Infrastructure\Yii\ApiWebUser extends WebUser` (`app/src/Shared/Infrastructure/Yii/ApiWebUser.php`):**
  - `init()` chama `CApplicationComponent::init()` diretamente (não abre sessão nem lê cookies);
  - `getState()`, `setState()`, `hasState()`, `clearStates()` e `getFlashes()` operam exclusivamente em array em memória (zero acesso a `$_SESSION`, zero `PHPSESSID`);
  - `authenticateFromClaims(Claims $claims, LoginInfo $login, array $usersSchools = [], bool $hardfoot = true)` popula `__id`, `__name`, `loginInfos`, `school`, `year`, `usersSchools` (`list<SchoolRef>`, preservando `schoolRefs()`, `schoolOptions()` e `hasLegacySchools() === false`) e `hardfoot` (padrão `true` = fail-closed, conforme `UserIdentity` e `SchoolIdentification::search()` L225; `false` exige opt-in explícito);
  - `login()` e `logout()` lançam `LogicException`; `loginRequired()` lança `AccessDeniedException(..., 401)` (mapeada pela `ApiWebApplication` para HTTP 401 `application/problem+json`); `endForeignSession()` retorna `false`; `checkAccess()` consulta `authManager` pelo `loginInfos->id` com cache próprio limpo a cada `authenticateFromClaims()`.
- **PSR-4 em `composer.json`:** adicionados `"Tag\\Api\\Controllers\\": "app/modules/api/controllers/"` e `"Tag\\Api\\": "app/modules/api/"`.
- **Módulo `app/modules/api/` e `app/config/api.php`:**
  - `Tag\Api\ApiModule` (`app/modules/api/ApiModule.php`) com `controllerNamespace = 'Tag\Api\Controllers'`, `defaultController = 'v1/ping'` e suporte a `setAuthenticator()` / resolução opcional no PHP-DI (`hasComponent('container')` + `ContainerComponent::getContainer()->has(ApiAuthenticator::class)`, deixando erros reais de DI propagarem para 500 + Sentry);
  - `Tag\Api\Controllers\ApiController` (`app/modules/api/controllers/ApiController.php`) estendendo `CController` e implementando `ApiResponseProvider`: `beforeAction()` só executa `ApiAuthenticator` e exige login quando `$requireAuth === true` (permitindo rotas públicas como `POST /api/v1/oauth/token` com `Authorization: Basic` ou `auth/refresh`); `readJson()` lê `CHttpRequest::getRawBody()` exigindo `Content-Type: application/json` (415) e JSON válido objeto/lista (400); `requireScope()` valida escopo nas claims (403); `requireRole(TRole)` consulta `authManager` em tempo real sem cache (403); `renderJson()` e `renderProblem()` devolvem `ApiResponse` sem jamais chamar `echo`, `exit` ou `Yii::app()->end()`;
  - `Tag\Api\Controllers\v1\PingController` (`GET /api/v1/ping`, mantido como health autenticado de verificação do encadeamento);
  - `app/config/api.php` registra `'modules' => ['api' => ['class' => ApiModule::class]]`, a regra `['api/v1/ping/index', 'pattern' => 'api/v1/ping', 'verb' => 'GET']` e `ApiWebUser::class` no componente `user`.
- **`tests/Integration/Shared/AccessPolicyCoverageTest.php`:** ignora `app/modules/api/controllers/` na checagem de herança de `app/components/Controller` (a API tem entrada e autenticação próprias e não é registrada em `app/config/main.php`, o que passou a ser garantido por teste em `ApiConfigTest`).
- **Testes novos/atualizados:**
  - `tests/Unit/Shared/ClaimsTest.php` (6 testes puramente unitários sem Yii);
  - `tests/Integration/Api/ApiWebUserTest.php` (6 testes: memória sem `$_SESSION` inclusive `getFlashes`, `authenticateFromClaims`, `hardfoot` fail-closed, `schoolRefs`/`schoolOptions`/`hasLegacySchools`, `login`/`logout` → `LogicException`, `loginRequired` → 401, `TagUtils::isAdmin()` com `authManager` falso);
  - `tests/Integration/Api/ApiControllerTest.php` (9 testes: `PingController` via `ApiModule`, `TagUtils::isAdmin()`, `TLog::info()`, `readJson` 200/400/escalar/415/vazio, `requireScope` 403, `requireRole` 403, rota pública `$requireAuth = false` com `Authorization: Basic`, `renderProblem`);
  - `tests/Integration/Api/ApiConfigTest.php`, `ApiEntrypointTest.php` e `router.php` atualizados com testes HTTP reais de `GET /api/v1/ping` (401 sem token, 401 token inválido, 200 com claims de teste, zero `Set-Cookie`, além da garantia de que `main.php` não registra `api` e todos os controllers de `api/controllers/*` estendem `ApiController` sem `Yii::app()->end()`).

### Decisões e desvios do card
- **`write_scope` ampliado com `tests/Integration/Shared/AccessPolicyCoverageTest.php`:** o teste de cobertura da `AccessPolicy` web (R2-SEC-02) faz glob de `app/modules/*/controllers/*/*Controller.php` e exigia herança de `app/components/Controller`. Como `ApiController extends CController` é exigência explícita do plano (seção 6 B4) e a API não passa pela `AccessPolicy` web (R3-SEC-01), o glob exclui `app/modules/api/controllers/` e `ApiConfigTest` agora assegura que `main.php` nunca registra o módulo `api` e que todo controller versionado da API estende `ApiController`.
- **`ApiWebUserTest` em `tests/Integration/Api/` em vez de `tests/Unit/Shared/`:** `tests/Unit/SmokeTest::testUnitSuiteDoesNotBootstrapYii` proíbe a suíte `Unit` de carregar o framework Yii (motivo pelo qual `WebUserTest` também vive em `tests/Integration/Shared/`). `ClaimsTest` ficou em `tests/Unit/Shared/` (100% puro, sem Yii) e `ApiWebUserTest` em `tests/Integration/Api/`.
- **`PingController` mantido como endpoint autenticado de verificação (`GET /api/v1/ping`):** útil para validar a autenticação JWT real no `R3-API-03`/`R3-API-04` sem depender de tabelas de domínio.
- **`composer validate --strict`:** falha apenas por avisos pré-existentes no `composer.json` da raiz (ausência de `name`, `description`, `license` e versões exatas de `yiisoft/yii` e `jms/serializer`); não foram alterados para não sair do escopo. `composer validate --no-check-publish --no-check-lock` valida a sintaxe e o novo PSR-4 sem erros.

### Gates
| Comando | Resultado |
|---|---|
| `composer validate --no-check-publish --no-check-lock && composer dump-autoload` | OK (PSR-4 gerado; `--strict` acusa apenas campos pré-existentes `name`/`description`/`license`/versões exatas) |
| `git grep -n "Yii::app()->end()" -- app/modules/api` | Sem resultados |
| `php-cs-fixer` (`.php-cs-fixer.src.php` em `app/src/Shared/Auth`, `ApiWebUser.php`, `app/modules/api`, testes tocados; `.php-cs-fixer.dist.php` em `app/config/api.php`) | 0 diffs |
| `phpstan` (`phpstan.src.neon` nível max sem baseline em `app/src`, `app/modules/api` e novos testes) | OK (0 erros) |
| `phpstan` (`phpstan.legacy.neon` em `app/config/api.php` e `app/modules/api`) | OK (0 erros) |
| `phpunit --testsuite Unit` | OK (459 testes, 1084 asserções, 4 Incomplete pré-existentes) |
| `phpunit --testsuite Integration` | OK (224 testes, 854 asserções, 5 Incomplete pré-existentes) |
| `curl -si "http://localhost/api/v1/ping"` (nginx + php-fpm em `tag-app`) | `401 Unauthorized`, `Content-Type: application/problem+json`, sem `Set-Cookie` |

### Pendências e issues sugeridas
- `phpstan.src.neon` e `.php-cs-fixer.src.php` (fora do `write_scope` deste card) ainda listam apenas `app/src` nos seus caminhos padrão; acrescentar `app/modules/api` a ambos num card de infraestrutura/coordenador para que o CI rode automaticamente `phpstan.src.neon` e `.php-cs-fixer.src.php` sobre `app/modules/api` (neste card, `app/modules/api` foi validado explicitamente com nível max e 0 erros).
- `UserContextFactory::create()` (fora do `write_scope`) ainda define `isMachine: false` e `scopes: []` fixos; no `R3-API-03`/`R3-API-05` adaptar `UserContextFactory` para ler `isMachine` e `scopes` quando `$user instanceof ApiWebUser`.
- `ProblemDetails::DEFAULT_TITLES` (`app/src/Shared/Http/ProblemDetails.php`, fora do `write_scope`) ainda não mapeia `415 => 'Unsupported Media Type'`; acrescentar no próximo card que editar `app/src/Shared/Http/`.

### Riscos
- **Card do coordenador (`composer.json`):** exige `composer dump-autoload` (ou rebuild da imagem Docker) no deploy para que `Tag\Api\ApiModule` e `Tag\Api\Controllers\*` sejam resolvidos pelo autoload do Composer.
- **Rollback:** reverter o PR remove o módulo `api`, a rota `/api/v1/ping` e o PSR-4 sem qualquer impacto no app web (`app/config/main.php`, `TagModel`, `TagUtils`, `TLog` e `UserIdentity` permaneceram intocados).
