---
id: R5-FOODS-09
title: "foods (GM-3): golden master do edital (criar, editar, ativar e inativar, ler e URL do PDF), com o br-nham e o Firestore em dublê"
release: R5
module: foods
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-07, R5-FOODS-04]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Foods/GoldenMaster/FoodNoticeGoldenMasterTest.php
  - tests/Integration/Foods/GoldenMaster/LegacyFoodNoticeRunner.php
  - tests/Integration/Foods/GoldenMaster/FakeNhamHttpClient.php
  - tests/Support/Builders/FoodsNoticeDatasetBuilder.php
  - tests/_data/foods-golden-master/notice/**
  - tests/_data/foods-golden-master/notice.accepted-divergences.json
read_only:
  - app/modules/foods/**
  - app/src/Foods/**
  - tests/Integration/Foods/GoldenMaster/FoodsStateReader.php
  - tests/Support/Builders/FoodsGoldenMasterDataset.php
  - tests/Support/Builders/FoodsGoldenMasterDatasetBuilder.php
  - tests/_data/schema.sql
  - app/models/**
  - tests/Integration/Foods/GoldenMaster/FoodsMenuGoldenMasterTestCase.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer test:integration -- --filter FoodNoticeGoldenMaster (duas vezes seguidas, mesmo resultado)"
  - "git status --short tests/_data/foods-golden-master   (vazio depois de rodar)"
  - "git diff --stat -- app   (vazio)"
  - "composer lint"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-09 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-09: foods (GM-3): golden master do edital (criar, editar, ativar e inativar, ler e URL do PDF), com o br-nham e o Firestore em dublê

## Contexto
Caracteriza o `FoodNoticeController` (`app/modules/foods/controllers/FoodnoticeController.php`) **depois** do SEC-4 (card 04: papel, POST no toggle, upload validado). O edital é a única parte do módulo que chama o **br-nham por HTTP** (Cloud Function, via Guzzle) e o Firestore (via `UpdateFoodNotice` → `FireBaseService::updateFoodNotice`): o golden master **não pode chamar nenhum dos dois**. O cliente Guzzle é criado dentro do controller (`getClient()` ≈L125–135, com `base_uri` fixa); o runner injeta um `FakeNhamHttpClient` que grava as requisições recebidas (método, caminho, cabeçalhos **sem o token**, partes do multipart) e devolve respostas programadas, e um dublê do Firestore (`FireBaseService` falso) que só registra as chamadas.

O que gravar (linhas do controller):
- **`create`** (≈L94–122): `notice` (JSON com `name`, `date`, `noticeItems`) e o arquivo `noticePdf`; gera `reference_id` UUID, grava `FoodNotice`, itens (`saveNoticeItems` ≈L214–226) e chama `uploadFile` (≈L283: `POST /appNhamAgricultor/upload` multipart com o PDF, `id`, `name`, `date`). Sem `FOODS_API_TOKEN_OUT` o envio é **ignorado** (`nhamAuthorization()` ≈L232 devolve `null` e registra erro em log): cubra os dois ramos.
- **`update`** (≈L160–200): apaga os itens, salva, busca a URL do PDF (`fetchPdfUrl` ≈L202) e, com arquivo novo, `PUT /appNhamAgricultor/edit/pdf`; sem arquivo, `UpdateFoodNotice` (Firestore).
- **`delete`** (≈L392–405) só **inativa** (`status = 'Inativo'`); **`toggleNoticeStatus`** (≈L415–429) inverte entre `Ativo` e `Inativo`; **`activateNotice`** lista; **`index`** só lista `Ativo`.
- **Leituras:** `getNotice` (≈L328–355, formato do `noticeItems` por índice numérico 0 a 4), `getTacoFoods` (≈L75), `getNoticePdfUrl` (≈L137–153, chama `fetchPdfUrl`; edital inexistente dá erro de propriedade em `null`).
- **Falha de rede:** `fetchPdfUrl` só captura `GuzzleHttp\Exception\RequestException`; uma `ConnectException` (sem rede) **escapa** (conferir na versão do Guzzle do `composer.lock`). O dublê lança as duas.

Dataset: 2 editais (1 `Ativo`, 1 `Inativo`) com 3 itens, 2 alimentos.

Padrão: skill `tag-golden-master`. As actions legadas não são chamáveis em teste (`render`, `redirect`, `echo`, `Yii::app()->end()`), então cada golden master usa um **runner** que copia, literal e comentado, a orquestração da action (como o `LegacyCreateClassroomRunner` do classroom e o `LegacyGradesRunner` do R2-GRADES-01), com a aplicação Yii mínima (`db` compartilhada, `user` com `school` e `year`), dataset anonimizado mínimo e **snapshot JSON** em `tests/_data/foods-golden-master/<fluxo>/`. Regravar snapshot só com `GM_UPDATE=1` e aprovação humana registrada no Handoff. **Bugs preservados** (o que parece defeito) vão para `tests/_data/foods-golden-master/<fluxo>.accepted-divergences.json`, nunca para o snapshot, cada um com a issue sugerida. O R3-FOODS-01 usou servidor HTTP embutido porque as actions eram públicas por Bearer; agora as actions exigem sessão, então o runner é o caminho (a base de dados e o `FoodsStateReader` do R3 são reaproveitados, somente leitura).

## Objetivo
O que o edital grava no banco e envia ao br-nham tem um snapshot por cenário, sem chamada externa real.

## Passos
1. Crie `FoodsNoticeDatasetBuilder`, `FakeNhamHttpClient` (implementa o mínimo de `GuzzleHttp\ClientInterface` usado: `request`, `post`, `put`) e o `LegacyFoodNoticeRunner`, que copia a orquestração das actions com o cliente e o `FireBaseService` injetados.
2. Cenários de `create`: com PDF e token de saída configurado (confere a requisição ao br-nham e o `reference_id`), com PDF e **sem** token (nada enviado), edital sem itens, data inválida.
3. Cenários de `update`: com PDF novo, sem PDF (Firestore chamado), edital inexistente (404), `fetchPdfUrl` com `RequestException` e com `ConnectException`.
4. Cenários de `delete`, `toggleNoticeStatus` (de `Ativo` para `Inativo` e o contrário; **`status` do POST divergente do banco**), `getNotice`, `getNoticePdfUrl` (existente, inexistente, URL vazia) e `index`.
5. O snapshot de cada cenário inclui as tabelas `food_notice` e `food_notice_item` e a lista de requisições feitas ao dublê. O token nunca entra no snapshot (normalize o cabeçalho para `<redacted>`) nem em log do teste.
6. Registre em `notice.accepted-divergences.json`, com issue sugerida: `ConnectException` não capturada, itens apagados antes do `save()` do `update`, `status` do POST decide o flash mas o banco inverte o estado lido, edital inexistente em `getNoticePdfUrl`, `file_name` com mais de 100 caracteres.

## Fora de escopo
- Chamar o br-nham ou o Firestore reais.
- Extrair a porta do br-nham (R5-FOODS-16) e capturar `ConnectException`.
- A validação do upload (já no card 04).

## Critérios de aceite
- [ ] Cenários de `create`, `update`, `delete`, `toggleNoticeStatus`, leituras e falhas de rede têm snapshot, sem nenhuma conexão de rede aberta pelo teste (o `FakeNhamHttpClient` falha o teste se uma chamada real for tentada).
- [ ] O token de saída não aparece em snapshot, saída ou log.
- [ ] `notice.accepted-divergences.json` registra os defeitos preservados, com a issue sugerida.

## Como verificar
```bash
composer test:integration -- --filter FoodNoticeGoldenMaster
composer test:integration -- --filter FoodNoticeGoldenMaster   # repetir
git status --short tests/_data/foods-golden-master             # vazio
git diff --stat -- app                                         # vazio
git grep -nE "Bearer |FOODS_API_TOKEN_OUT=" -- tests/_data/foods-golden-master   # esperado: sem resultados
```

## Handoff
_Preenchido por quem executar._
