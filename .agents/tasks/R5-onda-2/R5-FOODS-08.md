---
id: R5-FOODS-08
title: "foods (GM-2): golden master das consultas do cardápio (alunos por turno, alergias, refeições da semana, valor nutricional)"
release: R5
module: foods
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-07, R5-FOODS-03]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Foods/GoldenMaster/FoodMenuReadGoldenMasterTest.php
  - tests/Integration/Foods/GoldenMaster/LegacyFoodMenuReadRunner.php
  - tests/Support/Builders/FoodsMenuReadDatasetBuilder.php
  - tests/_data/foods-golden-master/menu-read/**
  - tests/_data/foods-golden-master/menu-read.accepted-divergences.json
read_only:
  - app/modules/foods/**
  - app/src/Foods/**
  - tests/Integration/Foods/GoldenMaster/FoodsStateReader.php
  - tests/Support/Builders/FoodsGoldenMasterDataset.php
  - tests/Support/Builders/FoodsGoldenMasterDatasetBuilder.php
  - tests/_data/schema.sql
  - app/models/**
  - tests/Integration/Foods/GoldenMaster/FoodsMenuGoldenMasterTestCase.php
  - tests/Support/Builders/FoodsMenuDatasetBuilder.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer test:integration -- --filter FoodMenuReadGoldenMaster (duas vezes seguidas, mesmo resultado)"
  - "git status --short tests/_data/foods-golden-master   (vazio depois de rodar)"
  - "git diff --stat -- app   (vazio)"
  - "composer lint"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-08 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-08: foods (GM-2): golden master das consultas do cardápio (alunos por turno, alergias, refeições da semana, valor nutricional)

## Contexto
Caracteriza as consultas **de leitura** do módulo de cardápio que o R5-FOODS-15 vai extrair para `app/src/Foods`. Reaproveita o caso de teste do card 07 (somente leitura aqui). Fontes de verdade, todas conferidas:
- **`FoodmenuController::actionViewLunch`** (≈L277–317): contagem de alunos por turno (`Manhã`, `Tarde`, `Noite`, `Integral`) das matrículas ativas (`status IN (1,6,7,8,9,10) OR status IS NULL`) da escola e do ano da sessão, mais `getStudentsAllergiesCount` (≈L392–417, por tipo de alergia) e `getTotalAllergicStudents` (≈L370–384).
- **`actionStudentAllergies`** (≈L323–364): nome, turma, turno e lista de alergias por aluno, ordenado por nome e turma; usa `StudentFoodAllergy::typeLabels()` e o texto livre quando o tipo é `OTHER`.
- **`actionGetMealsOfWeek`** (≈L419) → `FoodMenuService::getMelsOfWeek` (≈L238): refeições dos cardápios vigentes por dia da semana.
- **`ReportsController`** (`foodMenuReport` ≈L6–58): `getMealType` (≈L19, agrupa por `fmt.description`), `getNutritionalValue` (≈L170, soma de energia, proteína, carboidrato e lipídio por refeição) e o cartão do público-alvo e das etapas; `getFood` (`FoodmenuController` ≈L217–231).
- **Lista de compras:** `FoodMenuService::getFoodIngredientsList` (≈L37), `processFood` (≈L57), `getStudents` (≈L112) e `getFoodFromTheMenu` (≈L138), usada pela action `FoodnoticeController::actionGetShoppingList` (≈L357–385, troca o alimento pelo alias) e pelo `ReportsController::shoppingListReport`. **Pontos de atenção a gravar:** `date_default_timezone_set('America/Bahia')` dentro de `getFoodFromTheMenu` (efeito colateral global; o teste precisa restaurar o fuso), `processFood` converte `g`→`Kg` e `ml`→`L` ou `kg`, soma os alunos do turno **mais todos os do turno Integral** para cada refeição (`$studentsTurn[$turn]` e `$studentsTurn['Integral']`), e `$studentsTurn[$turn]` não existe se o turno for `''` (Notice de índice indefinido). A consulta agrupa por `turn, fi.food_id_fk` selecionando colunas não agregadas: o resultado depende do `sql_mode` do banco (o golden master roda com o do banco de teste e anota qual).

Dataset: 3 turmas (manhã, tarde, integral) com 7 matrículas ativas e 1 cancelada, 3 alunos com alergia (um do tipo `OTHER` com texto), 2 cardápios (um vigente, um vencido) com refeições nos dias da semana e unidades `g`, `ml` e `unidade`, e 1 alimento com alias diferente do próprio id.

Padrão: skill `tag-golden-master`. As actions legadas não são chamáveis em teste (`render`, `redirect`, `echo`, `Yii::app()->end()`), então cada golden master usa um **runner** que copia, literal e comentado, a orquestração da action (como o `LegacyCreateClassroomRunner` do classroom e o `LegacyGradesRunner` do R2-GRADES-01), com a aplicação Yii mínima (`db` compartilhada, `user` com `school` e `year`), dataset anonimizado mínimo e **snapshot JSON** em `tests/_data/foods-golden-master/<fluxo>/`. Regravar snapshot só com `GM_UPDATE=1` e aprovação humana registrada no Handoff. **Bugs preservados** (o que parece defeito) vão para `tests/_data/foods-golden-master/<fluxo>.accepted-divergences.json`, nunca para o snapshot, cada um com a issue sugerida. O R3-FOODS-01 usou servidor HTTP embutido porque as actions eram públicas por Bearer; agora as actions exigem sessão, então o runner é o caminho (a base de dados e o `FoodsStateReader` do R3 são reaproveitados, somente leitura).

## Objetivo
Cada consulta de leitura do cardápio tem um snapshot do que devolve hoje, base para extraí-las sem mudar o resultado.

## Passos
1. Crie `FoodsMenuReadDatasetBuilder` (novo) e `LegacyFoodMenuReadRunner`, que copia o corpo das consultas (SQL e o tratamento em PHP) e devolve arrays. Reaproveite `FoodsMenuGoldenMasterTestCase` do card 07 (leitura).
2. Cenários: `viewLunch` com e sem matrícula ativa, com matrícula `status` nulo e cancelada; `studentAllergies` com 0, 1 e 2 alergias por aluno e com `OTHER` sem descrição; `getMealsOfWeek` com cardápio vigente, vencido e sem cardápio; `getMealType` e `getNutritionalValue` do cardápio do dataset; `getFood` existente.
3. Lista de compras: `getFoodIngredientsList` com alunos só no turno da manhã, com Integral, e sem alunos (resultado `processFood` ausente); conversões `g`→`Kg`, `ml`→`L`, `ml` com unidade do alimento em `g` → `kg`; alimento com alias (action `getShoppingList` troca nome e id).
4. Rode cada consulta **duas vezes**: com o fuso do teste e depois de `date_default_timezone_set('America/Bahia')`, e registre se o resultado depende do fuso.
5. Registre em `menu-read.accepted-divergences.json`, com issue sugerida: o turno `''` (índice indefinido), o Integral somado a toda refeição, o `date_default_timezone_set` global, a dependência do `sql_mode` e qualquer divergência achada entre o cálculo do relatório e o da lista de compras.

## Fora de escopo
- Mudar qualquer consulta ou regra (per capita, conversão de unidade, lista de compras).
- A escrita do cardápio (card 07), o edital, o pedido e o estoque.
- Teste de navegador e visual dos relatórios (cards 19 e 30).

## Critérios de aceite
- [ ] Há snapshot para `viewLunch`, `studentAllergies`, `getMealsOfWeek`, `getMealType`, `getNutritionalValue`, `getFood` e a lista de compras (com e sem Integral), com `app/**` intocado.
- [ ] Duas execuções seguidas dão o mesmo resultado e o fuso global é restaurado ao fim de cada caso.
- [ ] `menu-read.accepted-divergences.json` registra cada defeito preservado, com a issue sugerida.

## Como verificar
```bash
composer test:integration -- --filter FoodMenuReadGoldenMaster
composer test:integration -- --filter FoodMenuReadGoldenMaster   # repetir
git status --short tests/_data/foods-golden-master               # vazio
git diff --stat -- app                                           # vazio
```

## Handoff
_Preenchido por quem executar._
