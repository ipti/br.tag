---
id: R5-FOODS-12
title: "foods (SVC-1): unificar FoodMenu e FoodIngredient, apagar a linha em branco dos models e remover o DefaultController morto"
release: R5
module: foods
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-06, R5-FOODS-07]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3 e B4, services e porta do Firestore) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/modules/foods/models/FoodMenu.php
  - app/modules/foods/models/FoodIngredient.php
  - app/modules/foods/models/FarmerRegister.php
  - app/modules/foods/models/FoodNotice.php
  - app/modules/foods/controllers/DefaultController.php
  - app/modules/foods/views/default/**
  - app/modules/foods/FoodsRoutes.php
  - frontend/routes/foods.js
  - phpstan/baseline/foods.neon
  - metrics/baseline/foods.json
  - tests/Integration/Foods/Security/FoodsAccessRulesTest.php
  - tests/Integration/Foods/Infrastructure/FoodsModelsResolutionTest.php
  - tests/_data/access-baseline.json
read_only:
  - app/models/FoodMenu.php
  - app/models/FoodIngredient.php
  - app/config/parts/imports.php
  - app/src/Foods/Infrastructure/Yii/FoodsModels.php
  - app/modules/foods/FoodsModule.php
  - app/models/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer lint && composer analyse"
  - "composer test:integration -- --filter \"FoodsModelsResolution|FoodMenuWriteGoldenMaster|FoodsAccessRules|AccessPolicyCoverage\""
  - "git grep -nE \"^class (FoodMenu|FoodIngredient)\\b\" -- app   (uma ocorrência de cada, ambas em app/models)"
  - "head -c 5 app/modules/foods/models/FarmerRegister.php   (começa em '<?php', sem byte antes)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-12 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-12: foods (SVC-1): unificar FoodMenu e FoodIngredient, apagar a linha em branco dos models e remover o DefaultController morto

## Contexto
Três limpezas **dentro do módulo** (nenhuma toca `app/models/**`, que tem dono), que o épico listava e que a leitura do código resolve sem card de contrato:

1. **`FoodMenu` e `FoodIngredient` duplicados.** Existem em `app/models/` (3,7 KB e 4,5 KB) e em `app/modules/foods/models/` (3,5 KB e 4,2 KB). Quem vale é decidido pela ordem de `app/config/parts/imports.php`: `application.models.*` vem **antes** do import do módulo, então em toda requisição web, console e teste a classe da **raiz vence** (o próprio `imports.php` avisa, e o R3-FOODS-02 teve de importar os models do foods um a um em `FoodsModels::load()` por causa disso). A diferença confirma: a cópia da raiz é a atual e a do módulo é **velha** (a raiz tem `include_saturday` e `portion`/`measurement_for_unit`; o módulo não tem). Portanto a resolução é **apagar as duas cópias do módulo**: nenhuma mudança de comportamento, nenhum arquivo com dono tocado. `FoodsModels::CLASSES` não lista nenhuma das duas, então não muda.
2. **Linha em branco antes do `<?php`** em `app/modules/foods/models/FarmerRegister.php` e `FoodNotice.php` (o R3-FOODS-02 achou e contornou com um buffer no controller: quando o autoload os carrega, esse byte vai para a saída e o PHP deixa de trocar status e `Content-Type`). Os dois arquivos estão no `write_scope` do foods.
3. **`DefaultController`** (`app/modules/foods/controllers/DefaultController.php`, 68 linhas): cópia antiga de `FoodmenuController::actionCreate` e uma tela `index` com botões sem ação; nenhum menu, view ou JS usa `foods/default/*` (o módulo abre em `foodmenu`). O card 06 o **fechou**; aqui ele sai, **só com a aprovação humana da pergunta 4** (apagar arquivo é passo explícito). Sem aprovação, não apague: registre no Handoff e deixe a action fechada. `views/default/_form.php` também registra os scripts legados `menuComponents.js`, `_initialization.js` e `functions.js` (conta 3 em `register_script_file` e 1 em `inline_style`).

## Objetivo
`FoodMenu` e `FoodIngredient` existem uma única vez, os models do módulo começam em `<?php`, e o `DefaultController` morto sai (com aprovação).

## Passos
1. Teste `FoodsModelsResolutionTest` (integração, sem HTTP, antes de apagar): com os imports de `app/config/parts/imports.php` carregados, `(new ReflectionClass('FoodMenu'))->getFileName()` e o de `FoodIngredient` apontam para `app/models/`, e `FoodMenu::model()->tableName()` e os atributos `include_saturday`, `week` existem. Rode e **veja passar antes** de apagar (prova de que nada muda).
2. Apague `app/modules/foods/models/FoodMenu.php` e `FoodIngredient.php`. Rode o golden master do card 07 (`--filter FoodMenuWriteGoldenMaster`): precisa passar **sem tocar nos snapshots**.
3. Tire a linha em branco inicial de `FarmerRegister.php` e `FoodNotice.php` (`head -c 5` deve mostrar `<?php`). **Não** remova ainda o buffer de saída do controller (o `requireNhamToken` do R3-FOODS-02 já saiu com o R3-API-06; confira que não sobrou) e registre no Handoff o que achou.
4. **Passo humano:** confirme no Handoff a aprovação da pergunta 4 (remover `DefaultController`). Com ela: apague `controllers/DefaultController.php` e `views/default/**`, regere as rotas (`composer run routes:generate -- foods`), tire a entrada de `phpstan/baseline/foods.neon` (`createFoodMenuRelations`), o bloco `default` do `FoodsAccessRulesTest`, e atualize `metrics/baseline/foods.json` (`php scripts/frontend-metrics --module=foods --update`, conferir o comando no `composer.json`/README do script). Sem a aprovação, pule este passo e diga isso no Handoff.
5. Rode `ACCESS_BASELINE_UPDATE=1 composer test:integration -- --filter AccessPolicyCoverage` **só se** a baseline ainda listar rotas do foods (não deve, depois do card 06). `tests/_data/access-baseline.json` é compartilhado: **rebase antes do PR**.

## Fora de escopo
- Qualquer arquivo de `app/models/**` (inclusive remover o aviso do `imports.php`: não é preciso).
- Mover os models do foods para `app/src` ou renomeá-los.
- Corrigir a regra de negócio de `FoodMenu` (validação das datas, `week`).
- Reordenar `imports.php` (`app/config/parts/imports.php` não está no escopo).

## Critérios de aceite
- [ ] `git grep -nE "^class (FoodMenu|FoodIngredient)\b" -- app` mostra uma ocorrência de cada, em `app/models/`.
- [ ] `FoodsModelsResolutionTest` e o golden master do card 07 passam antes e depois de apagar, sem mudar snapshot.
- [ ] `FarmerRegister.php` e `FoodNotice.php` começam em `<?php`.
- [ ] Com a aprovação humana registrada: `foods/default/*` não existe mais (rotas, view, baseline do PHPStan e do `frontend-metrics`); sem ela, o Handoff diz que a remoção ficou pendente.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter "FoodsModelsResolution|FoodMenuWriteGoldenMaster|FoodsAccessRules|AccessPolicyCoverage"
git grep -nE "^class (FoodMenu|FoodIngredient)\b" -- app        # esperado: 2 linhas, ambas em app/models
head -c 5 app/modules/foods/models/FarmerRegister.php             # esperado: <?php
php scripts/inventory-actions.php --module=foods                  # com a remoção: 58 actions, 6 controllers
```

## Handoff
_Preenchido por quem executar._
