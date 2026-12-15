---
id: R5-INSTRUCTOR-01
title: "instructor (SEC-1): fechar o acesso por papel, limpar o accessRules e endurecer o loadModel"
release: R5
module: instructor
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-REFINE-01, R2-SEC-01, R2-SEC-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/instructor/controllers/DefaultController.php
  - app/modules/instructor/InstructorRoutes.php
  - frontend/routes/instructor.js
  - phpstan/baseline/instructor.neon
  - tests/Integration/Instructor/Security/InstructorAccessRulesTest.php
  - tests/acceptance/R5InstructorAccessSmoke.py
read_only:
  - app/components/utils/TagUtils.php
  - app/components/Controller.php
  - app/components/auth/TRole.php
  - app/components/auth/RbacSeeder.php
  - scripts/lib/Inventory/AccessRuleEvaluator.php
  - themes/default/views/layouts/menus/_admin_menu.php
  - docs/seed_usuarios_teste.md
  - app/models/InstructorIdentification.php
  - tests/acceptance/R4ClassroomAccessSmoke.py
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter InstructorAccessRules"
  - "php scripts/inventory-actions.php --module=instructor: 21 actions (ou 19, se a pergunta 5 do épico remover view e admin), withoutAccessControl 0"
  - "python tests/acceptance/R5InstructorAccessSmoke.py: visitante 302, perfil sem papel 403, id não inteiro 400, id inexistente 404, 0 falhas"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-01 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-01: instructor (SEC-1): fechar o acesso por papel, limpar o accessRules e endurecer o loadModel

## Contexto
Primeiro card do pacote SEC do [R5-INSTRUCTOR](R5-INSTRUCTOR.md). O módulo tem **um controller** (`app/modules/instructor/controllers/DefaultController.php`, 1034 linhas, 21 actions) e todo o acesso é decidido nele. Os cards SEC 01 a 06 editam esse arquivo **em série**; este fecha a base (papéis e `loadModel`) que os outros reutilizam.

**O que já está fechado (não repetir):** `filters()` devolve `accessControl` (≈L13–18) e `accessRules()` termina em `deny` (≈L43–46). O inventário (`php scripts/inventory-actions.php --module=instructor`, 2026-12-15) dá `withoutAccessControl: 0` e `publicRoutes: 0`: nenhuma action está aberta a visitante e **o módulo não precisa de `app/config/public-routes/instructor.php`** (o arquivo que o épico previa não existe e não deve ser criado). O `LoginInfo` e a `AccessPolicy` (R2-SEC-01 e R2-SEC-02) já separam visitante de logado; falta a autorização **por papel**.

**O que continua aberto, conferido hoje:**
- **Qualquer usuário logado alcança tudo.** A primeira regra (`'users' => ['@']`, ≈L28–37) libera as 20 actions a instrutor, responsável, nutricionista e leitor, inclusive criar, alterar e excluir professor e lançar falta. O menu só mostra "Professores" a `ADMIN`, `MANAGER` e `READER` com a tarefa `TASK_INSTRUCTOR_MANAGE` (`themes/default/views/layouts/menus/_admin_menu.php` ≈L72–78), e o `RbacSeeder.php` concede a tarefa a `ADMIN` (todas) e `MANAGER` (≈L276); o `READER` e o `COORDINATOR` não a recebem. Nenhum controller consulta isso. As funcionalidades `FEAT_INSTRUCTOR_*` (`TFeature.php` ≈L38–41) só existem no menu e no seeder.
- **Nomes sem action:** `saveEmails` (≈L32) está na lista e **não existe** `actionSaveEmails`. `actionView` (≈L54) e `actionAdmin` (≈L518) **não têm view** (`views/default/` só traz `_form`, `_history`, `create`, `frequency`, `index`, `printHistory`, `printYearHistory`, `update` e `updateEmails`; não há override em `themes/default/views/`): hoje respondem 500, e nenhuma tela as chama. A regra de `admin` (≈L38–42) usa `'users' => ['admin']`, que compara o **nome de usuário** `admin`.
- **`loadModel`** (≈L548–574): o `findByPk($id)` já é parametrizado (sem injeção), mas `$instructor->id` é lido **antes** do teste de nulo (aviso do PHP 8 com id inexistente, depois o 404 de ≈L564), `$id` não é validado como inteiro e o ramo de `InstructorDocumentsAndAddress` cai num segundo `findByPk($id)` (≈L567). `actionView`, `actionUpdate`, `actionDelete`, `actionPrintHistory` e `actionPrintYearHistory` passam por ele. O `phpstan/baseline/instructor.neon` tem entradas "undefined property `CoursePlan::$cpf`" etc. que vêm do tipo de retorno deste método.

Papéis e usuários de teste: `docs/seed_usuarios_teste.md` (`teste_superuser`, `teste_admin`, `teste_manager`, `teste_coordinator`, `teste_instructor`, `teste_reader`, `teste_guardian`). O modelo do smoke é o `tests/acceptance/R4ClassroomAccessSmoke.py`.

