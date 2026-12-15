---
id: R5-FOODS-06
title: "foods (SEC-6): FoodalertController, ReportsController e DefaultController: papéis por TagUtils, relatórios protegidos e DefaultController fechado"
release: R5
module: foods
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-05]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/foods/controllers/FoodalertController.php
  - app/modules/foods/controllers/ReportsController.php
  - app/modules/foods/controllers/DefaultController.php
  - app/modules/foods/views/foodalert/index.php
  - app/config/public-routes/foods.php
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
  - app/modules/foods/views/reports/**
  - app/modules/foods/views/default/**
  - app/modules/foods/models/FoodExpirationAlertGroup.php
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
  - "php scripts/inventory-actions.php --module=foods: zero controllers sem accessControl e zero actions 'none' ou 'public'"
  - "python tests/acceptance/R5FoodsAccessSmoke.py: visitante 302, perfil fora do mapa 403, relatório de id inexistente 404, 0 falhas (blocos foodalert, reports e default)"
  - "git grep -nE \"authManager|getAuthManager\" -- app/modules/foods/controllers   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-06 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-06: foods (SEC-6): FoodalertController, ReportsController e DefaultController: papéis por TagUtils, relatórios protegidos e DefaultController fechado

## Contexto
Fecha o pacote SEC com os três controllers pequenos. Juntos têm 390 linhas e 9 actions:
- **`FoodalertController`** (`app/modules/foods/controllers/FoodalertController.php`, 240 linhas, 5 actions): já tem `accessControl`, `postOnly + delete` e `deny` final (≈L11–46), escola da sessão em `loadModel` (≈L231–239, 404 para grupo de outra escola) e `assignFoods` com bind (≈L164–200). O que falta: o papel é conferido **dentro de cada action** por `assertCanManageAlerts()` (≈L143–155) com `authManager->checkAccess(...)` direto, que a seção 2 (achado 6) do plano manda trocar por `TagUtils::checkAccess` na regra. A comparação `$model->school_fk !== Yii::app()->user->school` (≈L234) é estrita: se um lado vier `int` e o outro `string` o grupo da própria escola dá 404; o teste do card cobre os dois tipos. `index.php` imprime o flash sem escape (≈L22 e ≈L25). Papéis de hoje: manager, nutritionist, admin e foodServiceWorker (sem superuser: acrescente).
- **`ReportsController`** (`.../ReportsController.php`, 82 linhas, 2 actions `foodMenuReport` e `shoppingListReport`): **sem `filters()`**, `access: none`, na baseline. `foodMenuReport($id)` (≈L6–58) já responde 404 para cardápio inexistente, mas usa `SchoolIdentification::model()->findByPk(Yii::app()->user->school)->location` sobre possível `null` (usuário sem escola) e `EdcensoCity::...->name` sobre `null`. `shoppingListReport` (≈L60–81) idem. Os dois mostram dado da rede e a escola da sessão: `LEITURA`.
- **`DefaultController`** (68 linhas, `index` e `create`): é uma **cópia antiga** de `FoodmenuController::actionCreate` (sem `stages` e sem `include_saturday`) e `index` renderiza uma tela com botões sem ação. Nenhum menu, view nem JS aponta para `foods/default/*` (o `FoodsModule` tem `defaultController = 'foodmenu'`); `create` está na baseline de acesso e é uma **escrita aberta a visitante**; o PHPStan já acusa `createFoodMenuRelations()` inexistente (≈L61, entrada em `phpstan/baseline/foods.neon`). É código morto: aqui ele só é **fechado**; a remoção é o R5-FOODS-12 (pergunta 4).

`app/config/public-routes/foods.php` está em `return []` e traz um comentário `REVISAR` sobre `foodnotice/*` e `farmer/default/*` que já foi atendido pelos cards 03 e 04; reescreva o comentário: **nenhuma rota do foods é pública**.

**Mapa de papéis (proposta, a confirmar na pergunta 1 do épico; para afrouxar, mude só as constantes):** `LEITURA` = SUPERUSER, ADMIN, MANAGER, READER, NUTRITIONIST e FOOD_SERVICE_WORKER (os papéis que o menu `themes/default/views/layouts/menus/_admin_menu.php` ≈L248–253 mostra para a Merenda); `ESCRITA_CARDAPIO` = SUPERUSER, ADMIN e NUTRITIONIST (a tarefa `TASK_FOODS_MENU_MANAGE` só é concedida pelo `RbacSeeder` ao ADMIN e ao NUTRITIONIST); `ESCRITA_ESTOQUE` = SUPERUSER, ADMIN, MANAGER, NUTRITIONIST e FOOD_SERVICE_WORKER (o servidor de hoje aceita qualquer logado; a mesma lista que o `FoodalertController::assertCanManageAlerts` já usa, mais o superuser). Regra: `'users' => ['@']` mais `'expression' => 'TagUtils::checkAccess([TRole::...])'`, como no R0-SYSADMIN-01. **Não** use `Yii::app()->user->checkAccess()`, `authManager->checkAccess()` direto nem o nome de usuário `admin` (`'users' => ['admin']` compara o nome do usuário).

## Objetivo
Nenhum controller do foods fica sem `accessControl`; o papel dos alertas sai do corpo das actions para a regra; os relatórios e o `DefaultController` exigem papel.

## Passos
1. **Matriz de partida:** blocos `foodalert`, `reports` e `default` no smoke; guarde no Handoff. O smoke (`tests/acceptance/R5FoodsAccessSmoke.py`, no formato de `tests/acceptance/R4ClassroomAccessSmoke.py`: usuários `teste_*`, `TAG_BASE_URL`, `TAG_TEST_PASSWORD`, `TAG_HOST_HEADER`) **nasce no card 02 e cada card SEC seguinte acrescenta o seu controller**; só envia POST com corpo mínimo e **nunca** chama action de gravação com perfil autorizado.
2. `FoodalertController`: mova a checagem para `accessRules()` (`'@'` + `TagUtils::checkAccess([SUPERUSER, ADMIN, MANAGER, NUTRITIONIST, FOOD_SERVICE_WORKER])` para as 5 actions) e **apague** `assertCanManageAlerts()` e as 5 chamadas, sem mudar a mensagem 403. Troque o `echo` dos flashes de `index.php` por `CHtml::encode`. O 404 de `loadModel` passa a comparar `(string)` dos dois lados.
3. `ReportsController`: `filters()` com `'accessControl'`; `accessRules()` com `LEITURA` para as duas actions e `deny` final. `foodMenuReport`: `ctype_digit($id)` (senão 400); escola ou cidade inexistente não derruba a action (use `?->` e exiba vazio; o layout `reportsclean` já suporta). Formato do relatório não muda.
4. `DefaultController`: `filters()` com `'accessControl'` e `accessRules()` só com `ESCRITA_CARDAPIO` para `index` e `create` e `deny` final (a action fica fechada, sem remover; ver R5-FOODS-12). Não corrija o `createFoodMenuRelations()` inexistente: é código morto.
5. Reescreva o comentário de `app/config/public-routes/foods.php` (mantenha `return [];`).
6. Regere as rotas e ajuste `phpstan/baseline/foods.neon`. `tests/_data/access-baseline.json` guarda 37 rotas de `foods/*` sem proteção; o `AccessPolicyCoverageTest` só aceita que ela **encolha**. Depois de proteger o controller, rode `ACCESS_BASELINE_UPDATE=1 composer test:integration -- --filter AccessPolicyCoverage` e commite só a remoção das rotas do controller do card. É um arquivo **compartilhado com todos os módulos**: **rebase antes do PR**, e os cards SEC de foods rodam em série. Ao fim, **todas** as rotas `foods/*` devem ter saído da baseline. `FoodsAccessRulesTest` completo (todos os 7 controllers: `deny` final, nomes existentes, `postOnly`). O teste `FoodsAccessRulesTest` (integração, sem HTTP, no formato do `ClassroomAccessRulesTest`) **nasce no card 02 e cada card SEC seguinte acrescenta o seu controller**: carrega `accessRules()` e `filters()`, confere o `deny` final, que todo nome de action da regra existe no controller, que cada action real cai num grupo e que `delete` e as actions de estado têm `postOnly`.

## Fora de escopo
- Remover o `DefaultController` e as views `default/` (R5-FOODS-12).
- Mover as consultas SQL dos relatórios para `app/src` (R5-FOODS-15).
- Mudar o layout, o conteúdo ou a impressão dos relatórios (CSS e JS: cards 26 e 30).
- Regras de alerta de validade (R5-FOODS-18).

## Critérios de aceite
- [ ] `php scripts/inventory-actions.php --module=foods`: `withoutAccessControl` 0, `publicRoutes` 0.
- [ ] Matriz perfil × rota × escola registrada no Handoff (antes e depois), com os usuários `teste_*` de `docs/seed_usuarios_teste.md` (`teste_superuser`, `teste_admin`, `teste_manager`, `teste_reader`, `teste_nutritionist`, `teste_foodserviceworker`, `teste_instructor`, `teste_guardian`): visitante 302 (401 em AJAX), perfil fora do mapa 403, perfil do mapa 200 em `foodalert/*`, `reports/*` e `default/*`.
- [ ] `grep` por `authManager`/`getAuthManager` nos controllers do foods não retorna nada.
- [ ] `foodMenuReport&id=abc` responde 400 e `&id=<inexistente>` responde 404, para papel autorizado.
- [ ] Toda rota `foods/*` saiu de `tests/_data/access-baseline.json` e o `FoodsAccessRulesTest` cobre os 7 controllers.
- [ ] O comentário de `public-routes/foods.php` diz que nenhuma rota é pública, e o arquivo segue `return [];`.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter "FoodsAccessRules|AccessPolicyCoverage"
php scripts/inventory-actions.php --module=foods   # esperado: totals.withoutAccessControl 0, publicRoutes 0

curl -i "http://localhost/?r=foods/reports/shoppingListReport"                 # visitante: 302
curl -i -X POST "http://localhost/?r=foods/default/create" -d "foodMenu[description]=x"   # visitante: 302 (antes: gravava)
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<teste_guardian>" "http://localhost/?r=foods/foodalert/index"   # 403
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<teste_superuser>" "http://localhost/?r=foods/foodalert/index"  # 200 (antes: 403, o superuser não estava na lista)
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R5FoodsAccessSmoke.py   # esperado: APROVADO, 0 falhas
```

## Handoff
_Preenchido por quem executar._
