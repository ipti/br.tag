---
id: R5-FOODS-16
title: "foods (SVC-5): serviços do edital (criar, editar, ativar e inativar) e a porta do br-nham em app/src/Foods"
release: R5
module: foods
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-15, R5-FOODS-13, R5-FOODS-09]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3 e B4, services e porta do Firestore) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/Foods/Domain/Notice/**
  - app/src/Foods/Application/Notice/**
  - app/src/Foods/Application/Port/NoticePublisher.php
  - app/src/Foods/Infrastructure/Yii/Notice/**
  - app/src/Foods/Infrastructure/Nham/**
  - app/modules/foods/controllers/FoodnoticeController.php
  - app/modules/foods/usecases/UpdateFoodNotice.php
  - app/modules/foods/FoodsRoutes.php
  - frontend/routes/foods.js
  - phpstan/baseline/foods.neon
  - tests/Unit/Foods/Notice/**
  - tests/Integration/Foods/ServiceParity/FoodNoticeParityTest.php
  - tests/Integration/Foods/Security/FoodsAccessRulesTest.php
  - tests/_data/foods-golden-master/notice.accepted-divergences.json
  - .env.example
  - docker-compose.yml
  - docker-compose.e2e.yml
read_only:
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Shared/Auth/UserContext.php
  - app/src/Shared/Auth/SchoolScope.php
  - app/src/Shared/Exception/**
  - app/src/Foods/Application/RegisterAcceptedItemService.php
  - app/src/Foods/Infrastructure/Yii/FoodsModels.php
  - app/models/**
  - tests/Integration/Foods/GoldenMaster/**
  - tests/_data/foods-golden-master/notice/**
  - app/src/Foods/Application/Port/**
  - app/modules/foods/views/foodnotice/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer lint && composer analyse   (app/src/Foods no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Foods && composer test:integration -- --filter \"FoodNoticeGoldenMaster|FoodNoticeParity|FoodsAccessRules\""
  - "cobertura >= 80% em app/src/Foods/{Domain,Application}/Notice (pcov)"
  - "git grep -nE \"GuzzleHttp|cloudfunctions\\.net|FOODS_API_TOKEN_OUT\" -- app/modules/foods   (sem resultados: só o adaptador Infrastructure/Nham conhece o br-nham)"
  - "wc -l app/modules/foods/controllers/FoodnoticeController.php   (abaixo de 300 linhas)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-16 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-16: foods (SVC-5): serviços do edital (criar, editar, ativar e inativar) e a porta do br-nham em app/src/Foods

## Contexto
O `FoodNoticeController` (495 linhas) mistura as regras do edital com a **integração HTTP com o br-nham** (cliente Guzzle criado no controller, `base_uri` fixa em ≈L128, token de `FOODS_API_TOKEN_OUT`, `uploadFile`, `updatePdfFile`, `fetchPdfUrl`). Depois do SEC-4 (card 04) e do golden master (card 09), extrai:
- `Application\Notice\CreateNoticeService` (gera o UUID de `reference_id`, grava edital e itens, publica o PDF), `UpdateNoticeService` (itens, publicação do PDF novo ou atualização do edital no Firestore, via a porta do card 13), `SetNoticeStatusService` (ativar, inativar e o toggle), `GetNoticeService` (formato do `noticeItems` por índice numérico 0 a 4, preservado) e `GetNoticePdfUrlService`.
- **Porta** `Application\Port\NoticePublisher` (publicar PDF, atualizar PDF, obter URL) e adaptador `Infrastructure\Nham\NhamNoticePublisher` (Guzzle, base URL, token de saída): o `base_uri` fixo passa a vir de `FOODS_NHAM_BASE_URL` (padrão = o valor de hoje) e o token continua em `FOODS_API_TOKEN_OUT`, sem token a publicação é ignorada e registrada, como hoje. O dublê `FakeNhamHttpClient` do card 09 vira o teste do adaptador.
- O upload validado (PDF, 10 MB) do card 04 vira `Domain\Notice\NoticePdf` (valor com nome, tipo e tamanho), testável sem `$_FILES`.

**Decisões pendentes que o card 09 deixou como divergência aceita (preservar sem decisão):** a `ConnectException` do `fetchPdfUrl` (hoje sobe como 500), os itens apagados antes do `save()` no `update`, o `status` do POST que decide só o flash. Se a pessoa aprovar a correção, o snapshot muda em commit dedicado que cita a decisão.

`view` e `admin` do controller não têm view (500) e não têm chamador: se a pergunta 3 aprovar, apague as duas actions aqui, regere as rotas e ajuste o `FoodsAccessRulesTest`; senão, elas continuam negadas pelo card 04.

Anel `app/src` (seção 3 do plano): `Domain` sem Yii, `$_POST`, `$_GET`, `Yii::app()` nem SQL; `Application` com `handle(Input, UserContext): Result` e as exceções de `Tag\Shared\Exception\*`; `Infrastructure/Yii` com os repositórios (nenhum ActiveRecord sai dessa camada, como no R3-FOODS-02) e `FoodsModels::load()` para os models do módulo. Novas pastas por assunto (`Menu`, `Notice`, `Request`, `Inventory`, `Alert`, `Port`) dentro de `app/src/Foods/{Domain,Application,Infrastructure}/`, para os cards da cadeia SVC não cruzarem `write_scope` (o R3-FOODS-04, ainda `rascunho`, edita as pastas planas `Application/` e `Infrastructure/Yii/`: se ele mergear no meio, **rebase antes do PR**).

## Objetivo
O edital tem regra testada em `app/src/Foods`, o br-nham fica atrás de uma porta com adaptador, e o `FoodNoticeController` fica magro.

## Passos
1. Leia o golden master do card 09 e as divergências aceitas; registre no Handoff o que é preservado (padrão: tudo).
2. Domain `NoticePdf`, `NoticeStatus` e a regra do toggle, com testes unitários. Services e repositórios de Application/Infrastructure; entradas por `Input::fromArray`.
3. Porta `NoticePublisher` e adaptador `NhamNoticePublisher` (Guzzle); teste do adaptador com o `FakeNhamHttpClient`: método, caminho, multipart e **cabeçalho `Authorization` presente só quando há token** (o teste nunca imprime o token). Variável nova `FOODS_NHAM_BASE_URL` em `.env.example` e nos `docker-compose*.yml` (arquivos no `write_scope` por isso).
4. Reescreva as actions de edital como entrada → service → resposta, no mesmo formato JSON e com os mesmos flashes; o `FoodnoticeController::actionGetShoppingList` já foi para o card 15 e não entra aqui.
5. Teste de **paridade** em `tests/Integration/Foods/ServiceParity/`: roda o `Legacy...Runner` do golden master e o service novo sobre o mesmo dataset e compara estado e resposta; as divergências aceitas do golden master (`tests/_data/foods-golden-master/*.accepted-divergences.json`) são exatamente as únicas diferenças permitidas, e cada uma é decidida no card (preservar sem decisão).
6. `phpstan/baseline/foods.neon`: só remoções. Meça a cobertura das pastas `Notice`.

## Fora de escopo
- Mudar a API do br-nham, o formato dos documentos do Firestore ou o contrato com o app de agricultores.
- Capturar a `ConnectException` sem decisão (divergência aceita do card 09).
- JS e CSS das telas do edital.
- A lista de compras (card 15).

## Critérios de aceite
- [ ] O controller não importa Guzzle nem conhece a URL do br-nham; as actions de escrita do edital têm no máximo 25 linhas.
- [ ] O golden master do card 09 segue verde **sem regravar snapshot**; teste de paridade e teste do adaptador passam sem rede.
- [ ] PHPStan nível máximo sem baseline em `app/src/Foods`; cobertura >= 80% nas pastas `Notice`.
- [ ] O token de saída não aparece em log, snapshot nem mensagem de exceção do adaptador.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Foods
composer test:integration -- --filter "FoodNoticeGoldenMaster|FoodNoticeParity|FoodsAccessRules"
git status --short tests/_data/foods-golden-master        # esperado: vazio
git grep -nE "GuzzleHttp|cloudfunctions\.net|FOODS_API_TOKEN_OUT" -- app/modules/foods   # esperado: sem resultados
```
Com `FOODS_API_TOKEN_OUT` vazio, nenhuma chamada sai (jeito seguro de testar a tela de edital sem tocar o br-nham).

## Handoff
_Preenchido por quem executar._
