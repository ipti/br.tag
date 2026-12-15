---
id: R5-FOODS-10
title: "foods (GM-4): golden master do pedido de alimentos (criar com Firestore em dublê e as consultas da tela)"
release: R5
module: foods
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-07, R5-FOODS-02, R5-FOODS-01]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Foods/GoldenMaster/FoodRequestGoldenMasterTest.php
  - tests/Integration/Foods/GoldenMaster/LegacyFoodRequestRunner.php
  - tests/Integration/Foods/GoldenMaster/FakeFireBaseService.php
  - tests/Support/Builders/FoodsRequestDatasetBuilder.php
  - tests/_data/foods-golden-master/request/**
  - tests/_data/foods-golden-master/request.accepted-divergences.json
read_only:
  - app/modules/foods/**
  - app/src/Foods/**
  - tests/Integration/Foods/GoldenMaster/FoodsStateReader.php
  - tests/Support/Builders/FoodsGoldenMasterDataset.php
  - tests/Support/Builders/FoodsGoldenMasterDatasetBuilder.php
  - tests/_data/schema.sql
  - app/models/**
  - tests/Integration/Foods/GoldenMaster/FoodsMenuGoldenMasterTestCase.php
  - tests/Api/Foods/FoodRequestsContractTest.php
  - tests/Unit/Foods/Support/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer test:integration -- --filter FoodRequestGoldenMaster (duas vezes seguidas, mesmo resultado)"
  - "git status --short tests/_data/foods-golden-master   (vazio depois de rodar)"
  - "git diff --stat -- app   (vazio)"
  - "composer lint"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-10 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-10: foods (GM-4): golden master do pedido de alimentos (criar com Firestore em dublê e as consultas da tela)

## Contexto
Caracteriza o que **sobrou** no `FoodrequestController` depois do R3 e do SEC-2 (card 02). **Fora** deste card, porque já têm testes: o registro de itens aceitos e recebidos (`RegisterAcceptedItemService` e `RegisterReceivedItemService`, R3-FOODS-01/02, testes em `tests/Unit/Foods` e `tests/Integration/Foods/Infrastructure`, e o contrato da API em `tests/Api/Foods/FoodRequestsContractTest.php`).

O que gravar (`app/modules/foods/controllers/FoodrequestController.php`):
- **`create`** (≈L326–375), o POST AJAX do formulário: grava `FoodRequest` com `status = 'Enviada para agricultores'`, `saveRequestSchools` (≈L119), `saveRequestFarmers` (≈L134) e `saveRequestItems` (≈L149) **sem transação**, e só então busca os CPFs dos agricultores, chama `CreateFoodRequest::exec` → `FireBaseService::createFoodRequest` (título, nomes das escolas, CPFs, itens; `addCategoryUrl` monta a URL da imagem com `TOKEN_FIREBASE`) e grava o `reference_id` devolvido; flash de sucesso. **Se uma das gravações locais falhar, a action não responde erro** (o `if` falha em silêncio e a tela é renderizada) e o Firestore não é chamado: o golden master mostra o estado parcial.
- **Consultas da tela:** `getFoodRequest` (≈L166–205, monta pedidos com itens, recebidos, aceitos, agricultores e escolas, em ordem decrescente de data), `getFoodNoticeItems` (≈L80–103), `getFoodAlias` (≈L43–61, só alimentos canônicos `alias_id = id`).

Dublê do Firestore: o `FireBaseService` falso devolve um `reference_id` fixo e registra os argumentos (**sem credencial**; depois do card 01 o construtor real exige variáveis de ambiente, então o runner nunca instancia o real). O corpo da requisição ao Firestore vai para o snapshot como "chamada ao dublê".

Dataset: 1 edital com 3 itens, 2 escolas, 2 agricultores (CPF fictício), 3 alimentos; 2 pedidos existentes (um com item aceito e outro com recebido) para as consultas.

Padrão: skill `tag-golden-master`. As actions legadas não são chamáveis em teste (`render`, `redirect`, `echo`, `Yii::app()->end()`), então cada golden master usa um **runner** que copia, literal e comentado, a orquestração da action (como o `LegacyCreateClassroomRunner` do classroom e o `LegacyGradesRunner` do R2-GRADES-01), com a aplicação Yii mínima (`db` compartilhada, `user` com `school` e `year`), dataset anonimizado mínimo e **snapshot JSON** em `tests/_data/foods-golden-master/<fluxo>/`. Regravar snapshot só com `GM_UPDATE=1` e aprovação humana registrada no Handoff. **Bugs preservados** (o que parece defeito) vão para `tests/_data/foods-golden-master/<fluxo>.accepted-divergences.json`, nunca para o snapshot, cada um com a issue sugerida. O R3-FOODS-01 usou servidor HTTP embutido porque as actions eram públicas por Bearer; agora as actions exigem sessão, então o runner é o caminho (a base de dados e o `FoodsStateReader` do R3 são reaproveitados, somente leitura).

## Objetivo
A criação do pedido e as consultas da tela de pedidos têm snapshot do estado gravado e do que sai para o Firestore, base do R5-FOODS-17.

## Passos
1. Crie `FoodsRequestDatasetBuilder`, `FakeFireBaseService` e `LegacyFoodRequestRunner` (copia a orquestração de `create` e as consultas, com o serviço do Firestore injetado).
2. Cenários de `create`: pedido completo (2 escolas, 2 agricultores, 3 itens); uma escola e um agricultor; **agricultor inexistente** (CPF não resolvido); item com `food_id` inexistente (falha do `save()` no meio: estado parcial e sem chamada ao Firestore); `requestSchools` vazio.
3. Cenários das consultas: `getFoodRequest` (ordem por data, pedido sem item aceito, com aceito e recebido, ao mesmo tempo), `getFoodNoticeItems` (edital com e sem itens) e `getFoodAlias`.
4. Registre em `request.accepted-divergences.json`, com issue sugerida: gravação local sem transação e silêncio em caso de falha, Firestore chamado depois da gravação (pedido local sem `reference_id` se o Firestore falhar), `FoodRequest` aceitando `status` e `reference_id` por atribuição em massa (se ainda existir), `getFoodRequest` devolvendo pedidos de todas as escolas.

## Fora de escopo
- Itens aceitos e recebidos e a API M2M (R3-FOODS-01/02, R3-API-05).
- Chamar o Firestore real, ou instanciar o `FireBaseService` real no teste.
- Extrair `CreateFoodRequestService` e decidir transação e compensação (R5-FOODS-17, pergunta 6).

## Critérios de aceite
- [ ] Há snapshot de `create` (cenários felizes e de falha parcial) e das três consultas, com `app/**` intocado.
- [ ] Nenhum teste instancia o `FireBaseService` real nem abre conexão de rede.
- [ ] `request.accepted-divergences.json` registra os defeitos preservados, com a issue sugerida.

## Como verificar
```bash
composer test:integration -- --filter FoodRequestGoldenMaster
composer test:integration -- --filter FoodRequestGoldenMaster   # repetir
git status --short tests/_data/foods-golden-master              # vazio
git diff --stat -- app                                          # vazio
git grep -n "new FireBaseService" -- tests/Integration/Foods    # esperado: sem resultados
```

## Handoff
_Preenchido por quem executar._
