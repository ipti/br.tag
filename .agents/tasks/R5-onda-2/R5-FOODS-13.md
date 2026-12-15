---
id: R5-FOODS-13
title: "foods (SVC-2): FireBaseService como porta em Application e adaptador em Infrastructure, com login preguiçoso e dublê de teste"
release: R5
module: foods
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-01, R5-FOODS-12]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3 e B4, services e porta do Firestore) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/Foods/Application/Port/**
  - app/src/Foods/Infrastructure/Firebase/**
  - app/modules/foods/services/FireBaseService.php
  - app/modules/foods/usecases/CreateFarmerRegister.php
  - app/modules/foods/usecases/CreateFoodRequest.php
  - app/modules/foods/usecases/CreateNotice.php
  - app/modules/foods/usecases/DeleteFarmerRegister.php
  - app/modules/foods/usecases/GetFarmerRegister.php
  - app/modules/foods/usecases/UpdateFarmerRegister.php
  - app/modules/foods/usecases/UpdateFoodNotice.php
  - phpstan/baseline/foods.neon
  - tests/Unit/Foods/Port/**
  - tests/Unit/Foods/Support/InMemoryFarmerAppGateway.php
  - tests/Integration/Foods/Infrastructure/FirestoreFarmerAppGatewayTest.php
read_only:
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Shared/Auth/UserContext.php
  - app/src/Shared/Auth/SchoolScope.php
  - app/src/Shared/Exception/**
  - app/src/Foods/Application/RegisterAcceptedItemService.php
  - app/src/Foods/Infrastructure/Yii/FoodsModels.php
  - app/models/**
  - app/modules/farmer/**
  - app/modules/foods/controllers/FoodrequestController.php
  - app/modules/foods/controllers/FoodnoticeController.php
  - composer.lock
  - vendor/mrshan0/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer lint && composer analyse   (app/src/Foods/Application/Port e Infrastructure/Firebase no nível máximo, sem baseline e sem @phpstan-ignore)"
  - "composer test:unit -- --filter Foods"
  - "composer test:integration -- --filter FirestoreFarmerAppGateway"
  - "cobertura >= 80% em app/src/Foods/Application/Port e Infrastructure/Firebase (pcov, Unit + Integration de Foods)"
  - "git grep -nE \"new FirestoreClient|FirestoreDocument\" -- app/modules   (sem resultados: só o adaptador conhece a biblioteca)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-13 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-13: foods (SVC-2): FireBaseService como porta em Application e adaptador em Infrastructure, com login preguiçoso e dublê de teste

## Contexto
O `FireBaseService` (`app/modules/foods/services/FireBaseService.php`, 271 linhas) mistura **cliente do Firestore, montagem de documento e regra** (máscara de CPF com a função global `mask` ≈L255, categoria de imagem por alimento ≈L191–219, `farmer_foods`). É usado por 7 usecases (`CreateFarmerRegister`, `CreateFoodRequest`, `CreateNotice`, `DeleteFarmerRegister`, `GetFarmerRegister`, `UpdateFarmerRegister`, `UpdateFoodNotice`), instanciado no construtor de cada um e com **login a cada instanciação** (≈L19–25). Dois chamadores no foods (`FoodrequestController::actionCreate`, `FoodnoticeController::actionUpdate`) e **cinco no módulo `farmer`** (`app/modules/farmer/controllers/DefaultController.php` ≈L94–178: `GetFarmerRegister`, `CreateFarmerRegister`, `UpdateFarmerRegister`), que é o R6-FARMER e **não entra neste card**: os usecases ficam como fachadas com a **mesma assinatura pública**, delegando para a nova porta.

O R3 já deixou `app/src/Foods/` com `Domain`, `Application` e `Infrastructure/Yii`; falta a porta do Firestore para o `Application` não conhecer `MrShan0\PHPFirestore`. O card 01 já tirou o segredo do código.

Alvo:
- **Porta** `Tag\Foods\Application\Port\FarmerAppGateway` (interface) com os verbos reais usados: criar, atualizar e apagar cadastro de agricultor (com os alimentos), ler agricultor por CPF, atualizar edital, criar solicitação (devolve o `reference_id`). Entradas e saídas em DTOs `readonly` (`FarmerRecord`, `NoticeUpdate`, `FoodRequestPublication`), sem tipo da biblioteca.
- **Domínio** (puro e testável): `CpfMask` (a função `mask`), `FoodCategoryImage` (categoria → nome do arquivo da imagem) e o contrato do documento (nomes dos campos do Firestore).
- **Adaptador** `Tag\Foods\Infrastructure\Firebase\FirestoreFarmerAppGateway`: o único lugar que importa `FirestoreClient`, `FirestoreDocument` etc.; **login preguiçoso** (só na primeira chamada de verdade, não no construtor), leitura de `FIREBASE_AUTH_EMAIL`, `FIREBASE_AUTH_PASSWORD`, `FIREBASE_PROJECT_ID`, `PWD_FIREBASE` e `TOKEN_FIREBASE` (nomes do card 01).
- **`FireBaseService`** vira uma fachada fina que constrói o adaptador (os 7 usecases e o `farmer` seguem funcionando).

Anel `app/src` (seção 3 do plano): `Domain` sem Yii, `$_POST`, `$_GET`, `Yii::app()` nem SQL; `Application` com `handle(Input, UserContext): Result` e as exceções de `Tag\Shared\Exception\*`; `Infrastructure/Yii` com os repositórios (nenhum ActiveRecord sai dessa camada, como no R3-FOODS-02) e `FoodsModels::load()` para os models do módulo. Novas pastas por assunto (`Menu`, `Notice`, `Request`, `Inventory`, `Alert`, `Port`) dentro de `app/src/Foods/{Domain,Application,Infrastructure}/`, para os cards da cadeia SVC não cruzarem `write_scope` (o R3-FOODS-04, ainda `rascunho`, edita as pastas planas `Application/` e `Infrastructure/Yii/`: se ele mergear no meio, **rebase antes do PR**).

## Objetivo
O Firestore fica atrás de uma porta com adaptador e dublê em memória; os usecases e o módulo `farmer` continuam chamando como antes.

## Passos
1. Leia `vendor/mrshan0/**` para fixar os tipos da biblioteca e **decida no Handoff** como o PHPStan nível máximo vai enxergá-la (sem baseline e sem `@phpstan-ignore` em `app/src`): o adaptador isola `mixed` com `@var` e checagens em um só arquivo; se isso for inviável, **pare e registre** em vez de abrir baseline (pergunta ao responsável).
2. Escreva os DTOs, a porta e os dois objetos de Domínio com **testes unitários** (máscara de CPF com 11 dígitos, com pontuação, com tamanho errado; categoria sem imagem). O comportamento deve ser **idêntico** ao do legado; divergências viram divergência aceita registrada, não correção.
3. Escreva o adaptador. Teste de integração `FirestoreFarmerAppGatewayTest` **sem rede**: o `FirestoreClient` é injetável (construtor recebe uma fábrica) e o teste usa um falso que registra as chamadas; prove que o login só acontece na primeira operação e que, sem variável de ambiente, lança `RuntimeException` **antes** de qualquer rede.
4. Faça `FireBaseService` e os 7 usecases (`app/modules/foods/usecases/`) delegarem para a porta. Mantenha os nomes de classe, de método e a ordem dos argumentos (o `farmer` os chama). Crie `InMemoryFarmerAppGateway` em `tests/Unit/Foods/Support/` para os cards 14 a 18.
5. Confira que **nada fora do adaptador** importa a biblioteca (`git grep` do aceite) e remova do `phpstan/baseline/foods.neon` só o que deixou de existir.
6. **Passo humano:** a pessoa responsável testa, num ambiente de desenvolvimento com as variáveis do card 01, uma chamada real de cada verbo (criar e ler agricultor, atualizar edital, criar solicitação), e registra o resultado. É uma integração externa: o card só vai a `concluido` depois disso.

## Fora de escopo
- Mudar a estrutura dos documentos, das coleções ou das regras do Firestore (a base do br-nham).
- Alterar o módulo `farmer` ou a assinatura dos usecases (R6-FARMER).
- O `Guzzle` do edital (R5-FOODS-16) e a API M2M (R3-API-05).
- Apagar o stub `createNotice` (usado só pelo usecase `CreateNotice`, sem chamador vivo; veja o Handoff antes de decidir).

## Critérios de aceite
- [ ] `Application` e `Domain` não importam `MrShan0\PHPFirestore` nem usam `Yii::app()`, `$_POST` ou `getenv` (conferido com `git grep`).
- [ ] `FireBaseService` e os 7 usecases continuam com a mesma interface pública, e `app/modules/farmer/**` está intocado (`git diff --stat -- app/modules/farmer` vazio).
- [ ] O login do Firestore não acontece no construtor e não acontece sem variável configurada.
- [ ] PHPStan nível máximo sem baseline e sem `@phpstan-ignore` em `app/src/Foods`; cobertura >= 80% no código novo.
- [ ] Chamada real de cada verbo confirmada por uma pessoa em ambiente de desenvolvimento (Handoff).

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Foods
composer test:integration -- --filter FirestoreFarmerAppGateway
git diff --stat -- app/modules/farmer                              # esperado: vazio
git grep -nE "new FirestoreClient|FirestoreDocument" -- app/modules   # esperado: sem resultados
```

## Handoff
_Preenchido por quem executar._
