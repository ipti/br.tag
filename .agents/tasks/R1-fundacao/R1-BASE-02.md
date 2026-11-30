---
id: R1-BASE-02
title: "composer.json: sair das versões dev (prefer-stable) e limpar as dependências de teste e de qualidade"
release: R1
module: plataforma
type: fundacao
skill: tag-task-runner
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: []
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B1, último item do bloco composer.json)"
write_scope:
  - composer.json
  - composer.lock
read_only:
  - rector.php
  - .php-cs-fixer.php
  - app/tests/**
  - app/modules/sedsp/datasources/**
  - app/modules/sagres/models/SagresConsultModel.php
  - app/modules/foods/controllers/FoodnoticeController.php
forbidden:
  - app/**
  - themes/**
  - .github/**
  - Dockerfile
  - docker-compose.yml
acceptance:
  - "docker exec tag-app composer update"
  - "docker exec tag-app composer show --locked   (só websupport/yii-sentry em versão dev; nenhum beta, alpha ou RC)"
  - "composer lint"
  - "composer analyse"
  - "Smoke de sedsp (Guzzle) e de sagres (JMS Serializer), conforme a seção Como verificar"
---

# R1-BASE-02: composer.json: sair das versões dev (prefer-stable) e limpar as dependências de teste e de qualidade

## Contexto
**Card do coordenador:** só `composer.json` e `composer.lock`. Este PR precisa ser **isolado**, porque um `composer update` completo troca dezenas de pacotes e não pode vir misturado com outra mudança.

Fatos conferidos em `composer.json` e `composer.lock`:
- `"minimum-stability": "dev"` (L2) sem `prefer-stable`. Resultado: **91 dos 117 pacotes** do lock estão em versão dev, beta ou alpha. Os mais relevantes: `phpunit/phpunit 8.5.x-dev`, `codeception/codeception 4.2.3-beta4`, `phpstan/phpstan 2.2.x-dev`, `rector/rector dev-main`, `guzzlehttp/guzzle 6.5.x-dev`, `symfony/validator 4.4.x-dev`, `sentry/sentry 3.x-dev`, `ramsey/uuid 4.x-dev`, `fakerphp/faker 1.24.x-dev`, `jms/metadata dev-master`. O `friendsofphp/php-cs-fixer` está em `v3.9.5`.
- `websupport/yii-sentry` é pedido como `0.x-dev` (≈L13) e vira `dev-master`. Se o pacote não tiver tag estável, ele continua dev: tudo bem.
- `phpunit/phpunit-selenium ^8.0` só é usado por `app/tests/CWebTestCaseCustom.php` (que será removido em R1-TEST-01). O único outro uso é o `use PHPUnit\Extensions\Selenium2TestCase\...` morto em `app/modules/student/views/studentimc/studentIndex.php` (L3), tratado em R1-DOCKER-01.
- `phpunit/php-code-coverage ^7.0` trava a cobertura na era do PHPUnit 8.
- `rector/rector` está em `dev-main`; o `rector.php` usa `LevelSetList` e `SetList::PHP_*` (L6–7 e L25–35), que podem não existir no Rector 2 (confirmar no changelog do Rector 2). A reescrita do arquivo é o R1-BASE-06; até lá, `composer rector` pode ficar quebrado e isso deve ser registrado.
- `goetas-webservices/xsd2php-runtime` aparece duas vezes: em `require` (`^0.2.2`, L9) e em `require-dev` (`0.2.16`, L28).
- Guzzle é usado em `app/modules/sedsp/datasources/sed/*` e em `app/modules/foods/controllers/FoodnoticeController.php`. O JMS Serializer (3.29.1, fixo) é usado em `app/modules/sagres/models/SagresConsultModel.php`.

## Objetivo
O `composer.lock` fica em versões estáveis (exceto `websupport/yii-sentry`), sem `phpunit-selenium` e sem a trava de cobertura, com Rector 2 e php-cs-fixer atual.

## Passos
1. Em `composer.json`, acrescente `"prefer-stable": true` (mantendo `minimum-stability: dev`, por causa do `websupport/yii-sentry`). Registre no Handoff se for viável trocar para `stable` com `websupport/yii-sentry` como `0.x-dev@dev`.
2. Remova `phpunit/phpunit-selenium` e `phpunit/php-code-coverage` de `require-dev`.
3. Troque `rector/rector` para `^2` e `friendsofphp/php-cs-fixer` para a versão 3.x estável atual (`^3`; confirmar qual o Composer resolve).
4. Deixe `goetas-webservices/xsd2php-runtime` só em `require` (`^0.2.2`).
5. Rode `docker exec tag-app composer update`. Se a resolução falhar, **não** afrouxe restrições em silêncio: registre o conflito no Handoff.
6. Confira com `composer show --locked` que não restou versão dev, beta, alpha ou RC além do `websupport/yii-sentry`.
7. Rode `composer lint` e `composer analyse`. Se o php-cs-fixer novo apontar violações que o antigo não apontava, **não** reformate o legado aqui: registre a contagem no Handoff (a configuração é tratada no R1-BASE-06).
8. Faça o smoke de sedsp e de sagres (abaixo) e registre os resultados.

## Fora de escopo
- Subir majors de Guzzle (6→7), Symfony ou JMS: só o que o `prefer-stable` resolver dentro das restrições atuais.
- Codeception 5 e PHPUnit 11/12 (R1-TEST-01).
- Atualizar o `yiisoft/yii` (R1-BASE-03) e reescrever `rector.php` e `.php-cs-fixer.php` (R1-BASE-06).
- Remover `app/tests/` e o `use` morto da view (R1-TEST-01 e R1-DOCKER-01).

## Critérios de aceite
- [x] `composer.json` tem `prefer-stable: true`, não tem mais `phpunit/phpunit-selenium` nem `phpunit/php-code-coverage`, tem `rector/rector ^2`. **Parcial:** o php-cs-fixer está em `^3`, mas o Composer continua resolvendo `v3.9.5` (ver Handoff).
- [ ] `composer show --locked` não lista beta, alpha, RC nem `x-dev`; `websupport/yii-sentry` é a única exceção. **Não atendido por completo:** 91 → 4 pacotes instáveis; restam `guzzlehttp/guzzle`, `guzzlehttp/psr7` e `symfony/validator` por advisories de segurança (ver Handoff e R1-BASE-09).
- [x] `xsd2php-runtime` aparece uma vez só.
- [x] **O comportamento não muda:** as telas que usam Guzzle (sedsp, foods/FoodnoticeController) e JMS (sagres) respondem como antes (32 telas comparadas, 0 divergências).
- [x] Pendências conhecidas (Rector 2 quebrando o `rector.php`, novas violações do php-cs-fixer) estão no Handoff.

## Como verificar
```bash
docker exec tag-app composer update
docker exec tag-app composer show --locked | grep -E "dev-|x-dev|alpha|beta|RC"   # esperado: só websupport/yii-sentry
composer lint
composer analyse
# JMS sobe sem erro (sagres)
docker exec tag-app php -r 'require "vendor/autoload.php"; JMS\Serializer\SerializerBuilder::create()->build(); echo "ok\n";'
# Guzzle sobe sem erro (sedsp, foods)
docker exec tag-app php -r 'require "vendor/autoload.php"; echo get_class(new GuzzleHttp\Client()), "\n";'
```
Smoke no navegador (seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes):
- **sedsp:** abrir `?r=sedsp/default/index` e uma ação que consulte a SED (precisa de credencial de homologação; `SEDSP_URL` está no `docker-compose.yml`). Se não houver credencial, registre como bloqueado.
- **sagres:** abrir `?r=sagres/default/index` e gerar a pré-visualização/XML de uma competência.
- **foods:** abrir uma tela de `FoodnoticeController` que chame a API externa, se existir ambiente.

## Handoff
- **Feito:** `composer.json` e `composer.lock` (só esses dois arquivos de código):
  - `"prefer-stable": true` (com `minimum-stability: dev`, por causa do `websupport/yii-sentry`);
  - saíram `phpunit/phpunit-selenium` e `phpunit/php-code-coverage` (este continua no lock como dependência do PHPUnit 8, em `7.0.17`);
  - `rector/rector` `dev-main` → `^2` (lock: `2.9.2`); `friendsofphp/php-cs-fixer` `^3.3` → `^3`;
  - `goetas-webservices/xsd2php-runtime` só em `require` (`^0.2.2`, lock `0.2.18`);
  - `composer update` completo, sem conflito de resolução (executado num container da imagem do projeto, `platform.php 8.3.13`).
- **Antes e depois do lock:** 117 → 116 pacotes; **91 → 4 em versão instável**. Restam: `websupport/yii-sentry dev-master` (esperado) e três por segurança, abaixo. Principais versões: `phpunit/phpunit 8.5.57`, `codeception/codeception 4.2.2` (era `4.2.3-beta4`), `phpstan/phpstan 2.3.7`, `rector/rector 2.9.2`, `sentry/sentry 3.22.1`, `ramsey/uuid 4.10.0`, `fakerphp/faker v1.24.1`, `scssphp/scssphp v1.13.0`, `bensontrent/firestore-php 3.1.0 → 3.2.0`, `jms/serializer 3.29.1` (igual). O Yii permanece em `1.1.31`.
- **Três pacotes continuam `x-dev` por segurança, e não por escolha:** `guzzlehttp/guzzle 6.5.x-dev`, `guzzlehttp/psr7 1.9.x-dev` e `symfony/validator 4.4.x-dev`. O `composer audit` acusa **15 advisories** (Guzzle 9, com 1 alta; psr7 4; validator 2), afetando **toda** a linha antiga, inclusive os heads `x-dev`. O Composer 2.9 recusa por padrão as tags estáveis afetadas (`6.5.8`, `1.9.1`, `4.4.48`); em simulação, `--no-security-blocking` as traria de volta, mas **elas são tão vulneráveis quanto as `x-dev`**. **Não desliguei o bloqueio** (seria afrouxar a segurança em silêncio, o que o card proíbe). A saída é subir de major: card **R1-BASE-09**.
- **Passo 1 do card (`minimum-stability: stable`): não é viável hoje.** Simulado com `websupport/yii-sentry` como `0.x-dev@dev`: o Composer recusa todo o Guzzle 6 e o validator 4 por advisory, e `codeception/module-phpbrowser ≤ 1.0.3` exige PHP < 8 (só passa por causa do `platform`). Fica `dev` + `prefer-stable`.
- **php-cs-fixer continua em `v3.9.5`:** versões novas exigem `sebastian/diff ^4|^5|^6`, que conflita com o PHPUnit `^8.5` (`sebastian/diff ^3`) ainda necessário. Sobe junto do R1-TEST-01 (PHPUnit novo). O `php-cs-fixer/diff` (abandonado) vem com ele.
- **Gates (container da imagem do projeto, vendor instalado do lock novo):**

| Comando | Resultado |
|---|---|
| `composer update` (completo) | Sem conflito. 15 advisories em 3 pacotes e 4 pacotes abandonados (`doctrine/annotations`, `php-http/message-factory`, `codeception/phpunit-wrapper`, `php-cs-fixer/diff`) apenas informados |
| `composer show --locked`: instáveis | 91 → 4 (acima) |
| `php-cs-fixer fix --dry-run` (repo inteiro) | **201 arquivos com violação, igual à base**; a versão da ferramenta não mudou (3.9.5) |
| `phpstan analyse` (config do repo) | **[OK] No errors** com o PHPStan 2.3.7 (a base usava o `2.2.x-dev`) |
| `composer rector` (`rector process --dry-run`) | **Quebra, como previsto:** `Undefined constant Rector\Set\ValueObject\SetList::PHP_74` no `rector.php` com o Rector 2. A reescrita é o R1-BASE-06 |
| Smoke de bibliotecas (instalação nova) | Guzzle `6.5.5` com `MockHandler` (200, corpo e header `Authorization` enviados), JMS serializando e desserializando, `SagresEdu\SagresConsultModel` carregando pelo classmap, PSR-4 `Tag\`, `SagresEdu\`, `Genericos\`, `Tag\Tests\` registrados, Faker, Ramsey Uuid, Sentry SDK, scssphp e Symfony Validator ok, e as 5 classes `MrShan0\PHPFirestore\*` que o `FireBaseService` usa |
| Comparação de telas (instância com `vendor` do lock **antigo**, `composer.json` e lock consistentes × instância com o lock novo; logado como `teste_admin`, `YII_DEBUG=0`) | **32 rotas, 0 divergências** (mesmo status e mesmo tamanho de resposta): home, login, sedsp, sagres (index e export), foods (3 telas), systemadmin (4), school, student, instructor, classroom, wizard, timesheet, calendar, lunch, notifications, courseplan, classdiary, dashboard, quiz, enrollmentonline, professional e outras |
| Smoke com a SED real, FoodnoticeController com a Cloud Function real, geração de XML do Sagres no navegador | **Não verificado** (sem credencial de homologação nem teste de navegador) |

- **Decisões:**
  - `phpunit/php-code-coverage` saiu do `require-dev`, mas **permanece no lock** (`7.0.17`) porque o PHPUnit 8 o exige; a "trava" só some com o PHPUnit novo (R1-TEST-01).
  - O `composer.lock` foi gerado com o `platform` de PHP `8.3.13` (R1-BASE-01), então o resultado reflete o PHP da imagem.
- **Pendências:**
  - R1-BASE-09 (novo): Guzzle 6→7, psr7 1→2 e validator 4→6.4 para fechar os 15 advisories e liberar `minimum-stability: stable`.
  - R1-BASE-06: reescrever `rector.php` (`composer rector` está quebrado) e escolher o php-cs-fixer.
  - R1-TEST-01: PHPUnit/Codeception novos, o que também destrava o php-cs-fixer atual.
  - Os 201 arquivos do lint global seguem como estavam.
- **Riscos:**
  - O diff do `composer.lock` é grande (≈1.200 linhas, dezenas de pacotes trocados de `x-dev` para tag estável); as telas comparadas não divergiram, mas o merge deve ser acompanhado de rebuild da imagem.
  - `bensontrent/firestore-php` subiu uma minor (3.1.0 → 3.2.0): só as classes carregam, sem chamada real ao Firestore.
  - Deploy: a imagem passa a instalar o lock novo (`composer install`); validar em homologação.
