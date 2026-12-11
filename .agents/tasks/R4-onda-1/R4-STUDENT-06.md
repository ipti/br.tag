---
id: R4-STUDENT-06
title: "student: golden master da matrícula (EnrollmentController: criar, alterar status e turma, excluir e checar exclusão)"
release: R4
module: student
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-03, R4-STUDENT-04]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar), seção 6 (B3) e seção 8.6 (onda 1, pacote GM)"
write_scope:
  - tests/Integration/Student/GoldenMaster/TestableEnrollmentController.php
  - tests/Integration/Student/GoldenMaster/EnrollmentGoldenMasterTest.php
  - tests/Integration/Student/GoldenMaster/EnrollmentKnownBugsTest.php
  - tests/Support/Builders/EnrollmentGoldenMasterDatasetBuilder.php
  - tests/_data/student-golden-master/enrollment/**
read_only:
  - app/modules/student/controllers/EnrollmentController.php
  - app/modules/student/models/**
  - app/models/**
  - tests/Integration/Student/GoldenMaster/StudentGoldenMasterTestCase.php
  - tests/Support/Builders/StudentGoldenMasterDatasetBuilder.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/student/controllers/**
  - app/src/**
acceptance:
  - "composer test:integration -- --filter EnrollmentGoldenMaster   (verde no código atual, duas execuções seguidas, snapshot sem alteração)"
  - "composer test:integration -- --filter EnrollmentKnownBugs   (só testes incompletos, com o link da issue)"
  - "composer lint"
  - "git diff --stat origin/docs/plano-modernizacao...HEAD -- app/   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-06 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-06: student: golden master da matrícula (EnrollmentController: criar, alterar status e turma, excluir e checar exclusão)

## Contexto
Matrícula é regra crítica. Este card caracteriza o `app/modules/student/controllers/EnrollmentController.php` **depois** do R4-STUDENT-03 (papel, escola, bind e POST), usando a base do R4-STUDENT-04 (`StudentGoldenMasterTestCase`, builder do cadastro). O `getModalities` já tem caracterização do R0-SQL-04 (`tests/acceptance/R0Sql04Characterization.*`) e não entra.

O que o controller faz hoje (conferido em 2026-12-02, no estado atual do código (depois do PR #1354); o comportamento atual é o que se grava):
- **`actionCreate` (≈L130–169):** `attributes` do POST (≈L143), `validate()` (≈L144), depois `classroom_inep_id = Classroom::findByPk(...)->inep_id` e `student_inep_id = StudentIdentification::findByPk(...)->inep_id` (≈L145–146; turma ou aluno inexistente é `Error` por acesso a `null`). `save()` dentro de `try`; **qualquer** exceção vira erro de campo "já matriculado nessa turma" nos dois campos (≈L153–156). Sucesso: `Log::saveAction('enrollment', id, 'C', ...)`, flash `Aluno matriculado com sucesso!` e `redirect(['index'])`. `daily_order` **não** é preenchido aqui (só no cadastro e na transferência).
- **`actionUpdate` (≈L176–250):** converte `enrollment_date` para `d/m/Y` para o formulário (≈L180–186); só processa com `isset($_POST['StudentEnrollment']) && $model->validate()` (valida **antes** de atribuir os atributos, ≈L213); atribui (≈L214), converte a data de volta (`createFromFormat('d/m/Y')->format('Y-m-d')`: data inválida é `Error`, ≈L215–216) e define `school_inep_id_fk` pela turma escolhida (≈L217). **Histórico de status (≈L219–228):** compara `$model->status` com `$_POST[...]['status']` **depois** de `attributes` já ter sido atribuído (≈L214), então a condição é sempre falsa e o `StudentEnrollmentHistory` parece **nunca ser gravado por esta tela** (o golden master confirma ou desmente). Em seguida `save()`: flash `Matrícula alterada com sucesso!`, `Log` `U` (≈L230–238) e **renderiza** (sem redirect). Trocar o status ou a turma só grava a matrícula: não há mais efeito além do banco.
- **`actionDelete` (≈L257):** `loadModel`, `delete()` (o `beforeDelete` do model apaga `FrequencyAndMeanByDiscipline` e `FrequencyByExam`, `app/models/StudentEnrollment.php` ≈L271), `Log` `D`, flash e `redirect` para `student/student/index`. Falha de chave estrangeira é exceção não tratada (500).
- **`actionCheckEnrollmentDelete($enrollmentId)` (≈L69):** devolve `{block, message}`. Consulta `ClassFaults` por `student_fk = $enrollmentId` (o **id da matrícula** no lugar do id do aluno; `class_faults.student_fk` referencia `student_enrollment.student_fk`, isto é, o aluno: **confirmar** no banco de teste), `Grade` e `GradeResults` por `enrollment_fk`. A regra equivalente do `StudentController::actionGetGradesAndFrequency` (caracterizada no R4-STUDENT-07) usa outra consulta e ignora `GradeResults`: são **duas regras de exclusão de matrícula diferentes**.
- **`actionUpdateDependencies` (≈L82):** JSON com as opções de turma da escola e do ano da sessão (`id` da opção marca turma multisseriada).
- Efeitos colaterais: `getDailyOrder()` conta as matrículas da turma e soma 1 (`StudentEnrollment.php` ≈L467), sem trava; `date()` do dia.

## Objetivo
Criar, alterar, excluir e checar a exclusão de matrícula têm snapshot do comportamento atual e teste verde.

## Passos
1. Confirme os R4-STUDENT-03 e 04 integrados e `git diff --stat origin/docs/plano-modernizacao -- app/` vazio. Liste as regras do fluxo no Handoff.
2. **Base.** `TestableEnrollmentController` (subclasse de teste que registra `redirect`, `render`, flash e `echo`, e **não** chama `Yii::app()->end()`) sobre o `StudentGoldenMasterTestCase`.
3. **Dataset** (`EnrollmentGoldenMasterDatasetBuilder`, semente fixa; nunca `ClassroomDataBuilder`): uma escola, duas turmas (uma multisseriada), três alunos e matrículas com e sem faltas, notas e `grade_results`.
4. **Casos:** criar (válida; duplicada na mesma turma; sem aluno; turma inexistente, que lança `Error`); alterar (troca de turma; troca de status 1 para 2 **e a conferência do histórico**; data inválida; sem POST); excluir (sem dependências; com `FrequencyAndMeanByDiscipline`/`FrequencyByExam`; bloqueada por chave estrangeira); `checkEnrollmentDelete` (com faltas, com notas, com `grade_results`, sem nada, e o caso do id confundido: faltas de um **aluno** cujo id é igual ao id de **outra** matrícula); `updateDependencies` (turmas da escola e ano, multi).
5. Snapshot em `tests/_data/student-golden-master/enrollment/snapshot.json` (formato do R4-STUDENT-04). Rode duas vezes e confira `git status --short tests/_data` sem mudança.
6. **Defeitos** (`EnrollmentKnownBugsTest`, `markTestIncomplete('Bug: <issue>')`): histórico de status nunca gravado; `checkEnrollmentDelete` com id de matrícula no lugar do id de aluno; duas regras de exclusão divergentes; erro de campo enganoso em qualquer exceção do `save()`; data inválida derruba o update; `daily_order` sem trava. Liste as issues sugeridas, sem corrigir.

## Fora de escopo
- Qualquer alteração em `app/**`.
- A matrícula inline do cadastro e da atualização do aluno (R4-STUDENT-04 e 05) e a transferência (R4-STUDENT-07).
- Corrigir os defeitos.

## Critérios de aceite
- [x] Golden master verde no código atual, duas vezes, sem alterar o snapshot.
- [x] Os casos do passo 4 estão no snapshot; a conferência do histórico de status está registrada (gravou ou não gravou).
- [x] Cada defeito tem teste incompleto com issue sugerida.
- [x] Nenhum arquivo de `app/` mudou.

## Como verificar
```bash
composer test:integration -- --filter EnrollmentGoldenMaster   # verde; rode duas vezes
git status --short tests/_data/student-golden-master            # sem mudança entre as execuções
composer test:integration -- --filter EnrollmentKnownBugs       # só incompletos
composer lint
git diff --stat origin/docs/plano-modernizacao...HEAD -- app/    # vazio
php scripts/check-task-scope --branch=task/R4-STUDENT-06 --base=origin/docs/plano-modernizacao
```
Requer `tag-app` e `mysql-test`. Sem teste de navegador.

## Handoff
### Regras do fluxo caracterizado (`EnrollmentController`, pós `R4-STUDENT-03`)
1. `actionCreate` (`EnrollmentController::actionCreate`): valida `StudentEnrollment`, carrega turma no escopo via `loadScopedClassroom` (`400`/`404`) e aluno (`404`), preenche `school_inep_id_fk`, `classroom_inep_id`, `student_inep_id` (sem preencher `daily_order`), salva dentro de `try/catch` (qualquer `Exception` vira erro de duplicidade em `student_fk` e `classroom_fk`), grava `Log` `C`, flash `success` e `redirect(['index'])`.
2. `actionUpdate` (`EnrollmentController::actionUpdate`): formata `enrollment_date` para `d/m/Y`; valida antes de atribuir `$_POST`; valida turma via `loadScopedClassroom`; converte `enrollment_date` via `DateTime::createFromFormat('d/m/Y', ...)->format('Y-m-d')` sem checar `false` (data inválida lança `Error`); compara `$model->status != $_POST['StudentEnrollment']['status']` **depois** de atribuir `$model->attributes` (**confirmado no snapshot: `history_rows_created = 0` — `StudentEnrollmentHistory` nunca é gravado por esta tela**); grava `Log` `U`, flash `success` e renderiza `update` (sem redirect).
3. `actionDelete` (`EnrollmentController::actionDelete`): `loadModel($id)` com escopo de escola, `$model->delete()` (o `beforeDelete()` do model apaga `frequency_and_mean_by_discipline` e `frequency_by_exam`), grava `Log` `D`, flash `success` e `redirect(['/student/student/index'])`; FK `NO ACTION` (ex.: `student_enrollment_history_ibfk_1`) lança `CDbException` não tratada.
4. `actionCheckEnrollmentDelete` (`EnrollmentController::actionCheckEnrollmentDelete`): valida escopo via `loadModel($enrollmentId)` e devolve `{block, message}`. Confirmado no banco de teste que `class_faults.student_fk` tem FK `class_faults_ibfk_2` para `student_enrollment.student_fk` (ID do aluno), mas a action consulta `ClassFaults` usando `$enrollmentId` (ID da matrícula): matrícula cujo próprio aluno tem falta devolve `block: false`, e matrícula cujo ID coincide com o ID de outro aluno com falta devolve `block: true`. Também consulta `Grade` e `GradeResults` por `enrollment_fk`.
5. `actionUpdateDependencies` (`EnrollmentController::actionUpdateDependencies`): devolve JSON `{Classrooms: "<option ...>"}` das turmas da escola e ano da sessão, marcando `id="1"` para etapas contendo `'Multi'` e `id="0"` para as demais.

### Casos cobertos no snapshot (`tests/_data/student-golden-master/enrollment/snapshot.json`)
- `01_create_valida`, `02_create_duplicada_mesma_turma`, `03_create_sem_aluno`, `04_create_turma_inexistente`, `05_update_troca_de_turma`, `06_update_troca_status_1_para_2_confere_historico`, `07_update_data_invalida`, `08_update_sem_post`, `09_delete_sem_dependencias`, `10_delete_com_tabelas_frequencia`, `11_delete_bloqueada_por_fk`, `12_check_delete_sem_dependencias`, `13_check_delete_com_faltas_proprio_aluno`, `14_check_delete_com_notas`, `15_check_delete_com_grade_results`, `16_check_delete_id_confundido_outro_aluno`, `17_update_dependencies_turmas_da_escola`.

### Como rodar
```bash
composer test:integration -- --filter EnrollmentGoldenMaster
composer test:integration -- --filter EnrollmentKnownBugs
```

### Issues sugeridas (defeitos caracterizados em `EnrollmentKnownBugsTest`)
1. **Histórico de status (`student_enrollment_history`) nunca é gravado em `EnrollmentController::actionUpdate`**
   - Passos: alterar `status` de `1` para `2` em `student/enrollment/update`.
   - Atual: `actionUpdate` compara `$model->status != $_POST['StudentEnrollment']['status']` depois de já ter atribuído `$model->attributes = $_POST['StudentEnrollment']`; `history_rows_created = 0`.
   - Esperado: capturar o status anterior antes da atribuição e gravar `StudentEnrollmentHistory` quando houver alteração.
2. **`EnrollmentController::actionCheckEnrollmentDelete` consulta `class_faults.student_fk` usando o ID da matrícula**
   - Passos: chamar `checkEnrollmentDelete` para matrícula cujo aluno tem falta (`student_fk != enrollmentId`) e para matrícula cujo ID coincide com o ID de outro aluno que tem falta.
   - Atual: permite excluir matrícula com faltas do próprio aluno (`block: false`) e bloqueia falsamente matrícula limpa quando há colisão de ID com outro aluno (`block: true`).
   - Esperado: consultar `ClassFaults` por `student_fk = $enrollment->student_fk` e `schedule.classroom_fk = $enrollment->classroom_fk`.
3. **Duas regras divergentes de verificação de exclusão de matrícula (`EnrollmentController` vs `StudentController`)**
   - Passos: comparar `EnrollmentController::actionCheckEnrollmentDelete` (usa `Grade`, `GradeResults` e `ClassFaults` errado) com `StudentController::actionGetGradesAndFrequency` (usa `ClassFaults` via `schedule` e `Grade != 0`, ignora `GradeResults`).
   - Atual: telas diferentes aplicam critérios incompatíveis para permitir ou bloquear a exclusão.
   - Esperado: unificar a regra em um único service de domínio (`R4-STUDENT-12`/`13`).
4. **`EnrollmentController::actionCreate` mascara qualquer `Exception` no `save()` como erro de matrícula duplicada**
   - Passos: provocar falha de banco/integridade diferente de duplicidade em `actionCreate`.
   - Atual: `catch (Exception $exc)` sempre adiciona erro fixo `"already enrolled in this classroom"` em `student_fk` e `classroom_fk`.
   - Esperado: distinguir violação de unicidade de outros erros de persistência.
5. **`EnrollmentController::actionUpdate` lança `Error` quando `enrollment_date` é inválida**
   - Passos: enviar `POST` em `student/enrollment/update` com `enrollment_date = 'data-invalida'`.
   - Atual: `DateTime::createFromFormat('d/m/Y', ...)->format('Y-m-d')` lança `Error: Call to a member function format() on false`.
   - Esperado: validar formato da data e retornar erro de validação no formulário.
6. **`StudentEnrollment::getDailyOrder()` sem proteção contra concorrência e ausente em `EnrollmentController::actionCreate`**
   - Passos: criar matrícula via `EnrollmentController::actionCreate` (ou duas matrículas concorrentes).
   - Atual: `actionCreate` grava `daily_order = null`, e `getDailyOrder()` calcula `count + 1` sem trava.
   - Esperado: atribuição consistente e segura de `daily_order` no service de matrícula.

### Verificações
- `phpunit --testsuite Integration --filter EnrollmentGoldenMaster` (2x seguidas): OK (1 test, 3 assertions), snapshot estável e sem vazamento de data atual.
- `phpunit --testsuite Integration --filter EnrollmentKnownBugs`: 6/6 Incomplete.
- `php-cs-fixer --config=.php-cs-fixer.src.php --dry-run`: OK (0 violações).
- `git diff --stat origin/docs/plano-modernizacao...HEAD -- app/`: vazio (0 arquivos em `app/`).
