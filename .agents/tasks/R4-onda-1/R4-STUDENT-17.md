---
id: R4-STUDENT-17
title: "student: extrair a exclusão de aluno e a exclusão de matrícula pela ficha (DeleteStudentService)"
release: R4
module: student
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-07, R4-STUDENT-16]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, extração de services) e seção 8.6 (onda 1, pacote SVC)"
write_scope:
  - app/src/Student/Domain/Deletion/**
  - app/src/Student/Application/Deletion/**
  - app/src/Student/Infrastructure/Yii/Deletion/**
  - tests/Unit/Student/Deletion/**
  - tests/Integration/Student/Deletion/**
  - app/modules/student/controllers/StudentController.php
  - phpstan/baseline/student.neon
  - tests/_data/student-golden-master/transfer-delete/**
read_only:
  - app/models/StudentIdentification.php
  - app/models/StudentEnrollment.php
  - app/src/Student/Domain/Enrollment/**
  - app/src/Student/Infrastructure/Yii/Enrollment/**
  - app/src/Shared/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/Student/GoldenMaster/**
acceptance:
  - "composer lint"
  - "composer analyse   (app/src/Student no nível máximo, sem baseline; legado sem erro novo)"
  - "composer test:unit -- --filter Student"
  - "composer test:integration -- --filter 'StudentDeleteGoldenMaster|DeleteStudent'   (só os casos parciais do snapshot mudam, com a aprovação da pergunta 6, num commit dedicado)"
  - "git grep -nE \"Yii::app\\(\\)|::model\\(\\)|\\$_(GET|POST|REQUEST)\" -- app/src/Student/Domain app/src/Student/Application   (sem resultados)"
  - "cobertura do código novo >= 80%"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-17 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-17: student: extrair a exclusão de aluno e a exclusão de matrícula pela ficha (DeleteStudentService)

## Contexto
Exclusão apaga dado e mexe em matrícula: regra crítica, só começa com o golden master do R4-STUDENT-07 verde no código atual.

Fatos conferidos em 2026-12-02, no estado atual do código (depois do PR #1354: detalhe no Contexto do R4-STUDENT-07):
- `StudentController::actionDelete` (≈L762–806): carrega as matrículas do aluno (`loadModel`, ≈L765), apaga **sem transação** as matrículas (o `beforeDelete` do model remove `FrequencyAndMeanByDiscipline` e `FrequencyByExam`), os documentos, as restrições e a ficha (≈L766–787). Com sucesso: flash `success` e `redirect(['index'])` (≈L789–791); se uma matrícula não apaga, a própria action lança `CHttpException(404)` (≈L793). Qualquer `Throwable` cai no `catch` com flash `error` e `redirect('?r=student/student')` (≈L795–804), **com o que já foi apagado continuando apagado**. A action já não consulta turmas nem chama serviço externo.
- `actionGetGradesAndFrequency` (≈L131–171): quando não há faltas (ligadas ao aluno e à turma pelo `schedule`) nem notas (`Grade` com nota diferente de nulo e de zero), apaga o histórico e a matrícula (≈L158–162) e responde `success: true`; senão `success: false` com a mensagem de bloqueio. Ignora `GradeResults` (a regra do `EnrollmentController::actionCheckEnrollmentDelete` consulta). É a **segunda regra** de exclusão de matrícula (pergunta 4 do épico): este card a preserva, usando a política nomeada que o R4-STUDENT-12 deixou pronta.
- Desde o R4-STUDENT-02 as duas actions só aceitam POST.
- `StudentIdentification`, `StudentEnrollment`, `StudentDocumentsAndAddress`, `StudentRestrictions` e `StudentEnrollmentHistory` são de `app/models/` (arquivos com dono): entram por `use` no repositório.

## Objetivo
`actionDelete` e `actionGetGradesAndFrequency` ficam magras e delegam a `DeleteStudentService` e `DeleteEnrollmentIfEmptyService`, sem mudar o golden master (exceto o que a pergunta 6 aprovar).

## Passos
1. Confirme o golden master do R4-STUDENT-07 verde no código atual e o R4-STUDENT-16 integrado.
2. **Domain** (`Tag\Student\Domain\Deletion`): `StudentDeletionOutcome` (enum: `Deleted`, `NotDeletable`) e, se precisar, `EnrollmentRemovalVerdict`. A decisão de bloquear a exclusão de matrícula usa `EnrollmentDeletionPolicy` do R4-STUDENT-12 (método da ficha do aluno).
3. **Infrastructure** (`Tag\Student\Infrastructure\Yii\Deletion\StudentDeletionRepository`, concreto e não `final`): carregar as matrículas do aluno, apagar matrículas, documentos, restrições e ficha na ordem de hoje, e as consultas de faltas e notas do `getGradesAndFrequency` **como hoje**. Devolva DTOs `readonly`.
4. **Application** (`Tag\Student\Application\Deletion`): `DeleteStudentInput/Result/Service` e `DeleteEnrollmentIfEmptyInput/Result/Service`, `handle(Input, UserContext): Result`. O `DeleteStudentService` apaga preservando a ordem e o `NotDeletable` quando uma matrícula não apaga; hoje a action não grava `Log` (confirme e registre no Handoff).
5. **Actions magras:** montam os Inputs, chamam os services e traduzem em flash, redirect (inclusive `'?r=student/student'` do `catch`) e JSON (`{success, message}`, mesmos textos). `Yii::app()->end()` continua na action.
6. Testes unitários (`tests/Unit/Student/Deletion/`): os dois services com repositório dublê (exclusão completa, matrícula que não apaga, bloqueio por faltas, por notas, nenhum bloqueio, com e sem `grade_results`). Integração do repositório em `tests/Integration/Student/Deletion/`.
7. **Atomicidade (passo condicional).** Com a pergunta 6 do épico respondida no Handoff, apague matrículas, documentos, restrições e ficha numa transação (falha desfaz tudo e mostra o aviso de hoje) e regrave **só** os casos parciais de `tests/_data/student-golden-master/transfer-delete/` num commit dedicado que cita a aprovação. Sem aprovação, preserve.
8. Rode o golden master. Atualize `phpstan/baseline/student.neon`.

## Fora de escopo
- A regra de exclusão pela tela de matrícula (R4-STUDENT-12) e a unificação das duas regras de bloqueio (pergunta 4).
- Apagar vacinas, transtornos e IMC explicitamente (hoje ficam por conta das chaves estrangeiras): mudança de regra, fica para decisão de produto.
- O JS e a view da lista (R4-STUDENT-19) e da ficha (R4-STUDENT-27).
- Alterar `app/models/**`, os testes do golden master e os outros snapshots.

## Critérios de aceite
- [x] As duas actions não têm regra nem SQL próprios.
- [x] O golden master da exclusão passa; qualquer caso alterado tem a aprovação da pergunta 6 citada em commit dedicado.
- [x] `Domain` e `Application` sem Yii, ActiveRecord e superglobais; PHPStan max sem baseline.
- [x] Cobertura do código novo >= 80%.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Student
composer test:integration -- --filter "StudentDeleteGoldenMaster|DeleteStudent"
git grep -nE "Yii::app\(\)|::model\(\)|\\\$_(GET|POST|REQUEST)" -- app/src/Student/Domain app/src/Student/Application   # sem resultados
git diff --stat origin/docs/plano-modernizacao...HEAD -- tests/Integration/Student/GoldenMaster   # vazio (o teste não muda)
php scripts/check-task-scope --branch=task/R4-STUDENT-17 --base=origin/docs/plano-modernizacao
```
Teste de navegador (excluir aluno; excluir matrícula na ficha) segue `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação.

## Handoff
- **Decisão da Pergunta 6 do épico (aprovada pela revisão humana em 2026-12-14 no `R4-STUDENT-14`):**
  - Commit 1: extração completa de `DeleteStudentService` e `DeleteEnrollmentIfEmptyService` preservando 100% dos golden masters (`delete.snapshot.json` intocado).
  - Commit 2 (dedicado): ativação da atomicidade transacional em `DeleteStudentService` (`$rollbackOnFailure = true`) e atualização **exclusiva** do único caso parcial em `tests/_data/student-golden-master/transfer-delete/delete.snapshot.json` (`03_delete_aluno_com_matricula_bloqueada_estado_parcial`: `enrollments_after` de `1` para `2`, pois a matrícula apagada antes da falha de FK agora é restaurada pelo rollback).
- **O que foi feito:**
  - **Domain (`app/src/Student/Domain/Deletion/`):**
    - `StudentDeletionOutcome` (enum: `Deleted`, `NotDeletable`) e `StudentFileEnrollmentCounts` (`final readonly`).
    - Reutilizada a política `EnrollmentDeletionPolicy::evaluateStudentFileCheck()` do `R4-STUDENT-12` (segunda regra divergente de exclusão de matrícula — pergunta 4 do épico preservada sem unificação).
  - **Infrastructure (`app/src/Student/Infrastructure/Yii/Deletion/StudentDeletionRepository.php`):**
    - Concreto e não `final`: `assertScopedStudentExists()` (com herança RBAC de `admin`/`superuser`), `deleteStudentCascade()` (ordem legada: matrículas → documentos → restrições → ficha, com `SAVEPOINT r4_student_delete` quando há transação ativa), `countStudentFileEnrollmentDependencies()` (faltas por aluno + turma via `schedule` e `Grade` diferente de zero, ignorando `GradeResults`) e `deleteEnrollmentWithHistory()`.
  - **Application (`app/src/Student/Application/Deletion/`):**
    - `DeleteStudentInput` / `DeleteStudentResult` / `DeleteStudentAbortedException` / `DeleteStudentService` (`TransactionManager` + rollback em falha; confirmado que `actionDelete` legado não grava `Log`, comportamento preservado).
    - `DeleteEnrollmentIfEmptyInput` / `DeleteEnrollmentIfEmptyResult` / `DeleteEnrollmentIfEmptyService` (`handle(Input, UserContext): Result`, autowirados pelo PHP-DI).
  - **Controller (`app/modules/student/controllers/StudentController.php`):**
    - `actionDelete` e `actionGetGradesAndFrequency` reduzidas a fachadas magras delegando aos dois services, preservando flashes (inclusive a mensagem exata do `catch`), redirects (`['index']` e `'?r=student/student'`), JSON `{success, message}` e `Yii::app()->end()`.
  - **Baseline (`phpstan/baseline/student.neon`):**
    - Removida a última entrada de `StudentController.php` (`Classroom::$id`) — `StudentController.php` agora tem **0 entradas** na baseline estática.
- **Verificações executadas:**
  - `php-cs-fixer` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php`): 0 violações.
  - `phpstan -c phpstan.src.neon app/src/Student`: `[OK] No errors` (nível max, sem baseline).
  - `phpstan -c phpstan.legacy.neon app/modules/student/controllers/StudentController.php`: `[OK] No errors` (0 entradas no baseline).
  - `phpunit --testsuite Unit --filter Student`: 85 testes, 357 asserções (**100.00%** de métodos e linhas em todas as classes novas de `Domain/Deletion` e `Application/Deletion`, com `FakeTransactionManager`).
  - `phpunit --testsuite Integration --filter "StudentDeleteGoldenMaster|StudentTransferGoldenMaster|DeleteStudent|ContainerServicesTest"`: OK (7 testes, 39 assertions).
  - `git grep -nE 'Yii::app\(\)|::model\(\)|\$_(GET|POST|REQUEST)' -- app/src/Student/Domain app/src/Student/Application`: 0 ocorrências.
  - `git diff --stat origin/docs/plano-modernizacao...HEAD -- tests/Integration/Student/GoldenMaster`: vazio.
