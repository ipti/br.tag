---
id: R1-BASE-09
title: "Subir Guzzle 6→7, psr7 1→2 e symfony/validator 4→6.4 para fechar os 15 advisories e liberar minimum-stability stable"
release: R1
module: plataforma
type: fundacao
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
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
- [ ] `composer audit` sem advisory de Guzzle, psr7 e symfony/validator.
- [ ] `composer show --locked` sem `x-dev`, beta, alpha nem RC além do `websupport/yii-sentry`.
- [ ] Golden master do Sagres (validação) e dos envios do sedsp e do foods idêntico ao de antes.
- [ ] Smoke de sedsp, foods e sagres sem erro novo; telas comparadas com o lock anterior sem divergência.
- [ ] Decisão sobre `minimum-stability: stable` registrada.

## Como verificar
```bash
composer update                       # no container do projeto
composer audit                        # esperado: sem Guzzle, psr7 nem symfony/validator
composer show --locked | grep -E "dev-|x-dev|alpha|beta|RC"     # esperado: só websupport/yii-sentry
```
Smoke de telas: abrir `sedsp/default/index`, `sagres/default/index`, `foods/foodnotice/index` logado e comparar status e tamanho com o lock anterior (instância com `vendor` do lock antigo × instância com o novo). Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar o card._
