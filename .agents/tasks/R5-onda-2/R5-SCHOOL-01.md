---
id: R5-SCHOOL-01
title: "school (SEC-1): papel por grupo de actions, regra limpa, escola do usuário em todo loadModel e consultas do formulário sem erro"
release: R5
module: school
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-REFINE-01, R2-SEC-01, R2-SEC-02, R0-SQL-06]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/school/controllers/SchoolController.php
  - app/modules/school/SchoolRoutes.php
  - frontend/routes/school.js
  - app/src/School/Domain/SchoolAccessPolicy.php
  - tests/Unit/School/Domain/SchoolAccessPolicyTest.php
  - tests/Integration/School/Security/SchoolAccessRulesTest.php
  - tests/acceptance/R5SchoolAccessSmoke.py
  - phpstan/baseline/school.neon
read_only:
  - app/components/utils/TagUtils.php
  - app/components/Controller.php
  - app/components/auth/TRole.php
  - app/components/auth/RbacSeeder.php
  - app/src/Shared/Infrastructure/Yii/WebUser.php
  - app/src/Shared/Auth/SchoolScope.php
  - scripts/lib/Inventory/AccessRuleEvaluator.php
  - themes/default/views/layouts/menus/_admin_menu.php
  - docs/seed_usuarios_teste.md
  - app/models/SchoolIdentification.php
  - app/modules/school/views/school/index.php
  - app/modules/schoolreport/views/reports/head.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:unit -- --filter SchoolAccessPolicy"
  - "composer test:integration -- --filter SchoolAccessRules"
  - "php scripts/inventory-actions.php --module=school: withoutAccessControl 0 e publicRoutes 0"
  - "python tests/acceptance/R5SchoolAccessSmoke.py: visitante 302, perfil sem papel 403, id malicioso 400, escola de outro usuário 404, 0 falhas"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-01 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-01: school (SEC-1): papel por grupo de actions, regra limpa, escola do usuário em todo loadModel e consultas do formulário sem erro

## Contexto
**Pré-condição:** o R5-REFINE-01 foi aprovado por uma pessoa (a quebra do épico). As linhas valem para a árvore de 2026-12-15 (`SchoolController.php` com 693 linhas e 19 actions); confira com `php scripts/inventory-actions.php --module=school` antes de começar e registre no Handoff o que mudou.

Primeiro card SEC do [R5-SCHOOL](R5-SCHOOL.md). O módulo tem **um controller** (`app/modules/school/controllers/SchoolController.php`, 19 actions) e os cinco cards SEC (01 a 05) o editam **em série**; este fecha a base (papel e escola do usuário) que os outros reaproveitam.

**O que já está fechado (não repetir):**
- `filters()` devolve `accessControl` (L18–23) e `accessRules()` termina em `deny` (L63–66). O inventário dá `withoutAccessControl: 0` e `publicRoutes: 0`: nada do módulo é aberto a visitante, e **não existe** `app/config/public-routes/school.php` nem precisa existir.
- O R0-SQL-06 já parametrizou `actionUpdateUfDependencies` (L85–108): `(int) $uf` e `city.edcenso_uf_fk = :uf`. As duas actions com `rawSql` do inventário (`updateUfDependencies` e `update`) **já usam bind**; o `addNotInCondition` do `update` (L315) é montado pelo Yii.

**O que continua aberto, conferido hoje no código:**
- **Qualquer usuário logado alcança tudo.** As duas regras `allow` (L33–62) usam só `'users' => ['@']`; a segunda tem o comentário "allow admin user" mas libera `admin`, `manager`, `delete`, `reports`, `ReportsMonthlyTransaction` e `Record` a todo logado. Nenhum controller do módulo consulta papel. O menu "Escola" só aparece para `ADMIN`, `MANAGER` e `READER` (`themes/default/views/layouts/menus/_admin_menu.php` ≈L29–38, tarefa `TASK_SCHOOL_MANAGE`, que o `RbacSeeder` concede a `ADMIN` e `MANAGER`); as funcionalidades `FEAT_SCHOOL_*` (`TFeature.php` L32–35) só existem no seeder.
- **Nomes sem action** na regra: `edcenso_import`, `configacl`, `getorgans` (L37, L38, L46) e `manager` (L60). O mapa mistura caixa (`displayLogo`, `RemoveLogo`, `ReportsMonthlyTransaction`, `Record`); o Yii compara em minúsculas.
- **Nenhuma checagem de escola.** `loadModel` (L415–424) devolve `SchoolIdentification`, `SchoolStructure` e `ManagerIdentification` de **qualquer** `inep_id` da URL (`findByPk`, L436; `loadSchoolStruct`, L445, devolve um `SchoolStructure` vazio se não existir); um gerente de uma escola abre, altera e exclui outra por `?r=school/school/update&id=<inep>`. `actionIndex` (L369–384) monta um `CActiveDataProvider` **sem critério**: lista todas as escolas do tenant.
- **Falhas das consultas do formulário** (as que o formulário dispara por AJAX): `actionGetCities` (L110–125) e `actionGetDistricts` (L127–145) usam `$school` mesmo quando `$_POST['SchoolIdentification']` não veio (variável indefinida: é a entrada `Variable $school might not be defined` do `phpstan/baseline/school.neon`); `actionGetManagerCities` (L162–177) lê `$_POST['edcenso_uf_fk']` sem `isset` e dá `echo` do resultado; `actionUpdateCityDependencies` e `actionUpdateUfDependencies` atribuem `$_POST[...]` inteiro com `attributes =` (mass assignment num model descartável, mas sem checar o índice). `getCities` e `getDistricts` retornam texto e **não dão `echo`**: chamadas pela URL respondem página vazia; só os dois `*Dependencies` as usam, por dentro.
- **Actions sem view:** `actionView` (L151–160) renderiza `view` e `actionAdmin` (L389–408) renderiza `admin`; `app/modules/school/views/school/` **não tem** `view.php` nem `admin.php` (só `create`, `index`, `update`, `_form`, as parciais de relatório, `head.php`, `logo.php` e `_roomForm.php`), então as duas respondem 500. Nenhuma tela as chama (a lista liga `update` e o botão de excluir). `logo.php` (com `var_dump`) também não tem action. `performAjaxValidation` (L686–692) não tem chamador.

