---
id: R1-BASE-07
title: "Criar o núcleo Shared em app/src: container PHP-DI, UserContext, exceções, ExceptionMapper e transações"
release: R1
module: plataforma
type: fundacao
skill: tag-task-runner
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R1-BASE-01, R1-TEST-01]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (arquitetura alvo), seção 6 (B1, bloco Bootstrap e injeção de dependência; B3, estrutura app/src/Shared)"
write_scope:
  - app/src/Shared/**
  - tests/Unit/Shared/**
  - tests/Integration/Shared/**
  - tests/Support/Fakes/**
  - .agents/tasks/R1-fundacao/R1-BASE-07.md
  - app/components/Controller.php
  - app/config/main.php
  - composer.json
  - composer.lock
read_only:
  - app/components/UserIdentity.php
  - app/components/utils/TagUtils.php
  - app/controllers/SiteController.php
  - phpstan.src.neon
forbidden:
  - app/modules/**
  - app/models/**
  - themes/**
  - .github/**
  - Dockerfile
acceptance:
  - "composer analyse"
  - "composer test:unit"
  - "composer test:integration"
  - "composer lint"
  - "Smoke: login, home e uma tela com JSON (troca de escola) funcionam como antes"
---

# R1-BASE-07: Criar o núcleo Shared em app/src: container PHP-DI, UserContext, exceções, ExceptionMapper e transações

## Contexto
**Card do coordenador:** edita `app/components/Controller.php`, `app/config/main.php` e `composer.json` (arquivos com dono). Este é o contrato que os cards de service (R2 em diante) vão usar; o código já nasce sob o PHPStan `src` (nível max, regras do anel, R1-BASE-05) e com testes (R1-TEST-01).

Fatos do código atual:
- `app/components/Controller.php` (≈L12) estende `CController`; hoje não tem helper de service, de usuário nem de JSON. Respostas JSON são feitas à mão, por exemplo `echo CJSON::encode($result)` (`grades/controllers/DefaultController.php` ≈L187) e `Controller::init` (≈L45–48) com `header(...)`, `echo json_encode(...)` e `Yii::app()->end()`.
- O usuário não tem classe própria: `main.php` declara `user` só com `allowAutoLogin` e `authTimeout`, ou seja, `CWebUser`. `UserIdentity::authenticate` (`app/components/UserIdentity.php`) grava os estados `loginInfos` (o registro `Users` inteiro), `usersSchools`, `school` e `hardfoot`; o `year` é gravado em `SiteController::actionChangeYear` (≈L154). Os papéis vêm de `Yii::app()->authManager->getRoles($loginInfos->id)` (usado em `Controller::init`).
- Transações hoje são abertas na mão: `beginTransaction` aparece em cerca de 36 pontos de `app/` e `getCurrentTransaction` em apenas 1 (contagem por grep, linhas), então o aninhamento não é tratado de forma uniforme.
- O Sentry já está configurado (`main.php` ≈L229) e o SDK expõe `\Sentry\captureException()` (`vendor/sentry/sentry/src/functions.php`).
- `app/runtime/` é ignorado pelo git e o `Dockerfile` dá permissão de escrita ao `www-data` nele: serve para o container compilado do PHP-DI.
- `Domain/` e `Application/` **não** podem usar `Yii::app()`, superglobais, `echo`/`exit` nem ActiveRecord (plano, seção 3); por isso o que depende do Yii vai para `Shared/Infrastructure/Yii/`.

## Objetivo
Existe o conjunto mínimo de `Tag\Shared`, pronto para os services: container injetável, contexto do usuário, exceções de negócio, mapeamento para HTTP e gerenciador de transações, tudo coberto por testes e sem mudar o comportamento do sistema.

## Passos
1. **Dependência.** `composer require php-di/php-di:^7` (confirmar compatibilidade com o PHP da imagem). É card com revisão humana por mexer em dependência.
2. **Container.** `Tag\Shared\Infrastructure\Yii\ContainerComponent extends CApplicationComponent`, que monta o `DI\Container` com autowiring, compilação em `app/runtime/di` quando `!YII_DEBUG` e as definições de `Shared` (por exemplo `TransactionManager` → `YiiTransactionManager`, `UserContext` → fábrica). Registre-o em `main.php` como componente `container`, usando `::class` (mesmo padrão do Sentry).
3. **UserContext.** `Tag\Shared\Auth\UserContext`, `final readonly`, com `userId`, `isMachine`, `school`, `year`, `roles` e `scopes`. A fábrica `Shared\Infrastructure\Yii\UserContextFactory` monta a partir de `Yii::app()->user` e do `authManager` (sessão: `isMachine = false`, `scopes = []`). Confirme os tipos reais de `school` (`inep_id`) e `year` antes de tipar. A senha (hash em `loginInfos`) **nunca** entra no contexto.
4. **Exceções.** Em `Tag\Shared\Exception`: `NotFoundException`, `ValidationFailedException` (erros por campo), `AccessDeniedException`, `ConflictException`, `BusinessRuleException`, com uma base comum.
5. **Http/ExceptionMapper.** Converte exceção em `status` + corpo: NotFound 404, ValidationFailed 422, AccessDenied 403, Conflict 409, BusinessRule 422 (decisão deste card; registre no Handoff). Qualquer outra vira 500 genérico (sem vazar mensagem) e chama `\Sentry\captureException()`.
6. **Transações.** Interface `Tag\Shared\Db\TransactionManager` com `transactional(callable $work): mixed` e a implementação `YiiTransactionManager`, que **reaproveita a transação ativa** (`getCurrentTransaction()`) ou abre uma nova, com commit e rollback.
7. **Controller.** Acrescente a `Controller`: `service(string $class)` (resolve no container), `userContext()` e `renderJson(mixed $data, int $status = 200)` (cabeçalho JSON, `http_response_code`, `echo` e `Yii::app()->end()`). Não altere o resto do arquivo (`init`, `beforeAction`).
8. **Testes.** Unitários em `tests/Unit/Shared/` para `UserContext`, `ExceptionMapper` e um `FakeTransactionManager`. Integração em `tests/Integration/Shared/` para o `YiiTransactionManager` (commit, rollback e reaproveitamento de transação ativa) e um teste que **resolve no container todos os services de `app/src`** (classes `*Service` em `Application/`), para pegar dependência quebrada. Hoje não há nenhum service: o teste deve passar vazio e já cobrir os próximos.
9. Rode `composer analyse` (o `src` roda em nível max), `composer lint` e os testes.

## Fora de escopo
- `WebUser`, `AccessPolicy`, CSRF e sessão por tenant (R2-SEC).
- JWT, `ApiController` e `UserContext` de máquina (R3-API).
- Qualquer service de negócio (grades etc.) e qualquer mudança em `app/modules/**`.
- `ViteManifest` e `TFrontend` (F1).

## Critérios de aceite
- [x] `app/src/Shared/` tem container, `UserContext`, as cinco exceções, `ExceptionMapper` e `TransactionManager` com implementação Yii.
- [x] `Controller` ganhou `service()`, `userContext()` e `renderJson()` sem alterar o comportamento existente (só acréscimos).
- [x] O PHPStan `src` passa em nível max, sem baseline e sem violar as regras do anel.
- [x] Testes unitários e de integração passam; o teste do container resolve todos os services de `app/src` (hoje nenhum, passa vazio).
- [x] **O comportamento não muda:** login, home e a troca de escola (`site/changeSchool`) continuam iguais (A/B de 15 cenários, ver Handoff); o componente `container` só é criado quando usado.

## Como verificar
```bash
composer analyse
composer test:unit
composer test:integration
composer lint
docker exec tag-app php -r 'echo class_exists("DI\\ContainerBuilder") ? "di-ok\n" : "falta\n";'
git diff --stat app/components/Controller.php app/config/main.php   # só acréscimos
```
Smoke no navegador (seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes): login, home, troca de escola e de ano, e uma tela de formulário qualquer, conferindo o console do navegador e `app/runtime/<INSTANCE>/` por erros novos.

## Handoff
- **Feito:**

| Onde | O que |
|---|---|
| `composer.json` e `composer.lock` | `php-di/php-di ^7` (7.1.1) e as duas dependências dele (`php-di/invoker`, `laravel/serializable-closure`). O `require` saiu reordenado porque o projeto usa `sort-packages` e o hash do lock depende da ordem |
| `app/src/Shared/Exception/` | `TagException` (base, abstrata) e `NotFoundException`, `ValidationFailedException` (com `errors()` por campo e `forField()`), `AccessDeniedException`, `ConflictException`, `BusinessRuleException` |
| `app/src/Shared/Auth/UserContext.php` | `final readonly`: `userId`, `isMachine`, `school`, `year`, `roles`, `scopes`, mais `hasRole()` e `hasScope()` |
| `app/src/Shared/Db/TransactionManager.php` | interface `transactional(callable $work): mixed`, com `@template T` |
| `app/src/Shared/Http/` | `ExceptionMapper`, `ErrorResponse`, `ExceptionReporter` |
| `app/src/Shared/Infrastructure/Sentry/` | `SentryExceptionReporter` (`\Sentry\captureException`) |
| `app/src/Shared/Infrastructure/Yii/` | `YiiTransactionManager`, `UserContextFactory`, `ContainerFactory`, `ContainerComponent` |
| `app/components/Controller.php` | `service()`, `userContext()`, `renderJson()` (só acréscimos, após `afterAction`; mais 3 `use`) |
| `app/config/main.php` | componente `container` (criado só quando usado) |
| `tests/Unit/Shared/` e `tests/Integration/Shared/` | 9 classes de teste novas (5 unitárias e 4 de integração); `tests/Support/Fakes/` com `FakeTransactionManager` e `SpyExceptionReporter` |

- **Decisões:**
  - **Mapeamento HTTP** (pedido pelo card): NotFound 404, ValidationFailed 422 (com `errors`), AccessDenied 403, Conflict 409, BusinessRule 422, qualquer outra 500 genérica (`Erro interno do servidor.`, sem a mensagem original) e enviada ao Sentry. O corpo é `{"code","message"[,"errors"]}`, simples de propósito; o R3-API pode trocar para `application/problem+json` mexendo só no `ExceptionMapper`. Se o relatório ao Sentry falhar, a resposta ao usuário não muda.
  - **O `ExceptionMapper` ainda não está ligado ao `Controller`:** o card pede só os três helpers e "não altere o resto". Uma action que usa service faz `try/catch` e `$this->service(ExceptionMapper::class)->map($e)` (foi o que a sonda do smoke fez). **Decisão para o primeiro card de service (R2-GRADES-05):** manter assim, criar um `renderException()` ou um gancho global.
  - **`userContext()` sem login lança `AccessDeniedException`** (403). O id do usuário aceita texto numérico, porque o PDO com `emulatePrepare` devolve inteiros como texto.
  - **Tipos:** `school` é `?string` (INEP, que o `UserIdentity` grava como texto ou número) e `year` é `?int` (o `LoginForm` e o `changeYear` gravam texto). Vazio, só espaços ou não numérico vira `null`. A senha (hash em `loginInfos`) nunca entra (há teste).
  - **Achado: na web, `YII_DEBUG` é sempre falso.** O `index.php` carrega o `yii.php` antes do `config.php`, e o `YiiBase.php` já define `YII_DEBUG` (o `config.php` avisa isso em comentário). Meu primeiro `'compile' => !YII_DEBUG` teria compilado o container também em desenvolvimento. O `main.php` usa `defined('TAG_DEBUG') && !TAG_DEBUG` (o mesmo padrão do gii). O smoke pegou isso: em debug não compila, em produção compila.
  - **Container compilado por versão:** `<runtime>/di/<TAG_VERSION>-<commit>/`, e a classe compilada leva um sufixo por pasta. Um deploy novo nunca reaproveita o compilado do anterior, mesmo que o `app/runtime` persista, e dois containers compilados convivem no mesmo processo (testes). A chave é sanitizada (`../` não escapa da pasta; há teste).
  - **Definições sem closures** (`create()` e `factory([Classe, 'metodo'])`), para a compilação do PHP-DI não depender de serializar closures. As classes de Infrastructure só chamam `Yii::app()` no momento do uso, então o container também sobe nos testes unitários, sem Yii.
  - **`renderJson()` codifica antes de enviar cabeçalhos** e usa `JSON_THROW_ON_ERROR`. O smoke mostrou que, com UTF-8 inválido, a ordem inicial (cabeçalho primeiro) mandava a página de erro HTML com `Content-Type: application/json`; corrigido.
  - **PHPDoc do Yii errado:** `CDbConnection::getCurrentTransaction()` é documentado como nunca nulo, mas devolve `null` sem transação ativa. O `YiiTransactionManager` isola isso num método com parâmetro `mixed` em vez de ignorar a regra do PHPStan.
  - **Escopo ampliado em dois arquivos de teste de apoio:** `tests/Support/Fakes/**` (o `FakeTransactionManager` pedido pelo card e o `SpyExceptionReporter`), para os cards de service reaproveitarem. O card fica no próprio `write_scope`.

- **Gates** (rodados num container isolado com a cópia do worktree, sem tocar no checkout principal):

| Verificação | Resultado |
|---|---|
| `phpunit` (Unit + Integration) | **OK, 64 testes, 222 asserções** (eram 19 antes do card) |
| Teste de mutação no `YiiTransactionManager` (sem reaproveitar a transação; sem rollback) | os testes **falham** nos dois casos e voltam a passar ao restaurar |
| `phpstan -c phpstan.src.neon` (nível max, sem baseline) | **[OK] No errors** |
| `phpstan -c phpstan.legacy.neon` | **[OK] No errors** (baseline inalterada) |
| `php-cs-fixer` com a config `src`, `--dry-run` | sem diferenças |
| `php-cs-fixer` com a config `dist` em `Controller.php` e `main.php` | `Controller.php` limpo; `main.php` aponta só linhas antigas do bloco do Sentry (não alteradas) |
| `composer validate` | válido; o modo `--strict` reclama de `name`, `description` e `license` ausentes (já era assim) |
| `class_exists("DI\ContainerBuilder")` | `di-ok` |
| `git diff` em `Controller.php` e `main.php` | só acréscimos |

- **Smoke A/B** (HTTP, servidor embutido do PHP no container, banco `demo`, usuário `admin`; base = `origin/docs/plano-modernizacao`). 15 cenários, comparando status, tamanho e hash do corpo normalizado: página de login, rota protegida como visitante, 401 em AJAX de visitante, login com senha errada, login, home, troca de escola válida e inválida, troca de ano válida e inválida, JSON (`site/loadCylinderChartData`), lista de turmas, lista de alunos, logout e rota protegida depois do logout.
  - **13 idênticos.** Os 2 que diferem são as páginas 403 (troca de escola e de ano inválidas) em modo debug: o rastro de pilha mostra o caminho da instalação (`/app` contra `/base`). Com o caminho normalizado, o corpo é o mesmo.
  - **Sonda temporária** (um controller que só existiu no container, nunca no repositório) exercitou os helpers numa requisição web real: `service(ExceptionMapper::class)` resolve pelo componente `container`; `renderJson(..., 201)` devolve 201 com JSON; `userContext()` de visitante dá 403 `access_denied`; do usuário logado (escola `28016912`, ano 2025) devolve `userId`, `school`, `year`, `roles: ["admin"]` e `scopes: []`, sem senha; uma exceção inesperada vira 500 `internal_error` sem o texto `SQLSTATE`; UTF-8 inválido vira erro 500 em `text/html`.
  - **Compilação:** com `YII_DEBUG=1` nada é criado em `runtime/di`; com `YII_DEBUG=0` surge `runtime/di/3.15.6-<commit>/CompiledContainer<hash>.php` e a segunda chamada reaproveita.

- **Pendências e riscos:**
  - **Smoke no navegador não feito** (só HTTP): o card pede conferir o console do navegador, que exige URL, credenciais e aprovação (`.agents/rules/e2e-testing.md`). Como o card só acrescenta código sem rota nova, o risco visual é baixo.
  - **A escrita em `app/runtime/di` foi verificada como `root` no container.** Em produção o PHP roda como `www-data`, e o `Dockerfile` já dá a ele a pasta `app/runtime`; não foi testado com esse usuário. Se a escrita falhar, o PHP-DI lança erro ao montar o container (só quando um service é usado).
  - **Cada versão deixa uma pasta em `runtime/di`:** pastas de versões antigas ficam. Pequeno; limpar no deploy se incomodar.
  - **Decisão de deploy (achado do guardião):** a chave do container compilado é `TAG_VERSION-TAG_BUILD_COMMIT`. Se a imagem for construída sem commit real, o `app/config/build.php` cai num valor fixo (`1e78b7b3939c`), e dois deploys com a mesma `TAG_VERSION` reaproveitariam o compilado antigo, o que quebra quando um service muda o construtor. Isso só acontece se o `app/runtime` persistir entre deploys (o `Dockerfile` não declara volume para ele; `docker-compose.yml` e o ambiente de produção não foram verificados). Antes do primeiro service ir para produção: garantir `TAG_BUILD_COMMIT` real no build da imagem (variável de ambiente ou argumento de build) ou limpar `app/runtime/di` no deploy.
  - **Visitante vira 403, não 401:** `userContext()` sem login lança `AccessDeniedException`, que o `ExceptionMapper` traduz em 403, enquanto o legado devolve 401 em AJAX de visitante (`Controller::init`). Decidir no R2-GRADES-05 se entra uma exceção "não autenticado" (401) ou se o tratamento de erro da action traduz.
  - **`userContext()` não memoiza:** cada chamada monta o contexto e consulta o RBAC de novo. Se um service precisar dele mais de uma vez por requisição, a action o monta uma vez e repassa.
  - **Rollback que falha:** se o `rollback()` lançar, o `YiiTransactionManager` preserva a exceção original (sem teste, porque simular essa falha de PDO exigiria um banco falso).
  - **Ampliação do `write_scope` (para o revisor humano aceitar):** `tests/Support/Fakes/**` (o `FakeTransactionManager` que o card pedia dentro de `tests/Unit/Shared`, agora em `Support` para os próximos cards reaproveitarem, e o `SpyExceptionReporter`) e o próprio arquivo do card.
  - **Dados com texto fora de UTF-8 no banco** (legado em latin1) fazem o `renderJson()` falhar com 500 em vez de mandar JSON truncado ou vazio. É deliberado (falha visível), mas o primeiro service que devolver texto de tabelas antigas deve testar isso.
  - **Consulta já existente e lenta (fora do escopo):** `site/loadLineChartData` rodou mais de 198 s no banco `demo` (subconsultas correlacionadas em `log`, 26 mil linhas) e travou o servidor de teste. Não tem relação com este card; vale registrar para o R1-QA-01 ou um card de desempenho.
  - O teste "resolve todos os services de `app/src`" passa vazio porque ainda não há nenhum `*Service` em `Application/`; a descoberta é por pasta e cobre os próximos sem alteração.
- **Riscos:** médio-baixo. Dependência nova e dois arquivos com dono (`Controller.php`, `main.php`) alterados só com acréscimos; o componente `container` só é criado quando usado. Rollback: reverter o commit (e o `composer.lock`).
