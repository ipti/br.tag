---
id: R3-FOODS-03
title: "Decidir e corrigir os defeitos do FoodrequestController achados no golden master (issues de pedidos de alimentos)"
release: R3
module: foods
type: refinamento
skill: tag-task-runner
agents: [tag-plan-guardian]
status: rascunho
depends_on: [R3-FOODS-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 6 (B4, piloto M2M foods ↔ br-nham)"
write_scope:
  - .agents/tasks/R3-api-m2m-e-front/R3-FOODS-03.md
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
  - "Os snapshots do golden master só mudam em commit dedicado, com a decisão deste card citada"
---

# R3-FOODS-03: Decidir e corrigir os defeitos do FoodrequestController achados no golden master (issues de pedidos de alimentos)

## Contexto
O R3-FOODS-01 gravou o comportamento **atual** do `FoodrequestController` (as actions que o br-nham chama, `actionUpdateAcceptedFoods` e `actionUpdateReceivedFoods`) e deixou cinco defeitos registrados como testes incompletos em `tests/Integration/Foods/GoldenMaster/FoodsKnownBugsTest.php`. Nenhum foi corrigido: o R3-FOODS-02 extrai as actions para services **preservando** o comportamento, e o R3-API-05 as expõe na API. Este card é o lugar onde cada defeito recebe uma **decisão de produto** e, depois dela, a correção.

Regras (seção 4 do plano): quem altera dado de pedido, de agricultor ou o status de uma solicitação não corrige em silêncio. A correção só entra com a decisão registrada aqui, e o snapshot correspondente do golden master só é regravado num commit dedicado que cite essa decisão (README de `tests/Integration/Foods/GoldenMaster/`).

Linhas de `app/modules/foods/controllers/FoodrequestController.php` conferidas em 2026-12-01 (**releia no dia**): `requireNhamToken` ≈L174–195; `actionUpdateAcceptedFoods` ≈L197–235; `actionUpdateReceivedFoods` ≈L237–281; `saveItemReceived` ≈L283–298; `saveItemAccepted` ≈L300–314; `checkItemsReceived` ≈L316–356.

## Os defeitos (rascunho de issue)

### 1. Rejeitar CPF de agricultor inexistente
- **Onde:** `saveItemAccepted` (≈L300–306, `farmer_fk = $farmer->id`) e `saveItemReceived` (≈L283–290, mesma leitura).
- **Reproduzir:** `POST /?r=foods/foodrequest/updateAcceptedFoods` (ou `updateReceivedFoods`) com token válido, `requestId` existente e `farmerCpf` não cadastrado em `farmer_register`.
- **Atual:** `FarmerRegister::model()->findByAttributes(...)` devolve `null`; o código lê `id` de `null` (só um aviso, que o `config.php` silencia). O item é gravado com `farmer_fk` NULL, o status da solicitação muda para `Aceita por agricultor` e a resposta é de sucesso (HTTP 200).
- **Esperado (proposto):** erro explícito (agricultor não encontrado) e nada gravado.
- **Quem é afetado:** um pedido fica "aceito" ou "recebido" sem agricultor atribuído; relatórios por agricultor ficam incompletos e o aceite parece válido para a escola.
- **Pergunta de decisão:** o br-nham pode enviar CPF ainda não cadastrado no TAG? Se sim, o TAG deve cadastrar, rejeitar ou aceitar e sinalizar?
- **Evidência:** snapshots `accepted_06_farmer_cpf_not_found` e `received_04_farmer_cpf_not_found`; teste `testUnknownFarmerCpfShouldBeRejectedInsteadOfReadingNull`.

### 2. `checkItemsReceived` finaliza a solicitação com recebimento parcial
- **Onde:** `checkItemsReceived`, comparação em ≈L349: `quantidade != total && unidade != unidade`.
- **Reproduzir:** pedido com 2 itens (A: 10 Kg; B: 5 unidade); receber A completo e B com 2 de 5 na mesma unidade.
- **Atual:** o `&&` só considera "incompleto" quando a quantidade **e** a unidade diferem; diferença só de quantidade, com a mesma unidade, conta como completa, e a solicitação vira `Finalizada` (e a sessão `loginInfos` é anulada, defeito 5).
- **Esperado (proposto):** `||`, ou melhor, comparar a soma recebida com a pedida por item e unidade. A regra exata de "recebido completo" (igual? maior ou igual? tolerância?) é do produto.
- **Quem é afetado:** pedido fechado antes de chegar tudo; o saldo pendente some do acompanhamento.
- **Pergunta de decisão:** qual é a regra de "item recebido por completo" e o que fazer com recebimento acima do pedido?
- **Evidência:** snapshot `received_03_different_amount_same_unit`; teste `testReceivedAmountComparisonShouldRequireBothAmountAndUnitToMatch`.

### 3. As actions respondem HTTP 200 em qualquer erro
- **Onde:** `requireNhamToken` e todos os ramos de erro das duas actions (`echo json_encode(['error' => ...])` seguido de `Yii::app()->end()`).
- **Atual:** HTTP 200 com `Content-Type: text/html; charset=UTF-8` para `token nao informado`, `token nao autorizado`, `Nao foi possivel encontrar uma solicitacao com esse id` e as falhas de gravação. O cliente distingue erro só pela chave `error` do corpo.
- **Esperado (proposto):** 401 para token ausente ou inválido, 404 para solicitação inexistente, 422 para falha de validação ou gravação, e `Content-Type: application/json`.
- **Quem é afetado:** o br-nham (Cloud Function) e qualquer monitoramento: erro de autenticação passa por sucesso.
- **Risco:** mudar o status **quebra o cliente atual** se ele depende do 200. Coordenar com o br-nham; o R3-API-05 expõe as mesmas regras na API v1 com status corretos, então a pergunta é se o legado muda ou fica como está até o br-nham migrar.
- **Evidência:** o campo `response.status` (200) e `content_type` em todos os snapshots de erro; teste `testBusinessErrorsShouldNotRespondHttp200`.

### 4. O aceite do item e a mudança de status não estão numa transação
- **Onde:** `actionUpdateAcceptedFoods` (≈L217–228): `saveItemAccepted()` e depois `$request->save()`, sem transação.
- **Atual:** se o segundo `save()` falhar, o item aceito já foi gravado e o status não muda (e a resposta é de erro): estado parcial.
- **Esperado (proposto):** tudo ou nada, com o `TransactionManager` de `Tag\Shared\Db` (entra naturalmente no service do R3-FOODS-02, como correção declarada).
- **Quem é afetado:** pedidos com item aceito mas status antigo, que o br-nham pode reenviar e duplicar.
- **Pergunta de decisão:** reenvio idempotente? O aceite duplicado deve ser rejeitado?
- **Evidência:** teste `testAcceptedItemAndRequestStatusShouldBeSavedInOneTransaction` (nenhum caso do dataset provoca a falha do segundo `save()`).

### 5. `actionUpdateReceivedFoods` ignora a falha ao gravar o item e mexe na sessão
- **Onde:** ≈L256–261: o resultado de `saveItemReceived()` é guardado em `$itemSaveStatus` mas ignorado quando `checkItemsReceived()` fecha a conta; e `Yii::app()->user->setState('loginInfos', null)` (≈L260) roda num endpoint sem usuário.
- **Atual:** se a gravação do item falhar mas os itens já gravados somarem o pedido, a solicitação é finalizada e a resposta é de sucesso. O `setState` é um efeito colateral sem sentido nesse endpoint (não é observável por HTTP).
- **Esperado (proposto):** a falha do item aborta a finalização; remover o `setState`.
- **Quem é afetado:** pedido finalizado sem o último recebimento registrado.
- **Evidência:** teste `testReceivedShouldReportFailureWhenItemSaveFailsEvenIfRequestFinishes` (sem snapshot: nenhum caso provoca a falha do `save()`).

### 6. Pré-requisito de infraestrutura: regenerar `tests/_data/schema.sql`
- **Atual:** o `schema.sql` do banco de teste não tem a tabela `food_request_item_accepted` e define `food_request.status` como `ENUM('Em andamento','Finalizado')`. O harness do R3-FOODS-01 aplica as duas correções de forma idempotente (`FoodsGoldenMasterDatasetBuilder::alignSchemaWithProduction()`), o que altera o banco de teste compartilhado e faz commit implícito.
- **Esperado:** `scripts/dump-test-schema.sh` regenerado a partir do schema de produção (R1-TEST-01); depois disso o método vira no-op e sai do harness. Pode virar um card próprio de infraestrutura de testes: o R3-FOODS-02 e o R3-API-05 devem depender dele.

## Objetivo
Cada defeito com uma decisão de produto registrada (corrigir agora, corrigir com a API v1 ou manter) e, para os que forem corrigidos, o código e o snapshot do golden master atualizados em commits separados.

## Passos
1. Releia cada ponto no código atual e atualize as linhas.
2. Leve os defeitos 1 a 5 ao produto, na ordem de impacto sugerida: 2 (finalização prematura) e 1 (item sem agricultor) primeiro, depois 3 (depende de coordenar com o br-nham), 4 e 5.
3. Registre a decisão de cada um no Handoff: corrigir, manter ou adiar, quem decidiu e quando.
4. Para os que forem corrigidos: corrigir **no service** que o R3-FOODS-02 criar (não no controller legado), com o teste de `FoodsKnownBugsTest` virando teste de comportamento esperado e o snapshot regravado em commit dedicado, citando a decisão.
5. Tratar o defeito 6 (schema) no card de infraestrutura de testes.

## Fora de escopo
- Corrigir qualquer defeito antes da decisão de produto.
- Alterar o comportamento do legado durante o R3-FOODS-02 (ele preserva).
- As demais actions do `FoodrequestController` (`actionCreate`, `actionGetFoodRequest` e outras).

## Critérios de aceite
- [ ] Cada defeito de 1 a 5 tem a decisão de produto registrada no Handoff.
- [ ] Os defeitos corrigidos têm teste de comportamento esperado verde e o snapshot regravado em commit dedicado.
- [ ] O defeito 6 tem card ou issue própria.

## Como verificar
```bash
composer test:integration -- --filter FoodsGoldenMaster   # o comportamento atual, até a decisão
composer test:integration -- --filter FoodsKnownBugs      # os 5 incompletos, que viram verdes um a um
```

## Handoff
_Preenchido por quem executar._
