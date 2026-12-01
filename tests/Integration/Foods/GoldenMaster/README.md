# Golden Master dos Pedidos de Alimentos (`R3-FOODS-01`)

Rede de proteção de caracterização das duas actions públicas que o br-nham (agricultor) chama em `app/modules/foods/controllers/FoodrequestController.php`: `actionUpdateAcceptedFoods` e `actionUpdateReceivedFoods`. O `R3-FOODS-01` gravou o comportamento **de antes**, defeitos incluídos. O `R3-FOODS-02` extraiu os services (`app/src/Foods`) já com o comportamento decidido no `R3-FOODS-03` e regravou, em commit dedicado, **só os 10 snapshots** dos casos de defeito (marcados na tabela abaixo); os outros 3 (`accepted_01`, `received_01` e `received_02`) continuam byte a byte como o `R3-FOODS-01` os gravou. O `R3-API-05` expõe os mesmos services na API.

## Como rodar

Requer PHP 8.3 no `PATH` do processo que roda o PHPUnit (o teste sobe `php -S`), o banco de teste (`mysql-test`, serviço do `R1-TEST-01`) e uma porta TCP local livre:

```bash
composer test:integration -- --filter FoodsGoldenMaster
```

Para confirmar determinismo (duas execuções seguidas, snapshots intactos):

```bash
composer test:integration -- --filter FoodsGoldenMaster
composer test:integration -- --filter FoodsGoldenMaster
git status --short tests/_data/foods
```

Os testes do comportamento decidido para os cinco defeitos ficam em `FoodsKnownBugsTest.php` (eram `markTestIncomplete`; desde o `R3-FOODS-02` são testes de verdade). Os defeitos 1 a 3 rodam por HTTP, como o golden master; os 4 e 5 usam os services com repositórios em memória (`tests/Unit/Foods/Support`), porque nenhum dado do dataset provoca a falha de gravação:

```bash
composer test:integration -- --filter FoodsKnownBugs
```

### Variáveis de ambiente

| Variável | Uso |
|---|---|
| `TEST_DB_HOST`, `TEST_DB_PORT`, `TEST_DB_NAME`, `TEST_DB_USER`, `TEST_DB_PASSWORD` | Mesmo banco de teste da suíte Integration (padrões de `app/config/test.php`: `mysql-test:3306`, `test.tag.ong.br`, `root`). O teste as repassa ao servidor web como `HOST_DB_TAG`/`USER_DB_TAG`/`PWD_DB_TAG`, que o `instance.php` lê. |
| `FOODS_API_TOKEN_IN` | Nome da variável que o controller lê para o token do br-nham (aceita vários separados por vírgula). O teste **gera um token aleatório por execução** (`random_bytes`) e o injeta só no ambiente do processo filho. O token nunca é escrito em arquivo, snapshot ou log. O valor do ambiente do PHPUnit é ignorado. |
| `GM_UPDATE=1` | Regrava snapshots (ver abaixo). |

## Como o servidor sobe (HTTP e não chamada direta)

`Yii::app()->end()` chama `exit` e o controller usa `Yii::app()->request` e `Yii::app()->user`, que não existem na `CConsoleApplication` da suíte Integration. Chamar a action dentro do PHPUnit encerraria a suíte. Por isso `FoodsHttpServer`:

1. escolhe uma porta livre em `127.0.0.1` e inicia `php -S 127.0.0.1:<porta> -t <raiz> <raiz>/index.php` com `proc_open` (processo filho; o `index.php` é o router de todas as requisições);
2. passa ao filho o banco de teste, o token gerado e `YII_DEBUG=false` (como em produção; `SENTRY_DSN` e os tokens `FOODS_API_TOKEN_*` do ambiente do PHPUnit são removidos);
3. espera a porta aceitar conexão (polling com prazo de 15 s, sem `sleep` de teste);
4. faz `POST /?r=foods/foodrequest/<action>` com o header `Host: <tenant>.localhost`: o `instance.php` usa o 1º rótulo do host como tenant e abre o banco `<tenant>.tag.ong.br`. Com o banco de teste `test.tag.ong.br` o tenant é `test`. Se `TEST_DB_NAME` não tiver a forma `<tenant>.tag.ong.br`, o teste falha com mensagem explícita;
5. encerra o processo no `tearDownAfterClass`.

As actions são públicas (`accessRules` com `users => ['*']`) e `Controller::init()`/`beforeAction()` só interferem para usuário autenticado ou requisição AJAX; os testes não enviam `X-Requested-With` nem sessão. A única barreira é o header `Authorization` (`requireNhamToken`). O servidor roda com `error_reporting` reduzido pelo `config.php` (como em produção): avisos do PHP (por exemplo, ler propriedade de `null`) não aparecem na resposta.

## Por que COMMIT e limpeza manual (e não a transação do `IntegrationTestCase`)

O servidor é **outro processo com outra conexão MySQL**: não enxerga linhas dentro da transação aberta pelo teste. Por isso `FoodsGoldenMasterTest` estende `TestCase` (não `IntegrationTestCase`), usa uma conexão PDO própria, **commita** o dataset e o **remove** por id, em ordem de FK:

- `setUp`: `cleanup()` + `seed()` (um dataset limpo por caso, com ids fixos na faixa `990001+`);
- `tearDown` e `tearDownAfterClass`: `cleanup()` (apaga também o que o controller gravou, por `food_request_fk`, alimentos e agricultores do dataset).

Os casos são independentes e podem rodar em qualquer ordem. Se uma execução for interrompida e deixar linhas, o `cleanup()` do próximo `setUp` as remove.

