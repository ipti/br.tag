---
id: R3-FOODS-02
title: "Extrair RegisterAcceptedItemService e RegisterReceivedItemService do FoodrequestController"
release: R3
module: foods
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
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
- [ ] O golden master passa; só os snapshots dos casos de defeito mudaram, num commit dedicado que cita o R3-FOODS-03.
- [ ] Os 5 testes de `FoodsKnownBugs` viraram testes do comportamento decidido e passam.
- [ ] A resposta do legado traz 401, 404, 422 ou 500 com `Content-Type: application/json` e a chave `error` com as mesmas mensagens.
- [ ] As duas actions legadas ficam magras e só chamam os services.
- [ ] `app/src/Foods` passa no PHPStan nível max sem baseline e sem `@phpstan-ignore`.
- [ ] Cobertura do código novo ≥ 80%.
- [ ] Nenhum literal de token no código; o Bearer vem do env.
- [ ] Nenhum arquivo fora do `write_scope` foi alterado.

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
_Preenchido por quem executar._
