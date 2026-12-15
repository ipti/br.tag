---
id: R5-FOODS-05
title: "foods (SEC-5): FoodinventoryController: papéis, estoque só da escola da sessão (IDOR) e actions sem uso fechadas"
release: R5
module: foods
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-04]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/foods/controllers/FoodinventoryController.php
  - app/modules/foods/views/foodinventory/_form.php
  - app/modules/foods/resources/inventory/_initialization.js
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
  - app/modules/foods/models/FoodInventory.php
  - app/modules/foods/resources/inventory/functions.js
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
  - "php scripts/inventory-actions.php --module=foods: FoodinventoryController sem action 'public' nem 'none'"
  - "python tests/acceptance/R5FoodsAccessSmoke.py: visitante 302, perfil fora do mapa 403, estoque de outra escola 404, 0 falhas (bloco foodinventory)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-05 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-05: foods (SEC-5): FoodinventoryController: papéis, estoque só da escola da sessão (IDOR) e actions sem uso fechadas

## Contexto
O `FoodinventoryController` (`app/modules/foods/controllers/FoodinventoryController.php`, 403 linhas, 15 actions) **tem** `accessControl`, `postOnly + delete` e `deny` final (≈L8–57), mas:
- **Visitante em `index` e `view`** (regra `'*'` ≈L41–44; a primeira regra lista `index` para `'@'`, a segunda a libera a todos). `view` mostra o registro por id (`view.php`, gii) a visitante.
- **Nenhum papel:** `'@'` libera as 11 actions de estoque a qualquer logado, inclusive `teste_guardian` e `teste_instructor`.
- **Estoque de outra escola (IDOR de escrita e leitura):** `saveStockSpent` (≈L162–183), `saveStockReceived` (≈L149–160), `updateFoodInventoryStatus` (≈L265–273) e `deleteStockSpent` (≈L185–195, **apaga todas as saídas do lote**) buscam o `FoodInventory` por `id` do POST **sem conferir `school_fk` da sessão**; `getFoodInventory` (≈L227–263) e `getStockMovement` (≈L197–225) filtram pela escola. `saveStock` (≈L89–142) grava a escola da sessão, correto.
- **Atribuição em massa de `school_fk`:** `create` (≈L279), `update` (≈L303) e `index` (≈L341) fazem `$model->attributes = $_POST['FoodInventory']`; no `FoodInventory` o `school_fk` tem regra (`required`, `length`), então é atribuível: dá para criar ou mover estoque para outra escola.
- **Valor livre:** `saveStockSpent` subtrai qualquer `amount` (negativo, maior que o saldo) e **sempre** grava `status = 'Emfalta'` (≈L170); `updateFoodInventoryStatus` aceita `status` qualquer; `saveStock` não valida `amount`, `measurementUnit` nem a data (`strtotime` inválido vira `1970-01-01`). Isso é regra de negócio e é **preservado** (golden master do card 11); aqui só entram os limites de segurança (escola e tipo do campo).
- **Nome morto na regra:** `checkFoodInventorySpent` não existe. **Sem chamador** (nenhum JS, view ou menu): `view`, `create`, `update`, `delete`, `admin` (gii), `saveStockReceived` e `deleteStockSpent`. As views `admin.php`, `_search.php`, `_view.php`, `view.php` e `update.php` são restos do gii; `admin.php` traz um `registerScript` de busca (conta em `metrics/baseline/foods.json`).
- `getIsNutritionist` (≈L144) imprime o resultado de `checkAccess` (`1` ou vazio); o JS só usa para desabilitar o botão de status do nutricionista, **no navegador** (o servidor não impede).
- `foodinventory/_form.php` tem 3 `<form method="post">` (≈L90, L113, L184) enviados por JS/AJAX; a baseline de CSRF (`tests/_data/csrf-forms-baseline.json`) está vazia, então confirme o token no POST AJAX como nos cards anteriores.

O que não é escola: o catálogo `Food` e o alerta de validade por escola (`foodalert`, card 06).

**Mapa de papéis (proposta, a confirmar na pergunta 1 do épico; para afrouxar, mude só as constantes):** `LEITURA` = SUPERUSER, ADMIN, MANAGER, READER, NUTRITIONIST e FOOD_SERVICE_WORKER (os papéis que o menu `themes/default/views/layouts/menus/_admin_menu.php` ≈L248–253 mostra para a Merenda); `ESCRITA_CARDAPIO` = SUPERUSER, ADMIN e NUTRITIONIST (a tarefa `TASK_FOODS_MENU_MANAGE` só é concedida pelo `RbacSeeder` ao ADMIN e ao NUTRITIONIST); `ESCRITA_ESTOQUE` = SUPERUSER, ADMIN, MANAGER, NUTRITIONIST e FOOD_SERVICE_WORKER (o servidor de hoje aceita qualquer logado; a mesma lista que o `FoodalertController::assertCanManageAlerts` já usa, mais o superuser). Regra: `'users' => ['@']` mais `'expression' => 'TagUtils::checkAccess([TRole::...])'`, como no R0-SYSADMIN-01. **Não** use `Yii::app()->user->checkAccess()`, `authManager->checkAccess()` direto nem o nome de usuário `admin` (`'users' => ['admin']` compara o nome do usuário).

## Objetivo
O estoque só é lido e alterado por quem tem papel e **somente da escola da sessão**; as actions sem uso ficam fechadas.