### Schema do banco de teste

Este teste depende da tabela `food_request_item_accepted` e de `food_request.status` como `VARCHAR(100)` (valores reais: `Enviada para agricultores`, `Aceita por agricultor`, `Finalizada`), que vêm da migration `app/migrations/old_migrations/2025-28-03_update_food_request_item/default.sql`. Desde o R1-TEST-03 o `tests/_data/schema.sql` já traz as duas coisas, e o harness **não altera mais o banco de teste** (o ajuste de schema que ele fazia no `setUpBeforeClass` foi removido). Se o `schema.sql` voltar a ficar defasado, regenere-o com `scripts/dump-test-schema.sh` (R1-TEST-03).

## Snapshots

`tests/_data/foods/golden/<caso>.json` (um por caso), com `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES` e quebra de linha no fim. Cada um traz:

- `request`: rota, modo do header (`valid`, `missing`, `empty`, `wrong_token`) e campos do POST em forma simbólica (CPF e `reference_id` viram `{farmer.1.cpf}`, `{request.reference_id}`, `{cpf.unknown}`...);
- `response`: status HTTP, `content_type` e corpo JSON decodificado;
- `database`: `food_request`, `food_request_item_accepted` e `food_request_item_received` ordenadas por `id`. Ids gerados pelo banco viram ordinais (`#1`, `#2`); chaves do dataset viram rótulos (`food.A`, `farmer.1`, `request`); `created_at`/`updated_at`/`date` escritos com `NOW()` viram `<datetime>` (`null` continua `null`, o que registra se o código tocou a coluna).

Nenhum token, CPF ou UUID aparece nos snapshots.

## Casos

| Snapshot | Cenário | Resultado registrado (depois do R3-FOODS-02) |
|---|---|---|
| `accepted_01_happy_path` | aceito, tudo válido | sucesso; item gravado; status `Aceita por agricultor` |
| `accepted_02_header_missing` | sem header `Authorization` | **401** `token nao informado`; nada gravado (era 200) |
| `accepted_03_header_empty` | header `Authorization` vazio | **401** `token nao informado`; nada gravado (era 200) |
| `accepted_04_wrong_token` | token errado | **401** `token nao autorizado`; nada gravado (era 200) |
| `accepted_05_request_not_found` | `requestId` inexistente | **404** `Nao foi possivel encontrar uma solicitacao com esse id` (era 200) |
| `accepted_06_farmer_cpf_not_found` | CPF inexistente | **422** `Nao foi possivel encontrar um agricultor com esse CPF` com `details.farmerCpf`; nada gravado e o status não muda (era sucesso com `farmer_fk` NULL) |
| `received_01_partial_item` | só o item A chega | `Alimento registrado com sucesso`; status não muda (**inalterado**) |
| `received_02_all_items_finalized` | A já recebido, B chega completo | status `Finalizada` (**inalterado**) |
| `received_03_different_amount_same_unit` | A recebido, B chega com 2 de 5 (mesma unidade) | `Alimento registrado com sucesso` e o status **não muda**: só a soma recebida ≥ pedida finaliza (era `Finalizada`) |
| `received_04_farmer_cpf_not_found` | CPF inexistente | **422**, nada gravado (era sucesso com `farmer_fk` NULL) |
| `received_05_request_not_found` | `requestId` inexistente | **404**; nada gravado |
| `received_06_header_missing`, `received_07_wrong_token` | autenticação da action de recebidos (extra) | idem aceitos: **401** |

Os erros respondem com o status acima e `Content-Type: application/json; charset=utf-8`, e o corpo mantém a chave `error`. Os três casos de sucesso continuam em HTTP 200 e `Content-Type: text/html; charset=UTF-8`, como antes: o `R3-FOODS-03` decidiu só o formato dos erros.

## Dataset

Gerado por `Tag\Tests\Support\Builders\FoodsGoldenMasterDatasetBuilder` com Faker `pt_BR` e semente fixa (`20261201`) + `CustomProvider`: 1 edital (`FoodNotice`), 1 solicitação com `reference_id` (status inicial `Enviada para agricultores`, como o `actionCreate`) e 2 itens (A: 10 `Kg`; B: 5 `unidade`), 2 alimentos e 2 agricultores com CPF válido fake. Um terceiro CPF fake (inexistente) e um `reference_id` inexistente servem aos casos de erro.

## Como regravar um snapshot

> **Regra inegociável:** nunca regrave um snapshot para silenciar uma divergência durante refactor (`R3-FOODS-02`, `R3-API-05`). Divergência do golden master é decisão de uma pessoa: pare e registre no card. A regravação exige **aprovação humana registrada no card**, em commit dedicado, quando um defeito for corrigido por decisão de produto.

Com aprovação registrada:

```bash
docker exec -e GM_UPDATE=1 tag-app ./vendor/bin/phpunit --testsuite Integration --filter FoodsGoldenMaster
```

Se o container rodar como usuário sem permissão de escrita em `tests/_data/foods/golden`, rode com `-u root` e confira `git diff tests/_data/foods`.

## O que ficou de fora

- Os demais endpoints do `FoodrequestController` (`actionGetFoodRequest`, `actionCreate`...): fora do card.
- Falha de gravação do item (`save()` retornando `false`) e falha ao salvar o status da solicitação: não há caso no card e a validação dos models não as provoca com dados do dataset; o risco fica descrito em `FoodsKnownBugsTest`.
- Sessão: `Yii::app()->user->setState('loginInfos', null)` (ao finalizar) não é observável por HTTP e não entra nos snapshots.
