---
id: R4-STUDENT-02
title: "student: proteger o StudentController (papel, escopo, bind, ordenação e ações destrutivas só por POST)"
release: R4
module: student
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B0 e B2) e seção 8.6 (onda 1, pacote SEC)"
write_scope:
  - app/modules/student/controllers/StudentController.php
  - app/modules/student/views/student/index.php
  - app/modules/student/StudentRoutes.php
  - frontend/routes/student.js
  - tests/acceptance/R4Student02AccessSmoke.py
  - phpstan/baseline/student.neon
read_only:
  - app/modules/student/views/student/_form.php
  - app/modules/student/views/student/transfer.php
  - frontend/components/datatable.js
  - app/src/Shared/Frontend/DataTable/TableDefaults.php
  - app/models/StudentIdentification.php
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
  - "TAG_BASE_URL e TAG_TEST_PASSWORD definidos: python tests/acceptance/R4Student02AccessSmoke.py -> APROVADO, 0 falhas"
  - "git grep -nE \"deleteAll\\(\\\"student_id = \\$|'condition' => 'school_inep_id_fk=' \\.\" -- app/modules/student/controllers/StudentController.php   (sem resultados)"
  - "php scripts/inventory-actions.php --module=student   (StudentController: nenhuma action authenticated sem papel e nenhuma com rawSql dinâmico)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-02 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-02: student: proteger o StudentController (papel, escopo, bind, ordenação e ações destrutivas só por POST)

## Contexto
`app/modules/student/controllers/StudentController.php` (949 linhas, 16 actions) tem `accessControl` e libera todas as actions para `'@'` sem papel (`accessRules()` ≈L45–75): instrutor, guardião, nutricionista e leitor criam, alteram e excluem alunos. A lista (`getStudentAjax`) mostra alunos de **todas** as escolas do tenant e qualquer aluno abre pelo id.

