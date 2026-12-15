---
id: R5-FOODS-15
title: "foods (SVC-4): consultas do cardápio, lista de compras e relatórios em app/src/Foods (acaba o FoodMenuService)"
release: R5
module: foods
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-14, R5-FOODS-08]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3 e B4, services e porta do Firestore) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/Foods/Domain/MenuQuery/**
  - app/src/Foods/Application/MenuQuery/**
  - app/src/Foods/Infrastructure/Yii/MenuQuery/**
  - app/modules/foods/controllers/FoodmenuController.php
  - app/modules/foods/controllers/ReportsController.php
  - app/modules/foods/controllers/FoodnoticeController.php
  - app/modules/foods/services/FoodMenuService.php
  - app/modules/foods/services/FoodMenuObject.php
  - app/modules/foods/services/MealObject.php
  - app/modules/foods/services/MealComponentObject.php
  - app/modules/foods/services/IngredientObject.php
  - app/modules/foods/usecases/GetFoodMenu.php
  - app/modules/foods/usecases/GetFoodIngredientsList.php
  - app/modules/foods/usecases/GetMealType.php
  - app/modules/foods/usecases/GetMelsOfWeek.php
  - app/modules/foods/usecases/GetNutritionalValue.php
  - app/modules/foods/FoodsRoutes.php
  - frontend/routes/foods.js
  - phpstan/baseline/foods.neon
  - tests/Unit/Foods/MenuQuery/**
  - tests/Integration/Foods/ServiceParity/FoodMenuReadParityTest.php
  - tests/Integration/Foods/Security/FoodsAccessRulesTest.php
  - tests/_data/foods-golden-master/menu-read.accepted-divergences.json
read_only:
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Shared/Auth/UserContext.php
  - app/src/Shared/Auth/SchoolScope.php
  - app/src/Shared/Exception/**
  - app/src/Foods/Application/RegisterAcceptedItemService.php
  - app/src/Foods/Infrastructure/Yii/FoodsModels.php
  - app/models/**
  - tests/Integration/Foods/GoldenMaster/**
  - tests/_data/foods-golden-master/menu-read/**
  - app/modules/foods/views/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer lint && composer analyse   (app/src/Foods no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Foods && composer test:integration -- --filter \"FoodMenuReadGoldenMaster|FoodMenuReadParity|FoodsAccessRules\""
  - "cobertura >= 80% em app/src/Foods/{Domain,Application}/MenuQuery (pcov)"
  - "ls app/modules/foods/services   (FoodMenuService.php não existe mais; só restam os objetos que as views ainda usam, se houver)"
  - "git grep -n \"createCommand\" -- app/modules/foods/controllers   (sem resultados nos controllers FoodMenu, Reports e FoodNotice)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-15 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-15: foods (SVC-4): consultas do cardápio, lista de compras e relatórios em app/src/Foods (acaba o FoodMenuService)

## Contexto
Extrai a **leitura** do cardápio e fecha o `FoodMenuService` (`app/modules/foods/services/FoodMenuService.php`, ≈359 linhas, hoje chamado por 6 usecases). O que sai do controller e do serviço, com a cobertura do golden master do card 08:
- `FoodmenuController`: `viewLunch` (≈L277–317, alunos por turno), `studentAllergies` (≈L323–364) e os dois contadores privados (≈L370–417), `getMealsOfWeek` (≈L419), `getFood` (≈L217), a leitura de `update` para o formulário (`GetFoodMenu` → `FoodMenuObject`; o JSON de `menuUpdate` que o JS lê **não pode mudar de formato**), e as consultas do formulário (`getTacoFoods`, `getMealType`, `getFoodMeasurement`, `getPublicTarget`), que hoje são `action*` chamadas como método e devem virar métodos privados do controller ou uma consulta de Application.
- `ReportsController`: `foodMenuReport` (≈L6–58) e `shoppingListReport` (≈L60–81): os dois `createCommand` do controller (público-alvo e etapas do cardápio) e `getMealType`/`getNutritionalValue`.
- `FoodnoticeController::actionGetShoppingList` (≈L357–385) e `FoodMenuService::getFoodIngredientsList/processFood/getStudents/getFoodFromTheMenu`: a lista de compras com a troca por alias.
- **Pontos de atenção herdados do golden master** (a preservar sem decisão): `date_default_timezone_set('America/Bahia')` dentro de `getFoodFromTheMenu` (efeito global: **no service novo o fuso vira parâmetro `Clock`/`DateTimeZone` explícito; manter o `date_default_timezone_set` no adaptador é o que preserva o efeito colateral, e o Handoff registra a escolha**), a soma dos alunos do Integral em toda refeição, o turno `''`, e a dependência do `sql_mode`.

Alvo: `Domain\MenuQuery\ShoppingListCalculator` (conversão `g→Kg`, `ml→L|kg`, per capita por turno), `StudentsByTurn`, `AllergyLabels`; `Application\MenuQuery\GetShoppingListService`, `GetStudentsByTurnService`, `ListStudentAllergiesService`, `GetMealsOfWeekService`, `GetFoodMenuReportService`, `GetMenuForEditService`; `Infrastructure\Yii\MenuQuery\` com os repositórios (**as consultas SQL com `bindParam` saem dos controllers e do serviço** (o inventário aponta 4 actions desse grupo (`update`, `viewLunch`, `studentAllergies` e `foodMenuReport`) como SQL cru; todas já estão parametrizadas, não há bind a corrigir)). O escopo de escola usa `SchoolScope`/`UserContext` (`user->school` e `user->year`).

Anel `app/src` (seção 3 do plano): `Domain` sem Yii, `$_POST`, `$_GET`, `Yii::app()` nem SQL; `Application` com `handle(Input, UserContext): Result` e as exceções de `Tag\Shared\Exception\*`; `Infrastructure/Yii` com os repositórios (nenhum ActiveRecord sai dessa camada, como no R3-FOODS-02) e `FoodsModels::load()` para os models do módulo. Novas pastas por assunto (`Menu`, `Notice`, `Request`, `Inventory`, `Alert`, `Port`) dentro de `app/src/Foods/{Domain,Application,Infrastructure}/`, para os cards da cadeia SVC não cruzarem `write_scope` (o R3-FOODS-04, ainda `rascunho`, edita as pastas planas `Application/` e `Infrastructure/Yii/`: se ele mergear no meio, **rebase antes do PR**).

## Objetivo
Os controllers de cardápio, relatórios e edital só chamam services de leitura; o `FoodMenuService` deixa de existir; a lista de compras e as contagens têm regra testada.

## Passos
1. Leia o golden master do card 08 e a lista de divergências aceitas; registre no Handoff o que o service preserva (padrão: tudo).
2. Domain com testes unitários (conversões de unidade, per capita com e sem Integral, turno vazio, alimento com alias).
3. Services de Application e repositórios Yii; os controllers passam a montar o `Input` e a renderizar o `Result`. O JSON de `getMealsOfWeek` e o de `menuUpdate` mantêm as mesmas chaves e a mesma ordem (o teste de paridade compara o JSON).
4. Apague `FoodMenuService.php`, os usecases `GetFoodMenu`, `GetFoodIngredientsList`, `GetMealType`, `GetMelsOfWeek`, `GetNutritionalValue` e os `*Object.php` quando `git grep` mostrar que nada mais os chama (o `FoodmenuController` e o `ReportsController` são os únicos chamadores hoje). Se `getTacoFoods`, `getMealType` e `getFoodMeasurement` virarem métodos privados, **regere as rotas** (`composer run routes:generate -- foods`) e ajuste o `FoodsAccessRulesTest`.
5. Teste de **paridade** em `tests/Integration/Foods/ServiceParity/`: roda o `Legacy...Runner` do golden master e o service novo sobre o mesmo dataset e compara estado e resposta; as divergências aceitas do golden master (`tests/_data/foods-golden-master/*.accepted-divergences.json`) são exatamente as únicas diferenças permitidas, e cada uma é decidida no card (preservar sem decisão).
6. `phpstan/baseline/foods.neon`: só remoções. Meça a cobertura das pastas `MenuQuery`.

## Fora de escopo
- Corrigir os defeitos de cálculo (Integral duplicado, turno vazio, `sql_mode`).
- Mudar o layout, o HTML ou o JS dos relatórios (cards 26 e 30).
- A escrita do cardápio (card 14) e o edital (card 16).
- O catálogo `Food` compartilhado com o estoque e o pedido (`FoodCatalogRepository` do R3, somente leitura aqui).

## Critérios de aceite
- [ ] Nenhum `createCommand` em `FoodmenuController`, `ReportsController` e `FoodnoticeController`.
- [ ] O golden master do card 08 segue verde **sem regravar snapshot**, e o teste de paridade compara cada service ao runner legado.
- [ ] `FoodMenuService` e os 5 usecases de leitura foram apagados, e `app/modules/farmer/**` não foi tocado.
- [ ] PHPStan nível máximo sem baseline em `app/src/Foods`; cobertura >= 80% em `Domain/MenuQuery` e `Application/MenuQuery`.
- [ ] O JSON de `menuUpdate` e o de `getMealsOfWeek` mantêm formato e ordem (conferido no teste).

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Foods
composer test:integration -- --filter "FoodMenuReadGoldenMaster|FoodMenuReadParity|FoodsAccessRules"
git status --short tests/_data/foods-golden-master      # esperado: vazio
git grep -n "createCommand" -- app/modules/foods/controllers
git grep -n "FoodMenuService" -- app                    # esperado: sem resultados
```

## Handoff
_Preenchido por quem executar._
