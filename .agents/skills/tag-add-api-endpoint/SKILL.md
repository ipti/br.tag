---
name: tag-add-api-endpoint
description: >-
  Adiciona um endpoint à API JSON do TAG (api.php, módulo app/modules/api, controllers v1): especificação OpenAPI
  primeiro, depois Input e Result, service em app/src, regra de rota, controller magro com escopo e papel, e teste de
  contrato. Use nos cards de API (R3-API-05, R4-API-01 e 02, R5-API-01 e 02). Versão 1: escrita com R3-API-01 e 02
  prontos; o JWT, o OpenAPI e os testes de contrato (R3-API-03 e 04) ainda não existem e estão marcados como PLANEJADO.
---

# TAG Add API Endpoint (`tag-add-api-endpoint`)

Guia neutro de provedor para criar um endpoint da API v1 (plano, seção 6, B4 e B5) **sem duplicar regra de negócio**: o endpoint e a action web chamam o mesmo service de `app/src`.

> **Versão 1.** A referência completa será o M2M de foods (R3-API-05), que ainda não existe. O que já existe e a skill usa: `api.php`, `app/config/api.php`, `ApiWebApplication`, `ApiController`, `ApiWebUser`, `ApiExceptionMapper`, `ProblemDetails`, `CorsPolicy` e o `PingController`. Tudo que depende de R3-API-03 (JWT, tabelas, `yiic apiclient`) e de R3-API-04 (`oauth/token`, `openapi/v1.yaml`, `tests/Api`, `composer test:api`, `npm run api:lint`) aparece como **(PLANEJADO)**: confira no repositório antes de contar com cada item e, se o card que o cria já foi mergeado, siga o código dele.

## 1. Quando usar
- O card é `type: api` e pede um endpoint novo (ou uma rota REST nova sobre um service que já existe).
- Se o service ainda não existe, extraia-o antes com `tag-extract-service` (golden master antes, em regra crítica). **A API nunca reimplementa regra**: ela chama o mesmo `*Service` da web.
- Não use para mudar a regra de negócio nem para trocar o AJAX da web por JWT (fora de escopo do plano, seção 15).

## 2. Entradas
1. O card (`write_scope`, `forbidden`, `acceptance`) e a seção do plano de `plan_ref` (B4 e B5).
2. O service que o endpoint chama e o `Input`/`Result` dele (`app/src/<Contexto>/Application/`).
3. A especificação OpenAPI do endpoint: `app/modules/api/openapi/v1.yaml` **(PLANEJADO, R3-API-04)**. A spec vem **antes** do código.
4. `.agents/agents/tag-refactorer.md` (regras inegociáveis) e `tag-write-tests` (como testar).

