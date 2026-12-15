---
id: R5-FOODS-02
title: "foods (SEC-2): FoodrequestController com accessControl, papéis, postOnly no delete e validação do POST de criação"
release: R5
module: foods
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R3-SEC-03, R5-REFINE-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/foods/controllers/FoodrequestController.php
  - app/modules/foods/views/foodrequest/_form.php
  - app/modules/foods/views/foodrequest/index.php
  - app/modules/foods/resources/request/_initialization.js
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
  - app/modules/foods/resources/request/functions.js
  - app/modules/farmer/controllers/DefaultController.php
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
  - "php scripts/inventory-actions.php --module=foods: FoodrequestController com hasAccessControl true e nenhuma action 'none' ou 'public'"
  - "python tests/acceptance/R5FoodsAccessSmoke.py: visitante 302, perfil fora do mapa 403, 0 falhas (bloco foodrequest)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-02 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-02: foods (SEC-2): FoodrequestController com accessControl, papéis, postOnly no delete e validação do POST de criação

## Contexto
Primeiro card do pacote SEC por controller e o mais urgente do épico: o `FoodrequestController` (`app/modules/foods/controllers/FoodrequestController.php`, **449 linhas, 11 actions** hoje; eram 632 e 13 no README, porque o R3-FOODS-02 extraiu os services de itens e o R3-API-06 removeu `updateAcceptedFoods` e `updateReceivedFoods`) declara `accessRules()` (≈L5–34) mas **não tem `filters()`**: as regras nunca rodam. O inventário confirma `hasAccessControl: false` e as 11 actions como `access: none`; as 11 constam em `tests/_data/access-baseline.json`.

**Coordenação com o R3-SEC-03** (ainda `pronto`, não executado): ele também edita este controller e `app/config/public-routes/foods.php`, com a premissa antiga (duas actions públicas por Bearer e leituras em `'*'` até haver evidência). Esse card **deve** rodar antes deste (`depends_on`); **releia o controller depois do merge dele**. Se o R3-SEC-03 sair sem a parte do foods (a consolidação pode retirar o `FoodrequestController` do escopo dele, ver pergunta 10 do épico), este card faz tudo. Aqui o fechamento é por papel, não só por login.

**O que está aberto (conferido no código):**
- Regras: `index`, `view`, `getFoodRequest`, `getFarmerRegister`, `getFoodAlias`, `getFoodNotice`, `getFoodNoticeItems` para `'*'`; nomes mortos `getFarmerFoods` e `updateRequestStatus`; `create` e `update` para `'@'`; `delete` para `'users' => ['admin']` (nome de usuário). Falta regra para `admin` e **não há `deny` final**.
- `delete` (≈L393–401) apaga o registro por GET: sem `postOnly`. `update` (≈L377), `index` (≈L403) atribuem `$_POST['FoodRequest']` direto no model; o model aceita `status` e `reference_id` (regras `length`), então um POST forja o status do pedido e o id do Firestore.
- `create` (≈L326–375) é o POST AJAX do formulário: `noticeId`, `requestSchools`, `requestFarmers`, `requestItems` e `requestTitle` entram **sem validação** (`foreach` sobre `null`, `food_id` e `amount` livres), grava pedido, escolas, agricultores e itens sem transação e só depois chama o Firestore (`CreateFoodRequest`).
- Sem tela: `view` tem `view.php` (gii), mas `update` e `admin` **não têm view** (`views/foodrequest/` só traz `_form`, `_view`, `create`, `index`, `view`) e respondem 500. Nenhum JS nem view chama `update`, `delete`, `admin`, `getFarmerRegister` nem `foodrequest/getFoodNotice` (o formulário usa `farmer/default/getFoodNotice`, ≈L45 de `resources/request/_initialization.js`).
- Dado: pedidos são da **rede** (a relação `FoodRequestVsSchoolIdentification` só lista as escolas de destino); `getFoodRequest` devolve todos a quem chamar. Não há escola dona do registro (pergunta 2 do épico).