Papéis (`TRole`, `docs/seed_usuarios_teste.md`): `teste_superuser`, `teste_admin`, `teste_manager`, `teste_coordinator`, `teste_instructor`, `teste_reader`, `teste_guardian`. `manager`, `coordinator` e `instructor` ficam presos a escolas de `users_school` (a sessão guarda as escolas como `SchoolRef`, lidas por `Yii::app()->user->schoolRefs()`), o que permite o teste de **escola de outro usuário**.

**Consumidor de fora do módulo:** `actionDisplayLogo` é chamada por `app/modules/schoolreport/views/reports/head.php` L26 (cabeçalho dos relatórios), por usuários que **não** são do grupo de escrita da escola; por isso ela entra num grupo próprio (passo 2) e nunca pode ser fechada só ao papel de gestão.

## Objetivo
Cada action exige o papel do seu grupo, a regra não cita nome que não existe, `loadModel` e a lista só entregam escola do usuário (404 para as demais) e as consultas do formulário não derrubam a action.

## Passos
1. **Matriz de partida (antes de mexer).** Crie `tests/acceptance/R5SchoolAccessSmoke.py` no formato do `tests/acceptance/R4ClassroomAccessSmoke.py` (usuários `teste_*`, `TAG_BASE_URL`, `TAG_TEST_PASSWORD`, `TAG_HOST_HEADER`). Rode-o contra o código atual e guarde no Handoff a resposta de cada perfil nas actions do grupo de leitura (`index`, `update` por GET, `view`, `admin`, `getCities`, `getDistricts`, `getManagerCities`, `updateUfDependencies`, `updateCityDependencies`). O script só envia POST com corpo mínimo e **nunca** chama action de gravação com perfil autorizado.
2. **Mapa de papéis** (proposta; a pergunta 1 do épico confirma; para afrouxar, mude só as listas). Reescreva `accessRules()` com **uma regra `allow` por grupo** (`'users' => ['@']` mais `'expression' => 'TagUtils::checkAccess([TRole::...])'`, como no R4-CLASSROOM-01), terminando em `deny`. Use `TagUtils::checkAccess`, `isAdmin()` e `isSuperuser()`; **nunca** `Yii::app()->user->checkAccess()` nem o nome de usuário.
   - `LEITURA` = `SUPERUSER`, `ADMIN`, `MANAGER`, `READER`: `index`, `update` (a GET mostra o formulário; **o POST exige `ESCRITA`**, conferido dentro da action), `reports`, `reportsMonthlyTransaction`, `record`.
   - `ESCRITA` = `SUPERUSER`, `ADMIN`, `MANAGER`: `getCities`, `getDistricts`, `getManagerCities`, `updateUfDependencies`, `updateCityDependencies`, `createRoom`, `updateRoom`, `deleteRoom`, `removeLogo` e o POST de `update`.
   - `CRIAR_EXCLUIR` = `SUPERUSER`, `ADMIN`: `create` e `delete`.
   - `LOGO` (`displayLogo`) = qualquer logado **cuja escola esteja na lista dele** (ver passo 4); sem papel.
   Neste card entram na regra o grupo de leitura e as consultas do formulário; as actions de gravação ficam, por enquanto, no grupo `CRIAR_EXCLUIR` (mais restrito) até os cards 02 a 04 as ajustarem.
