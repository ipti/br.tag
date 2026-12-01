---
id: R3-FOODS-03
title: "Decisões de produto sobre os defeitos do FoodrequestController achados no golden master (pedidos de alimentos)"
release: R3
module: foods
type: refinamento
skill: tag-task-runner
agents: [tag-plan-guardian]
status: concluido
depends_on: [R3-FOODS-01]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 6 (B4, piloto M2M foods ↔ br-nham)"
write_scope:
  - .agents/tasks/R3-api-m2m-e-front/R3-FOODS-03.md
  - .agents/tasks/R3-api-m2m-e-front/R3-FOODS-02.md
  - .agents/tasks/R1-fundacao/R1-TEST-03.md
read_only:
  - app/modules/foods/**
  - tests/Integration/Foods/GoldenMaster/**
  - tests/_data/foods/**
forbidden:
  - app/**
  - tests/**
  - composer.json
acceptance:
  - "Cada defeito tem uma decisão de produto registrada neste card (corrigir, manter ou adiar) antes de qualquer código"
  - "Cada referência de arquivo e linha foi conferida no código na data da execução"
  - "O card que aplica as decisões (R3-FOODS-02) cita este card e regrava os snapshots em commit dedicado"
---

# R3-FOODS-03: Decisões de produto sobre os defeitos do FoodrequestController achados no golden master (pedidos de alimentos)

## Contexto
O R3-FOODS-01 gravou o comportamento **atual** do `FoodrequestController` (as actions que o br-nham chama, `actionUpdateAcceptedFoods` e `actionUpdateReceivedFoods`) e deixou cinco defeitos registrados como testes incompletos em `tests/Integration/Foods/GoldenMaster/FoodsKnownBugsTest.php`. Este card é o lugar onde cada defeito recebe uma **decisão de produto**. Ele **só decide**: o código corrigido entra no **R3-FOODS-02**, que extrai as actions para services já com o comportamento decidido aqui.

Regras (seção 4 do plano): quem altera dado de pedido, de agricultor ou o status de uma solicitação não corrige em silêncio. A correção só entra com a decisão registrada aqui, e o snapshot correspondente do golden master só é regravado num commit dedicado que cite essa decisão (README de `tests/Integration/Foods/GoldenMaster/`).

Linhas de `app/modules/foods/controllers/FoodrequestController.php` conferidas em 2026-12-01 (**releia no dia**): `requireNhamToken` ≈L174–195; `actionUpdateAcceptedFoods` ≈L197–235; `actionUpdateReceivedFoods` ≈L237–281; `saveItemReceived` ≈L283–298; `saveItemAccepted` ≈L300–314; `checkItemsReceived` ≈L316–356.

## Decisões (2026-12-01)
Registradas pelo responsável pelo projeto, depois de consulta item a item. **O prazo vale para todas: a correção entra junto com a extração do R3-FOODS-02**, que passa a extrair já corrigido (os snapshots mudam só nos casos de defeito, em commit dedicado que cite este card).

| # | Defeito | Decisão |
|---|---|---|
| 1 | CPF de agricultor inexistente | **Rejeitar com erro e não gravar nada.** HTTP **422**; o item não é gravado e o status do pedido não muda. |
| 2 | `checkItemsReceived` finaliza com recebimento parcial | **Soma recebida ≥ pedida.** Para cada item (alimento e unidade), a solicitação só finaliza quando a soma recebida alcança a quantidade pedida; receber a mais não bloqueia. Unidade diferente não soma com outra. |
| 3 | HTTP 200 em qualquer erro | **Mudar o legado agora** (confirmado pelo responsável que o cliente br-nham já trata esses status): **401** para token ausente ou inválido, **404** para solicitação inexistente, **422** para CPF inexistente e falha de validação ou gravação, **500** para erro inesperado; `Content-Type: application/json`. O corpo mantém a chave `error` e as mesmas mensagens atuais, para não quebrar quem lê o corpo. |
| 4 | Aceite sem transação | **Tudo ou nada**, com o `TransactionManager` de `Tag\Shared\Db`. **Reenvio do mesmo aceite** (mesmo pedido, alimento e agricultor) é **idempotente**: responde sucesso sem gravar um segundo item. |
| 5 | Recebidos ignora a falha ao gravar o item | **Corrigir como proposto**: a falha ao gravar o item aborta a finalização do pedido, e o `setState('loginInfos', null)` sai. (Decidido junto com o prazo; confirmar na revisão do R3-FOODS-02.) |
| 6 | `schema.sql` defasado | **Card de infraestrutura próprio antes do R3-FOODS-02**: o novo **R1-TEST-03** regenera o `tests/_data/schema.sql` e remove o ajuste do harness; o R3-FOODS-02 passa a depender dele. |

## Os defeitos (rascunho de issue, com a decisão)

### 1. Rejeitar CPF de agricultor inexistente
- **Onde:** `saveItemAccepted` (≈L300–306, `farmer_fk = $farmer->id`) e `saveItemReceived` (≈L283–290, mesma leitura).
- **Reproduzir:** `POST /?r=foods/foodrequest/updateAcceptedFoods` (ou `updateReceivedFoods`) com token válido, `requestId` existente e `farmerCpf` não cadastrado em `farmer_register`.
- **Atual:** `FarmerRegister::model()->findByAttributes(...)` devolve `null`; o código lê `id` de `null` (só um aviso, que o `config.php` silencia). O item é gravado com `farmer_fk` NULL, o status da solicitação muda para `Aceita por agricultor` e a resposta é de sucesso (HTTP 200).
- **Decisão:** erro explícito, HTTP 422, nada gravado e status do pedido inalterado.
- **Evidência:** snapshots `accepted_06_farmer_cpf_not_found` e `received_04_farmer_cpf_not_found`; teste `testUnknownFarmerCpfShouldBeRejectedInsteadOfReadingNull`.

### 2. `checkItemsReceived` finaliza a solicitação com recebimento parcial
- **Onde:** `checkItemsReceived`, comparação em ≈L349: `quantidade != total && unidade != unidade`.
- **Reproduzir:** pedido com 2 itens (A: 10 Kg; B: 5 unidade); receber A completo e B com 2 de 5 na mesma unidade.
- **Atual:** o `&&` só considera "incompleto" quando a quantidade **e** a unidade diferem; diferença só de quantidade, com a mesma unidade, conta como completa, e a solicitação vira `Finalizada`.
- **Decisão:** soma recebida ≥ pedida, por item e unidade; receber a mais não bloqueia.
- **Evidência:** snapshot `received_03_different_amount_same_unit`; teste `testReceivedAmountComparisonShouldRequireBothAmountAndUnitToMatch`.

### 3. As actions respondem HTTP 200 em qualquer erro
- **Onde:** `requireNhamToken` e todos os ramos de erro das duas actions (`echo json_encode(['error' => ...])` seguido de `Yii::app()->end()`).
- **Atual:** HTTP 200 com `Content-Type: text/html; charset=UTF-8` para `token nao informado`, `token nao autorizado`, `Nao foi possivel encontrar uma solicitacao com esse id` e as falhas de gravação.
- **Decisão:** 401, 404, 422 e 500 (tabela acima), `Content-Type: application/json`, corpo com a chave `error` e as mesmas mensagens. O R3-API-05 expõe os mesmos services na API v1 com os mesmos status.
- **Evidência:** o campo `response.status` (200) e `content_type` em todos os snapshots de erro; teste `testBusinessErrorsShouldNotRespondHttp200`.

### 4. O aceite do item e a mudança de status não estão numa transação
- **Onde:** `actionUpdateAcceptedFoods` (≈L217–228): `saveItemAccepted()` e depois `$request->save()`, sem transação.
- **Atual:** se o segundo `save()` falhar, o item aceito já foi gravado e o status não muda (e a resposta é de erro): estado parcial; e cada reenvio do br-nham grava outro item aceito.
- **Decisão:** tudo ou nada com o `TransactionManager`; reenvio idempotente (sucesso sem duplicar).
- **Evidência:** teste `testAcceptedItemAndRequestStatusShouldBeSavedInOneTransaction` (nenhum caso do dataset provoca a falha do segundo `save()`; o R3-FOODS-02 acrescenta casos de reenvio e de falha).

### 5. `actionUpdateReceivedFoods` ignora a falha ao gravar o item e mexe na sessão
- **Onde:** ≈L256–261: o resultado de `saveItemReceived()` é guardado em `$itemSaveStatus` mas ignorado quando `checkItemsReceived()` fecha a conta; e `Yii::app()->user->setState('loginInfos', null)` (≈L260) roda num endpoint sem usuário.
- **Atual:** se a gravação do item falhar mas os itens já gravados somarem o pedido, a solicitação é finalizada e a resposta é de sucesso.
- **Decisão:** a falha do item aborta a finalização; o `setState` sai.
- **Evidência:** teste `testReceivedShouldReportFailureWhenItemSaveFailsEvenIfRequestFinishes`.

### 6. Pré-requisito de infraestrutura: regenerar `tests/_data/schema.sql`
- **Atual:** o `schema.sql` do banco de teste não tem a tabela `food_request_item_accepted` e define `food_request.status` como `ENUM('Em andamento','Finalizado')`. O harness do R3-FOODS-01 aplica as duas correções de forma idempotente (`FoodsGoldenMasterDatasetBuilder::alignSchemaWithProduction()`), o que altera o banco de teste compartilhado e faz commit implícito.
- **Decisão:** card próprio, o **R1-TEST-03**, antes do R3-FOODS-02.

## Objetivo
Cada defeito com uma decisão de produto registrada, o prazo definido e os cards que aplicam as decisões ajustados.

## Passos
1. Releia cada ponto no código atual e atualize as linhas. (feito em 2026-12-01)
2. Leve os defeitos ao produto e registre a decisão de cada um. (feito: tabela acima)
3. Ajuste o **R3-FOODS-02** (extrai já corrigido, depende deste card e do R1-TEST-03) e crie o **R1-TEST-03** (schema.sql). (feito)
4. A correção do código, o teste de comportamento esperado verde (os `FoodsKnownBugsTest` deixam de ser incompletos) e a regravação dos snapshots em commit dedicado acontecem no R3-FOODS-02.

## Fora de escopo
- Corrigir qualquer defeito neste card: o código entra no R3-FOODS-02.
- As demais actions do `FoodrequestController` (`actionCreate`, `actionGetFoodRequest` e outras).

## Critérios de aceite
- [x] Cada defeito de 1 a 5 tem a decisão de produto registrada neste card.
- [x] O defeito 6 tem card próprio (R1-TEST-03).
- [x] O R3-FOODS-02 cita este card e foi ajustado para extrair já corrigido, com os snapshots regravados em commit dedicado.

## Como verificar
```bash
git grep -n "R3-FOODS-03" -- .agents/tasks    # citado no R3-FOODS-02 e no R1-TEST-03
php scripts/check-task-scope --validate-cards
```

## Handoff
### Feito
- As decisões de produto dos 5 defeitos e o tratamento do schema registradas na tabela de decisões, em 2026-12-01.
- R3-FOODS-02 ajustado (escopo, passos, aceite e dependências) e R1-TEST-03 criado.

### Decisões
Ver a tabela "Decisões (2026-12-01)". Pontos a confirmar na revisão do R3-FOODS-02: o texto exato das mensagens de erro (mantêm a chave `error` e as mensagens atuais) e a decisão 5 (proposta aceita junto com o prazo).

### Pendências
- O R3-FOODS-02 só começa depois do R1-TEST-03 (schema).
- O time do br-nham foi dado como já ciente do novo contrato de status (confirmação do responsável); a primeira chamada em homologação depois do deploy confirma.

### Riscos
- **A mudança de status HTTP no legado é a de maior risco:** se algum cliente ainda depender do 200, deixa de receber o corpo `error` como sucesso de transporte. Mitigação: o corpo mantém a chave `error` e as mensagens.
- Os snapshots do golden master mudam nos casos de defeito: só em commit dedicado, citando este card.
