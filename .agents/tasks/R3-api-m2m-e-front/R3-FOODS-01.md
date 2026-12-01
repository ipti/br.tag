---
id: R3-FOODS-01
title: "Golden master dos pedidos de alimentos: itens aceitos e recebidos do FoodrequestController"
release: R3
module: foods
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: concluido
depends_on: [R1-TEST-01]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, golden master; B4, piloto M2M) e seção 8.5"
write_scope:
  - tests/Integration/Foods/GoldenMaster/**
  - tests/_data/foods/**
  - tests/Support/Builders/Foods*.php
  - .agents/tasks/R3-api-m2m-e-front/R3-FOODS-03.md
  - .agents/tasks/R2-seguranca-estrutural-e-notas/R2-FRONT-06.md
read_only:
  - app/modules/foods/**
  - app/models/**
  - tests/providers/CustomProvider.php
forbidden:
  - composer.json
  - app/config/main.php
  - app/modules/foods/controllers/**
  - app/modules/foods/models/**
  - app/src/**
acceptance:
  - "composer test:integration -- --filter FoodsGoldenMaster   (passa no código atual, sem nenhuma alteração em produção)"
  - "composer analyse"
  - "git diff --stat main...HEAD -- app/   (vazio: este card só escreve testes e dados de teste)"
---

# R3-FOODS-01: Golden master dos pedidos de alimentos: itens aceitos e recebidos do FoodrequestController

## Contexto
O br-nham (agricultor) chama duas actions públicas do `app/modules/foods/controllers/FoodrequestController.php`: `actionUpdateAcceptedFoods()` (≈L168) e `actionUpdateReceivedFoods()` (≈L218). O R3-FOODS-02 vai extraí-las para services e o R3-API-05 expõe os mesmos services na API. Antes disso é preciso gravar o comportamento **atual**, defeitos incluídos.

Comportamento verificado no código (não corrigir, só registrar):
- Autenticação: compara `$_SERVER['HTTP_AUTHORIZATION']` com um `Bearer …` literal (hoje no código; o R0-INFRA-01 o move para env, **confirmar o nome da variável**). Sem o header a chave não existe no `$_SERVER` (aviso de índice indefinido). **Não copie o valor literal do token para testes ou fixtures.** Os testes usam o token de teste vindo do env.
- Respostas são `echo json_encode([...])` seguido de `Yii::app()->end()`, **sempre com HTTP 200**. Mensagens: `token nao informado`, `token nao autorizado`, `Nao foi possivel encontrar uma solicitacao com esse id`, `Status da solicitacao modificado com sucesso`, `Alimento registrado com sucesso`, `Não foi possível registrar…`.
- A solicitação é localizada por `FoodRequest.reference_id`; o agricultor, por `FarmerRegister.cpf` (`saveItemReceived` ≈L274, `saveItemAccepted` ≈L291). Com CPF inexistente o código lê `$farmer->id` de `null` (≈L281 e ≈L297).
- Aceitos: grava `FoodRequestItemAccepted` e muda o status para `Aceita por agricultor`.
- Recebidos: grava `FoodRequestItemReceived` e chama `checkItemsReceived()` (≈L307). Quando a conta fecha, anula o estado `loginInfos` da sessão (≈L251) e muda o status para `Finalizada`. A comparação usa `&&` entre quantidade e unidade (≈L340), então diferença só de quantidade com a mesma unidade conta como completa. Ignora o resultado de `saveItemReceived` ao finalizar.
- Os models usam `CTimestampBehavior` com `CONVERT_TZ(NOW(), "+00:00", "-03:00")`: datas devem ser mascaradas nos snapshots.

**Armadilha de execução:** `Yii::app()->end()` chama `exit`. Chamar a action direto dentro do processo do PHPUnit encerra a suíte. Use (a) HTTP contra o servidor embutido do PHP com router para `index.php` (host `localhost` cai no tenant `demo`, `instance.php` ≈L14–L21) ou (b) um processo separado por caso. Registre a escolha no Handoff.

## Objetivo
Uma suíte de integração que passa no código de hoje e prova que o `FoodrequestController` legado e, depois, os services do R3-FOODS-02 produzem a mesma resposta e os mesmos efeitos no banco.

## Passos
1. Leia `.agents/agents/tag-qa.md` (seção "Como montar um golden master") e a skill `tag-golden-master`, se já existir.
2. Monte o dataset anonimizado (builders em `tests/Support/Builders/`, Faker pt_BR, `CustomProvider` para CPF): 1 edital (`FoodNotice`), 1 solicitação com `reference_id` e 2 itens (`FoodRequestItem`), 2 alimentos, 2 agricultores com CPF válido fake.
3. Escreva os casos, cada um com resposta HTTP, corpo JSON e estado das tabelas `food_request`, `food_request_item_accepted` e `food_request_item_received` (ordenadas por `id`, `created_at`/`updated_at` mascarados):
   - aceitos: caminho feliz; header ausente; header vazio; token errado; `requestId` inexistente; CPF inexistente;
   - recebidos: item parcial (status não muda); todos os itens (status `Finalizada`); quantidade diferente com a mesma unidade; CPF inexistente; `requestId` inexistente.
4. Grave os snapshots JSON ordenados em `tests/_data/foods/golden/` e o teste que reexecuta e compara. O CPF inexistente e a diferença só de quantidade registram o comportamento **atual**, mesmo errado.
5. Para cada defeito (CPF inexistente lendo `null`, `&&` na comparação, status 200 em erro, aceitos sem transação), escreva um segundo teste com o comportamento esperado marcado `markTestIncomplete('Bug: <issue>')` e liste a issue sugerida no relatório. Não corrija.
6. Registre no Handoff como rodar a suíte, o banco usado (serviço `mysql-test` do R1-TEST-01) e a variável do token de teste.

## Fora de escopo
- Alterar código de produção (controller, models, `app/src`).
- Corrigir os defeitos encontrados; cada um vira issue com decisão de produto.
- Os endpoints da API (R3-API-05).

## Critérios de aceite
- [x] A suíte `FoodsGoldenMaster` passa no código atual, sem alteração em `app/`.
- [x] Os 11 casos do passo 3 existem, com snapshot de resposta e de banco.
- [x] Nenhum valor de token, CPF ou dado real aparece nos arquivos.
- [x] Os defeitos têm teste `markTestIncomplete` e issue sugerida no Handoff.
- [x] Os testes são determinísticos (sem `sleep`, datas mascaradas, ordem independente) e rodam duas vezes seguidas com o mesmo resultado.

## Como verificar
```bash
composer test:integration -- --filter FoodsGoldenMaster
composer test:integration -- --filter FoodsGoldenMaster   # repetir: mesmo resultado
git diff --stat main...HEAD -- app/                        # vazio
```

## Handoff
### Feito
- Suíte `FoodsGoldenMaster` em `tests/Integration/Foods/GoldenMaster/` (`FoodsGoldenMasterTest`: 13 casos, `FoodsKnownBugsTest`: 5 testes `markTestIncomplete`, o harness `FoodsHttpServer`, `FoodsStateReader` e um README), os builders `tests/Support/Builders/FoodsGoldenMasterDataset*.php` e 13 snapshots em `tests/_data/foods/golden/`. Nenhum arquivo de `app/` foi alterado.
- Os 11 casos do passo 3 mais 2 extras (a autenticação da action de recebidos: header ausente e token errado). Cada snapshot traz a descrição da requisição, a resposta (status, `content_type` e corpo JSON) e as três tabelas ordenadas por `id`.

### Como rodar
```bash
composer test:integration -- --filter FoodsGoldenMaster
composer test:integration -- --filter FoodsGoldenMaster   # repetir: mesmo resultado
git status --short tests/_data/foods                      # vazio
composer test:integration -- --filter FoodsKnownBugs      # 5 incompletos (os defeitos)
```
- **Banco:** o serviço `mysql-test` do R1-TEST-01, `test.tag.ong.br`, pelas variáveis `TEST_DB_*`.
- **Token:** o controller lê `FOODS_API_TOKEN_IN` (já vem do env). O teste gera um token aleatório por execução (`random_bytes`) e o injeta só no ambiente do processo filho; nunca vai para arquivo, snapshot ou log.
- **Regravar snapshot:** só com `GM_UPDATE=1` e aprovação humana registrada neste card (README).

### Decisões
1. **HTTP, não processo por caso.** `Yii::app()->end()` chama `exit`, e o controller usa `request` e `user` da aplicação web, que não existem no console dos testes. O `FoodsHttpServer` sobe `php -S 127.0.0.1:<porta livre> -t <raiz> index.php` (`proc_open`, uma vez por classe) e faz `POST /?r=foods/foodrequest/<action>` com `Host: test.localhost`: o `instance.php` usa o primeiro rótulo do host como tenant, então `test` => banco `test.tag.ong.br`. O filho roda com `YII_DEBUG=false` e com `HOST_DB_TAG`/`USER_DB_TAG`/`PWD_DB_TAG` do banco de teste; `SENTRY_DSN` e os tokens do ambiente do PHPUnit são removidos.
2. **Commit e limpeza, em vez de transação desfeita.** O servidor é outra conexão e não enxerga a transação do `IntegrationTestCase`. A classe usa um PDO próprio, commita o dataset (ids fixos 990001 em diante) e o `cleanup()` por id, em ordem de FK, roda antes e depois de cada caso e no `tearDownAfterClass`. Os casos são independentes.
3. **Acesso:** as actions são públicas (`accessRules` com `users => ['*']`); `Controller::init` e `beforeAction` só interferem com usuário autenticado ou AJAX. A única barreira é o header `Authorization`.
4. **Normalização dos snapshots:** ids do dataset viram rótulos (`food.A`, `farmer.1`, `request`); ids gerados pelo banco viram ordinais (`#1`, `#2`); `created_at`, `updated_at` e `date` viram `<datetime>`, e o `null` é mantido (mostra se o código tocou a coluna). Nenhum token, CPF ou UUID nos snapshots (conferido por busca).
5. **CPF inexistente não vira HTTP 500:** o `config.php` reduz o `error_reporting`, então o aviso de ler `id` de `null` é silenciado, com `YII_DEBUG` falso ou verdadeiro. O resultado é `farmer_fk` NULL e resposta de sucesso. Difere da expectativa do card (aviso ou 500), e o snapshot registra o que realmente acontece.
6. **Schema do banco de teste (ponto de revisão humana).** O `tests/_data/schema.sql` está defasado para este fluxo: não tem a tabela `food_request_item_accepted` e define `food_request.status` como `ENUM('Em andamento','Finalizado')`; a migration `app/migrations/old_migrations/2025-28-03_update_food_request_item/default.sql` o torna `VARCHAR(100)`. O `schema.sql` está fora do `write_scope`, então o harness aplica essas duas diferenças de forma idempotente no `setUpBeforeClass` (`FoodsGoldenMasterDatasetBuilder::alignSchemaWithProduction()`: `CREATE TABLE IF NOT EXISTS` e um `ALTER` só se a coluna ainda for `enum`). Isso **altera o banco de teste compartilhado**. Recomendação: regenerar o `schema.sql` (`scripts/dump-test-schema.sh`, R1-TEST-01); depois disso o método vira no-op e pode sair. O Guardião confirmou que as duas diferenças são equivalentes à migration de produção e que, no CI, o ajuste é necessário (o job aplica só as migrations da versão corrente, e essa está em `old_migrations`). **Decisão humana pendente:** aceitar esse DDL no harness como exceção temporária e abrir o card ou issue para regenerar o `schema.sql` (o R3-FOODS-02 e o R3-API-05 devem depender dele). Efeitos a conhecer: o DDL faz commit implícito no banco compartilhado, e uma classe de teste futura que precise de `food_request_item_accepted` e rode antes desta falha num banco recém-criado pelo `schema.sql`.

### Gates
| Comando (no container `tag-r3f01`, imagem dev do projeto) | Resultado |
|---|---|
| `phpunit --testsuite Integration --filter FoodsGoldenMaster`, duas vezes seguidas | OK, 13 testes e 39 asserts; snapshots sem alteração |
| Mutação de sanidade (`Finalizada` por `Finalizado` num snapshot, só no container) | falhou com a divergência; restaurado, voltou a passar |
| `phpunit --testsuite Integration` (completa) / `--testsuite Unit` | OK: 79 testes (10 incompletos: 5 de Foods e 5 de Grades) / 89 testes |
| `php-cs-fixer --dry-run` com `.php-cs-fixer.src.php` e com `.php-cs-fixer.dist.php` | sem diferenças |
| `parallel-lint` e `phpstan` (`analyse:src` e `analyse:legacy`) | sem erros |
| `git diff -- app` | vazio |

O `composer analyse` só cobre `app/src` e `app/`: os arquivos de teste novos não passam por ele (um phpstan manual neles aponta ruído do Faker mágico). O `git diff --stat main...HEAD -- app/` do card não vale como está: a branch parte de `docs/plano-modernizacao`, não de `main`.

### Pendências e issues sugeridas
Os 5 testes de `FoodsKnownBugsTest` apontam para estas issues (nenhuma foi corrigida). Elas estão detalhadas, com a decisão de produto pendente, no card rascunho **R3-FOODS-03**, que também registra o pedido de regenerar o `schema.sql`:
1. **Foods: rejeitar CPF de agricultor inexistente.** Em `updateAcceptedFoods` e `updateReceivedFoods`, o código lê `$farmer->id` de `null`, grava o item com `farmer_fk` NULL e responde sucesso. Esperado: erro explícito e nada gravado. Evidência: `accepted_06` e `received_04`.
2. **Foods: `checkItemsReceived` deve usar `||` na comparação de quantidade e unidade.** Item B recebido com 2 de 5 na mesma unidade finaliza a solicitação (`amount != total && unit != unit`). Evidência: `received_03`.
3. **Foods: status HTTP certo nas actions do br-nham.** Tudo responde 200, inclusive `token nao informado`, `token nao autorizado` e solicitação inexistente. Esperado: 401, 404 e 422 (decisão de produto e alinhamento com o br-nham).
4. **Foods: aceite do item e mudança de status numa transação.** `actionUpdateAcceptedFoods` faz dois `save()` sem transação.
5. **Foods: não finalizar a solicitação quando o registro do item recebido falha.** `actionUpdateReceivedFoods` ignora o resultado de `saveItemReceived` ao finalizar e anula `loginInfos` da sessão num endpoint sem usuário.

### Riscos
- **Primeira rodada no CI falhou, e foi corrigida.** No job `integration` os 13 casos deram HTTP 500 com `ViteManifestException`. A causa: o checkout limpo do CI **não tem a pasta `assets/`** (não versionada), que o Yii exige gravável a cada request (o `e2e.yml` tem um passo só para isso), então toda requisição falhava, e a página de erro (`site/error.php`), que desde o R2-FRONT-03 exige o manifest do Vite e o job de integração não builda o front, escondia a causa. Nas minhas stacks a pasta já existia. Reproduzi num `php:8.3-cli` limpo (só `pdo_mysql`, `mysqli`, `mbstring`, `xml`, `intl`, usuário comum, sem `assets/` e sem `build/`) e a correção é do harness: o `FoodsHttpServer` cria `assets/` e `app/runtime/` se faltarem (`ensureWritableDirectories`). Com isso a suíte de integração inteira passa nesse ambiente (96 testes, 10 incompletos, como no CI).
- **A página de erro depende do build do front (achado fora deste card).** Qualquer falha de uma requisição web num ambiente sem `build/` (job de integração, dev recém-clonado) vira `ViteManifestException` e esconde o erro real. O card **R2-FRONT-06** (pronto) trata disso: a `site/error.php` não deve depender do manifest.
- A execução depende de `php -S`, `proc_open`, porta TCP local livre e diretório de sessão gravável (o CI já mostrou que `php -S` e a porta funcionam).
- O campo `content_type` dos snapshots depende do `default_mimetype` do PHP (`text/html; charset=UTF-8`): frágil se o `php.ini` do CI mudar esse padrão.
- O teste precisa do `php` CLI no `PATH`, de uma porta livre e do banco acessível pelo host `<tenant>.localhost`; se `TEST_DB_NAME` não tiver a forma `<tenant>.tag.ong.br`, falha com mensagem explícita. Há polling de até 15 s (`usleep` de 50 ms) para esperar o servidor: é infraestrutura, não espera de teste.
- Fora do escopo do card e não cobertos: falha de `save()` do item ou do status (nenhum caso do dataset provoca), `setState('loginInfos')` (não observável por HTTP) e as demais actions do `FoodrequestController`.
- **Rollback:** reverter o commit da branch `task/R3-FOODS-01`; só há arquivos novos de teste.
