---
id: R3-FOODS-02
title: "Extrair RegisterAcceptedItemService e RegisterReceivedItemService do FoodrequestController"
release: R3
module: foods
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R3-FOODS-01, R3-FOODS-03, R1-TEST-03, R1-BASE-07]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3, seção 6 (B3 e B4, piloto M2M) e seção 8.3"
write_scope:
  - app/src/Foods/**
  - tests/Unit/Foods/**
  - tests/Integration/Foods/Infrastructure/**
  - tests/Integration/Foods/GoldenMaster/**
  - tests/_data/foods/**
  - app/modules/foods/controllers/FoodrequestController.php
  - .agents/tasks/README.md
  - .agents/tasks/R3-api-m2m-e-front/R3-FOODS-04.md
read_only:
  - app/modules/foods/models/**
  - app/models/**
  - app/src/Shared/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - app/modules/foods/models/**
  - app/models/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "composer test:unit -- --filter Foods"
  - "composer test:integration -- --filter FoodsGoldenMaster   (os snapshots só mudam nos casos de defeito, num commit dedicado que cita o R3-FOODS-03)"
  - "composer test:integration -- --filter FoodsKnownBugs   (sem nenhum teste incompleto: os 5 viram testes do comportamento decidido)"
  - "cobertura do código novo em app/src/Foods ≥ 80%"
---

# R3-FOODS-02: Extrair RegisterAcceptedItemService e RegisterReceivedItemService do FoodrequestController

## Contexto
É a implementação de referência do piloto M2M (B4) para a skill `tag-add-api-endpoint`. As duas actions legadas de `app/modules/foods/controllers/FoodrequestController.php` (`actionUpdateAcceptedFoods` ≈L168, `actionUpdateReceivedFoods` ≈L218, mais `saveItemAccepted`/`saveItemReceived`/`checkItemsReceived` ≈L274–L346) misturam autenticação, leitura de `$_POST`, regra de negócio, gravação e resposta. O R3-FOODS-01 gravou o comportamento atual e achou cinco defeitos; o **R3-FOODS-03** registrou a decisão de produto para cada um. Este card extrai a regra para services testáveis **já com o comportamento decidido** (não preserva os defeitos), e o R3-API-05 reaproveita os mesmos services.

**Decisões que este card aplica (R3-FOODS-03, 2026-12-01):** (1) CPF de agricultor inexistente é rejeitado com 422, sem gravar nada; (2) o pedido só finaliza quando, por item e unidade, a soma recebida ≥ a pedida; (3) o legado passa a responder 401 (token ausente ou inválido), 404 (solicitação inexistente), 422 (CPF inexistente, validação e falha de gravação) e 500, com `Content-Type: application/json` e o corpo mantendo a chave `error` e as mesmas mensagens; (4) o aceite é tudo ou nada numa transação e o reenvio do mesmo aceite (mesmo pedido, alimento e agricultor) é idempotente; (5) a falha ao gravar o item recebido aborta a finalização e o `setState('loginInfos', null)` sai.

Fatos de entrada:
- Contratos de `app/src/Shared` vêm do R1-BASE-07 (`UserContext`, `ExceptionMapper`, exceções `NotFound`/`ValidationFailed`/`BusinessRule`, `TransactionManager`; **confirmar** nomes no Handoff dele).
- Models legados (`FoodRequest`, `FoodRequestItem`, `FoodRequestItemAccepted`, `FoodRequestItemReceived`, `FarmerRegister`) continuam globais e entram com `use`. Eles vivem em `app/modules/foods/models/` e só são importados quando o `FoodsModule` inicia (`FoodsModule.php` ≈L20–L27). Para a API, **confirmar** que `app/config/parts/imports.php` (R1-BASE) os importa; se não, é pedido ao coordenador.
- `app/modules/foods/controllers/FoodrequestController.php` também é editado pelo R3-SEC-03 (`filters()`): não rodem em paralelo, e o segundo rebasa no primeiro.
- O Bearer sai do literal e passa a ser lido do env (R0-INFRA-01, **confirmar** o nome da variável). A conferência do token **fica no controller legado**; o service não conhece o header.
- Hoje o fluxo "aceito" grava o item e depois o status em duas gravações sem transação, e o fluxo "recebido" ignora a falha de `saveItemReceived` ao finalizar. **Isso é o defeito, não o comportamento a preservar:** corrige-se conforme as decisões acima.
- O banco de teste precisa ter o schema de produção: o **R1-TEST-03** regenera o `tests/_data/schema.sql` e remove o ajuste do harness do golden master. Só comece depois dele.

## Objetivo
Dois services em `app/src/Foods/`, com testes, que implementam o comportamento decidido no R3-FOODS-03, e actions legadas magras que só os chamam. O golden master do R3-FOODS-01 continua igual nos casos sem defeito e muda, em commit dedicado, nos casos dos defeitos.

## Passos
1. Leia a skill `tag-extract-service` (ou o plano B3), o piloto `app/src/Grades` (se já existir) e o golden master do R3-FOODS-01.
2. Crie (namespace `Tag\Foods\…`, `declare(strict_types=1)`, `final readonly` nos DTOs):
   - `Application/RegisterAcceptedItemService` e `Application/RegisterReceivedItemService`, cada um com um único `handle(Input, UserContext): Result`;
   - `Application/RegisterAcceptedItemInput` e `RegisterReceivedItemInput` (campos `requestReferenceId`, `foodId`, `farmerCpf`, `amount`, `measurementUnit`, com `fromArray()` que valida e lança `ValidationFailed`) e os `…Result`;
   - `Domain/ReceivedItemsCompletionPolicy`, extraída de `checkItemsReceived()` com a regra **decidida**: por item (alimento e unidade), a soma recebida ≥ a pedida; unidade diferente não soma; receber a mais não bloqueia (não é a condição `&&` do legado);
   - `Infrastructure/Yii/FoodRequestRepository`, `FarmerRegisterRepository` e `FoodRequestItemRepository` (ActiveRecord → DTOs; nenhum model sai dessa camada).
3. `Domain/` e `Application/` não usam `Yii::app()`, `$_POST`, `echo`/`exit` nem ActiveRecord. Dependências pelo construtor.
4. Comportamento decidido (R3-FOODS-03):
   - **CPF inexistente:** lance `ValidationFailedException` (campo `farmerCpf`), sem gravar nada e sem mudar o status do pedido;
   - **aceite:** item e status numa só transação (`TransactionManager`); se já existir aceite para o mesmo pedido, alimento e agricultor, responda sucesso sem gravar outro item;
   - **recebido:** a falha ao gravar o item aborta a finalização; remova o `Yii::app()->user->setState('loginInfos', null)`.
5. Reescreva as duas actions: conferir o Bearer (com `hash_equals`), montar o Input de `$_POST`, chamar o service e converter a exceção com o `ExceptionMapper`/o padrão do `tag-extract-service` (passo 4.6) em **401** (token ausente ou inválido, conferido no controller), **404** (solicitação inexistente), **422** (CPF inexistente, validação e falha de gravação) e **500**, com `Content-Type: application/json`. O corpo **mantém a chave `error` e as mesmas mensagens** atuais (e `details` quando houver), para não quebrar quem lê o corpo.
6. `tag-qa`: testes unitários da política e dos services com repositórios em memória (`tests/Unit/Foods/`), inclusive reenvio idempotente, falha parcial com rollback e falha ao gravar o item recebido; e de integração dos repositórios (`tests/Integration/Foods/Infrastructure/`).
7. **Golden master, em commit dedicado.** Rode `FoodsGoldenMaster`: só devem divergir os casos dos defeitos (`accepted_06`, `received_03`, `received_04` e o status HTTP e o `content_type` dos casos de erro). Regrave **só esses** snapshots (`GM_UPDATE=1`), num commit à parte cuja mensagem cite o R3-FOODS-03; e converta os 5 testes de `FoodsKnownBugsTest` em testes do comportamento decidido (sem `markTestIncomplete`). Qualquer outra divergência é um defeito deste card: pare e registre.
8. Remova do controller os métodos privados que ficaram sem uso.

## Fora de escopo
- Os endpoints da API e o escopo `foods.requests:write` (R3-API-05).
- Corrigir defeitos que o R3-FOODS-03 não decidiu: qualquer outro defeito achado vira issue sugerida no Handoff.
- Extrair as demais actions do foods (R5-FOODS) e mexer em `FoodnoticeController` (Bearer em ≈L243 e ≈L270 é do R0-INFRA-01).

## Critérios de aceite
- [x] O golden master passa; só os snapshots dos casos de defeito mudaram, num commit dedicado que cita o R3-FOODS-03.
- [x] Os 5 testes de `FoodsKnownBugs` viraram testes do comportamento decidido e passam.
- [x] A resposta do legado traz 401, 404, 422 ou 500 com `Content-Type: application/json` e a chave `error` com as mesmas mensagens.
- [x] As duas actions legadas ficam magras e só chamam os services.
- [x] `app/src/Foods` passa no PHPStan nível max sem baseline e sem `@phpstan-ignore`.
- [x] Cobertura do código novo ≥ 80%.
- [x] Nenhum literal de token no código; o Bearer vem do env.
- [x] Nenhum arquivo fora do `write_scope` foi alterado.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Foods
composer test:integration -- --filter FoodsGoldenMaster
composer test:integration -- --filter FoodsKnownBugs   # nenhum incompleto
git grep -nE '\$_(POST|GET)|Yii::app\(\)' -- 'app/src/Foods/Domain/*' 'app/src/Foods/Application/*'   # sem resultados
git grep -n 'Bearer \$2b' -- app   # sem resultados
```

## Handoff

### Feito
- `app/src/Foods/` (PSR-4 `Tag\Foods`, `strict_types`, DTOs `readonly`):
  - `Domain/`: `ReceivedItemsCompletionPolicy` (a regra decidida: por alimento e unidade, soma recebida ≥ pedida), `FoodQuantity`, `FoodRequestData`, `FoodRequestStatus`.
  - `Application/`: `RegisterAcceptedItemService` e `RegisterReceivedItemService` (`handle(Input, UserContext): Result`), os dois `…Input` e `…Result`, e `ItemPayloadParser` (a validação do POST, comum aos dois Inputs).
  - `Infrastructure/Yii/`: `FoodRequestRepository`, `FarmerRegisterRepository`, `FoodRequestItemRepository` e `ModelValue` (conversão de tipos); nenhum ActiveRecord sai dessa camada.
- `FoodrequestController`: as duas actions ficam magras (token, `Input::fromArray($_POST)`, service, resposta); saíram `saveItemAccepted`, `saveItemReceived` e `checkItemsReceived`. O Bearer continua conferido no controller, com `hash_equals` e `FOODS_API_TOKEN_IN` (nenhum literal de token).
- Decisões do R3-FOODS-03 aplicadas: (1) CPF inexistente: 422, nada gravado, status intacto; (2) finaliza só com soma ≥ pedida por alimento e unidade; (3) 401, 404, 422 e 500 em JSON com a chave `error` e as mesmas mensagens (mais `details` com os erros por campo); (4) aceite e status numa transação, reenvio idempotente; (5) a falha ao gravar o item recebido aborta a finalização (o `setState('loginInfos', null)` já tinha saído no R2-SEC-04).
- Golden master: os 3 casos sem defeito (`accepted_01`, `received_01`, `received_02`) passam **sem mudança**; os outros 10 snapshots foram regravados **num commit dedicado que cita o R3-FOODS-03** (`accepted_02` a `06`, `received_03` a `07`). Os 5 testes de `FoodsKnownBugsTest` viraram testes do comportamento decidido, sem `markTestIncomplete`.

### Decisões de preservação e de execução (confirmar na revisão)
- **O sucesso responde como antes:** HTTP 200 e `Content-Type: text/html`, com o mesmo JSON. O R3-FOODS-03 decidiu só o formato dos erros; por isso o `respondNhamSuccess` não usa o `renderJson`. Trocar o sucesso para `application/json` é um passo à parte (o R3-API-05, que é endpoint novo, já nasce em JSON).
- **O recebimento também é transacional** (item e finalização juntos). O R3-FOODS-03 decidiu a transação só para o aceite; estendi ao recebimento porque o recebimento não é idempotente, e sem transação a falha do status deixaria o item gravado e o reenvio do br-nham somaria a mesma entrega duas vezes. **Confirmar.**
- **Validação nova do POST (422):** o legado não validava nada. Agora: `requestId` e CPF não vazios (comparados como vierem, sem normalizar), `foodId` inteiro positivo e existente, `amount` numérico maior que zero e `measurementUnit` uma das cinco do ENUM (em qualquer caixa). **Confirmado pelo responsável em 2026-12-01.** O br-nham não pode mandar nada fora disso.
- **Reenvio do aceite sobre pedido adiante no fluxo:** o reenvio não grava item e **não mexe no status** se o pedido já passou de `Enviada para agricultores` (o legado, e a primeira versão deste PR, voltavam um pedido `Finalizada` para `Aceita por agricultor`); só completa o status se o pedido ainda estiver no inicial. A quantidade do reenvio é descartada: vale a do primeiro aceite. Achado do Guardião; **confirmar**.
- Tolerância de 0,000001 na soma (as quantidades são `FLOAT` no banco; 0,1 + 0,7 dá 0,7999999999999999).
- O `UserContext` das actions é de máquina (`userId` 0, sem escola, ano, papéis nem escopos): o br-nham não tem usuário do TAG, e os services ainda não leem o contexto. O R3-API-05 passa o da integração.
- **Saída solta e o status HTTP:** o `FarmerRegister.php` e o `FoodNotice.php` (`app/modules/foods/models/`, proibidos neste card) começam com uma **linha em branco antes do `<?php`**. Quando o autoload os carrega, esse byte vai para a saída, o PHP não troca mais o status nem o `Content-Type`, e o 422 de CPF inexistente saía como **200 `text/html`** (o golden master pegou isso na primeira regravação). Contorno no controller: `requireNhamToken` abre um buffer antes de qualquer autoload e `respondNham` o descarta antes de responder. A correção de raiz é apagar a linha em branco desses dois arquivos (**card de contrato ou issue sugerida**); o contorno pode ficar.

### Gates
| Comando | Resultado |
|---|---|
| `phpunit --testsuite Unit` | 376 testes, ok (93 novos de Foods); 4 incompletos, de outro módulo |
| `phpunit --testsuite Integration` (MySQL novo com `tests/_data/schema.sql`) | 168 testes, ok (28 de Foods: 13 do golden master, 5 do `FoodsKnownBugs` e 10 de repositórios); 5 incompletos, de outro módulo |
| `--filter FoodsGoldenMaster` | 13 testes, ok; antes de regravar, **exatamente 10 divergiam** (os previstos) e os 3 de sucesso passaram |
| `--filter FoodsKnownBugs` | 5 testes, ok, nenhum incompleto |
| `php-cs-fixer` (src e dist no controller), `php -l` | limpos |
| PHPStan src (nível max, sem baseline e sem `@phpstan-ignore`) e legacy | sem erro |
| Cobertura de `app/src/Foods` (pcov, Unit + Integration de Foods) | ~93% das linhas; todas as classes em 100%, exceto o `FoodRequestRepository` (52%, o ramo de falha de validação do `updateStatus`) e o `ModelValue` (coberto por `ModelValueTest`, medido depois da última contagem) |
| `git grep` de `$_POST`/`$_GET`/`Yii::app()` em `Domain/` e `Application/`; `Bearer $2b` em `app/` | sem resultado |
| `check-task-scope` | não rodei localmente (o worktree não tem `vendor`); o CI roda |

### Limites da verificação
- O ramo "o `save()` do status falha por validação" não tem teste de integração (nenhum dado válido provoca); ele é coberto no nível do service com repositório em memória e transação que desfaz.
- Não houve teste de navegador: são endpoints servidor a servidor, exercitados por HTTP real no golden master.
- O contrato de erro novo (401, 404, 422 e 500) só foi confirmado contra o dataset de teste; a primeira chamada do br-nham em homologação confirma.

### Pendências e issues sugeridas
- ~~Contrato (coordenador): `imports.php` não importa os models do foods~~: **resolvido** pelos repositórios, que importam só os models que usam (`FoodsModels`); o `imports.php` não deve ganhar `foods.models.*` por causa da colisão de `FoodMenu` e `FoodIngredient` com `app/models/`.
- **R3-API-05:** acrescentar ao contrato a chave de idempotência do recebimento (decisão de 2026-12-01).
- **R3-FOODS-04 (rascunho):** índice único do aceite.
- Apagar a linha em branco inicial de `FarmerRegister.php` e `FoodNotice.php` (ver acima).
- Os services ainda não usam o `UserContext`; o R3-API-05 confere o escopo `foods.requests:write` no controller da API.
- `FoodrequestController` continua com 29 métodos (o Sonar já reclamava); extrair o resto é o R5-FOODS.

### Riscos
Alto (muda o contrato HTTP do br-nham e a regra que finaliza o pedido). Mitigação: o corpo dos erros mantém a chave `error` e as mensagens; o sucesso responde igual; o golden master prova que só os casos de defeito mudaram. Rollback: reverter o PR (o legado volta a responder 200 em tudo e a finalizar com recebimento parcial).

### Achados do Guardião (APROVADO COM RESSALVAS, sem bloqueante) e o que foi decidido
Decisões do responsável pelo plano em 2026-12-01, depois do parecer:
1. **Unidade fora do ENUM e alimento inexistente: 422** (implementado). `MeasurementUnit` (`g`, `Kg`, `l`, `pacote`, `unidade`) é o ENUM do banco; a entrada vale em qualquer caixa e é normalizada para a grafia do banco (o MySQL já fazia isso na gravação, e a soma recebida compara essa grafia). O service confere o alimento em `food` (`FoodCatalogRepository`) e responde 422 com `details.foodId`. Antes eram 500 por exceção do banco.
2. **Quantidade: `amount` > 0** (implementado): zero ou negativo é 422. Item pedido com 0 não é mais afetado pela entrada (a política ainda o trata como completo se existir no pedido).
3. **Recebimento duplicado por retry: aceito por ora.** Cada chamada é uma entrega nova. A chave de idempotência fica para o contrato novo do **R3-API-05**.
4. **Concorrência no aceite: card próprio**, o **R3-FOODS-04** (rascunho): índice único em `(food_request_fk, food_fk, farmer_fk)` com limpeza dos duplicados e tratamento do erro de chave duplicada.
5. **Recebimento transacional** (extensão do R3-FOODS-03): mantido.
- **Corrigidos antes (parecer do Guardião):** o reenvio do aceite sobre pedido `Finalizada` não regride mais o status e descarta a quantidade do reenvio (3 testes); o descarte do buffer de saída para se um buffer não for removível.
- **Imports dos models do foods (resolvido sem mexer no `imports.php`):** não pus `application.modules.foods.models.*` no `app/config/parts/imports.php` porque `FoodMenu` e `FoodIngredient` existem também em `app/models/`, e o import em lote trocaria qual classe vence no sistema inteiro. Cada repositório importa só os models que usa (`FoodsModels::load()`), então a API do R3-API-05, o console e os testes passam a funcionar; o teste de repositórios não importa nada à mão e prova isso.
- **Ainda aberto:** apagar a linha em branco inicial de `FarmerRegister.php` e `FoodNotice.php` (proibidos neste card; o buffer de saída contorna); avisar quem monitora o Sentry de que os 500 por exceção de banco em dado malformado deixam de acontecer (viram 422).
- **Informativo:** o corpo do sucesso perde o `\n` inicial que o autoload do `FarmerRegister.php` emitia (invisível para quem lê o JSON); `renderNhamError` chama o container fora do `try`; o commit do código deixa o golden master vermelho até o commit dos snapshots (exigido pelo card). A unidade não passa mais por espaços nas pontas (o `fromInput` faz `trim`).
