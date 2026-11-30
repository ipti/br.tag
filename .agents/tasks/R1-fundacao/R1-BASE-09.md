---
id: R1-BASE-09
title: "Subir Guzzle 6→7, psr7 1→2 e symfony/validator 4→6.4 para fechar os 15 advisories e liberar minimum-stability stable"
release: R1
module: plataforma
type: fundacao
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R1-BASE-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B1, bloco composer.json: sair das versões dev)"
write_scope:
  - composer.json
  - composer.lock
  - app/modules/sedsp/datasources/**
  - app/modules/foods/controllers/FoodnoticeController.php
  - app/modules/sagres/models/SagresConsultModel.php
  - tests/**
read_only:
  - app/modules/sagres/soap/**
  - app/modules/foods/services/FireBaseService.php
forbidden:
  - app/config/main.php
  - themes/**
  - .github/**
  - Dockerfile
acceptance:
  - "composer update (container do projeto): sem conflito; composer audit sem advisory de guzzlehttp/guzzle, guzzlehttp/psr7 e symfony/validator"
  - "composer show --locked sem x-dev, beta, alpha nem RC além do websupport/yii-sentry; minimum-stability viável em stable (ou justificado)"
  - "Smoke de sedsp (Guzzle), foods/FoodnoticeController (Guzzle + psr7) e sagres (validator + JMS) com o mesmo resultado de antes"
---

# R1-BASE-09: Subir Guzzle 6→7, psr7 1→2 e symfony/validator 4→6.4

## Contexto
O R1-BASE-02 tirou o `composer.lock` das versões dev (91 de 117 pacotes → 4), mas **três pacotes ficaram em `x-dev` por motivo de segurança, e não por escolha**: `guzzlehttp/guzzle 6.5.x-dev`, `guzzlehttp/psr7 1.9.x-dev` e `symfony/validator 4.4.x-dev`. O `composer audit` acusa **15 advisories** neles (Guzzle: 9, entre eles 1 de severidade alta, afetando `<7.15.2`; psr7: 4, `<2.12.3`; validator: 2). O Composer 2.9 recusa por padrão as versões afetadas, então as tags estáveis das linhas antigas (`6.5.8`, `1.9.1`, `4.4.48`) não são carregadas, e só os heads das branches `x-dev` entram. Resultado confirmado em 2026-11-30: `minimum-stability: stable` **não resolve** (todas as tags do Guzzle 6 e do validator 4 são recusadas).

Essas linhas não recebem mais correção. O único caminho é subir de major.

O que o grafo de dependências do lock já permite (conferido no `composer.lock`): `bensontrent/firestore-php` aceita Guzzle `~7.0`; `codeception/module-phpbrowser` aceita `^6.3|^7.0`; `jms/serializer` e `goetas-webservices/xsd2php` aceitam `symfony/validator` até `^7.0`; `sentry/sentry`, `codeception/codeception`, `http-interop/http-factory-guzzle` e `php-http/message` aceitam psr7 `^2`. **Atenção:** `php-http/client-common 2.7.3` exige psr7 `^1.4` (confirmar se há versão que aceite `^2`); `codeception/module-phpbrowser` ≤ 1.0.3 exige PHP < 8 (hoje só sobrevive por causa do `platform`).

Onde o código usa essas bibliotecas:
- **Guzzle:** `app/modules/sedsp/datasources/sed/*` (`Client`, `ClientException`) e `app/modules/foods/controllers/FoodnoticeController.php` (`Client`, `RequestException`, `Psr7\Utils::streamFor`).
- **psr7:** `FoodnoticeController` (`Psr7\Utils::streamFor`, que existe nas duas majors).
- **symfony/validator:** `app/modules/sagres/models/SagresConsultModel.php` (`Validation::createValidatorBuilder`) e as classes geradas em `app/modules/sagres/soap/src/sagresEdu/*Type.php` (`Constraints\Length`, `NotBlank`).

## Objetivo
`composer audit` sem advisory nesses três pacotes, lock sem `x-dev` além do `websupport/yii-sentry`, e o comportamento de sedsp, foods e sagres igual ao de antes.

## Passos
1. **Antes de mexer:** golden master de comportamento. Gerar, com o código atual, a validação do Sagres (`SagresConsultModel`, mesmo dataset anonimizado da competência) e o que o sedsp e o `FoodnoticeController` enviam (headers, corpo e `multipart`), usando `MockHandler` do Guzzle para capturar a requisição, sem rede.
2. Em `composer.json`: `guzzlehttp/guzzle ^7`, `symfony/validator ^6.4` (ou `^7`, a mais nova que o PHP 8.3 e o `jms/serializer` aceitarem). Atualizar o lock num container do projeto, sem afrouxar `policy.advisories` nem `block-insecure`. Se algum pacote travar a resolução (por exemplo `php-http/client-common`), registrar o conflito no Handoff em vez de forçar.
3. Ajustar o código às mudanças de API, só o necessário:
   - Guzzle 7: conferir o guia de upgrade (`ClientInterface::VERSION` está descontinuada em favor de `MAJOR_VERSION`, tipos de retorno e exceções); o código usa só `Client`, `ClientException`, `RequestException` e `getRequest()`;
   - psr7 2: `Utils::streamFor` permanece; conferir `Psr7\Message`/`Query` se houver uso indireto;
   - validator 6.4: conferir como os `*Type.php` gerados pelo xsd2php constroem `Constraints\Length` e `NotBlank` (a forma por array de opções é descontinuada nas majors mais novas);
4. Rodar o golden master do passo 1 e o `composer audit`.
5. Tentar `minimum-stability: stable` com `websupport/yii-sentry` como `0.x-dev@dev`; se resolver, adotar; se não, registrar o que ainda impede.
6. Smoke de sedsp, foods e sagres como no R1-BASE-02.

## Fora de escopo
- Subir o `yiisoft/yii` (R1-BASE-03), Codeception 5 e PHPUnit 11/12 (R1-TEST-01).
- Trocar o `websupport/yii-sentry` por integração própria.
- Remover os pacotes abandonados que o Composer lista (`doctrine/annotations`, `php-http/message-factory`, `codeception/phpunit-wrapper`, `php-cs-fixer/diff`); alguns somem junto do R1-TEST-01.

## Critérios de aceite
- [x] `composer audit` sem advisory de Guzzle, psr7 e symfony/validator (`No security vulnerability advisories found`).
- [x] `composer show --locked` sem `x-dev`, beta, alpha nem RC além do `websupport/yii-sentry`.
- [x] Golden master do Sagres (validação + JMS XML) e dos envios do sedsp e do foods idêntico ao de antes (e agora sem os 2 warnings/deprecations de PHP 8.3 que existiam no Guzzle 6.5 / psr7 1.9).
- [ ] Smoke de telas em navegador (`sedsp/default/index`, `sagres/default/index`, `foods/foodnotice/index`) — **não executado sem autorização**, conforme `.agents/rules/e2e-testing.md` (exige URL, credenciais e aprovação prévia do usuário).
- [x] Decisão sobre `minimum-stability: stable` registrada e adotada (`"minimum-stability": "stable"` com `"websupport/yii-sentry": "0.x-dev@dev"` resolveu sem conflito).

## Como verificar
```bash
composer update                       # no container do projeto
composer audit                        # esperado: sem Guzzle, psr7 nem symfony/validator
composer show --locked | grep -E "dev-|x-dev|alpha|beta|RC"     # esperado: só websupport/yii-sentry
composer test                         # golden masters de sagres, sedsp e foods (19 testes, 80 asserts)
```
Smoke de telas: abrir `sedsp/default/index`, `sagres/default/index`, `foods/foodnotice/index` logado e comparar status e tamanho com o lock anterior (instância com `vendor` do lock antigo × instância com o novo). Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
- **Branch:** `task/R1-BASE-09` (baseada em `docs/plano-modernizacao` `94b0180d5`).
- **Mudanças realizadas:**
  - `composer.json` e `composer.lock` (atualizados no container `tag-app` sem afrouxar `policy.advisories` nem `block-insecure`):
    - `guzzlehttp/guzzle`: `^6.0` (`6.5.x-dev`) → `^7.0` (`7.17.0`)
    - `guzzlehttp/psr7`: `1.9.x-dev` → `2.13.6`
    - `guzzlehttp/promises`: `1.5.3` → `2.6.2`
    - `symfony/validator`: `^4.0` (`4.4.x-dev`) → `^6.4` (`v6.4.52`, LTS)
    - `symfony/translation-contracts`: `v2.5.4` → `v3.8.1`
    - `symfony/polyfill-intl-idn`: removido (não mais exigido pelo Guzzle 7)
    - `minimum-stability`: `dev` → `stable`, com `websupport/yii-sentry` em `0.x-dev@dev` (resolveu limpo).
  - **Por que `symfony/validator ^6.4` em vez de `^7.0`:** ambos resolveram em dry-run com `minimum-stability: stable`, mas `app/modules/sagres/soap/src/sagresEdu/DiretorTType.php:52` (arquivo `read_only` neste card) instancia `new Length(['min' => 11])` com array de opções, que funciona sem deprecation na linha LTS `6.4` (`v6.4.52`, livre de todos os advisories, fixados em `>= 6.4.50`).
  - **Código de produção (`app/`):** zero alterações necessárias. Varredura em `app/` confirmou ausência de funções/constantes removidas no Guzzle 7 / psr7 2 / Promises 2 (`ClientInterface::VERSION`, `Psr7\stream_for`, `Promise\all`, etc.); `FoodnoticeController` já usa `\GuzzleHttp\Psr7\Utils::streamFor()`, `StudentSEDDataSource` já usa `GuzzleHttp\Promise\Utils::all()`, e todas as chamadas reais passaram intactas no golden master.
  - **Testes Golden Master adicionados (rodados antes e depois do upgrade):**
    - `tests/Unit/Dependencies/SagresValidatorGoldenMasterTest.php`: testa `DiretorTType::validator()` (CPF válido, curto e vazio) e `Validation::createValidatorBuilder()` com `AlunoTType`.
    - `tests/Unit/Dependencies/SedspGuzzleGoldenMasterTest.php`: testa `BasicDataSEDDataSource::getTipoEnsino()` (sucesso + HTTP 400 → `OutErro`), POST JSON UTF-8 (`JSON_UNESCAPED_UNICODE`), `ClientException` e `GuzzleHttp\Promise\Utils::all()` com `MockHandler` (sem rede).
    - `tests/Integration/Dependencies/FoodsGuzzleGoldenMasterTest.php`: testa `FoodNoticeController::fetchPdfUrl()` (200 e 500 `RequestException`) e `uploadFile()` (multipart com `Psr7\Utils::streamFor`, header `Authorization`, `fclose($file)` e tratamento de 502) com `MockHandler` (sem rede).
    - `tests/Integration/Dependencies/SagresConsultModelGoldenMasterTest.php`: testa `SagresConsultModel::generatesSagresEduXML()` (JMS Serializer + Goetas handlers) e preserva o comportamento pré-existente de `validatorSagresEduExportXML()` (`MappingException` ao passar diretório para `addYamlMapping`).
- **Verificações executadas:**
  - **Antes do upgrade (Guzzle `6.5.x-dev`, psr7 `1.9.x-dev`, validator `4.4.x-dev 54781a4`):** 19 testes, 80 asserts, 0 falhas/erros (apenas 2 deprecations de PHP 8.3 vindas do Guzzle 6.5 `MockHandler::count()` e psr7 1.9 `MultipartStream::$stream`). Nota sobre `DiretorTType::validator('')`: comprovado empiricamente em `symfony/validator 4.4.x-dev 54781a4` que, quando `Length` é validado em conjunto com `NotBlank`, o próprio `symfony/validator 4.4` ajusta `allowEmptyString` para `false` durante a validação e já retorna as **2 violações** (`Length` + `NotBlank`), comportamento 100% idêntico no `6.4.52`.
  - **Depois do upgrade (Guzzle `7.17.0`, psr7 `2.13.6`, validator `6.4.52`):**
    - `composer test`: **OK (19 tests, 80 assertions, 0 warnings, 0 deprecations)** em 0,29s.
    - `composer analyse`: **`[OK] No errors`** (21/21 arquivos em `phpstan.neon`).
    - `composer audit`: **`No security vulnerability advisories found.`** (0 de 15 advisories; restam apenas os 3 pacotes abandonados esperados fora de escopo: `doctrine/annotations`, `php-cs-fixer/diff`, `php-http/message-factory`).
    - `composer show --locked | grep -E "dev-|x-dev|alpha|beta|RC"`: apenas `websupport/yii-sentry (dev-master 6deaf58)`.
    - `php-cs-fixer` `.src.php`: 0 diffs; `rector process --dry-run tests/Unit tests/Integration tests/Support`: `[OK] Rector is done!`; `composer validate --no-check-publish`: válido.
- **Pendências:**
  - Smoke E2E em navegador das rotas `sedsp/default/index`, `sagres/default/index` e `foods/foodnotice/index` pendente de URL, credenciais e aprovação do usuário conforme `.agents/rules/e2e-testing.md`.
  - Abrir issues de follow-up (fora do escopo deste card, sem alterar comportamento aqui) para dois bugs pré-existentes encontrados na auditoria: (a) `SagresConsultModel::validatorSagresEduExportXML()` passa o diretório `sagresEduMetadata` (sem `/*.yml`) para `addYamlMapping()`, disparando `MappingException`; (b) `ClassStudentsRelationSEDDataSource.php` e `EnrollmentSEDDataSource.php` fazem `catch (ClientException)` sem `use GuzzleHttp\Exception\ClientException;`.
- **Riscos:**
  - `bensontrent/firestore-php` (`FireBaseService`) agora recebe `guzzlehttp/guzzle 7.17.0` (dentro da faixa `~7.0` suportada pelo pacote); recomenda-se validar o fluxo de `foods/foodnotice` no smoke de navegador quando autorizado.
  - `composer.lock` também está no escopo de `R1-BASE-05` (worktree paralela); no merge de `R1-BASE-05`, regenerar o lock sobre esta base com `minimum-stability: stable`.
- **Revisão do Guardião (`tag-plan-guardian`):** APROVADO (paridade do golden master em `DiretorTType::validator('')` confirmada também em `GenericMetadata::configureLengthConstraints()`, `composer analyse` verde, follow-ups registrados e docblock corrigido).
- **Revisão humana:** obrigatória (`human_review: obrigatoria` — risco alto por upgrade de majors em produção + confirmação de dispensa ou execução do smoke E2E em navegador).
