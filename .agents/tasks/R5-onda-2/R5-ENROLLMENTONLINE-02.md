---
id: R5-ENROLLMENTONLINE-02
title: "enrollmentonline (SEC-2): proteger o controller do evento de pré-matrícula (criar, editar e excluir só pela gestão) e tirar index e view da lista pública"
release: R5
module: enrollmentonline
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-01]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/enrollmentonline/controllers/EnrollmentonlinepreenrollmenteventonlineController.php
  - app/modules/enrollmentonline/EnrollmentonlineRoutes.php
  - frontend/routes/enrollmentonline.js
  - app/config/public-routes/enrollmentonline.php
  - phpstan/baseline/enrollmentonline.neon
  - tests/_data/access-baseline.json
  - tests/Integration/EnrollmentOnline/Security/PreEnrollmentEventAccessRulesTest.php
  - tests/acceptance/R5EnrollmentOnlineAccessSmoke.py
read_only:
  - app/components/Controller.php
  - app/components/utils/TagUtils.php
  - app/components/auth/TRole.php
  - app/modules/enrollmentonline/models/**
  - app/modules/enrollmentonline/views/**
  - app/modules/enrollmentonline/controllers/EnrollmentonlinestudentidentificationController.php
  - themes/default/views/layouts/menus/_admin_menu.php
  - scripts/lib/Inventory/AccessRuleEvaluator.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter PreEnrollmentEventAccessRules"
  - "python tests/acceptance/R5EnrollmentOnlineAccessSmoke.py: visitante só alcança getPreEnrollmentStages neste controller; criar, editar e excluir evento só pela gestão; 0 falhas"
  - "app/config/public-routes/enrollmentonline.php lista exatamente create, getCities, getSchools e getPreEnrollmentStages"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-02 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-02: enrollmentonline (SEC-2): proteger o controller do evento de pré-matrícula (criar, editar e excluir só pela gestão) e tirar index e view da lista pública

## Contexto
Segundo card SEC do [R5-ENROLLMENTONLINE](R5-ENROLLMENTONLINE.md), para o `EnrollmentonlinepreenrollmenteventonlineController` (340 linhas, 7 actions). Este controller **já tem o `deny` final** (≈L44–47); o que falta é o papel.

**O que continua aberto (conferido hoje):**
- **Criar e editar evento por qualquer logado.** A regra `'users' => ['@']` (≈L34–38) libera `create` e `update` a qualquer usuário autenticado, inclusive o **responsável** (`guardian`) criado pelo formulário público: ele muda o nome, as datas e as etapas de um evento de pré-matrícula (`actionUpdate` ≈L175–236 apaga e regrava os vínculos de etapa). O menu só mostra "Matrícula Online" para GUARDIAN, ADMIN, MANAGER e READER (`_admin_menu.php` ≈L53–64) e leva o guardian a `StudentList`, não a esta tela.
- **`index` e `view` em `'*'`** e na lista pública (`REVISAR` na lista). `index` (≈L274) só renderiza a lista de eventos no layout `fullmenu`; o visitante recebe 500 no layout (R2-SEC-02) e **nenhuma tela pública chama `index`**. `actionView` (≈L105) renderiza `view`, que **não existe** em `views/enrollmentonlinepreenrollmenteventonline/` (500 para quem chegar). A única rota pública real deste controller é `getPreEnrollmentStages` (opções de etapa de um evento, chamada pelo formulário público).
- **`delete` e `admin` só para o usuário de nome `admin`** (≈L39–43; `postOnly + delete` ok). `admin.php` não existe (500). `actionDelete` (≈L243) **funciona** (apaga o evento e as etapas).
- **`getPreEnrollmentStages`** (≈L298) lê `id` por `getParam` (GET ou POST) e devolve `<option>` com `CHtml::encode`; sem validar `id` inteiro. É público de propósito (dados do evento: nome das etapas).
- **Datas.** `actionCreate`/`actionUpdate` fazem `DateTime::createFromFormat(...)->format(...)` (≈L127–129, ≈L190–192): data inválida vira `Error` (chamada em `false`) fora do `catch (Exception)` e derruba a action com 500 (registrar como defeito, não corrigir aqui).
- **Tenant:** o controller sobrescreve `init()` sem `parent::init()` e por isso não chama `endForeignSession()` (mesmo caso do card 01).

## Objetivo
Só a gestão cria, edita e exclui evento; o visitante alcança apenas `getPreEnrollmentStages`; e a lista pública deixa de citar rotas que não são públicas.

## Passos
1. **Matriz de partida:** acrescente a este controller as rotas `index`, `view`, `create`, `update`, `delete`, `admin` e `getPreEnrollmentStages` ao `tests/acceptance/R5EnrollmentOnlineAccessSmoke.py` (criado no card 01) e guarde no Handoff a resposta de cada perfil, antes e depois. O script só envia POST com corpo mínimo e **nunca** grava com perfil autorizado.
2. **Mapa de papéis** (o mesmo do card 01, pergunta 1 do épico): leitura (`index`) = `SUPERUSER`, `ADMIN`, `MANAGER`, `READER`; escrita (`create`, `update`, `delete`) = `SUPERUSER`, `ADMIN`, `MANAGER`. `getPreEnrollmentStages` fica em `'*'`. Reescreva `accessRules()` com `TagUtils::checkAccess` (sem `'users' => ['admin']`), terminando no `deny`.
3. **Actions sem view:** `actionAdmin` e a regra do usuário `admin` saem (sem view e sem chamador). `actionView` segue a decisão da pergunta 4 do épico: sem decisão, **remova** (a view não existe) e regere as rotas com `composer run routes:generate -- enrollmentonline`. `getPreEnrollmentStages`: `id` com `ctype_digit` (senão devolve só a opção "Selecione uma etapa", como hoje para evento sem etapas).
4. **Lista pública** (`app/config/public-routes/enrollmentonline.php`): remova `preenrollmenteventonline/index` e `preenrollmenteventonline/view`, deixando exatamente `studentidentification/create`, `studentidentification/getCities`, `studentidentification/getSchools` e `preenrollmenteventonline/getPreEnrollmentStages`; reescreva o comentário do cabeçalho (some o bloco `REVISAR`). O `AccessPolicyCoverageTest` falha se uma rota da lista não existir em nenhum controller: a conferência é automática.
5. **Tenant:** `endForeignSession()` no `init()` quando `Yii::app()->user instanceof WebUser`, sem o 401 do `Controller::init()` (o `getPreEnrollmentStages` é AJAX público).
6. **Teste** `PreEnrollmentEventAccessRulesTest` (integração, sem HTTP): `deny` final, nomes existentes, só `getPreEnrollmentStages` em `'*'`, grupos de leitura e escrita, `postOnly + delete`, sem regra por nome de usuário.
7. `tests/_data/access-baseline.json`: só pode encolher (`ACCESS_BASELINE_UPDATE=1`); **rebase antes do PR** (arquivo compartilhado, serializar com o card 01 e o 03). `phpstan/baseline/enrollmentonline.neon`: apague só as entradas que deixaram de existir.

## Fora de escopo
- Corrigir a data inválida (`Error` fora do `catch`) e mover as transações de `create`/`update` para um service: registrar como issue sugerida; o épico não tem SVC para o evento (o controller é fino o bastante e só a gestão o alcança).
- Mudar o formato dos campos, as telas e o JS.
- O controller do aluno (01) e o `DefaultController` (03).

## Critérios de aceite
- [ ] A lista pública tem exatamente as 4 rotas legítimas (`create`, `getCities`, `getSchools`, `getPreEnrollmentStages`).
- [ ] Guardian, instrutor, nutricionista e visitante não criam, editam nem excluem evento (403/302); gestão cria e edita como antes.
- [ ] Matriz perfil x rota (e escola) antes e depois no Handoff; `delete` responde 405/400 a GET e exige CSRF no POST (verificado com `CSRF_MODE=enforce` em stack descartável).
- [ ] A pessoa responsável confirmou o mapa de papéis.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter PreEnrollmentEventAccessRules     # esperado: verde
composer test:integration -- --filter AccessPolicyCoverage              # esperado: verde (lista sem rota inexistente)
git grep -n "'users' => \['admin'\]" -- app/modules/enrollmentonline/controllers/EnrollmentonlinepreenrollmenteventonlineController.php   # esperado: sem resultados

curl -s -o /dev/null -w "%{http_code}\n" "http://localhost/?r=enrollmentonline/enrollmentonlinepreenrollmenteventonline/getPreEnrollmentStages&id=1"   # visitante: 200
curl -s -o /dev/null -w "%{http_code}\n" "http://localhost/?r=enrollmentonline/enrollmentonlinepreenrollmenteventonline/create"                       # visitante: 302
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<guardian>" "http://localhost/?r=enrollmentonline/enrollmentonlinepreenrollmenteventonline/create"   # esperado: 403
python tests/acceptance/R5EnrollmentOnlineAccessSmoke.py                # esperado: APROVADO, 0 falhas
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-02 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