## Objetivo
Cada action exige o papel decidido, o `accessRules` só lista actions que existem, e `loadModel` valida o id e responde 404 sem aviso.

## Passos
1. **Matriz de partida (antes de mexer).** Crie `tests/acceptance/R5InstructorAccessSmoke.py` no formato do `R4ClassroomAccessSmoke.py` (usuários `teste_*`, `TAG_BASE_URL`, `TAG_TEST_PASSWORD`, `TAG_HOST_HEADER`). Rode-a contra o código atual e guarde no Handoff a resposta de cada perfil nas actions de leitura: `index`, `view`, `admin`, `update` (GET), `frequency`, `printHistory` e `printYearHistory`. O script só envia GET e POST com corpo mínimo e **nunca** chama actions de gravação com perfil autorizado.
2. **Mapa de papéis** (proposta, a confirmar na pergunta 1 do épico; para afrouxar, mude só as duas listas): `LEITURA = [SUPERUSER, ADMIN, MANAGER, READER]` e `ESCRITA = [SUPERUSER, ADMIN, MANAGER]`. Reescreva `accessRules()` com uma regra `allow` por grupo (`'users' => ['@']` mais `'expression' => 'TagUtils::checkAccess([TRole::...])'`, como o `R4-CLASSROOM-01`), terminando no `deny`. Neste card entram na leitura `index`, `update` (a tela), `frequency` e as duas impressões; as demais ficam, por enquanto, na lista de escrita (os cards 02 a 05 as ajustam). **Não** use `Yii::app()->user->checkAccess()` nem o nome de usuário. **Sem decisão:** aplique a proposta e registre no Handoff que o professor logado (papel `instructor`) deixa de alcançar o módulo; se alguém confirmar que o instrutor usa `frequency` hoje (a action tem um ramo só para ele, ≈L614), mantenha `instructor` na leitura de `frequency` e `getClassrooms`.
3. **Limpe os nomes mortos:** tire `saveEmails` da lista; se a pergunta 5 confirmar, remova `actionView`, `actionAdmin` e a regra do usuário `admin`; regere as rotas com `composer run routes:generate -- instructor` (atualiza `InstructorRoutes.php` e `frontend/routes/instructor.js`; não edite os dois à mão). Sem decisão, `view` e `admin` ficam na lista de escrita (seguem em 500).
4. **`loadModel` seguro:** valide `$id` com `ctype_digit((string) $id)` antes de qualquer consulta (400, como no R0-SQL-08); busque o `InstructorIdentification` uma vez, responda 404 **antes** de ler `->id` e elimine o aviso; troque o segundo `findByPk($id)` dos ramos de documentos e dados variáveis por um único `findByPk($instructorId)`. Não mude a assinatura nem o que devolve (os cards seguintes ainda a usam). Nenhuma regra de escola neste card (card 03 e pergunta 2).
5. **Teste** `InstructorAccessRulesTest` (integração, sem HTTP): carrega `DefaultController::accessRules()` e confere (a) o `deny` final, (b) que todo nome de action da regra existe no controller, (c) que as ações de leitura e de escrita estão nos grupos propostos, (d) que `loadModel` valida o id (leitura do arquivo, como o `AccessPolicyCoverageTest`). Reaproveite o `AccessRuleEvaluator` de `scripts/lib/Inventory/`. Os cards 03 a 06 ampliam este teste: eles têm o arquivo no `write_scope`.
6. **Baseline do PHPStan:** rode `composer analyse`; apague de `phpstan/baseline/instructor.neon` só as entradas que deixaram de existir (o arquivo falha com `reportUnmatchedIgnoredErrors`).

## Fora de escopo
- Criar, atualizar, excluir, e-mails, frequência e impressões (cards 02 a 06), inclusive o papel exigido por elas além do mapa acima.
- Regra de negócio, formato das respostas e views.
- Mover as checagens para `app/src/Instructor` (cards 13 em diante).
- Política de escola do professor (pergunta 2 do épico).

## Critérios de aceite
- [ ] `accessRules()` termina em `deny`, não lista nome sem action e separa leitura de escrita; o smoke mostra visitante 302 e perfil sem papel 403.
- [ ] `loadModel` responde 400 a id não inteiro e 404 a id inexistente, sem aviso do PHP.
- [ ] O `InstructorAccessRulesTest` passa e a matriz de partida está no Handoff.
- [ ] `composer analyse` verde e a baseline só perdeu entradas.

## Como verificar
```bash
composer analyse && composer lint
composer test:integration -- --filter InstructorAccessRules     # esperado: verde
php scripts/inventory-actions.php --module=instructor            # esperado: withoutAccessControl 0
python tests/acceptance/R5InstructorAccessSmoke.py               # só em ambiente descartável, com URL e senha de teste aprovadas
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-01 --base=origin/docs/plano-modernizacao
```
O smoke em HTTP segue `.agents/rules/e2e-testing.md`: peça a URL, as credenciais e a aprovação antes de rodar.

## Handoff
_Preenchido por quem executar._