**Mapa de papéis (proposta, a confirmar na pergunta 1 do épico; para afrouxar, mude só as constantes):** `LEITURA` = SUPERUSER, ADMIN, MANAGER, READER, NUTRITIONIST e FOOD_SERVICE_WORKER (os papéis que o menu `themes/default/views/layouts/menus/_admin_menu.php` ≈L248–253 mostra para a Merenda); `ESCRITA_CARDAPIO` = SUPERUSER, ADMIN e NUTRITIONIST (a tarefa `TASK_FOODS_MENU_MANAGE` só é concedida pelo `RbacSeeder` ao ADMIN e ao NUTRITIONIST); `ESCRITA_ESTOQUE` = SUPERUSER, ADMIN, MANAGER, NUTRITIONIST e FOOD_SERVICE_WORKER (o servidor de hoje aceita qualquer logado; a mesma lista que o `FoodalertController::assertCanManageAlerts` já usa, mais o superuser). Regra: `'users' => ['@']` mais `'expression' => 'TagUtils::checkAccess([TRole::...])'`, como no R0-SYSADMIN-01. **Não** use `Yii::app()->user->checkAccess()`, `authManager->checkAccess()` direto nem o nome de usuário `admin` (`'users' => ['admin']` compara o nome do usuário).

## Objetivo
Toda action do `FoodrequestController` exige login e papel, a escrita só aceita POST com a entrada validada, e a baseline de acesso perde as 11 rotas do controller.

## Passos
1. **Matriz de partida** (antes de mexer): crie `tests/acceptance/R5FoodsAccessSmoke.py` (bloco `foodrequest`) e rode contra o código atual; guarde no Handoff a resposta de cada perfil nas 11 actions. O smoke (`tests/acceptance/R5FoodsAccessSmoke.py`, no formato de `tests/acceptance/R4ClassroomAccessSmoke.py`: usuários `teste_*`, `TAG_BASE_URL`, `TAG_TEST_PASSWORD`, `TAG_HOST_HEADER`) **nasce no card 02 e cada card SEC seguinte acrescenta o seu controller**; só envia POST com corpo mínimo e **nunca** chama action de gravação com perfil autorizado.
2. Acrescente `filters()` com `'accessControl'` e `'postOnly + delete, update'` (só se as actions forem mantidas) e reescreva `accessRules()`: regra de `LEITURA` para `index`, `view`, `getFoodRequest`, `getFoodAlias`, `getFoodNoticeItems`; regra de `ESCRITA_CARDAPIO` para `create`; **`deny` final**. As actions sem chamador (`update`, `delete`, `admin`, `getFarmerRegister`, `getFoodNotice`) **não entram em nenhuma regra `allow`**: o `deny` as nega e o card R5-FOODS-17 as remove se a pergunta 3 aprovar. Tire os dois nomes mortos.
3. `actionCreate`: valide a entrada antes de gravar (`noticeId` inteiro de um edital existente; `requestSchools`, `requestFarmers` e `requestItems` arrays não vazios; `food_id` inteiro, `amount` numérico > 0, `measurementUnit` no ENUM `MeasurementUnit` de `app/src/Foods/Domain`); resposta de erro **400 em JSON com `error`**, sem gravar nada. **Não** mude o fluxo feliz, a ordem das gravações nem a chamada ao Firestore (transação e compensação são decisão da pergunta 6; o R5-FOODS-17 trata). Sem decisão, preserve.
4. `actionIndex` e `actionUpdate`: tire a atribuição em massa de `$_POST['FoodRequest']` (a action `index` só lista; se mantida, `update` só aceita `notice_fk`). Se as actions ficarem negadas, anote no Handoff que o ponto é moot.
5. CSRF: o POST de `create` é AJAX. Confirme no navegador (ou no Playwright do R5-FOODS-19) que ele leva o header `X-CSRF-Token` (`common.js`, R2-SEC-06); se o `$.ajax` de `resources/request/_initialization.js` (≈L195) não levar, acrescente o header **só ali** (o arquivo está no `write_scope` por isso; a migração é o R5-FOODS-25). O formulário `<form method="post">` de `foodrequest/index.php` ≈L77 já tem o token.
6. Regere as rotas se algo for removido (`composer run routes:generate -- foods`; não edite `FoodsRoutes.php` nem `frontend/routes/foods.js` à mão). Atualize `phpstan/baseline/foods.neon` só removendo o que deixou de existir (o arquivo falha com `reportUnmatchedIgnoredErrors`). Mantenha `public-routes/foods.php` em `return []` e apague o comentário `REVISAR` só se o card R5-FOODS-06 ainda não o fez. `tests/_data/access-baseline.json` guarda 37 rotas de `foods/*` sem proteção; o `AccessPolicyCoverageTest` só aceita que ela **encolha**. Depois de proteger o controller, rode `ACCESS_BASELINE_UPDATE=1 composer test:integration -- --filter AccessPolicyCoverage` e commite só a remoção das rotas do controller do card. É um arquivo **compartilhado com todos os módulos**: **rebase antes do PR**, e os cards SEC de foods rodam em série.
7. `FoodsAccessRulesTest` (bloco `Foodrequest`). O teste `FoodsAccessRulesTest` (integração, sem HTTP, no formato do `ClassroomAccessRulesTest`) **nasce no card 02 e cada card SEC seguinte acrescenta o seu controller**: carrega `accessRules()` e `filters()`, confere o `deny` final, que todo nome de action da regra existe no controller, que cada action real cai num grupo e que `delete` e as actions de estado têm `postOnly`.

