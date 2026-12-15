---
id: R5-FOODS-03
title: "foods (SEC-3): FoodmenuController com accessControl, papéis, delete só por POST e entradas do cardápio validadas"
release: R5
module: foods
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/foods/controllers/FoodmenuController.php
  - app/modules/foods/views/foodmenu/index.php
  - app/modules/foods/views/foodmenu/viewlunch.php
  - app/modules/foods/views/foodmenu/studentAllergies.php
  - tests/_data/access-baseline.json
  - tests/Integration/Foods/Security/FoodsAccessRulesTest.php
  - tests/acceptance/R5FoodsAccessSmoke.py
  - phpstan/baseline/foods.neon
  - app/modules/foods/FoodsRoutes.php
  - frontend/routes/foods.js
read_only:
  - app/components/utils/TagUtils.php
  - app/components/Controller.php
  - app/components/auth/TRole.php
  - app/components/auth/RbacSeeder.php
  - scripts/lib/Inventory/AccessRuleEvaluator.php
  - tests/Integration/Shared/AccessPolicyCoverageTest.php
  - themes/default/views/layouts/menus/_admin_menu.php
  - docs/seed_usuarios_teste.md
  - app/modules/foods/models/**
  - app/models/**
  - app/modules/foods/services/FoodMenuService.php
  - app/modules/foods/usecases/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer lint && composer analyse"
  - "composer test:integration -- --filter FoodsAccessRules"
  - "composer test:integration -- --filter AccessPolicyCoverage"
  - "php scripts/inventory-actions.php --module=foods: FoodmenuController com hasAccessControl true e nenhuma action 'none' ou 'public'"
  - "python tests/acceptance/R5FoodsAccessSmoke.py: visitante 302, perfil fora do mapa 403, delete por GET 400, 0 falhas (bloco foodmenu)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-03 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-03: foods (SEC-3): FoodmenuController com accessControl, papéis, delete só por POST e entradas do cardápio validadas

## Contexto
O `FoodmenuController` (`app/modules/foods/controllers/FoodmenuController.php`, 554 linhas, 13 actions) **não tem `filters()` nem `accessRules()`**: todas as 13 actions são `access: none` e estão na baseline de acesso (≈12 rotas; `viewlunch` é a `defaultAction` e a entrada do menu da Merenda). Tudo isto vale para visitante hoje, em `CSRF_MODE`/`ACCESS_POLICY_MODE` em modo log:
- **Escrita aberta:** `create` (≈L13–94, POST AJAX do cardápio, responde 201), `update` (≈L101–201) e `delete` (≈L238–271, **por GET**, sem `postOnly`; a tela usa `CButtonColumn`, que faz POST, mas o servidor não exige).
- **Dados de aluno aberto:** `studentAllergies` (≈L323–364) lista nome, turma e alergias dos alunos da escola e do ano da sessão, e `viewLunch` (≈L277–317) conta alunos por turno. São dado de saúde de aluno: papel obrigatório.
- **Actions que não são rota:** `getTacoFoods` (≈L203), `getMealType` (≈L515) e `getFoodMeasurement` (≈L537) devolvem arrays para `create` e `update` chamarem (`$this->actionGetMealType()`); como URL não imprimem nada. Viram métodos privados no card R5-FOODS-15 (service de consulta); aqui ficam fora de qualquer regra `allow`.
- **Erros de entrada (500 em vez de 400):** `create` e `update` fazem `foreach` sobre `$request['stages']` sem checar, `FoodPublicTarget::findByPk(...)->id` sobre `null` (≈L80–83 e ≈L159–160), `update` usa `DateTime::createFromFormat(...)->format()` sobre `false` com data inválida (≈L148–149), `delete` usa `$modelFoodMenu->id` sobre `null` (≈L244), `getFood` usa `$food->id` sobre `null` (≈L222). `create` e `update` gravam as relações sem verificar o retorno dos `save()`.
- `admin` (≈L451) atribui `$_GET['FoodMenu']` ao model e **não tem view** (500); nenhum link a chama.
- SQL: os 7 `createCommand` já usam `bindParam` (conferido; `actionsWithRawSql: 3` no inventário é falso positivo de "SQL em texto"); nada para trocar por bind aqui.
- Dado: cardápios são da **rede** (sem escola); `viewLunch` e `studentAllergies` usam `Yii::app()->user->school` e `->year` da sessão.
- `foodmenu/index.php` ≈L47 imprime o flash sem escape.

**Mapa de papéis (proposta, a confirmar na pergunta 1 do épico; para afrouxar, mude só as constantes):** `LEITURA` = SUPERUSER, ADMIN, MANAGER, READER, NUTRITIONIST e FOOD_SERVICE_WORKER (os papéis que o menu `themes/default/views/layouts/menus/_admin_menu.php` ≈L248–253 mostra para a Merenda); `ESCRITA_CARDAPIO` = SUPERUSER, ADMIN e NUTRITIONIST (a tarefa `TASK_FOODS_MENU_MANAGE` só é concedida pelo `RbacSeeder` ao ADMIN e ao NUTRITIONIST); `ESCRITA_ESTOQUE` = SUPERUSER, ADMIN, MANAGER, NUTRITIONIST e FOOD_SERVICE_WORKER (o servidor de hoje aceita qualquer logado; a mesma lista que o `FoodalertController::assertCanManageAlerts` já usa, mais o superuser). Regra: `'users' => ['@']` mais `'expression' => 'TagUtils::checkAccess([TRole::...])'`, como no R0-SYSADMIN-01. **Não** use `Yii::app()->user->checkAccess()`, `authManager->checkAccess()` direto nem o nome de usuário `admin` (`'users' => ['admin']` compara o nome do usuário).

## Objetivo
Toda action do `FoodmenuController` exige login e papel, `delete` só por POST, e as entradas de `create`, `update`, `delete` e `getFood` respondem 400/404 em vez de 500.

## Passos
1. **Matriz de partida:** acrescente o bloco `foodmenu` ao `R5FoodsAccessSmoke.py` e rode contra o código atual; guarde a resposta de cada perfil nas 13 actions no Handoff. O smoke (`tests/acceptance/R5FoodsAccessSmoke.py`, no formato de `tests/acceptance/R4ClassroomAccessSmoke.py`: usuários `teste_*`, `TAG_BASE_URL`, `TAG_TEST_PASSWORD`, `TAG_HOST_HEADER`) **nasce no card 02 e cada card SEC seguinte acrescenta o seu controller**; só envia POST com corpo mínimo e **nunca** chama action de gravação com perfil autorizado.
2. `filters()` com `'accessControl'` e `'postOnly + delete'`; `accessRules()` com: `LEITURA` para `index`, `viewLunch`, `studentAllergies`, `getMealsOfWeek`, `getFood`, `getPublicTarget`; `ESCRITA_CARDAPIO` para `create`, `update`, `delete`; **`deny` final**. `admin`, `getTacoFoods`, `getMealType` e `getFoodMeasurement` ficam sem `allow`. O gabarito do `studentAllergies` e do `viewLunch` é `LEITURA` (decisão 1 do épico; sem decisão, essa lista).
3. Validação mínima, **sem mudar o fluxo feliz**: `create` e `update` respondem 400 (JSON `error`) se `stages` não for array não vazio, se o público-alvo não existir ou se a data não casar com `d/m/Y`; `update` e `delete` respondem 404 se o cardápio não existir (`loadModel` já faz no `update`); `getFood` responde 404 se o alimento não existir. Cada ramo de erro **desfaz a transação** que a action abriu. Os formatos de resposta de sucesso (201 em `create`, 200 em `update`, redirect em `delete`) não mudam.
4. Troque o `echo` do flash de `foodmenu/index.php` ≈L47 por `CHtml::encode`, e confira em `viewlunch.php` e `studentAllergies.php` que nada vindo do banco sai sem escape (relate o que achar).
5. Regere as rotas e ajuste `phpstan/baseline/foods.neon` (só remoções). `tests/_data/access-baseline.json` guarda 37 rotas de `foods/*` sem proteção; o `AccessPolicyCoverageTest` só aceita que ela **encolha**. Depois de proteger o controller, rode `ACCESS_BASELINE_UPDATE=1 composer test:integration -- --filter AccessPolicyCoverage` e commite só a remoção das rotas do controller do card. É um arquivo **compartilhado com todos os módulos**: **rebase antes do PR**, e os cards SEC de foods rodam em série.
6. `FoodsAccessRulesTest` (bloco `Foodmenu`) e o teste de que `delete` por GET responde 400. O teste `FoodsAccessRulesTest` (integração, sem HTTP, no formato do `ClassroomAccessRulesTest`) **nasce no card 02 e cada card SEC seguinte acrescenta o seu controller**: carrega `accessRules()` e `filters()`, confere o `deny` final, que todo nome de action da regra existe no controller, que cada action real cai num grupo e que `delete` e as actions de estado têm `postOnly`.

## Fora de escopo
- Extrair `FoodMenuService` e as consultas para `app/src/Foods` (R5-FOODS-14 e 15).
- Remover `admin` e as três actions-auxiliares (R5-FOODS-15, se a pergunta 3 aprovar).
- Mudar regra de cardápio, per capita ou lista de compras.
- A migração do JS e do CSS (cards 21 a 30).

## Critérios de aceite
- [ ] `FoodmenuController` tem `filters()` com `accessControl` e `postOnly + delete`, e `accessRules()` com `deny` final.
- [ ] Matriz perfil × rota × escola registrada no Handoff (antes e depois), com os usuários `teste_*` de `docs/seed_usuarios_teste.md` (`teste_superuser`, `teste_admin`, `teste_manager`, `teste_reader`, `teste_nutritionist`, `teste_foodserviceworker`, `teste_instructor`, `teste_guardian`): visitante 302 (401 em AJAX), perfil fora do mapa 403, perfil do mapa 200 em `viewLunch`, `studentAllergies`, `create`, `update` e `delete`.
- [ ] `delete` por GET responde 400 e não apaga; por POST com papel `ESCRITA_CARDAPIO` continua apagando.
- [ ] `create` sem `stages`, `update` com data inválida, `delete` de id inexistente e `getFood` de alimento inexistente respondem 400 ou 404 (nenhum 500), sem deixar linha parcial em `food_menu*`.
- [ ] As rotas `foods/foodmenu/*` saíram da baseline de acesso; `AccessPolicyCoverageTest` e `FoodsAccessRulesTest` verdes.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter "FoodsAccessRules|AccessPolicyCoverage"
php scripts/inventory-actions.php --module=foods   # FoodmenuController: hasAccessControl true

curl -i "http://localhost/?r=foods/foodmenu/viewLunch"                      # visitante: 302
curl -i -X POST "http://localhost/?r=foods/foodmenu/delete&id=1"            # visitante: 302
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<teste_nutritionist>" "http://localhost/?r=foods/foodmenu/delete&id=<cardápio do teste>"   # GET: esperado 400, e o cardápio continua existindo
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<teste_guardian>" "http://localhost/?r=foods/foodmenu/studentAllergies"                    # esperado 403
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R5FoodsAccessSmoke.py   # esperado: APROVADO, 0 falhas
```
Não rode o ramo de gravação de `create`, `update` e `delete` com perfil autorizado no smoke.

## Handoff
_Preenchido por quem executar._