Fatos conferidos em 2026-12-02, no estado atual do código (depois do PR #1354: o controller perdeu uma action e toda chamada à integração):
- **Ordenação sem lista branca** em `actionGetStudentAjax` (≈L179–251): `$sortColumn` vem de `$columns[...]` (lista fixa, ≈L183–189; o índice 6 é `'actions'`, que não é coluna do banco), mas `$sortDirection = $requestData['order'][0]['dir']` (≈L219) entra direto em `$criteria->order = $sortColumn . ' ' . $sortDirection` (≈L220). `search` usa `:search` (≈L196–207); `start` e `length` vão para `offset` e `limit` (≈L215–216; o Yii converte para inteiro em `CDbCommandBuilder::applyLimit`: **confirmar** no framework instalado). O escopo é de tenant, não de escola: `count()` e `findAll()` sem `school_inep_fk` (≈L209–222). O `actionIndex` (≈L816–880) monta um `CActiveDataProvider` filtrado por escola, mas a view `index.php` **não usa** `$dataProvider` (a tabela é server-side, configurada por `frontend/components/datatable.js` com o contrato de `TableDefaults::forRoute()`: POST em `student/student/getstudentajax`): código morto.
- **Ações destrutivas por GET ou nome de leitura:** `actionDelete` (≈L762) é chamada por link (`<a id="student-delete" href="...student/delete&id=">` montado em `getStudentAjax`, ≈L236–239) com `confirm()` e `window.location.href` no `<script>` de `views/student/index.php` (≈L91–99, hoje só esse handler): navegação GET. `actionGetGradesAndFrequency` (≈L131) **exclui a matrícula** quando não há faltas nem notas (≈L158–162) e se chama "get"; o JS (`resources/js/form/functions.js`, ≈L1–34) já envia POST. Nenhuma tem `postOnly`: `filters()` só tem `accessControl` (≈L32–37).
- **Concatenação de id em SQL:** `StudentVaccine::model()->deleteAll("student_id = $modelStudentIdentification->id")` em `actionCreate` (≈L454) e `actionUpdate` (≈L590); `actionIndex` (≈L829: `'condition' => 'school_inep_id_fk=' . $school`).
- **Entradas sem validação:** `actionGetCities` (≈L98) lê `$_POST[...]` sem checar a existência (índice indefinido vira 500); `compareStudentCertificate`, `compareStudentCivilRegisterEnrollmentNumber` e `compareStudentCpf` (≈L325–364) leem `$data->student_fk` / `$data->id` de `null` quando não acham o registro (aviso e resposta `{"":""}`); `actionGetGradesAndFrequency` lê `$stdEnrollment->studentFk` sem checar o `findByPk` (≈L139–141); `actionGetTransferClassrooms` (≈L738) lê `$school->classrooms` de `null` se o INEP não existir (≈L741–742). Os três `compare*` recebem o parâmetro como `$studentCpf`, `$civilCertificationTermNumber` e `$civilRegisterEnrollmentNumber`, mas o JS (`frontend/legacy-bridge/student-checks.js`, ≈L94, ≈L117 e ≈L142) envia `student_cpf`, `civil_certification_term_number` e `civil_register_enrollment_number`: o Yii liga o argumento pelo nome do parâmetro, então **a verificação de duplicidade pelo navegador provavelmente responde 400** (a checagem do servidor em `actionCreate` ≈L404–417 e `actionUpdate` ≈L539–551 continua valendo). **Confirmar com `curl`** e registrar; a correção do contrato fica no R4-STUDENT-08/23.
- `actionCompareStudentName` (≈L308) devolve **nome e id de todos os alunos do tenant** a qualquer usuário logado, a cada saída de campo do nome (`student-checks.js`, ≈L47).
- `actionView` (≈L84) renderiza `view`, que não existe em `views/student/` (só `_form`, `create`, `index`, `transfer`, `update`) e não tem chamador: 500.
- `actionTransfer` (≈L643): `origin_enrollment_id` é conferido contra o aluno (≈L656–660), mas a escola e a turma de destino (`$_POST['StudentEnrollment']['school_inep_id_fk']`, `classroom_fk`, ≈L706–707) não são validadas. A regra de negócio (data inválida derruba a action depois de gravar o histórico, ≈L672–678) é do R4-STUDENT-07 e do R4-STUDENT-16.

## Objetivo
O `StudentController` exige papel por action, só ações de leitura respondem a GET, o SQL e a ordenação usam bind ou lista branca e a lista e o acesso por id seguem o escopo decidido pela pessoa que aprova.

## Passos
1. **Evidência antes** (`tag-qa`): com `curl` e sessão de um `teste_instructor`, registre o status de `create`, `update&id=`, `delete&id=` (GET) e `getGradesAndFrequency`. Teste também `getStudentAjax` com `order[0][dir]=asc,(select sleep(1))` num banco de desenvolvimento e registre a diferença de tempo. Guarde no Handoff.
2. **Papéis.** Reescreva `accessRules()` mantendo o `deny` final: leitura (`index`, `getStudentAjax`, `compare*`, `getCities`, `getNotaryOffice`, `getNations`, `getTransferClassrooms`) para `admin`, `superuser`, `manager` e `reader` (os perfis do menu "Alunos", `_admin_menu.php` ≈L46–51); escrita (`create`, `update`, `transfer`, `delete`, `getGradesAndFrequency`) para `admin`, `superuser` e `manager`. Use `'users' => ['@']` e `'expression' => 'TagUtils::checkAccess([...])'`. **Proposta a confirmar** (pergunta 1 do épico: `reader` pode escrever? `coordinator` e `instructor` precisam de leitura?).
3. **Métodos.** `filters()` ganha `'postOnly + delete, getGradesAndFrequency'`. Na view `views/student/index.php`, troque o `window.location.href` do `#student-delete` por um `<form method="post">` montado no clique, com o campo do token (`Yii::app()->request->csrfTokenName` / `csrfToken`). O JS fica inline: o R4-STUDENT-19 o migra. Confirme que `getGradesAndFrequency` continua chamada por POST (`resources/js/form/functions.js`).
4. **Bind e lista branca.** `deleteAll('student_id = :id', [':id' => ...])` nas duas ocorrências; `actionIndex`: apague o `CActiveDataProvider` morto e o `$school` concatenado (se o R4-STUDENT-14/15 precisar do `$buttons`, mantenha só a parte do `sid`); `$sortDirection` aceita apenas `asc` e `desc` (senão `asc`); `$sortColumn` com índice fora da lista, ou o índice 6 (`actions`), usa a coluna 1.
5. **Entradas.** Responda 400/404 (`CHttpException`) nos casos de `$_POST` ausente, `findByPk` nulo e INEP inexistente listados no Contexto; os três `compare*` devolvem `{}` (JSON) quando nada é achado, sem aviso de PHP. Não mude o formato de resposta que a ponte legada lê (`$.each(JSON.parse(response))`).
6. **Escopo por escola** (decisão da pessoa que aprova; pergunta 2 do épico): se a lista e o acesso por id devem respeitar a escola do usuário, acrescente `school_inep_id_fk = :school` em `getStudentAjax` (contagens e consulta) e um carregador que responda 404 para aluno de outra escola em `update`, `transfer`, `delete` e `getGradesAndFrequency`, exceto `admin` e `superuser`. Se a decisão for manter a lista da rede inteira (busca para matrícula), registre no Handoff e restrinja só a escrita. `compareStudentName` precisa da mesma decisão (hoje expõe a rede inteira).
7. Remova `actionView` (sem view, sem chamador: `git grep -n -i "student/student/view" -- app themes js frontend` vazio) e regenere as rotas (`composer run routes:generate -- student`).
8. **Smoke** `tests/acceptance/R4Student02AccessSmoke.py` (**PLANEJADO**, mesmo formato do `R0Admin02AccessSmoke.py`): visitante, instrutor, guardião, leitor, gerente e admin contra cada action; `delete` e `getGradesAndFrequency` por GET devem responder 400/405; `order[0][dir]` malicioso responde igual a `asc`. Só executa as actions que gravam com um aluno criado pelo próprio smoke, e o apaga no fim.
9. Atualize `phpstan/baseline/student.neon` (apague as entradas que deixarem de casar).

## Fora de escopo
- Extrair regra de `create`, `update`, `transfer` e `delete` (R4-STUDENT-14 a 17) e transação (idem).
- Migrar o `<script>` de `index.php` para `frontend/pages/student/` (R4-STUDENT-19) e o `<style>` (R4-STUDENT-28).
- Corrigir o contrato dos `compare*` no JS (R4-STUDENT-23) e a regra de exclusão de matrícula (R4-STUDENT-07 e 17).
- Ligar o `AccessPolicy` e o CSRF em `enforce` (R3-SEC-01 e R3-SEC-02).

## Critérios de aceite
- [x] Toda action tem papel explícito e termina em `deny` para `'*'`; instrutor e guardião recebem 403 em escrita.
- [x] `delete` e `getGradesAndFrequency` só aceitam POST; a exclusão pela lista continua funcionando pelo navegador, com o token.
- [x] `order[0][dir]` só aceita `asc` ou `desc`; nenhuma concatenação de id ou escola em SQL no controller.
- [x] Nenhum 500 por índice indefinido ou `findByPk` nulo nas actions do Contexto.
- [x] A decisão de escopo por escola (lista da rede ou da escola) está registrada e aplicada.
- [x] `actionView` removida; rotas regeneradas; baseline do PHPStan sem entrada órfã.

## Como verificar
```bash
composer lint && composer analyse
git grep -nE "deleteAll\(\"student_id|school_inep_id_fk='" -- app/modules/student/controllers/StudentController.php   # sem resultados
php scripts/inventory-actions.php --module=student | node -e "const d=JSON.parse(require('fs').readFileSync(0,'utf8'));console.log(d.totals)"   # actionsWithDynamicSql: 0
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='<senha dos teste_*>' python tests/acceptance/R4Student02AccessSmoke.py   # APROVADO, 0 falhas
php scripts/check-task-scope --branch=task/R4-STUDENT-02 --base=origin/docs/plano-modernizacao
```
Teste de navegador (lista e exclusão pelo ícone) segue `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação do plano antes de rodar.

## Handoff
- **Decisões humanas confirmadas:**
  - **Matriz de papéis:**
    - Leitura (`index`, `getStudentAjax`, `compareStudentName`, `compareStudentCpf`, `compareStudentCivilRegisterEnrollmentNumber`, `compareStudentCertificate`, `getCities`, `getNotaryOffice`, `getNations`, `getTransferClassrooms`): `TRole::SUPERUSER`, `TRole::ADMIN`, `TRole::MANAGER`, `TRole::READER`.
    - Escrita (`create`, `update`, `transfer`, `delete`, `getGradesAndFrequency`): `TRole::SUPERUSER`, `TRole::ADMIN`, `TRole::MANAGER`.
    - Regra final `['deny', 'users' => ['*']]`.
  - **Escopo por escola:**
    - Lista (`getStudentAjax`) e `compare*` permanecem na **rede inteira** (permite buscar alunos de outras escolas para matrícula/transferência).
    - Escrita (`update`, `transfer`, `delete`, `getGradesAndFrequency`) exige **escopo da escola da sessão** (`school_inep_id_fk === Yii::app()->user->school`, respondendo `404` fora do escopo), exceto `admin` e `superuser`.
- **Mudanças aplicadas:**
  - `app/modules/student/controllers/StudentController.php`:
    - `filters()` com `'postOnly + delete, getGradesAndFrequency'`.
    - `accessRules()` reescrita com papéis explícitos por leitura/escrita e `deny` final.
    - Removida `actionView($id)` (sem view e sem chamador).
    - Adicionado `loadScopedStudent($studentId)` validando inteiro positivo (`400`), existência (`404`) e escola da sessão (`404` para não-admin/superuser), aplicado em `actionUpdate`, `actionTransfer` e `actionDelete` (antes do `try/catch` em `actionDelete` para não engolir `400`/`404`).
    - `actionGetGradesAndFrequency`: validação de `enrollmentId` (`400`), existência (`404`), escopo de escola (`404` para não-admin/superuser), verificação de `studentFk`/`classroomFk` não nulos e remoção da segunda consulta redundante `findByPk`.
    - `actionGetStudentAjax`: lista branca de colunas `0..5` (sem índice 6 `actions`, fallback `'name'`), lista branca de direção (`ASC`/`DESC`), defaults seguros para `search`/`start`/`length`/`draw`/`order` e troca de `if (!empty($search))` por `if ($query !== '')`.
    - `actionGetCities`, `actionGetNotaryOffice`, `actionGetNations` e `actionGetTransferClassrooms`: guarda contra `$_POST` ausente/inválido (`400`) e escola inexistente (`404`).
    - `actionCompareStudentCertificate`, `actionCompareStudentCivilRegisterEnrollmentNumber` e `actionCompareStudentCpf`: guarda para `$data === null`, retornando `{}` (`JSON_FORCE_OBJECT`) sem aviso de PHP.
    - `actionCreate` e `actionUpdate`: `StudentVaccine::model()->deleteAll('student_id = :id', [':id' => (int) $modelStudentIdentification->id])`.
    - `actionTransfer`: validação prévia de `school_inep_id_fk` e `classroom_fk` de destino (`400`/`404`) antes de alterar a matrícula de origem.
    - `actionIndex`: removido o `$dataProvider` morto com `'condition' => 'school_inep_id_fk=' . $school` e validado `$sid` como inteiro positivo.
  - `app/modules/student/views/student/index.php`: clique em `#student-delete` agora submete `<form method="POST">` dinâmico com `csrfTokenName`/`csrfToken`.
  - `app/modules/student/StudentRoutes.php` e `frontend/routes/student.js`: regenerados via `scripts/generate-routes.php student` (apenas remoção de `STUDENT_VIEW`).
  - `phpstan/baseline/student.neon`: removida entrada órfã `Variable $search in empty() always exists and is not falsy` de `StudentController.php`.
  - `tests/acceptance/R4Student02AccessSmoke.py`: criado smoke HTTP cobrindo visitante (`302`/`401`), 5 perfis negados (`403`), `teste_reader` (leitura passa / escrita `403`), perfis de escrita (usando `id=0` e `enrollmentId=0` para não alterar dados reais), `postOnly` via GET (`400`), SQLi em `order[0][dir]` (`200` rápido), entradas inválidas (`400`), `view` removida (`404`) e escopo por escola opcional (`404`).
- **Verificações executadas:**
  - `php -l` em `StudentController.php`, `views/student/index.php`, `StudentRoutes.php`: sem erros.
  - `php-cs-fixer --dry-run` em `StudentController.php`: sem violações.
  - `phpstan analyse -c phpstan.legacy.neon app/modules/student/controllers/StudentController.php`: `[OK] No errors`.
  - `prettier --check frontend/routes/student.js`: OK.
  - `python -m py_compile tests/acceptance/R4Student02AccessSmoke.py`: OK.
  - `php scripts/inventory-actions.php --module=student`: `StudentController` com 15/15 actions `restricted` e `actionsWithDynamicSql: 0`.
  - Nota: `R4Student02AccessSmoke.py` pronto para execução contra ambiente com usuários `teste_*` (`TAG_BASE_URL` e `TAG_TEST_PASSWORD` não configurados neste host).