## Passos
1. **Matriz de partida:** bloco `foodinventory` no smoke; guarde no Handoff. Para o cenário de outra escola use dois usuários presos a escolas diferentes (`manager`, `coordinator` e `foodServiceWorker` ficam presos a **uma** escola em `users_school`; ver `docs/seed_usuarios_teste.md`). O smoke (`tests/acceptance/R5FoodsAccessSmoke.py`, no formato de `tests/acceptance/R4ClassroomAccessSmoke.py`: usuários `teste_*`, `TAG_BASE_URL`, `TAG_TEST_PASSWORD`, `TAG_HOST_HEADER`) **nasce no card 02 e cada card SEC seguinte acrescenta o seu controller**; só envia POST com corpo mínimo e **nunca** chama action de gravação com perfil autorizado.
2. `accessRules()`: `LEITURA` para `index`, `getFoodAlias`, `getFoodInventory`, `getStockMovement`, `getIsNutritionist`; `ESCRITA_ESTOQUE` para `saveStock`, `saveStockSpent`, `updateFoodInventoryStatus`; `deny` final (tire `checkFoodInventorySpent`, a regra `'*'` de `index` e `view`, e o `'users' => ['admin']`). As sete actions sem chamador **não entram em nenhuma regra `allow`**; a remoção é do R5-FOODS-18 (pergunta 3).
3. Método privado `loadStockOfSession($id)`: `ctype_digit`, `findByPk`, `school_fk` igual a `Yii::app()->user->school`, senão 404 (não revela que existe). Use em `saveStockSpent`, `updateFoodInventoryStatus` e (se mantidas) `saveStockReceived` e `deleteStockSpent`. **Não** crie classe em `app/src` aqui: a política de escola vira Domain no R5-FOODS-18.
4. Tire a atribuição em massa de `create`, `update` e `index` (a action `index` só renderiza a tela; se `create`, `update` e `index` ficarem sem `allow`, o ponto é moot e vai para o Handoff).
5. Tipo, não negócio: `status` de `updateFoodInventoryStatus` só aceita `Disponivel`, `Acabando` ou `Emfalta` (os valores que o JS envia, conferir em `resources/inventory/_initialization.js`); `amount` de `saveStockSpent` e `saveStock` precisa ser numérico. O comportamento de saldo (negativo permitido, `Emfalta` sempre) **fica como está**.
6. CSRF dos POST AJAX (`saveStock`, `saveStockSpent`, `updateFoodInventoryStatus`): confirme o `X-CSRF-Token` (R2-SEC-06) e registre. Se faltar, acrescente o header no `$.ajax` em `resources/inventory/_initialization.js` (no `write_scope` só por isso; a migração do arquivo é o R5-FOODS-23).
7. Regere as rotas, ajuste `phpstan/baseline/foods.neon` e a baseline de acesso. `tests/_data/access-baseline.json` guarda 37 rotas de `foods/*` sem proteção; o `AccessPolicyCoverageTest` só aceita que ela **encolha**. Depois de proteger o controller, rode `ACCESS_BASELINE_UPDATE=1 composer test:integration -- --filter AccessPolicyCoverage` e commite só a remoção das rotas do controller do card. É um arquivo **compartilhado com todos os módulos**: **rebase antes do PR**, e os cards SEC de foods rodam em série. `FoodsAccessRulesTest` (bloco `Foodinventory`). O teste `FoodsAccessRulesTest` (integração, sem HTTP, no formato do `ClassroomAccessRulesTest`) **nasce no card 02 e cada card SEC seguinte acrescenta o seu controller**: carrega `accessRules()` e `filters()`, confere o `deny` final, que todo nome de action da regra existe no controller, que cada action real cai num grupo e que `delete` e as actions de estado têm `postOnly`.

## Fora de escopo
- Services de estoque e a política de escola em Domain (R5-FOODS-18).
- Corrigir o saldo negativo, o `Emfalta` fixo e a data inválida (regra de negócio; divergências aceitas no card 11).
- Remover as actions e views do gii (R5-FOODS-18).
- Nutricionista somente leitura no servidor (pergunta 9).

## Critérios de aceite
- [ ] Visitante não chega a nenhuma action (302, ou 401 em AJAX); `index` e `view` saíram de `'*'`.
- [ ] Matriz perfil × rota × escola registrada no Handoff (antes e depois), com os usuários `teste_*` de `docs/seed_usuarios_teste.md` (`teste_superuser`, `teste_admin`, `teste_manager`, `teste_reader`, `teste_nutritionist`, `teste_foodserviceworker`, `teste_instructor`, `teste_guardian`): visitante 302 (401 em AJAX), perfil fora do mapa 403, perfil do mapa 200 nas 15 actions; as sete sem chamador respondem 403 a todos os perfis.
- [ ] Com dois usuários de escolas diferentes: `saveStockSpent`, `updateFoodInventoryStatus` e (se mantidas) `deleteStockSpent` sobre o estoque da outra escola respondem 404 e **não alteram** `food_inventory` (conferido por SELECT antes e depois).
- [ ] Nenhuma atribuição em massa de `$_POST['FoodInventory']` sobra ativa.
- [ ] As rotas `foods/foodinventory/*` saíram da baseline de acesso; `AccessPolicyCoverageTest` e `FoodsAccessRulesTest` verdes.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter "FoodsAccessRules|AccessPolicyCoverage"

curl -i "http://localhost/?r=foods/foodinventory/index"                  # visitante: 302 (antes: 200)
curl -i "http://localhost/?r=foods/foodinventory/view&id=1"              # visitante: 302
# estoque de outra escola, como teste_manager (escola A) sobre um id de escola B (use dado do seed, nunca de produção)
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<manager escola A>" -X POST "http://localhost/?r=foods/foodinventory/updateFoodInventoryStatus" -d "foodInventoryId=<id escola B>&status=Acabando"   # esperado 404
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R5FoodsAccessSmoke.py   # esperado: APROVADO, 0 falhas
```

## Handoff
_Preenchido por quem executar._