## 3. Como a API está montada (o que existe)
```
nginx  /api/...  →  api.php  →  ApiWebApplication (app/config/api.php)  →  app/modules/api/controllers/v1/<Recurso>Controller
                                  │  só despacha rotas api/...; erros viram application/problem+json; CORS por API_CORS_ORIGINS
                                  └─ sem sessão, sem CSRF, sem gii; usuário = ApiWebUser (estados em memória, vindos das claims)
```
- **Entrada:** `api.php` carrega o autoload, `config.php` e `instance.php` (o tenant vem do host) e cria a `ApiWebApplication`. Fora de `/api/` o nginx não executa nada.
- **Rotas:** `app/config/api.php` troca o `urlManager` (formato `path`, `useStrictParsing`, `routeVar` neutro). **Toda rota é uma regra explícita com verbo** no array `rules`. Sem regra casando, a resposta é 404. O `ApiRouteGuard` só aceita rotas `api/<segmento>/...` com segmentos `[a-z0-9_]+` (**sem hífen**): a URL pública `food-requests` aponta para o controller `foodrequests` por uma regra (`'pattern' => 'api/v1/food-requests/<id:...>/accepted-items'`, `'verb' => 'POST'`, rota `api/v1/foodrequests/acceptedItems`).
- **Controllers:** `Tag\Api\Controllers\v1\<Recurso>Controller extends ApiController`, em `app/modules/api/controllers/v1/` (PSR-4 `Tag\Api\Controllers\` → `app/modules/api/controllers/`; não há colisão com os 25 `DefaultController` globais). A action devolve um `ApiResponse` e **nunca** faz `echo`, `exit` nem `Yii::app()->end()`.
- **`ApiController`** (abstrato): autentica pelo header `Authorization` no `beforeAction` (guest vira 401); `readJson()` exige `Content-Type: application/json` (415) e rejeita JSON inválido ou escalar (400); `requireScope('x:y')` (401 sem login, 403 sem o escopo); `requireRole(TRole::...)` consulta o `authManager` na hora, pelo id **numérico** (os papéis **não** vão no token); `renderJson($data, $status)`, `renderProblem()`, `apiUser()`. `$requireAuth = false` só para rota pública de verdade (por exemplo, o `oauth/token` do R3-API-04).
- **Principal:** `$this->apiUser()->claims()` dá as `Claims` (`subject`, `kind` = `SubjectKind::User|Client`, `scopes`, `school`, `year`, `sessionId`; `isMachine()`, `hasScope()`). `ApiWebUser` também alimenta `user->school`, `user->year` e `usersSchools`, então `TagModel`, `TLog` e `TagUtils::is*` funcionam sem sessão.
- **Autenticador:** o contrato é `ApiAuthenticator::authenticate(?string $authorizationHeader): ?AuthenticatedPrincipal` (null sem credencial; `AccessDeniedException` com código 401 para token inválido). **Hoje o container não registra nenhuma implementação** (o JWT real entra no R3-API-03): em produção toda rota autenticada responde 401, e só os testes injetam um autenticador falso.
- **Erros:** o `ApiExceptionMapper` (chamado pela `ApiWebApplication`, **sem `try/catch` no controller**) traduz `NotFoundException` → 404, `ValidationFailedException` → 422 (com `errors` por campo), `AccessDeniedException` → 403 (401 se o código for 401), `ConflictException` → 409, `BusinessRuleException` → 422. Qualquer outra exceção vira 500 genérico (vai ao Sentry; sem trace nem SQL). O formato é `ProblemDetails` (RFC 9457, `application/problem+json`). A exceção é o `oauth/token`, que segue o RFC 6749 (`{"error": ...}`) **(PLANEJADO, R3-API-04)**.
- **`UserContext`:** o service recebe `UserContext` (`userId`, `isMachine`, `school`, `year`, `roles`, `scopes`). A única fábrica que existe é a da web (`UserContextFactory::create()`, que lê `Yii::app()->user`): na API ela funciona para pessoa, mas devolve `scopes` vazio e nunca `isMachine = true`. Uma fábrica a partir das `Claims` (com escopos e `isMachine`) **(PLANEJADO, R3-API-05, passo 3)**: se o seu card precisa dela e ela ainda não existe, crie-a em `app/src/Shared/Infrastructure/Yii/` e diga isso no Handoff.

## 4. Passo a passo
1. **Escreva a spec primeiro** (OpenAPI 3.1, em `app/modules/api/openapi/v1.yaml` quando existir): caminho, verbo, parâmetros, corpo, respostas (200/201/204, 401, 403, 404, 422, 429 onde houver limite), escopo exigido e exemplos. Rode `npm run api:lint` **(PLANEJADO)**.
2. **Input e Result no service.** O `Input::fromArray()` valida e lança `ValidationFailedException` com os erros por campo (valide **inclusive** o que no legado explode no banco: o endpoint novo responde 422, nunca 500). O `Result` é `final readonly` e vira o JSON da resposta. Se o service não existe, pare e extraia (seção 1).
3. **Regra de rota** em `app/config/api.php` (`rules`), com **verbo explícito**, ids tipados no padrão (`<id:\d+>` para id numérico, `<id:[0-9a-fA-F-]{36}>` para UUID) e rota interna `api/v1/<controller>/<action>`.
4. **Controller magro** em `controllers/v1/`:
   ```php
   final class ExemploController extends ApiController
   {
       public function actionCreate(string $id): ApiResponse
       {
           $this->requireScope('exemplo:write');                          // 401/403 antes de tudo
           $input = CreateExemploInput::fromArray($this->readJson() + ['id' => $id]);
           $result = $this->service(CreateExemploService::class)->handle($input, $this->userContext());
           return $this->renderJson($result, 201);                        // ApiResponse; nada de echo/end()
       }
   }
   ```
   (`service()` e `userContext()` são os do container, como na web; confira os nomes e a assinatura no `ApiController` do repositório, porque a versão 1 desta skill foi escrita antes do primeiro endpoint de domínio.)
5. **Autorização completa**, na ordem: (a) autenticação (já feita pelo `beforeAction`); (b) **escopo** (`requireScope`); (c) **papel** quando o card pedir (`requireRole`, por id numérico); (d) **recurso**: o dado pertence ao que o token pode ver? Cliente de integração: `allowed_schools` do `api_client` **(PLANEJADO, R3-API-05)**; pessoa: as escolas de `usersSchools`, e **professor só nas turmas dele** (as actions web de turma, notas e frequência não conferem isso; a API precisa). A escola e o ano vêm das claims, nunca do corpo.
6. **Faça a action web chamar o mesmo service** (quando o endpoint nasce de uma action existente), para o legado e a API não divergirem. Um teste de paridade compara as duas respostas.
7. **Teste de contrato** (seção 6) e **rode os gates** (seção 8).
8. **Preencha o Handoff** (seção 10).

## 5. Regras de segurança (não negociáveis)
- **Tenant:** o token de um tenant não vale em outro (`aud` = `INSTANCE` e chave derivada por tenant, R3-API-03). Teste: token do tenant A no host B → 401.
- **Papéis fora do token** e consultados na hora; escopos pequenos e por recurso (`foods.requests:write`, `ping:read`...); nunca um escopo `*`.
- **Nada de `?r=` na API:** `api.php?r=administrator/...` responde 404 (já coberto pelo `ApiEntrypointTest`); um controller web nunca é alcançável pelo JWT.
- **Entrada:** valide tipo, tamanho e faixa; ids de recurso entram por parâmetro de rota tipado; SQL só com bind (service/repositório). Nenhum segredo, token ou CPF em log nem na mensagem de erro.
- **Limite de tentativas** só nas rotas de token (PHP + nginx, R3-API-04); as demais não têm limite próprio.
- **CORS:** origens exatas em `API_CORS_ORIGINS` (lista separada por vírgula; sem a variável, nega tudo; `*` é rejeitado). A variável **não** está no `.env.example`: se o card muda isso, acrescente.
- **Idempotência:** rotas de escrita que o cliente repete (frequência, notas) devem ser idempotentes por natureza (`PUT` do estado final). `Idempotency-Key` só entra se o card pedir (o R3-API-05 a deixa para depois).

## 6. Testes
- **Contrato (PLANEJADO, R3-API-04):** `tests/Api/**` com um `router.php` e um bootstrap que sobem o servidor embutido (`php -S`) roteado para `api.php` e validam as respostas contra o OpenAPI (`composer test:api`). `instance.php` só cai em `demo` com o host exatamente `localhost`: o router de `tests/Api` precisa fixar isso (no `tests/Integration/Api` o host é `127.0.0.1:<porta>`).
- **O que existe hoje:** `tests/Integration/Api/` (`composer run test:integration -- --filter Api`):
  - `ApiEntrypointTest` + `router.php`: servidor real por `proc_open` e requisições HTTP (headers, content-type). O `router.php` tem endpoints `/__test/*` que montam o app e injetam um `ApiAuthenticator` falso (`Bearer token-valido-teste`, escopo `ping:read`): copie o padrão para um endpoint novo.
  - `ApiControllerTest`: controllers anônimos (`$requireAuth = false`) numa `ApiWebApplication` de teste, para `readJson`, `requireScope` e `requireRole`.
- **O que testar em todo endpoint:** sucesso; 401 sem token e com token inválido; 403 sem o escopo e com o recurso de outra escola/turma; 404; 422 com cada campo inválido (corpo de erro com `errors`); corpo que não é JSON (415/400); o formato `application/problem+json`; e que o 500 não vaza trace.
- **Service:** testes unitários/integração do service seguem a `tag-write-tests`; golden master intocado.

## 7. O que é proibido tocar
- Arquivos com dono: `composer.json`, `app/config/main.php` (o módulo `api` **não** entra no `main.php`; o `ApiConfigTest` confere), os layouts, `sass/scss/main.scss`, os workflows do CI e `app/models/`. Precisa de um deles? Proponha um card de contrato no Handoff.
- `app/config/api.php`, `nginx` e `ApiWebApplication` só quando o card for de infraestrutura da API (R3-API-0x); um card de endpoint **acrescenta** regras de rota e controllers.
- Qualquer arquivo fora do `write_scope`.

## 8. Comandos de verificação
```bash
composer run lint
composer run analyse                      # atenção: o PHPStan de app/src NÃO cobre app/modules/api hoje (phpstan.src.neon só tem app/src)
composer run test:unit
composer run test:integration -- --filter Api
composer run test:api                     # (PLANEJADO, R3-API-04)
npm run api:lint                          # (PLANEJADO, R3-API-04)
php scripts/check-task-scope --branch=<task/ID> --base=origin/docs/plano-modernizacao
```
Confira também que o controller não chama `Yii::app()->end()`, `echo` nem `exit` (`git grep -nE "Yii::app\(\)->end|\becho\b|\bexit\b" -- app/modules/api`) e que nenhum arquivo de `app/src/*/Domain|Application` usa `Yii::app()`.

## 9. Revisão
Cards de API têm **revisão humana obrigatória** quando mexem em autenticação, JWT, tabelas ou escopos (R3-API-03 a 05), e a revisão cruzada (`tag-review`) confere: spec e código batem, todo caminho de erro tem teste, escopo e recurso são conferidos, e a regra não foi copiada do controller web.

## 10. Handoff e descrição do PR
No formato de `.agents/agents/tag-refactorer.md`. Liste: a spec do endpoint (ou o trecho do OpenAPI), os escopos criados, as decisões de autorização (quem pode o quê, por que), os campos que o legado aceitava e o novo recusa (422), o resultado do teste de paridade com a action web, o que depende de R3-API-0x que ainda não existia, as issues sugeridas e o rollback (as rotas novas saem do `rules`; o service e a action web continuam).

## 11. Referências no repositório
- Código: `api.php`, `app/config/api.php`, `app/modules/api/` (`ApiModule`, `controllers/ApiController.php`, `controllers/v1/PingController.php`), `app/src/Shared/Infrastructure/Yii/{ApiWebApplication,ApiWebUser}.php`, `app/src/Shared/Auth/{ApiAuthenticator,AuthenticatedPrincipal,Claims,SubjectKind,UserContext}.php`, `app/src/Shared/Http/{ApiResponse,ApiExceptionMapper,ApiRouteGuard,ProblemDetails,CorsPolicy}.php`.
- Testes: `tests/Integration/Api/` (`ApiEntrypointTest`, `ApiControllerTest`, `ApiWebApplicationTest`, `ApiWebUserTest`, `router.php`).
- Cards: `R3-API-01` a `R3-API-05`, `R4-API-01` e `02`, `R5-API-01` e `02` (em `.agents/tasks/`).
- Plano: `docs/arquitetura/plano-modernizacao.md`, seções 6 (B4 e B5) e 14.
- Referência completa (PLANEJADO): o M2M de foods do R3-API-05 (`controllers/v1/FoodrequestsController.php`, `tests/Api/Foods/`). Quando ele for mergeado, atualize a seção 3 desta skill com o padrão real.
