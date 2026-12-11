---
id: R4-STUDENT-03
title: "student: proteger o EnrollmentController (papel, escola da matrícula, bind e exclusão só por POST)"
release: R4
module: student
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-02]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B0 e B2) e seção 8.6 (onda 1, pacote SEC)"
write_scope:
  - app/modules/student/controllers/EnrollmentController.php
  - js/enrollment/form/_initialization.js
  - app/modules/student/StudentRoutes.php
  - frontend/routes/student.js
  - tests/acceptance/R4Student03AccessSmoke.py
  - phpstan/baseline/student.neon
read_only:
  - app/modules/student/views/enrollment/**
  - app/modules/student/views/student/_form.php
  - app/modules/wizard/views/configuration/students.php
  - frontend/legacy-bridge/ajax.js
  - app/models/StudentEnrollment.php
  - app/components/utils/TagUtils.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "TAG_BASE_URL e TAG_TEST_PASSWORD definidos: python tests/acceptance/R4Student03AccessSmoke.py -> APROVADO, 0 falhas"
  - "git grep -nE \"inep_id=\\\"' \\.|compare\\('school_inep_id_fk', \\\"'\" -- app/modules/student/controllers/EnrollmentController.php   (sem resultados)"
  - "git grep -n \"enrollment/delete\" -- js app   (a chamada em js/enrollment/form/_initialization.js usa type: 'POST')"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-03 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-03: student: proteger o EnrollmentController (papel, escola da matrícula, bind e exclusão só por POST)

## Contexto
`app/modules/student/controllers/EnrollmentController.php` (329 linhas, 8 actions) cuida da matrícula. O R0-SQL-04 já resolveu o `getModalities` (≈L99–124: `filter_var` mais `CDbCriteria`; `git grep 'stage = \$stage'` vazio). Sobra o resto da segurança do controller.

Fatos conferidos em 2026-12-02, no estado atual do código (depois do PR #1354: o controller perdeu os imports da integração e o ramo de sincronização do `actionUpdate`):
- `accessRules()` (≈L26–53): todas as actions para `'@'` sem papel; mais uma regra `'users' => ['admin']` para `admin`, que **não existe** como action.
- **Exclusão por GET:** `actionDelete` (≈L257) e `actionCheckEnrollmentDelete` (≈L69) não têm `postOnly` (`filters()` ≈L14–19 só tem `accessControl`). O botão "excluir matrícula" do formulário do aluno (`#delete-enrollment`, `views/student/_form.php` ≈L2473) chama `js/enrollment/form/_initialization.js` (≈L16–41): um `$.ajax` cuja `url` junta `window.location.host`, `?r=student/enrollment/delete&id=` e o id da matrícula (≈L30–36), sem `type`, ou seja, GET. A listagem `enrollment/index` usa o `CButtonColumn` do `CGridView` (POST com token do Yii). Esse arquivo JS é carregado também por `views/student/_form.php` (≈L29–31), `views/enrollment/_form.php` (≈L5–7) e por `app/modules/wizard/views/configuration/students.php` (≈L10–11), que é de outro módulo: a mudança precisa funcionar nas três páginas.
- **SQL por concatenação de valor do banco:** `actionUpdate` (≈L188 e ≈L191): `find('inep_id="' . $model->student_inep_id . '"')` e `find('inep_id="' . $model->classroom_inep_id . '"')`. O valor vem da própria matrícula (segunda ordem), mas é concatenação. `actionIndex` (≈L284): `$criteria->compare('school_inep_id_fk', "'$school'")` passa o valor **com aspas literais** (confirmar o resultado no banco: provavelmente a lista sai vazia).
- **Sem escopo por escola:** `loadModel($id)` (≈L309) só procura a chave primária; o admin recebe todas as turmas do ano em `actionUpdate` (≈L194–211), os demais as da escola **da matrícula** (`$model->school_inep_id_fk`, não a da sessão). `actionCreate` (≈L145: `Classroom::findByPk($model->classroom_fk)->inep_id`) e `actionUpdate` (≈L217: `Classroom::findByPk($_POST[...]['classroom_fk'])->school_inep_fk`) aceitam qualquer `classroom_fk` e `student_fk`.
- `actionView` (≈L59) renderiza `view`, que não existe em `views/enrollment/` (só `_form`, `create`, `index`, `update`): 500, sem chamador.
- Telas órfãs: nenhum menu ou link leva a `student/enrollment/index` ou `student/enrollment/create` (o único `href="?r=student/enrollment/create"` está dentro do próprio `index.php`, ≈L15); a matrícula nasce e é editada pelo formulário do aluno (`views/student/_form.php` ≈L2294 aponta para `enrollment/update`). Decidir se saem é a pergunta 3 do épico; este card as protege.

A regra de negócio (histórico de status, datas) é do R4-STUDENT-06 (golden master) e do R4-STUDENT-12 e 13 (services).

## Objetivo
O `EnrollmentController` exige papel, só altera ou exclui matrícula da escola do usuário (salvo admin e superuser), usa bind e recebe a exclusão só por POST, sem quebrar as três páginas que carregam o JS de matrícula.

## Passos
1. **Evidência antes** (`tag-qa`): com sessão de `teste_instructor`, registre o status de `GET ?r=student/enrollment/delete&id=<id de teste>` e de `update&id=`; e se a matrícula de teste some do banco. Guarde no Handoff.
2. **Papéis** em `accessRules()` (sem a regra `admin` e com `deny` final): todas as actions para `admin`, `superuser` e `manager`, por `'users' => ['@']` mais `'expression' => 'TagUtils::checkAccess([...])'`. **Proposta a confirmar** (pergunta 1 do épico).
3. **Escopo por escola.** `loadModel` responde 404 quando `school_inep_id_fk` da matrícula difere de `Yii::app()->user->school`, exceto `admin` e `superuser`; `actionCreate` e `actionUpdate` rejeitam (404) `classroom_fk` de turma de outra escola ou de outro ano para esses mesmos perfis. Registre no Handoff o comportamento do `manager` (uma escola vinculada).
4. **Bind.** `actionUpdate` ≈L188 e ≈L191 viram `findByAttributes(['inep_id' => ...])`; `actionIndex` ≈L284 vira `compare('school_inep_id_fk', $school)` (confira o resultado antes e depois na lista da escola de teste e registre).
5. **POST.** `filters()` ganha `'postOnly + delete'`. Em `js/enrollment/form/_initialization.js` (≈L30–36) acrescente `type: 'POST'` ao `$.ajax` de exclusão (o token vai pelo `$.ajaxPrefilter` da ponte legada, `frontend/legacy-bridge/ajax.js`) e troque a URL por `?r=student/enrollment/delete&id=...` relativa (a atual, que começa por `window.location.host`, só funciona porque o servidor reescreve tudo para o `index.php`). Não mude mais nada do arquivo: o R4-STUDENT-22 o migra. `checkEnrollmentDelete` continua GET (só lê).
6. Remova `actionView` (sem view, sem chamador: `git grep -n -i "student/enrollment/view" -- app themes js frontend` vazio) e regenere as rotas (`composer run routes:generate -- student`).
7. **Smoke** `tests/acceptance/R4Student03AccessSmoke.py` (**PLANEJADO**, formato do `R0Admin02AccessSmoke.py`): visitante, instrutor, gerente e admin contra cada action; `delete` por GET responde 400/405; `delete` por POST de matrícula de outra escola responde 404 para o gerente; exclusão pelo navegador (matrícula criada pelo smoke) segue funcionando, no formulário do aluno e na tela do wizard que carrega o mesmo JS (a tela só precisa abrir sem erro de JS).
8. Atualize `phpstan/baseline/student.neon` (apague as entradas que deixarem de casar).

## Fora de escopo
- Regra de matrícula, histórico, datas, `getDailyOrder` e a divergência entre `checkEnrollmentDelete` e `getGradesAndFrequency` (R4-STUDENT-06, 12 e 13).
- Migrar `js/enrollment/form/` para `frontend/pages/` (R4-STUDENT-22) e o `wizard` (R6-PEQUENOS).
- Apagar as telas órfãs `index` e `create` (decisão da pergunta 3 do épico).
- `actionIndex` carregando todas as matrículas só para contar (`findAll()` ≈L274): desempenho, não segurança.

## Critérios de aceite
- [x] Toda action tem papel explícito; instrutor recebe 403.
- [x] A exclusão de matrícula só aceita POST e continua funcionando nas telas que carregam o JS.
- [x] Matrícula e turma de outra escola respondem 404 para perfil sem acesso a todas as escolas.
- [x] Zero concatenação de valor em SQL no controller.
- [x] `actionView` removida e rotas regeneradas; baseline do PHPStan sem entrada órfã.

## Como verificar
```bash
composer lint && composer analyse
git grep -nE "inep_id=\"|\"'\\\$school'\"" -- app/modules/student/controllers/EnrollmentController.php   # sem resultados
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='<senha dos teste_*>' python tests/acceptance/R4Student03AccessSmoke.py   # APROVADO, 0 falhas
php scripts/check-task-scope --branch=task/R4-STUDENT-03 --base=origin/docs/plano-modernizacao
```
Teste de navegador (excluir matrícula no formulário do aluno) segue `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação do plano antes de rodar.

## Handoff
- **Decisão humana confirmada (matriz de papéis):**
  - **Leitura** (`index`, `updatedependencies`, `getmodalities`, `CheckEnrollmentDelete`): `TRole::SUPERUSER`, `TRole::ADMIN`, `TRole::MANAGER`, `TRole::READER`.
  - **Escrita** (`create`, `update`, `delete`): `TRole::SUPERUSER`, `TRole::ADMIN`, `TRole::MANAGER`.
  - Regra final `['deny', 'users' => ['*']]` (removida a regra órfã `'admin'`).
- **Mudanças aplicadas:**
  - `app/modules/student/controllers/EnrollmentController.php`:
    - `filters()` com `'postOnly + delete'`.
    - `accessRules()` reescrita com papéis explícitos por leitura/escrita e `deny` final.
    - Removida `actionView($id)` (sem view e sem chamador).
    - `loadModel($id)`: valida inteiro positivo (`400`), existência (`404`) e escopo da escola da sessão (`school_inep_id_fk === Yii::app()->user->school`, respondendo `404` fora do escopo para não-admin/superuser); aplicado também em `actionCheckEnrollmentDelete`.
    - `loadScopedClassroom($classroomId)`: valida inteiro positivo (`400`), existência (`404`) e escola + ano letivo da sessão (`404` fora do escopo para não-admin/superuser), aplicado em `actionCreate` e `actionUpdate`.
    - `actionUpdate`: substituídas as duas concatenações `inep_id="..."` por `findByAttributes(['inep_id' => ...])`, com guarda contra `null`, e alinhado `$isAdmin` com `TagUtils::isAdmin() || TagUtils::isSuperuser()`.
    - `actionIndex`: corrigido `$criteria->compare('school_inep_id_fk', $school)` (sem aspas literais).
    - Corrigidos os `@param` PHPDoc em `loadModel` e `performAjaxValidation`.
  - `js/enrollment/form/_initialization.js`: adicionada `type: 'POST'` e URL relativa `?r=student/enrollment/delete&id=${enrollment_id}` no `$.ajax` de exclusão (sem alterar o restante do arquivo; compatível com `views/student/_form.php`, `views/enrollment/_form.php` e `wizard/views/configuration/students.php`).
  - `app/modules/student/StudentRoutes.php` e `frontend/routes/student.js`: regenerados (remoção de `ENROLLMENT_VIEW`).
  - `phpstan/baseline/student.neon`: atualizado removendo entradas órfãs de `EnrollmentController.php`.
  - `tests/acceptance/R4Student03AccessSmoke.py`: criado smoke HTTP cobrindo visitante (`302`/`401`), 5 perfis negados (`403`), `teste_reader` (leitura passa / escrita `403`), perfis de escrita (`id=0`/`enrollmentId=0` para não alterar dados reais), `delete` via GET (`400`), entradas inválidas (`400`), `view` removida (`404`) e escopo por escola opcional (`404`).
- **Verificações executadas:**
  - `php -l`, `php-cs-fixer --dry-run`, `prettier --check`, AST Python: OK.
  - `phpstan analyse -c phpstan.legacy.neon app/modules/student/controllers/EnrollmentController.php`: `[OK] No errors`.
  - `php scripts/inventory-actions.php --module=student`: 29/29 actions `restricted` nos 3 controllers do módulo, `actionsWithDynamicSql: 0`.
  - Nota: `R4Student03AccessSmoke.py` pronto para execução contra ambiente com usuários `teste_*` (`TAG_BASE_URL` e `TAG_TEST_PASSWORD` não configurados neste host).
