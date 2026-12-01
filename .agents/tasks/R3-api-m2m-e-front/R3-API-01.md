---
id: R3-API-01
title: "API: entrada api.php, rota /api/ no nginx, app/config/api.php e ApiWebApplication"
release: R3
module: plataforma
type: api
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R0-INFRA-02, R2-SEC-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 e seção 6 (B4, como hospedar a API no Yii 1)"
write_scope:
  - api.php
  - app/config/api.php
  - app/src/Shared/Http/**
  - app/src/Shared/Infrastructure/Yii/ApiWebApplication.php
  - docker/nginx/default.conf
  - tests/Unit/Shared/Http/**
  - tests/Integration/Api/**
read_only:
  - index.php
  - instance.php
  - config.php
  - app/config/main.php
  - app/config/parts/imports.php
  - vendor/yiisoft/yii/framework/web/CUrlManager.php
  - vendor/yiisoft/yii/framework/web/CWebApplication.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - app/models/**
  - .github/workflows/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "composer test:unit -- --filter Shared/Http"
  - "curl: GET /api/v1/inexistente → 404 application/problem+json; GET /api.php?r=administrator/index → 404; OPTIONS /api/v1/x → 204 com cabeçalhos CORS"
---

# R3-API-01: API: entrada api.php, rota /api/ no nginx, app/config/api.php e ApiWebApplication

## Contexto
**Card do coordenador:** `docker/nginx/default.conf` (criado no R0-INFRA-02) é arquivo com dono. Os demais arquivos são novos.

A API roda no mesmo código e no mesmo host do web: o tenant continua vindo do host (`instance.php` ≈L14–L21: subdomínio → banco `<sub>.tag.ong.br`; `localhost` → `demo`; `INSTANCE` em ≈L42). O `index.php` carrega, nesta ordem, `yii.php`, `vendor/autoload.php`, `config.php` e `instance.php` (≈L29–L32) e só então cria a aplicação (`Yii::createWebApplication($config)->run()`, ≈L51). A ordem importa porque `config.php` chama `Yii::getVersion()` (≈L16). Os 13 `require_once` do sagres e o `FeaturesComponent` em `index.php` serão removidos pelo autoload do R1-BASE; **confirmar** o que sobrou antes de copiar.

Armadilhas verificadas no código:
- **`CUrlManager` devolve `$_GET[routeVar]` mesmo quando uma regra casa** (`CUrlManager.php` ≈L372–L374; sem regra e sem `useStrictParsing` devolve o pathInfo). Com `routeVar='r'`, `api.php?r=administrator/index` rodaria um controller web. Daí o `routeVar` neutro **e** a trava em `ApiWebApplication`.
- **Não use `CMap::mergeArray` no `urlManager`:** o `main.php` (≈L145–L209) tem regras em chaves de texto (`'<controller:\w+>/<action:\w+>'`…) que seriam mescladas. Substitua o componente inteiro.
- O `main.php` configura `modules` com o gii (≈L80–L87) e todos os módulos web, `import` de `application.controllers.*` (≈L55) e o Sentry com `before_send` que lê `Yii::app()->user->loginInfos->id` (≈L242–L253), que é `null` num request sem token. Sobrescreva esses três no `api.php`.
- `CWebApplication::createController` só aceita ids `\w+` (≈L322) e, com `caseSensitive=false`, põe o id em minúsculas (≈L324). O arquivo precisa se chamar `ucfirst(id).'Controller.php'`, e o id não tem hífen.
- Em produção `YII_ENABLE_EXCEPTION_HANDLER` pode estar `false` (`config.php` ≈L35–L37). Não dependa dele: capture a exceção em `run()`.
- Os models de módulos (por exemplo `foods.models.*`) só são importados quando o módulo web inicia (`FoodsModule.php` ≈L20). Na API o import vem de `app/config/parts/imports.php` (R1-BASE); **confirmar** que o `foods` está lá.

## Objetivo
Uma entrada HTTP separada, `api.php`, que só despacha rotas `api/...`, devolve erros em `application/problem+json` e não tem sessão, CSRF nem gii.

## Passos
1. `api.php` na raiz: mesma ordem do `index.php`, criando `Yii::createApplication(\Tag\Shared\Infrastructure\Yii\ApiWebApplication::class, $config)->run()` (`YiiBase.php` ≈L130) com `app/config/api.php`.
2. `app/config/api.php`: carregue o `main.php` e **monte** o resultado, sem mesclar:
   - `urlManager`: `urlFormat=path`, `showScriptName=false`, `useStrictParsing=true`, `routeVar` neutro (por exemplo `__route`), regras REST com `verb` (as do `api/v1` entram nos cards seguintes);
   - `modules`: só `api` (declarado no R3-API-02); sem gii, sem módulos web; `import` vindo de `parts/imports.php`, sem `application.controllers.*`;
   - `request`: o R2-SEC-03 configura no `main.php` o `TagHttpRequest` com `enableCsrfValidation=true`, e o Yii valida o CSRF em `onBeginRequest`, antes do roteamento. Substitua o componente inteiro por um `CHttpRequest` sem CSRF nem cookie validation;
   - `session`: o R2-SEC-01 cria o componente no `main.php`; remova-o (`unset`) para a API não emitir `PHPSESSID`;
   - `user`: `\Tag\Shared\Infrastructure\Yii\ApiWebUser` (a classe nasce no R3-API-02; aqui só é referenciada, a instanciação é preguiçosa);
   - `sentry`: `before_send` que não toca em `loginInfos` sem checar;
   - `errorHandler` sem `errorAction` web.
3. `Tag\Shared\Infrastructure\Yii\ApiWebApplication extends CWebApplication`: sobrescreva `createController`/`runController` para aceitar só rotas que começam com `api/` (qualquer outra → 404); trate `OPTIONS` e CORS antes do roteamento (origens permitidas vindas de `API_CORS_ORIGINS` no env; preflight 204 sem autenticação); capture `Throwable` em `run()` e responda com `Tag\Shared\Http\ProblemDetails` (classe pura: `type`, `title`, `status`, `detail`, `instance`), com status correto (400, 401, 403, 404, 405, 422, 500). 500 vai para o Sentry sem vazar stack trace.
4. nginx (`docker/nginx/default.conf`): `location ^~ /api/` encaminha ao PHP-FPM com `SCRIPT_FILENAME $document_root/api.php`. Só `index.php` e `api.php` executam PHP (B0). Confirme que o header `Authorization` chega em `HTTP_AUTHORIZATION`.
5. `tag-qa`: testes unitários do `ProblemDetails` e da trava de rota; smoke de integração (servidor embutido do PHP com router para `api.php`, como o R3-API-04 formaliza).

## Fora de escopo
- O módulo `app/modules/api` e o `ApiController` (R3-API-02), o JWT (R3-API-03), o endpoint de token e o OpenAPI (R3-API-04).
- `limit_req` no nginx (R3-API-04).
- Qualquer mudança em `index.php` e no `main.php`.

## Critérios de aceite
- [x] `/api/v1/inexistente` responde 404 com `Content-Type: application/problem+json`.
- [x] `api.php?r=administrator/index` e `api.php?__route=administrator/index` respondem 404; nenhum controller web é alcançável.
- [x] `OPTIONS` devolve 204 com CORS só para origens permitidas, sem exigir token.
- [x] Nenhum cookie `PHPSESSID` é emitido por resposta da API.
- [x] Exceção não tratada vira 500 em `problem+json` sem stack trace, mesmo com `YII_ENABLE_EXCEPTION_HANDLER=false`.
- [x] `app/src` no PHPStan nível max, sem baseline.

## Como verificar
```bash
curl -i "http://localhost/api/v1/inexistente"                    # 404 application/problem+json
curl -i "http://localhost/api.php?r=administrator/index"         # 404
curl -i -X OPTIONS "http://localhost/api/v1/x" -H "Origin: http://permitida" -H "Access-Control-Request-Method: POST"   # 204
curl -si "http://localhost/api/v1/inexistente" | grep -i set-cookie   # vazio
composer lint && composer analyse && composer test:unit -- --filter Shared/Http
```

## Handoff

### Feito
- **`api.php` (raiz):** entrada HTTP da API na mesma ordem do `index.php` (`yii.php`, `vendor/autoload.php`, `config.php`, `instance.php` — os 13 `require_once` do sagres e o `FeaturesComponent` já não existem no `index.php`), criando `Yii::createApplication(\Tag\Shared\Infrastructure\Yii\ApiWebApplication::class, $config)->run()` com `app/config/api.php`.
- **`app/config/api.php`:** parte de `app/config/main.php` **sem `CMap::mergeArray`**:
  - substitui `urlManager` inteiro (`urlFormat=path`, `showScriptName=false`, `caseSensitive=false`, `useStrictParsing=true`, `routeVar='__route'`, `rules=[]` — rotas `api/v1` entram a partir do R3-API-02);
  - `modules` vazio (`api` entra no R3-API-02; sem `gii` e sem módulos web);
  - `import` carregado de `app/config/parts/imports.php` removendo `application.controllers.*` (confirmado: `foods.models.*` não está em `parts/imports.php` porque os repositórios de `app/src/Foods/Infrastructure/Yii` carregam explicitamente via `FoodsModels::load()`, entregue no R3-FOODS-02);
  - substitui `request` inteiro por `CHttpRequest` (`enableCsrfValidation=false`, `enableCookieValidation=false`), remove `session` (`unset`, além de `assetManager`, `clientScript`, `widgetFactory`) e aponta `user` para `'Tag\Shared\Infrastructure\Yii\ApiWebUser'` (instanciação preguiçosa; nasce no R3-API-02);
  - `errorHandler.errorAction = null`, remove rotas HTML (`CProfileLogRoute`/`CWebLogRoute`) do log, desliga `sentry.jsDsn = null` (evita instanciar `CClientScript`/Raven.js em cada chamada da API) e sobrescreve `sentry.options.before_send` com leitura segura via `$app->getComponent('user', false)` + `CAuthManager` (nunca instancia sessão nem dereferencia `loginInfos` nulo).
- **Camada HTTP pura (`app/src/Shared/Http/`, sem Yii):**
  - `ProblemDetails` (RFC 9457, `application/problem+json`, `type`/`title`/`status`/`detail`/`instance`/`errors`, validação de status 400–599);
  - `ApiResponse` e `ApiResponseProvider` (contrato imutável de resposta HTTP para que `ApiController::renderJson()`/`renderProblem()` no R3-API-02 devolvam respostas 2xx/4xx sem chamar `echo`, `exit` nem `Yii::app()->end()`);
  - `ApiExceptionMapper` (traduz `TagException` → 401/403/404/409/422 e demais `Throwable` → 500 genérico enviado ao `ExceptionReporter` sem vazar SQL/stack);
  - `ApiRouteGuard` (aceita `mixed` e só libera strings `api/...` com segmentos `\w+`, bloqueando raiz, outros módulos, arrays `?__route[]=...`, `..`, `\` e strings vazias);
  - `CorsPolicy` (lê `API_CORS_ORIGINS` em formato vírgula-separado, nega por padrão quando vazio, ignora `*` e entradas malformadas, emite cabeçalhos CORS apenas para origens permitidas).
- **`app/src/Shared/Infrastructure/Yii/ApiWebApplication.php`:**
  - trata `OPTIONS` (204) e cabeçalhos CORS em `run()` **antes** de `onBeginRequest` (impedindo que `Websupport\YiiSentry\Client::handleBeginRequestEvent()` chame `urlManager->parseUrl()` e transforme preflight em 404 com `useStrictParsing=true`);
  - trava `runController()` e `createController()` via `is_string($route)` + `ApiRouteGuard` e `$this->hasModule('api')` (nunca cai em `app/controllers/` nem em módulos web; parâmetros de rota não-string como `?__route[]=...` viram 404 sem `TypeError`/500);
  - emite respostas de sucesso/erro preparadas via `ApiResponseProvider` ou `setApiResponse(ApiResponse)` ao fim de `runController()`, mesclando os cabeçalhos CORS automaticamente;
  - envolve `parent::run()` em `try/catch (Throwable)` e sobrescreve `handleException`/`handleError`/`displayException`/`displayError`, garantindo `application/problem+json` tanto em exceções com `YII_ENABLE_EXCEPTION_HANDLER=false` quanto em erros PHP reportáveis com `YII_ENABLE_ERROR_HANDLER=true` (sem cair no HTML do `CErrorHandler`), enviando 5xx ao Sentry sem vazar stack trace;
  - em `registerCoreComponents()`, define `session.autoStart = false` como segunda trava contra emissão acidental de `PHPSESSID`.
- **`docker/nginx/default.conf`:** adicionados `location ^~ /api/` e `location = /api.php` encaminhando ao PHP-FPM com `SCRIPT_FILENAME $document_root/api.php`, `SCRIPT_NAME /api.php` e `HTTP_AUTHORIZATION $http_authorization`. Demais `.php` (inclusive `/api.PHP`) seguem retornando 404.
- **Testes novos:** 55 unitários em `tests/Unit/Shared/Http/` (`ProblemDetailsTest`, `ApiResponseTest`, `ApiExceptionMapperTest`, `ApiRouteGuardTest`, `CorsPolicyTest`) e 20 de integração em `tests/Integration/Api/` (`ApiConfigTest`, `ApiWebApplicationTest`, `ApiEntrypointTest` com servidor embutido `php -S` + `router.php`).

### Decisões
- **`modules => []` no R3-API-01:** o módulo `api` nasce no R3-API-02 (`app/modules/api/ApiModule.php`). Mantê-lo vazio aqui evita que `$this->getModule('api')` lance `CException` (500) em `/api/v1/inexistente` e garante 404 limpo até o R3-API-02 registrá-lo.
- **Preflight `OPTIONS` no início de `ApiWebApplication::run()`:** o teste de integração real capturou que `Websupport\YiiSentry\Client` (anexado em `onBeginRequest` via `preload => ['log']`) chama `urlManager->parseUrl()` antes de `processRequest()`. Tratar `OPTIONS` antes de `parent::run()` resolve o preflight com 204 sem depender de rotas cadastradas.
- **`location = /api.php` no nginx:** mantém o princípio B0 ("só `index.php` e `api.php` executam PHP") e permite que `GET /api.php?r=administrator/index` e `GET /api.php?__route=administrator/index` passem pela trava do `ApiWebApplication` respondendo `404 application/problem+json`.
- **String literal para `ApiWebUser` em `app/config/api.php`:** evita falso erro `class.notFound` no `phpstan.legacy.neon` até o R3-API-02 criar a classe; no runtime o Yii instancia o componente preguiçosamente pelo nome da classe.

### Gates
| Comando | Resultado |
|---|---|
| `php-cs-fixer` (`.php-cs-fixer.src.php` em `app/src/Shared/Http`, `ApiWebApplication.php`, `tests/Unit/Shared/Http`, `tests/Integration/Api`) | 0 diffs |
| `php-cs-fixer` (`.php-cs-fixer.dist.php` em `api.php`, `app/config/api.php`) | 0 diffs |
| `phpstan` (`phpstan.src.neon`, nível max sem baseline, em `app/src` + novos testes) | OK (0 erros) |
| `phpstan` (`phpstan.legacy.neon` em `api.php` e `app/config/api.php`) | OK (0 erros) |
| `phpunit tests/Unit/Shared/Http tests/Integration/Api` | OK (75 testes, 260 asserções) |
| `phpunit --testsuite Unit` | OK (445 testes, 1051 asserções, 4 Incomplete pré-existentes) |
| `phpunit --testsuite Integration` | OK (206 testes, 725 asserções, 5 Incomplete pré-existentes) |
| `nginx -t` + smoke `curl` no `tag-app` (`/api/v1/inexistente`, `/api.php?r=...`, `/api.php?__route=...`, `OPTIONS /api/v1/x`, `/api.PHP`, `Set-Cookie`) | Todos verdes: 404 `problem+json`, 204 em `OPTIONS`, 404 em `/api.PHP`, sem `Set-Cookie` |
| `docker/nginx/default.conf` (`nginx -T`) | `fastcgi_param HTTP_AUTHORIZATION $http_authorization;` ativo em `location ^~ /api/` e `location = /api.php` |

### Pendências e issues sugeridas
- No próximo card que inclua `phpstan/stubs/yii.stub` no `write_scope` (ex.: `R3-API-02`), adicionar `@method array<int, mixed>|null createController(string $route, ?CWebModule $owner = null)` ao stub de `CWebApplication` e simplificar o retorno bloqueado de `ApiWebApplication::createController()` para `return null;`.
- O `docker-compose.yml` ainda não declara a variável `API_CORS_ORIGINS` (arquivo fora do `write_scope` deste card); sem ela, a API nega CORS por padrão (comportamento seguro). Adicionar a documentação/variável no `docker-compose.yml`/`.env.example` quando houver consumidor browser/SPA (R4-API).
- Os testes de integração com `php -S` usam `tests/Integration/Api/router.php`; no R3-API-02/R3-API-04 o mesmo router já serve como base para testes de contrato dos endpoints `api/v1`.

### Riscos
- **Card do coordenador (`docker/nginx/default.conf`):** o deploy em produção/homologação precisa recarregar/reconstruir a imagem com o novo `default.conf` para ativar `/api/` e `api.php`.
- **Rollback:** reverter o commit / restaurar o `default.conf` anterior remove a entrada `/api/` sem qualquer impacto em `index.php` ou `app/config/main.php` (intocados).
