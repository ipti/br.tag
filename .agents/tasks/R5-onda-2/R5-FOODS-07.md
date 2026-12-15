---
id: R5-FOODS-07
title: "foods (GM-1): golden master de criar, editar e excluir cardápio e a base de teste do módulo"
release: R5
module: foods
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-03]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Foods/GoldenMaster/FoodsMenuGoldenMasterTestCase.php
  - tests/Integration/Foods/GoldenMaster/FoodMenuWriteGoldenMasterTest.php
  - tests/Integration/Foods/GoldenMaster/LegacyFoodMenuWriteRunner.php
  - tests/Support/Builders/FoodsMenuDatasetBuilder.php
  - tests/_data/foods-golden-master/menu-write/**
  - tests/_data/foods-golden-master/menu-write.accepted-divergences.json
read_only:
  - app/modules/foods/**
  - app/src/Foods/**
  - tests/Integration/Foods/GoldenMaster/FoodsStateReader.php
  - tests/Support/Builders/FoodsGoldenMasterDataset.php
  - tests/Support/Builders/FoodsGoldenMasterDatasetBuilder.php
  - tests/_data/schema.sql
  - app/models/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer test:integration -- --filter FoodMenuWriteGoldenMaster (duas vezes seguidas, mesmo resultado, snapshots sem alteração)"
  - "git status --short tests/_data/foods-golden-master   (vazio depois de rodar)"
  - "git diff --stat -- app   (vazio: nenhum código de produção alterado)"
  - "composer lint"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-07 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-07: foods (GM-1): golden master de criar, editar e excluir cardápio e a base de teste do módulo

## Contexto
Primeiro card do pacote GM do [R5-FOODS](R5-FOODS.md) e **raiz** dos outros quatro (08 a 11): cria a base de teste do módulo (caso de teste com a aplicação Yii mínima e o construtor do dataset do cardápio) e caracteriza a escrita do cardápio, a maior regra do módulo, **depois** do SEC-3 (o card 03 muda a validação de entrada e os códigos de erro). O código de produção não muda; quem escreve é o `tag-qa`.

O que o código faz hoje (a gravar **como está**, inclusive o que parece defeito; linhas de `app/modules/foods/controllers/FoodmenuController.php`):
- **`create`** (≈L13–94): `foodMenu[start_date, final_date, week, observation, description, include_saturday, food_public_target, stages[]]` mais as refeições. Converte as datas com `strtotime(str_replace('/', '-', ...))` (data inválida vira `1970-01-01`), grava o `FoodMenu`, uma `FoodMenuVsEdcensoStageVsModality` por etapa (sem checar o `save()`), a `FoodMenuVsFoodPublicTarget` e chama `CreateFoodMenuRelations::exec` (→ `FoodMenuService::createFoodMenuRelations/createMeals/createComponents/createIngredients`, `app/modules/foods/services/FoodMenuService.php` ≈L270–359), tudo numa transação aberta no começo da action; responde 201 e grava `Log::saveAction('foodMenu', id, 'C', ...)`.
- **`update`** (≈L101–201): lê o cardápio, **apaga** etapas, ingredientes, componentes e refeições antigas e recria as relações; a transação só abre depois do `loadModel` e os `save()` do cardápio e do público-alvo não têm o retorno conferido. Responde 200 e loga `'U'`.
- **`delete`** (≈L238–271): apaga ingredientes, componentes e refeições, a ligação de público-alvo e o cardápio. **Não apaga** as linhas de `food_menu_vs_edcenso_stage_vs_modality`: o golden master registra o que acontece de fato (restrição de FK ou linha órfã). Loga `'D'` e redireciona.
- **Edição (leitura para o formulário)**, `update` sem `foodMenu` no POST: monta o `FoodMenuObject` por `GetFoodMenu::exec` → `FoodMenuService::getFoodMenu` e as listas `mealTypeList`, `tacoFoodsList`, `foodMeasurementList`; é o dado que `update.php` serializa para o JS (`menuUpdate`).

Dataset mínimo: 2 públicos-alvo, 2 etapas, 3 alimentos (com `food_measurement`), 1 tipo de refeição, 1 cardápio existente (para `update` e `delete`) com 2 refeições, 2 componentes e 3 ingredientes. Use o `FoodsGoldenMasterDatasetBuilder` do R3 como referência de estilo, mas num builder **novo** (`FoodsMenuDatasetBuilder`), para os cards 08 a 11 não disputarem o arquivo.

Padrão: skill `tag-golden-master`. As actions legadas não são chamáveis em teste (`render`, `redirect`, `echo`, `Yii::app()->end()`), então cada golden master usa um **runner** que copia, literal e comentado, a orquestração da action (como o `LegacyCreateClassroomRunner` do classroom e o `LegacyGradesRunner` do R2-GRADES-01), com a aplicação Yii mínima (`db` compartilhada, `user` com `school` e `year`), dataset anonimizado mínimo e **snapshot JSON** em `tests/_data/foods-golden-master/<fluxo>/`. Regravar snapshot só com `GM_UPDATE=1` e aprovação humana registrada no Handoff. **Bugs preservados** (o que parece defeito) vão para `tests/_data/foods-golden-master/<fluxo>.accepted-divergences.json`, nunca para o snapshot, cada um com a issue sugerida. O R3-FOODS-01 usou servidor HTTP embutido porque as actions eram públicas por Bearer; agora as actions exigem sessão, então o runner é o caminho (a base de dados e o `FoodsStateReader` do R3 são reaproveitados, somente leitura).

## Objetivo
Há um snapshot por cenário de escrita do cardápio e uma base de teste que os cards 08 a 11 reaproveitam; nenhum arquivo de produção muda.

## Passos
1. Crie `FoodsMenuGoldenMasterTestCase` (aplicação Yii mínima com `db` compartilhada, `user` com `school` e `year`, controller falso para o `Log::saveAction`, `import` explícito dos models do módulo e dos de `app/models/` na **mesma ordem do `imports.php`**, para a classe `FoodMenu` que vence ser a de produção) e o `FoodsMenuDatasetBuilder` (ids altos fixos, limpeza por id em ordem de FK, como o do R3-FOODS-01).
2. `LegacyFoodMenuWriteRunner`: copie, literal e comentado, o trecho de gravação de `create`, `update` e `delete` (sem `render`, `redirect` nem `Yii::app()->end()`), devolvendo `['status' => 201|200|400|404|500, 'exception' => ..., 'state' => ...]`. Onde a action lança `CHttpException`, o runner captura e devolve o código.
3. Cenários mínimos de `create`: cardápio completo (1 etapa, 1 refeição, 1 componente, 2 ingredientes); `include_saturday` marcado; com e sem `observation`; **data inválida** (`1970-01-01`); `stages` ausente; público-alvo inexistente; com duas refeições de turnos diferentes.
4. Cenários mínimos de `update`: troca de datas e público; troca de etapas; recria refeições (conferir ids novos como ordinais `#1`, `#2`); `include_saturday` 0 e 1; data inválida (`createFromFormat` falso); cardápio inexistente (404).
5. Cenários mínimos de `delete`: cardápio completo; cardápio sem refeições; id inexistente. Registre **o que sobra** em `food_menu_vs_edcenso_stage_vs_modality`.
6. Cenário de leitura para edição: `GetFoodMenu::exec` do cardápio do dataset (campos por dia da semana, `FoodMenuObject::setDayMeals`) e as três listas do formulário.
7. Normalização dos snapshots: ids do dataset viram rótulos, ids gerados pelo banco viram ordinais, `created_at` e `updated_at` viram `<datetime>`. Cada snapshot traz a descrição da requisição, a resposta (status) e as tabelas do cardápio ordenadas por `id`. Nenhum dado pessoal.
8. Registre em `menu-write.accepted-divergences.json`, com issue sugerida, cada defeito preservado (pelo menos: data inválida vira `1970-01-01`; `stages` e público-alvo ausentes; etapas não apagadas no `delete`; `save()` sem checagem; `update` sem transação até o `loadModel`). Mutação de sanidade: altere uma linha do snapshot, veja o teste falhar, restaure.

## Fora de escopo
- Qualquer mudança em `app/**` (inclusive corrigir os defeitos achados).
- O fluxo HTTP e a autorização (SEC, cards 02 a 06).
- Consultas de leitura, lista de compras e relatórios (card 08).
- Edital, pedido, estoque e alertas (cards 09 a 11).

## Critérios de aceite
- [ ] Há snapshot para cada cenário listado de `create`, `update`, `delete` e leitura de edição, com o código de produção intocado.
- [ ] Duas execuções seguidas dão o mesmo resultado, e o banco de teste fica limpo (nenhuma linha com id do dataset depois do teste).
- [ ] `menu-write.accepted-divergences.json` lista os defeitos preservados, cada um com a issue sugerida.
- [ ] A base (`FoodsMenuGoldenMasterTestCase` e o builder) está documentada no próprio arquivo para os cards 08 a 11 reaproveitarem.

## Como verificar
```bash
composer test:integration -- --filter FoodMenuWriteGoldenMaster
composer test:integration -- --filter FoodMenuWriteGoldenMaster   # repetir: mesmo resultado
git status --short tests/_data/foods-golden-master                  # vazio
git diff --stat -- app                                              # vazio
```
Precisa do serviço `mysql-test` (R1-TEST-01) e das variáveis `TEST_DB_*`. Não rode contra banco de desenvolvimento nem de produção.

## Handoff
_Preenchido por quem executar._
