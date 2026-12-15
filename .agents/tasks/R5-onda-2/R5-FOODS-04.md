---
id: R5-FOODS-04
title: "foods (SEC-4): FoodNoticeController: papéis, ativar e inativar edital por POST, upload do PDF validado e saída escapada"
release: R5
module: foods
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-FOODS-03]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/foods/controllers/FoodnoticeController.php
  - app/modules/foods/views/foodnotice/activateNotice.php
  - app/modules/foods/views/foodnotice/index.php
  - app/modules/foods/resources/notice/activateNotice.js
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
  - app/modules/foods/resources/notice/functions.js
  - app/modules/foods/models/FoodNotice.php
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
  - "php scripts/inventory-actions.php --module=foods: FoodNoticeController sem action 'public' nem 'none'"
  - "python tests/acceptance/R5FoodsAccessSmoke.py: visitante 302, perfil fora do mapa 403, toggle por GET 400, 0 falhas (bloco foodnotice)"
  - "php scripts/check-task-scope --branch=task/R5-FOODS-04 --base=origin/docs/plano-modernizacao"
---

# R5-FOODS-04: foods (SEC-4): FoodNoticeController: papéis, ativar e inativar edital por POST, upload do PDF validado e saída escapada

## Contexto
O `FoodNoticeController` (`app/modules/foods/controllers/FoodnoticeController.php`, 495 linhas, 12 actions) **já tem** `filters()` com `accessControl` e `postOnly + delete`, e `deny` final (≈L14–59). O problema está nas regras:
- **`'*'` (visitante) em 8 actions** (≈L30–43): `index`, `view`, `getTacoFoods`, `getNotice`, `activateNotice`, `toggleNoticeStatus`, `getNoticePdfUrl`, `getShoppingList`. Duas mudam estado: `toggleNoticeStatus` (≈L415–429, **por qualquer método**, lê `id` e `status` do POST; `findByPk` nulo dá 500) e `activateNotice` (página que lista e liga os editais). `getNoticePdfUrl` (≈L137–153) faz chamada HTTP de saída ao br-nham e usa `$existingNotice->reference_id` sobre `null` com id inexistente.
- `delete` e `admin` usam `'users' => ['admin']`, ou seja, o **nome de usuário** `admin`; `delete` na verdade só **inativa** o edital (≈L392–405) e responde sem corpo. `admin` e `view` **não têm view** (500): `views/foodnotice/` só traz `_form`, `activateNotice`, `create`, `index`, `update`.
- **Upload:** `create` e `update` usam `$_FILES['noticePdf']['name']` sem checar existência, tipo ou tamanho (≈L104 e ≈L170) e repassam o arquivo ao br-nham (`uploadFile` ≈L283, `updatePdfFile` ≈L251). O nome vai para `file_name` (varchar 100). Sem validação de PDF.
- **`create` e `update`** recebem o edital como JSON no campo `notice` (`json_decode`), sem checar `noticeItems`; `update` apaga os itens antes de validar o `save()` (≈L174–181).
- **Saída sem escape:** `activateNotice.php` ≈L54 imprime `<?=$notice->name?>` e ≈L58–59 usa `data-noticeId`/`data-noticeStatus` sem escape (nome de edital é texto livre).
- O `fetchPdfUrl` (≈L202–212) só captura `RequestException`; uma falha de conexão (`ConnectException`) sobe como 500 (conferir na versão do Guzzle do `composer.lock`). O token de saída já vem de `FOODS_API_TOKEN_OUT` (R0-INFRA-01); a base `https://southamerica-east1-br-nham-agrigultor.cloudfunctions.net` está fixa no código (≈L128) e é do R5-FOODS-16.

**Mapa de papéis (proposta, a confirmar na pergunta 1 do épico; para afrouxar, mude só as constantes):** `LEITURA` = SUPERUSER, ADMIN, MANAGER, READER, NUTRITIONIST e FOOD_SERVICE_WORKER (os papéis que o menu `themes/default/views/layouts/menus/_admin_menu.php` ≈L248–253 mostra para a Merenda); `ESCRITA_CARDAPIO` = SUPERUSER, ADMIN e NUTRITIONIST (a tarefa `TASK_FOODS_MENU_MANAGE` só é concedida pelo `RbacSeeder` ao ADMIN e ao NUTRITIONIST); `ESCRITA_ESTOQUE` = SUPERUSER, ADMIN, MANAGER, NUTRITIONIST e FOOD_SERVICE_WORKER (o servidor de hoje aceita qualquer logado; a mesma lista que o `FoodalertController::assertCanManageAlerts` já usa, mais o superuser). Regra: `'users' => ['@']` mais `'expression' => 'TagUtils::checkAccess([TRole::...])'`, como no R0-SYSADMIN-01. **Não** use `Yii::app()->user->checkAccess()`, `authManager->checkAccess()` direto nem o nome de usuário `admin` (`'users' => ['admin']` compara o nome do usuário).

## Objetivo
Só os papéis do mapa chegam às actions do edital, ativar e inativar exigem POST, o upload do PDF é validado e nada vindo do banco sai sem escape.