## Fora de escopo
- Transação, compensação do Firestore e extração do service de criação do pedido (R5-FOODS-17).
- Remover as actions mortas e as views órfãs (R5-FOODS-17, depende da pergunta 3).
- Os endpoints M2M do br-nham (já na API v1, R3-API-05 e R3-API-06) e o Bearer de entrada.
- Escopo por escola nos pedidos (pergunta 2) e as 3 outras controllers (cards 03 a 06).

## Critérios de aceite
- [ ] `FoodrequestController` tem `filters()` com `accessControl` e `accessRules()` com `deny` final; nenhuma regra cita action inexistente.
- [ ] Matriz perfil × rota × escola registrada no Handoff (antes e depois), com os usuários `teste_*` de `docs/seed_usuarios_teste.md` (`teste_superuser`, `teste_admin`, `teste_manager`, `teste_reader`, `teste_nutritionist`, `teste_foodserviceworker`, `teste_instructor`, `teste_guardian`): visitante 302 (401 em AJAX), perfil fora do mapa 403, perfil do mapa 200 em todas as 11 actions (as sem regra `allow` devolvem 403).
- [ ] `create` com corpo vazio, `noticeId` inexistente ou item com `amount` <= 0 responde 400 e **não grava** em `food_request*`.
- [ ] Nenhuma atribuição em massa de `$_POST['FoodRequest']` sobra no controller.
- [ ] As rotas `foods/foodrequest/*` saíram de `tests/_data/access-baseline.json`; `AccessPolicyCoverageTest` e `FoodsAccessRulesTest` verdes.
- [ ] O POST AJAX de `create` leva `X-CSRF-Token` (registrado no Handoff, com a evidência).

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter "FoodsAccessRules|AccessPolicyCoverage"
php scripts/inventory-actions.php --module=foods   # FoodrequestController: hasAccessControl true, actions 'authenticated' ou 'restricted'

# visitante, sem cookie
curl -i "http://localhost/?r=foods/foodrequest/getFoodRequest"                 # esperado: 302 para site/login
curl -i -X POST "http://localhost/?r=foods/foodrequest/create" -d "noticeId=1"  # esperado: 302 (visitante)
# logado como teste_instructor (fora do mapa) e como teste_nutritionist, em GET
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão>" "http://localhost/?r=foods/foodrequest/getFoodRequest"   # instrutor: 403; nutricionista: 200
# POST de criação com corpo inválido, como teste_nutritionist (NÃO use corpo válido)
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão>" -H "X-Requested-With: XMLHttpRequest" -X POST "http://localhost/?r=foods/foodrequest/create" -d "noticeId=999999"   # esperado: 400
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R5FoodsAccessSmoke.py   # esperado: APROVADO, 0 falhas
```

## Handoff
_Preenchido por quem executar._
