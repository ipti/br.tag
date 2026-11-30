---
id: R1-TEST-01
title: "Infraestrutura de testes: PHPUnit e Codeception atuais, suítes Unit e Integration e banco de teste"
release: R1
module: plataforma
type: testes
skill: tag-task-runner
agents: [tag-qa, tag-plan-guardian]
status: concluido
depends_on: [R1-BASE-01, R1-BASE-02]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B1, bloco Infraestrutura de testes) e seção 14"
write_scope:
  - composer.json
  - composer.lock
  - phpunit.xml.dist
  - codeception.yml
  - docker-compose.yml
  - app/config/test.php
  - app/tests/**
  - app/modules/sedsp/usecases/tests/**
  - tests/bootstrap.php
  - tests/Unit/**
  - tests/Integration/**
  - tests/Support/**
  - tests/_data/**
  - tests/_support/**
  - tests/unit.suite.yml
  - tests/functional.suite.yml
  - scripts/dump-test-schema.sh
read_only:
  - tests/providers/CustomProvider.php
  - tests/acceptance/**
  - config.php
  - app/config/main.php
  - app/config/console.php
forbidden:
  - app/models/**
  - app/components/**
  - themes/**
  - .github/**
  - Dockerfile
acceptance:
  - "composer test:unit"
  - "composer test:integration"
  - "composer test"
  - "git ls-files app/tests app/modules/sedsp/usecases/tests codeception.yml tests/_support   (sem resultados)"
  - "composer lint"
---

# R1-TEST-01: Infraestrutura de testes: PHPUnit e Codeception atuais, suítes Unit e Integration e banco de teste

## Contexto
**Card do coordenador:** `composer.json`, `docker-compose.yml` e `codeception.yml` estão no escopo. Hoje **não existe nenhum teste unitário** e o único teste PHPUnit é um órfão.

Fatos:
- `composer.json`: `"test": "./vendor/bin/codecept run acceptance --steps"` (roda no host); o lock tem PHPUnit 8.5 e Codeception 4.2 (R1-BASE-02 deixa ambos estáveis).
- `app/tests/` (PHPUnit-Selenium, quebrado): `bootstrap.php` carrega `yiit.php` com caminho de Windows (`'\..\vendor\yiisoft\yii\framework\yiit.php'`), `CWebTestCaseCustom.php` estende `PHPUnit\Extensions\Selenium2TestCase`, mais `WebTestCase.php`, `phpunit.xml` e `functional/SiteTest.php`.
- `app/modules/sedsp/usecases/tests/GetEscolasFromSEDUseCaseTest.php` é órfão: faz `require_once 'C:\br.tag\app\modules\sedsp\...'` (caminho fixo de máquina) e só afirma que um `OutEscola` vazio devolve `false`.
- `app/config/test.php` está quebrado: define `DBNAME` e `DBCONFIG` (`localhost:3306`, `root`/`root`, `demo.tag.ong.br`) e depois faz merge do `main.php`, que usa `INSTANCE` (L3 e `environment` do Sentry ≈L241) e `TAG_VERSION` (≈L240), constantes que só existem depois de `instance.php` e `config.php`. `INSTANCE` ainda é lido em `TagUtils::isInstance`.
- `instance.php` deriva o tenant de `$_SERVER['HTTP_HOST']`; `localhost` vira `demo.tag.ong.br`. O `SqlMigrationCommand` (≈L180) só enxerga bancos que casam `%.tag.ong.br`: o banco de teste deve se chamar, por exemplo, `test.tag.ong.br`, para o CI aplicar as migrations nele.
- `tests/unit.suite.yml` e `tests/functional.suite.yml` não têm testes (a pasta `tests/unit/` está vazia e `tests/functional/` não existe); `tests/acceptance.suite.yml` usa WebDriver em `http://localhost/`. `codeception.yml` aponta o suporte para `tests/_support`.
- `tests/providers/CustomProvider.php` (classe global, estende o `Base` do Faker) gera CNS, certidão, NIS e INEP; os builders atuais (`tests/builders/*`) dependem do Codeception.
- O `docker-compose.yml` tem os serviços `tag`, `mysql` (com `--sql_mode=""`), `adminer`, `sass` e `bytebase`; não há `mysql-test`.

## Objetivo
`composer test:unit` (sem banco e sem Yii) e `composer test:integration` (MySQL de teste com transação desfeita) funcionam, com Codeception e PHPUnit atuais, e o lixo antigo de testes sai.

## Passos
1. Valide as versões antes de instalar: `composer require --dev -W --dry-run codeception/codeception:^5 phpunit/phpunit:^11` e a variante com PHPUnit 12 (e os módulos `module-asserts`, `module-webdriver` e `module-phpbrowser` compatíveis). Escolha 11 ou 12 e registre o motivo. Confirme que o `phpstan/phpstan-phpunit` do R1-BASE-05 aceita a escolha.
2. Remova `app/tests/` e `app/modules/sedsp/usecases/tests/` (ou porte o teste órfão para `tests/Unit/Sedsp/` se for trivial; por padrão remova e registre). Remova `tests/unit.suite.yml`, `tests/functional.suite.yml`, `tests/_support/UnitTester.php`, `FunctionalTester.php` e `Helper/Unit.php`, `Helper/Functional.php`.
3. `phpunit.xml.dist` com duas suítes, `Unit` (`tests/Unit`) e `Integration` (`tests/Integration`), `bootstrap="tests/bootstrap.php"`, cobertura de `app/src` (pcov) e falha em warning/deprecation.
4. `tests/bootstrap.php`: carrega `vendor/autoload.php`; **para a suíte Unit não carrega o Yii**. Para Integration, carrega `yii.php`, define `INSTANCE`, `GLOGALGROUP` e as constantes de `YII_*`, carrega `config.php` (que define `TAG_VERSION`) **sem** `instance.php`, e cria `Yii::createConsoleApplication` com `app/config/test.php`.
5. Reescreva `app/config/test.php` **sem** merge do `main.php`: `basePath`, `import` mínimo (quando o R1-BASE-04 estiver na `main`, use `parts/imports.php`; senão registre a pendência), `db` por `TEST_DB_HOST`, `TEST_DB_PORT`, `TEST_DB_NAME`, `TEST_DB_USER` e `TEST_DB_PASSWORD`, `cache` com `CDummyCache`, `authManager` (`CDbAuthManager`, mesmas tabelas do `main.php`). Sem `sentry`, sem `user`.
6. Um `IntegrationTestCase` em `tests/Support/` abre uma transação no `setUp` e faz rollback no `tearDown`.
7. `scripts/dump-test-schema.sh`: gera `tests/_data/schema.sql` a partir do tenant demo (`mysqldump --no-data`, mais os dados das tabelas de referência `edcenso_*`, `auth_*` e `grade_calculation`), executando no container `mysql`. Versione o resultado e documente o uso no cabeçalho do script. O dump **nunca** pode conter dado de aluno ou usuário.
8. `docker-compose.yml`: serviço `mysql-test` (`mysql:8.0`, `--sql_mode=""`, `tmpfs` em `/var/lib/mysql`, banco `test.tag.ong.br`) e as variáveis `TEST_DB_*` no serviço `tag`.
9. `composer.json`: scripts `test:unit` e `test:integration` (com `docker exec tag-app ./vendor/bin/phpunit --testsuite ...`), mantendo `test` (aceitação) como está; `autoload-dev` ganha `classmap` para `tests/providers/`.
10. Builders em `tests/Support/Builders/` **sem** bootstrap do Yii, usando Faker pt_BR e o `CustomProvider`. Escreva um teste smoke em cada suíte (por exemplo, o builder gera CNS válido; a conexão de teste responde `SELECT 1` e enxerga `auth_item`).
11. Rode `codecept build` e `codecept dry-run acceptance`: a aceitação legada precisa continuar carregando (a limpeza fica no R1-TEST-02).

## Fora de escopo
- Corrigir ou portar os 14 Cests de aceitação (R1-TEST-02).
- Golden master de notas e demais testes de negócio (R2).
- Job de CI e cobertura no Sonar (R1-CI-01).

## Critérios de aceite
- [x] `app/tests/` e o teste órfão do sedsp saíram; as suítes Codeception `unit` e `functional` também (assim como `codeception.yml`, `tests/_support/` e os pacotes `codeception/*`, por decisão explícita de aposentar Codeception/WebDriver em favor do Playwright).
- [x] `phpunit.xml.dist` tem Unit e Integration; `composer test:unit` roda sem banco e sem Yii; `composer test:integration` roda no `mysql-test` e desfaz tudo ao fim de cada teste.
- [x] `app/config/test.php` não depende mais de `INSTANCE`/`TAG_VERSION` do merge e lê `TEST_DB_*`.
- [x] `tests/_data/schema.sql` foi gerado por `scripts/dump-test-schema.sh`, sem dados pessoais.
- [x] **O comportamento do sistema não muda:** nenhum código de produção foi alterado; em `app/` só mudam `app/config/test.php` e as remoções de `app/tests/` e do teste órfão do sedsp.
- [x] ~~A suíte de aceitação continua carregando (`codecept build` e `dry-run`).~~ **Substituído por decisão humana durante o card:** Codeception/WebDriver aposentados agora em favor do objetivo final (Playwright em `tests/e2e/` via `R1-FRONT-01`); os Cests legados em `tests/acceptance/`, `tests/robots/` e `tests/builders/` foram preservados intactos (fora do `write_scope` deste card) como referência para migração/limpeza em `R1-TEST-02`.

## Como verificar
```bash
docker compose up -d mysql-test
composer test:unit
composer test:integration
composer test
git ls-files app/tests app/modules/sedsp/usecases/tests codeception.yml tests/_support   # esperado: vazio
composer lint
```

## Handoff
- **Branch:** `task/R1-TEST-01` (baseada em `docs/plano-modernizacao` `2b3aea945`).
- **Decisões técnicas e de produto (aprovadas pelo usuário):**
  - **Escolha do PHPUnit `^11.0` (`11.5.58`) em vez de `^12.0`:** compatível com PHP 8.3/8.4 e com `phpstan/phpstan-phpunit ^2.0` (`2.1.5`, verificado via dry-run para `R1-BASE-05`), mais conservador para ecossistema e transição.
  - **Aposentadoria do Codeception + WebDriver agora (decisão explícita do usuário):** durante a validação do passo 1, confirmou-se que todas as versões funcionais de `codeception/module-webdriver` para Codeception 5 (`3.1+` e `4.0.x`) exigem `codeception/lib-web`, que exige `guzzlehttp/psr7 ^2.0` (conflitando com `guzzlehttp/guzzle ^6.0` → `psr7 ^1.9`, até `R1-BASE-09`), enquanto `3.0.0` quebra no `codecept build` (`Interface Codeception\Lib\Interfaces\Web not found` sob Codeception `5.3.7`). Como o objetivo final do plano já é padronizar E2E em Playwright (`R1-FRONT-01`), o usuário decidiu abandonar Codeception/WebDriver agora. Removidos do `composer.json`/`composer.lock` (`codeception/*`, `php-webdriver/webdriver`, `behat/gherkin`, `psy/psysh`, etc.), removidos `codeception.yml` e `tests/_support/` (dentro do `write_scope`), e `composer test` atualizado para rodar `./vendor/bin/phpunit`. `tests/acceptance/**`, `tests/robots/**` e `tests/builders/**` permaneceram intactos (fora do `write_scope`) como referência para `R1-TEST-02`.
  - **Exclusão de `auth_assignment` dos dados em `tests/_data/schema.sql`:** `auth_assignment` possui FK `userid -> users(id)` e contém vínculos reais de usuários do tenant demo. O dump inclui dados apenas de `edcenso_*` (22 tabelas), `auth_item`, `auth_item_child` e `grade_calculation`, com trava automática no script que aborta caso qualquer outra tabela receba `INSERT INTO`.
- **Mudanças realizadas:**
  - `composer.json` / `composer.lock`: removido `codeception/*` (18 pacotes legados removidos no total), atualizado `phpunit/phpunit` para `^11.0` (`11.5.58`), adicionado `classmap` para `tests/providers/` em `autoload-dev`, adicionados scripts `test:unit` e `test:integration` e atualizado `test` para `./vendor/bin/phpunit`.
  - Remoções: `app/tests/**`, `app/modules/sedsp/usecases/tests/GetEscolasFromSEDUseCaseTest.php` (órfão com `require_once 'C:\br.tag\...'`), `codeception.yml`, `tests/unit.suite.yml`, `tests/functional.suite.yml` e `tests/_support/**`.
  - `phpunit.xml.dist`: suítes `Unit` (`tests/Unit`) e `Integration` (`tests/Integration`), `bootstrap="tests/bootstrap.php"`, `cacheResult="false"`, `failOnWarning/Deprecation/Notice/Risky="true"`, `<source>` em `app/src` (PCOV).
  - `tests/bootstrap.php` + `tests/Support/YiiTestBootstrapper.php`: `Unit` carrega apenas `vendor/autoload.php` (sem Yii); `Integration` carrega `yii.php`, define `YII_*`, `INSTANCE='TEST'`, `GLOGALGROUP=0`, carrega `config.php` sem `instance.php`, restaura `error_reporting(E_ALL)` após `config.php` e instancia `Yii::createConsoleApplication` com `app/config/test.php`.
  - `app/config/test.php`: reescrito sem merge de `main.php`, usando `app/config/parts/imports.php` (já presente via `R1-BASE-04`), lendo `TEST_DB_HOST/PORT/NAME/USER/PASSWORD`, `CDummyCache` e `CDbAuthManager` (sem `sentry` e sem `user`).
  - `tests/Support/IntegrationTestCase.php`: abre transação no `setUp()` e faz `rollback()` no `tearDown()`.
  - `scripts/dump-test-schema.sh` + `tests/_data/schema.sql` (3,2 MB): estrutura completa (`--no-data --routines --triggers`, sem `DEFINER`) + dados das 25 tabelas de referência (`edcenso_*`, `auth_item`, `auth_item_child`, `grade_calculation`).
  - `docker-compose.yml`: serviço `mysql-test` (`mysql:8.0`, `--sql_mode=""`, `tmpfs` em `/var/lib/mysql`, banco `test.tag.ong.br`, init automático com `./tests/_data/schema.sql`) e variáveis `TEST_DB_*` no serviço `tag`.
  - Builders sem Yii em `tests/Support/Builders/` (`FakerFactory`, `StudentDataBuilder`, `ClassroomDataBuilder` usando Faker `pt_BR` + `CustomProvider`) e testes smoke em `tests/Unit/SmokeTest.php` e `tests/Integration/DatabaseSmokeTest.php`.
- **Verificações executadas:**
  - `composer test:unit`: OK (3 tests, 18 assertions, 0,047s), provando ausência de bootstrap do Yii e funcionamento dos builders.
  - `composer test:integration`: OK (3 tests, 7 assertions, 0,028s) contra `mysql-test`, provando `SELECT 1`, tabelas de referência populadas, `users` e `student_identification` vazios (0 registros) e isolamento por rollback entre testes.
  - `composer test`: OK (6 tests, 25 assertions, 0,118s).
  - `phpunit --testsuite Unit --coverage-text`: driver PCOV ativo (warning esperado apenas porque `app/src/` ainda não possui classes PHP até `R1-BASE-07`).
  - `php-cs-fixer` `.src.php` (todos os novos testes/support): 0 diffs (0,250s); `.dist.php` em `app/config/test.php`: 0 diffs (0,032s). *(O legado em `app/` mantém os mesmos 201 diffs pré-existentes no `composer lint`.)*
  - `rector process --dry-run tests/Unit tests/Integration tests/Support`: `[OK] Rector is done!` (0 alterações sugeridas).
  - `docker compose config --quiet` e `composer validate --no-check-publish --no-check-lock`: válidos.
  - `git ls-files app/tests app/modules/sedsp/usecases/tests codeception.yml tests/_support`: vazio.
- **Pendências:**
  - Follow-up documental imediato (fora do `write_scope` de `R1-TEST-01`) para refletir a aposentadoria de Codeception/WebDriver em favor de PHPUnit 11 + Playwright:
    1. criar/atualizar o ADR de estratégia de testes (`docs/adrs/`, ADR 7 previsto na seção 10 do plano);
    2. atualizar `docs/arquitetura/plano-modernizacao.md` (seções 6 e 7);
    3. atualizar `.agents/rules/php-standards.md` (`composer run test` agora roda PHPUnit) e `.agents/rules/e2e-testing.md`;
    4. reescrever `.agents/tasks/R1-fundacao/R1-TEST-02.md` para port/limpeza de `tests/acceptance/`, `tests/robots/`, `tests/builders/`, `tests/acceptance.suite.yml` e `selenium-standalone` (`package.json`) rumo ao Playwright.
  - Em follow-up (ou quando `friendsofphp/php-cs-fixer` subir de `3.9.5` para `3.95+`, agora destravado pelo PHPUnit 11), promover `@PSR12` → `@PER-CS2.0` em `.php-cs-fixer.src.php` (pendência registrada em `R1-BASE-06`).
- **Revisão do Guardião (`tag-plan-guardian`):** APROVADO COM RESSALVAS — todos os 6 achados dentro do escopo do card foram incorporados antes do commit (alinhamento do frontmatter `acceptance`, lista completa de pendências com ADR 7 e `.agents/rules/*`, `#[Depends]` no teste de rollback, builders determinísticos sem relógio, `try/finally` no `tearDown` de `IntegrationTestCase`, e remoção de `AUTO_INCREMENT` + guarda de `INSERT INTO` não-vazio em `scripts/dump-test-schema.sh`).
- **Riscos:**
  - `composer.lock` também será tocado por `R1-BASE-05` (em andamento em outra worktree) e `R1-BASE-09`; caso `R1-BASE-05` entre antes ou depois, regenerar o lock via `composer update --lock` (compatibilidade com `phpstan/phpstan-phpunit ^2.0` já verificada).
  - O container `tag-app` já rodando em ambientes locais só passa a ter as variáveis `TEST_DB_*` no ambiente após `docker compose up -d tag`; até lá, `app/config/test.php` aplica os mesmos valores padrão (`mysql-test:3306`, `test.tag.ong.br`, `root`/`root`).
- **Revisão humana:** obrigatória (`human_review: obrigatoria` — altera `composer.json`, `composer.lock`, `docker-compose.yml` e materializa a decisão de aposentar Codeception/WebDriver).