3. **Limpe os nomes mortos** (`edcenso_import`, `configacl`, `getorgans`, `manager`). Se a pergunta 6 do épico confirmar, remova `actionView`, `actionAdmin`, `performAjaxValidation` e a view órfã `logo.php`, e regere as rotas: `composer run routes:generate -- school` (atualiza `SchoolRoutes.php` e `frontend/routes/school.js`; não edite os dois à mão). **Sem decisão, não remova**: as duas continuam em 500 e ficam no grupo `CRIAR_EXCLUIR`.
4. **Escola do usuário em `loadModel`.** Crie `app/src/School/Domain/SchoolAccessPolicy` (puro, `declare(strict_types=1)`, `Tag\School\Domain`): recebe o `inep` pedido, a lista de `inep` do usuário e se ele é `SUPERUSER`, e responde se pode. Sem decisão da pergunta 2: `SUPERUSER` acessa qualquer escola; os demais só as de `Yii::app()->user->schoolRefs()`. **Antes**, confira em `UserIdentity` e `WebUser::schoolRefs()` se o `ADMIN` recebe todas as escolas do tenant em `usersSchools`; se não receber, **pare** e registre no Handoff (o card passa a tratar o `ADMIN` como `SUPERUSER`, o que exige a pessoa responsável). No controller:
   - valide `$id` com `ctype_digit((string) $id)` antes de qualquer consulta (400, como no R0-SQL-08);
   - `loadSchoolIdentification` devolve 404 para escola inexistente **e** para escola fora da lista do usuário; `loadSchoolStruct` e `loadManagerIdentification` passam pela mesma conferência;
   - `actionIndex` passa a listar só as escolas do usuário (`CDbCriteria` com `addInCondition('inep_id', ...)`; `SUPERUSER` continua com todas).
5. **Consultas do formulário:** `getCities`, `getDistricts`, `getManagerCities`, `updateUfDependencies` e `updateCityDependencies` leem `$_POST` com `isset` e validam `(int)` antes de usar (400 se faltar). **Não mude** o texto devolvido (o JS faz `JSON.parse` de `updateUfDependencies`/`updateCityDependencies` e `append` de `getManagerCities`); o comportamento de `getCities` e `getDistricts` chamadas direto pela URL (página vazia) fica como está. `postOnly` nas cinco (o formulário só usa POST: `CHtml::ajax` com `'type' => 'POST'` em `_form.php` ≈L593 e ≈L675 e `$.ajax` `POST` em `functions.js` L41–51).
6. **Teste.** Crie `tests/Integration/School/Security/SchoolAccessRulesTest.php` no formato do `ClassroomAccessRulesTest`: lê o texto do controller e confere (a) todo nome da regra é uma action existente, (b) o `deny` final, (c) grupos e `expression` por action, (d) `postOnly` nas consultas, (e) nenhuma concatenação de `$_POST`/`$id` em SQL. Mais o teste unitário de `SchoolAccessPolicy`.
7. **Baseline do PHPStan:** apague de `phpstan/baseline/school.neon` só as entradas que deixaram de existir (`Variable $school might not be defined`, as duas de PHPDoc, se o trecho mudou).

## Fora de escopo
- Criar, atualizar, excluir escola, logo, salas e relatórios (cards 02 a 05).
- Mudar o formulário, o JS ou as views (a baseline `school.json` não muda aqui).
- Mudar o que as consultas devolvem ou editar `app/models/School*.php` (arquivos com dono).
- Ligar o enforce da `AccessPolicy` (R3-SEC-01 a 03; este módulo não está no `tests/_data/access-baseline.json`).

## Critérios de aceite
- [ ] Toda action está num grupo de papel ou é `displayLogo` com a regra de escola do card 03; nenhum nome da regra deixa de existir.
- [ ] Perfil fora do grupo recebe 403; visitante, 302; `id` não numérico, 400; escola de outro usuário, 404 (matriz no Handoff, antes e depois).
- [ ] A lista só traz as escolas do usuário.
- [ ] As cinco consultas do formulário respondem 400 sem os campos e continuam devolvendo o mesmo texto com eles.
- [ ] A pessoa responsável confirmou os papéis e a regra de escola (perguntas 1 e 2 do épico) ou o Handoff registra que valeu a proposta.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter SchoolAccessPolicy       # esperado: verde
composer test:integration -- --filter SchoolAccessRules  # esperado: verde
php scripts/inventory-actions.php --module=school        # esperado: withoutAccessControl 0, publicRoutes 0
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_manager>" "http://localhost/?r=school/school/update&id=<inep de OUTRA escola>"   # esperado: 404
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<sessão teste_instructor>" "http://localhost/?r=school/school/update&id=<inep do instrutor>"   # esperado: 403
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='...' python tests/acceptance/R5SchoolAccessSmoke.py   # esperado: APROVADO, 0 falhas
```
O POST sem o token de CSRF vale 200 enquanto `CSRF_MODE=log`; use o token do formulário (`YII_CSRF_TOKEN`) ao simular. Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