## Passos
1. **Matriz de partida:** bloco `foodnotice` no smoke (as 12 actions, todos os perfis); guarde no Handoff. O smoke (`tests/acceptance/R5FoodsAccessSmoke.py`, no formato de `tests/acceptance/R4ClassroomAccessSmoke.py`: usuários `teste_*`, `TAG_BASE_URL`, `TAG_TEST_PASSWORD`, `TAG_HOST_HEADER`) **nasce no card 02 e cada card SEC seguinte acrescenta o seu controller**; só envia POST com corpo mínimo e **nunca** chama action de gravação com perfil autorizado.
2. `filters()`: acrescente `'postOnly + delete, toggleNoticeStatus'`. `accessRules()`: `LEITURA` para `index`, `getTacoFoods`, `getNotice`, `getShoppingList`, `getNoticePdfUrl`; `ESCRITA_CARDAPIO` para `create`, `update`, `delete`, `activateNotice`, `toggleNoticeStatus`; `deny` final. `view` e `admin` (sem view) ficam sem `allow`. Tire o `'admin'` por nome de usuário.
3. `toggleNoticeStatus`: `status` só aceita `Ativo` ou `Inativo`, e `id` de edital inexistente responde 404 em vez de 500. `getNoticePdfUrl` e `getNotice`: id inexistente responde 404 (hoje 500). Formatos de resposta não mudam.
4. Upload: em `create` e `update`, exija `CUploadedFile::getInstanceByName('noticePdf')` com extensão `pdf`, `type` `application/pdf` e tamanho máximo de 10 MB (valor proposto, pergunta 7; sem decisão, 10 MB); `file_name` limitado a 100 caracteres. Arquivo ausente em `update` continua permitido (mantém o PDF atual, como hoje). Erro: 400 em JSON com `error`, **sem gravar** nem chamar o br-nham.
5. `create` e `update`: `noticeItems` precisa ser array; `update` passa a **validar antes de apagar** os itens (se a pergunta 3.5 de atomicidade não decidir, preserve a ordem atual e anote como divergência aceita no GM do R5-FOODS-09).
6. `activateNotice.php` e `index.php`: `CHtml::encode` em tudo que vem do banco (nome do edital, `data-*`). O `activateNotice.js` (17 linhas) só precisa mudar se o POST do toggle não levar o `X-CSRF-Token` (confirme, como no card 02).
7. Regere as rotas, ajuste `phpstan/baseline/foods.neon` e a baseline de acesso. `tests/_data/access-baseline.json` guarda 37 rotas de `foods/*` sem proteção; o `AccessPolicyCoverageTest` só aceita que ela **encolha**. Depois de proteger o controller, rode `ACCESS_BASELINE_UPDATE=1 composer test:integration -- --filter AccessPolicyCoverage` e commite só a remoção das rotas do controller do card. É um arquivo **compartilhado com todos os módulos**: **rebase antes do PR**, e os cards SEC de foods rodam em série. `FoodsAccessRulesTest` (bloco `FoodNotice`). O teste `FoodsAccessRulesTest` (integração, sem HTTP, no formato do `ClassroomAccessRulesTest`) **nasce no card 02 e cada card SEC seguinte acrescenta o seu controller**: carrega `accessRules()` e `filters()`, confere o `deny` final, que todo nome de action da regra existe no controller, que cada action real cai num grupo e que `delete` e as actions de estado têm `postOnly`.

## Fora de escopo
- Extrair o service do edital e a porta do br-nham (R5-FOODS-16) e a base URL fixa do Guzzle.
- Capturar `ConnectException` no `fetchPdfUrl` (comportamento; vai para o GM do card 09 como divergência e é decidido no R5-FOODS-16).
- Remover `view`, `admin` e as views órfãs (R5-FOODS-16, pergunta 3).
- JS e CSS das telas do edital.

## Critérios de aceite
- [ ] Nenhuma action de `foodnotice` aceita visitante; `activateNotice`, `toggleNoticeStatus`, `create`, `update` e `delete` exigem `ESCRITA_CARDAPIO`.
- [ ] Matriz perfil × rota × escola registrada no Handoff (antes e depois), com os usuários `teste_*` de `docs/seed_usuarios_teste.md` (`teste_superuser`, `teste_admin`, `teste_manager`, `teste_reader`, `teste_nutritionist`, `teste_foodserviceworker`, `teste_instructor`, `teste_guardian`): visitante 302 (401 em AJAX), perfil fora do mapa 403, perfil do mapa 200 nas 12 actions.
- [ ] `toggleNoticeStatus` por GET responde 400; id inexistente responde 404; `status` fora de `Ativo` e `Inativo` responde 400.
- [ ] `create` com arquivo que não é PDF, ou maior que o limite, responde 400 e não grava nem chama o br-nham.
- [ ] `activateNotice.php` com nome de edital `<script>alert(1)</script>` não executa (teste de integração lê o fonte e confere `CHtml::encode`).
- [ ] As rotas `foods/foodnotice/*` saíram da baseline de acesso; `AccessPolicyCoverageTest` e `FoodsAccessRulesTest` verdes.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter "FoodsAccessRules|AccessPolicyCoverage"

curl -i -X POST "http://localhost/?r=foods/foodnotice/toggleNoticeStatus" -d "id=1&status=Ativo"      # visitante: 302
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<teste_nutritionist>" "http://localhost/?r=foods/foodnotice/toggleNoticeStatus&id=1"   # GET: 400
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<teste_guardian>" "http://localhost/?r=foods/foodnotice/getShoppingList"               # 403
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R5FoodsAccessSmoke.py   # esperado: APROVADO, 0 falhas
```
Com `FOODS_API_TOKEN_OUT` vazio, nenhuma chamada sai para o br-nham (o `nhamAuthorization()` devolve `null`): é o jeito de testar o upload sem tocar o serviço real.

## Handoff
_Preenchido por quem executar._
