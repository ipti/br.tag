---
id: R5-FOODS-14
title: "foods (SVC-3): CreateFoodMenuService, UpdateFoodMenuService e DeleteFoodMenuService em app/src/Foods"
release: R5
module: foods
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-13, R5-FOODS-07]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3 e B4, services e porta do Firestore) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/Foods/Domain/Menu/**
  - app/src/Foods/Application/Menu/Create*.php
  - app/src/Foods/Application/Menu/Update*.php
  - app/src/Foods/Application/Menu/Delete*.php
  - app/src/Foods/Application/Menu/MenuDraft*.php
  - app/src/Foods/Infrastructure/Yii/Menu/FoodMenuWriteRepository.php
  - app/modules/foods/controllers/FoodmenuController.php
  - app/modules/foods/usecases/CreateFoodMenuRelations.php
  - app/modules/foods/services/FoodMenuService.php
  - phpstan/baseline/foods.neon
  - tests/Unit/Foods/Menu/**
  - tests/Integration/Foods/ServiceParity/FoodMenuWriteParityTest.php
  - tests/_data/foods-golden-master/menu-write.accepted-divergences.json
read_only:
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Shared/Auth/UserContext.php
  - app/src/Shared/Auth/SchoolScope.php
  - app/src/Shared/Exception/**
  - app/src/Foods/Application/RegisterAcceptedItemService.php
  - app/src/Foods/Infrastructure/Yii/FoodsModels.php
  - app/models/**
  - tests/Integration/Foods/GoldenMaster/**
  - tests/_data/foods-golden-master/menu-write/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer lint && composer analyse   (app/src/Foods no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Foods && composer test:integration -- --filter \"FoodMenuWriteGoldenMaster|FoodMenuWriteParity\""
  - "cobertura >= 80% em app/src/Foods/{Domain,Application}/Menu (pcov)"
  - "wc -l app/modules/foods/controllers/FoodmenuController.php   (actionCreate, actionUpdate e actionDelete com no máximo 25 linhas cada)"
  - "git grep -nE \"FoodMenuVs|FoodMenuMeal|FoodIngredient\" -- app/modules/foods/controllers   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-14 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-14: foods (SVC-3): CreateFoodMenuService, UpdateFoodMenuService e DeleteFoodMenuService em app/src/Foods

## Contexto
Extrai a escrita do cardápio (`FoodmenuController::actionCreate` ≈L13–94, `actionUpdate` ≈L101–201, `actionDelete` ≈L238–271) e a criação das relações em `FoodMenuService` (`createFoodMenuRelations` ≈L270, `createMeals` ≈L286, `createComponents` ≈L314, `createIngredients` ≈L334). O golden master do card 07 já grava o comportamento, inclusive os defeitos (data inválida em `1970-01-01`, etapas não apagadas no `delete`, `save()` sem conferência, `update` apagando antes de validar).

Alvo (nomes propostos): `Domain\Menu\MenuPeriod` (datas `d/m/Y` e a regra do período; **preserva** o `1970-01-01` se a decisão ficar pendente), `MenuMeal`, `MenuComponent`, `MenuIngredient` (valores), `PublicTargetRef`; `Application\Menu\CreateFoodMenuService`, `UpdateFoodMenuService`, `DeleteFoodMenuService` (+ `...Input`/`...Result`); `Infrastructure\Yii\Menu\FoodMenuWriteRepository` com a gravação (os models `FoodMenu`, `FoodMenuMeal`, `FoodMenuMealComponent`, `FoodIngredient`, `FoodMenuVs...` ficam atrás do repositório; **depois do card 12 só existe a classe `FoodMenu` de `app/models/`**). O log `Log::model()->saveAction(...)` vira uma interface `MenuAuditLog` com adaptador Yii (como o `ClassroomAuditLog`). A transação usa `Tag\Shared\Db\TransactionManager`.

O que **não** muda sem decisão (pergunta 8): o formato de resposta (201 em `create`, 200 em `update`, redirect em `delete`), a ordem de gravação, a atomicidade atual (`update` só abre a transação depois do `loadModel`) e a validação dos campos além do que o SEC-3 (card 03) já exigiu. Cada defeito do golden master é **preservado**, a menos que a pessoa aprove a correção; a correção aprovada muda o snapshot **em commit dedicado que cita a decisão**.

Anel `app/src` (seção 3 do plano): `Domain` sem Yii, `$_POST`, `$_GET`, `Yii::app()` nem SQL; `Application` com `handle(Input, UserContext): Result` e as exceções de `Tag\Shared\Exception\*`; `Infrastructure/Yii` com os repositórios (nenhum ActiveRecord sai dessa camada, como no R3-FOODS-02) e `FoodsModels::load()` para os models do módulo. Novas pastas por assunto (`Menu`, `Notice`, `Request`, `Inventory`, `Alert`, `Port`) dentro de `app/src/Foods/{Domain,Application,Infrastructure}/`, para os cards da cadeia SVC não cruzarem `write_scope` (o R3-FOODS-04, ainda `rascunho`, edita as pastas planas `Application/` e `Infrastructure/Yii/`: se ele mergear no meio, **rebase antes do PR**).

## Objetivo
`actionCreate`, `actionUpdate` e `actionDelete` do cardápio ficam magras (entrada, service, resposta) e a regra de gravação tem 80% de cobertura em `app/src/Foods`.

## Passos
1. Leia o golden master do card 07 e a lista de divergências aceitas; decida, no Handoff, quais defeitos o service preserva (padrão: todos).
2. Escreva o Domain e os DTOs com testes unitários (datas válidas e inválidas, estrutura refeição → componente → ingrediente, `include_saturday`).
3. Escreva `CreateFoodMenuService`, `UpdateFoodMenuService` e `DeleteFoodMenuService`, o repositório e o adaptador de log; os três recebem `Input` e devolvem `Result`; erros por `ValidationFailedException`, `NotFoundException`. O `UserContext` entra no contrato (a escola ainda não é lida: o cardápio é da rede).
4. Reescreva as três actions: `Input::fromArray(Yii::app()->request->getPost('foodMenu'))`, service, resposta no mesmo formato. Mantenha `CreateFoodMenuRelations` como fachada **somente se** algo fora do controller ainda a chamar (`git grep`); senão apague-a com `createFoodMenuRelations*` do `FoodMenuService` (as consultas ficam para o card 15).
5. Teste de **paridade** em `tests/Integration/Foods/ServiceParity/`: roda o `Legacy...Runner` do golden master e o service novo sobre o mesmo dataset e compara estado e resposta; as divergências aceitas do golden master (`tests/_data/foods-golden-master/*.accepted-divergences.json`) são exatamente as únicas diferenças permitidas, e cada uma é decidida no card (preservar sem decisão).
6. Remova do `phpstan/baseline/foods.neon` só o que deixou de existir. Meça a cobertura (`pcov`) das pastas `Menu`.

## Fora de escopo
- As consultas do cardápio, relatórios e a lista de compras (card 15) e `FoodMenuObject` (leitura para o formulário).
- Corrigir os defeitos do golden master sem decisão da pessoa responsável.
- JS e CSS da tela do cardápio.

## Critérios de aceite
- [ ] As três actions de escrita do cardápio têm no máximo 25 linhas e só chamam o service.
- [ ] O golden master do card 07 segue verde **sem regravar snapshot**; o teste de paridade compara o service ao runner legado.
- [ ] `app/src/Foods` no nível máximo do PHPStan, sem baseline e sem `@phpstan-ignore`; cobertura >= 80% em `Domain/Menu` e `Application/Menu`.
- [ ] O controller não importa mais `FoodMenuVs*`, `FoodMenuMeal*` nem `FoodIngredient`.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Foods
composer test:integration -- --filter "FoodMenuWriteGoldenMaster|FoodMenuWriteParity"
git status --short tests/_data/foods-golden-master        # esperado: vazio (snapshot não mudou)
git grep -nE "FoodMenuVs|FoodMenuMeal|FoodIngredient" -- app/modules/foods/controllers   # esperado: sem resultados
```
Teste de navegador (criar, editar e excluir cardápio) segue `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação; o card 19 já cobre os fluxos.

## Handoff
_Preenchido por quem executar._
