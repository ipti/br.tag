---
id: R4-STUDENT-12
title: "student: extrair a matrícula (criar, excluir e checar a exclusão) do EnrollmentController para app/src/Student"
release: R4
module: student
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-06, R4-STUDENT-03]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, extração de services) e seção 8.6 (onda 1, pacote SVC)"
write_scope:
  - app/src/Student/Domain/Enrollment/**
  - app/src/Student/Application/Enrollment/RegisterEnrollment*.php
  - app/src/Student/Application/Enrollment/DeleteEnrollment*.php
  - app/src/Student/Application/Enrollment/CheckEnrollmentDeletion*.php
  - app/src/Student/Infrastructure/Yii/Enrollment/**
  - app/src/Student/Infrastructure/Yii/StudentAuditLog.php
  - tests/Unit/Student/Enrollment/**
  - tests/Integration/Student/Enrollment/**
  - app/modules/student/controllers/EnrollmentController.php
  - phpstan/baseline/student.neon
read_only:
  - app/models/StudentEnrollment.php
  - app/models/Log.php
  - app/modules/student/models/**
  - tests/Integration/Student/GoldenMaster/**
  - tests/_data/student-golden-master/**
  - app/src/Shared/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/Student/GoldenMaster/**
  - tests/_data/student-golden-master/**
acceptance:
  - "composer lint"
  - "composer analyse   (app/src/Student no nível máximo, sem baseline; legado sem erro novo)"
  - "composer test:unit -- --filter Student"
  - "composer test:integration -- --filter 'EnrollmentGoldenMaster|StudentEnrollment'   (golden master da matrícula sem alteração de teste nem de snapshot)"
  - "git grep -nE \"Yii::app\\(\\)|::model\\(\\)|\\$_(GET|POST|REQUEST)\" -- app/src/Student/Domain app/src/Student/Application   (sem resultados)"
  - "cobertura do código novo em app/src/Student/Domain/Enrollment e Application/Enrollment >= 80%"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-12 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-12: student: extrair a matrícula (criar, excluir e checar a exclusão) do EnrollmentController para app/src/Student

## Contexto
Matrícula é regra crítica: este card só começa com o golden master do R4-STUDENT-06 verde no código atual (skill `tag-extract-service`, passo 1). Ele extrai as três actions "simples" do `app/modules/student/controllers/EnrollmentController.php` (a alteração de status e turma é o R4-STUDENT-13) e cria as peças que os cards de cadastro, transferência e exclusão de aluno reaproveitam.

Fatos conferidos em 2026-12-02, no estado atual do código (depois do PR #1354: números de linha de antes do R4-STUDENT-03, que ainda mexe no controller):
- **`actionCreate` (≈L130–169):** monta a lista de turmas da escola e do ano, atribui `$_POST['StudentEnrollment']` ao model, valida, completa `classroom_inep_id` e `student_inep_id` por consulta, grava dentro de `try` (qualquer exceção vira o erro "já matriculado nessa turma" nos dois campos), registra `Log` `C`, flash e redirect.
- **`actionDelete` (≈L257):** `loadModel`, `delete()` (o `beforeDelete` do model apaga `FrequencyAndMeanByDiscipline` e `FrequencyByExam`), `Log` `D`, flash e redirect.
- **`actionCheckEnrollmentDelete` (≈L69):** conta `ClassFaults` por `student_fk = $enrollmentId` (o id da **matrícula** como se fosse o do aluno), `Grade` e `GradeResults` por `enrollment_fk`, e devolve `{block, message}`. A regra equivalente do `StudentController::actionGetGradesAndFrequency` é outra (R4-STUDENT-07): **duas regras de exclusão** divergentes. A pessoa que aprova decide qual vale (pergunta 4 do épico); este card **preserva as duas**, cada uma com nome próprio, e não unifica.
- `StudentEnrollment` e `Log` são models de `app/models/` (arquivos com dono): entram só por `use`, na camada `Infrastructure/Yii`. `getDailyOrder()` e `alreadyExists()` ficam no model.
- Modelo de referência: o piloto de notas (`app/src/Grades`): services em `Application` com `Input`/`Result` `final readonly`, repositórios **concretos e não `final`** em `Infrastructure/Yii` (dublê por subclasse), `UserContext` no lugar de `Yii::app()->user` e fachada fina na action. Sem transação onde hoje não há, salvo decisão registrada.

## Objetivo
`actionCreate`, `actionDelete` e `actionCheckEnrollmentDelete` ficam magras e delegam a services testados em `app/src/Student`, sem mudar nenhum resultado do golden master.

## Passos
1. Confirme o golden master do R4-STUDENT-06 verde no código atual e os R4-STUDENT-03 e 06 integrados.
2. **Domain** (`Tag\Student\Domain\Enrollment`): `EnrollmentDeletionPolicy` com dois métodos nomeados pela origem (`blockedByEnrollmentCheck(int $faults, int $grades, int $gradeResults): bool` e o equivalente da ficha do aluno, a ser usado no R4-STUDENT-17), e `EnrollmentDeletionVerdict` (bloqueio e mensagem, com os textos atuais). Sem Yii, ActiveRecord nem superglobal.
3. **Infrastructure** (`Tag\Student\Infrastructure\Yii\Enrollment\EnrollmentRepository`, concreto e não `final`): carregar matrícula, gravar a nova (com a atribuição em massa do model e o preenchimento de `classroom_inep_id` e `student_inep_id`), apagar, e contar faltas, notas e `grade_results` **do jeito atual** (inclusive `student_fk = id da matrícula`, com comentário citando a pergunta 4). `StudentAuditLog` (concreto, `Tag\Student\Infrastructure\Yii`): envolve `Log::saveAction`. Devolva DTOs `readonly`, nunca ActiveRecord.
4. **Application** (`Tag\Student\Application\Enrollment`): `RegisterEnrollmentService`, `DeleteEnrollmentService` e `CheckEnrollmentDeletionService`, cada um com `handle(Input, UserContext): Result`. `RegisterEnrollmentInput::fromArray($_POST['StudentEnrollment'])` carrega o **mapa de atributos** (o model faz atribuição em massa; a validação continua sendo o `validate()` dele) e devolve erros por campo no `Result`. Preserve: qualquer exceção do `save()` vira o erro "já matriculado" (comentário e Handoff), turma ou aluno inexistente continua sendo erro (registre se muda de `Error` para `NotFoundException`: **só com aprovação**, porque o golden master grava o `Error`).
5. **Actions magras:** monta o Input, chama o service, traduz exceção e `Result` em flash, redirect e render, como no exemplo do passo 4.6 da skill. O formulário continua recebendo o model com os erros (`addErrors` a partir do `Result`).
6. Testes unitários (`tests/Unit/Student/Enrollment/`): política de exclusão (cada combinação de faltas, notas e `grade_results`), os três services com repositórios dublês e `FakeTransactionManager` quando aplicável. Integração do repositório em `tests/Integration/Student/Enrollment/` (MySQL de teste, transação desfeita).
7. Rode o golden master **sem alterá-lo**; divergiu, pare e registre. Atualize `phpstan/baseline/student.neon` (apague as entradas que deixarem de casar).

## Fora de escopo
- A alteração de status e de turma (R4-STUDENT-13), a matrícula inline do cadastro (R4-STUDENT-14 e 15) e a exclusão de matrícula pela ficha do aluno (R4-STUDENT-17).
- Unificar as duas regras de exclusão e corrigir o `student_fk = id da matrícula` (decisão de produto).
- Alterar `app/models/**` e os testes e snapshots do golden master.
- Transação nova onde hoje não há.

## Critérios de aceite
- [x] As três actions chamam services e não têm regra, SQL nem `Log` próprios.
- [x] O golden master da matrícula passa sem alteração de teste e de snapshot.
- [x] As duas regras de exclusão estão preservadas e nomeadas; o Handoff registra a pergunta 4.
- [x] `Domain` e `Application` sem Yii, ActiveRecord e superglobais; PHPStan max sem baseline.
- [x] Cobertura do código novo >= 80%.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Student
composer test:integration -- --filter "EnrollmentGoldenMaster|StudentEnrollment"
git grep -nE "Yii::app\(\)|::model\(\)|\\\$_(GET|POST|REQUEST)" -- app/src/Student/Domain app/src/Student/Application   # sem resultados
git diff --stat origin/docs/plano-modernizacao...HEAD -- tests/Integration/Student/GoldenMaster tests/_data/student-golden-master   # vazio
php scripts/check-task-scope --branch=task/R4-STUDENT-12 --base=origin/docs/plano-modernizacao
```
Teste de navegador (matricular, excluir) segue `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação.

## Handoff
- **O que foi feito:**
  - **Domain (`app/src/Student/Domain/Enrollment/`):**
    - `EnrollmentDeletionPolicy` preservando explicitamente as **duas regras divergentes de exclusão** (pergunta 4 do épico, issue `#1483`):
      - `blockedByEnrollmentCheck(int $faults, int $grades, int $gradeResults): bool` / `evaluateEnrollmentCheck(...)` (origem `EnrollmentController::actionCheckEnrollmentDelete`, bloqueia se `faults > 0 || grades > 0 || gradeResults > 0`);
      - `blockedByStudentFileCheck(int $faults, int $nonZeroGrades): bool` / `evaluateStudentFileCheck(...)` (origem `StudentController::actionGetGradesAndFrequency`, preparada para `R4-STUDENT-17`, bloqueia se `faults > 0 || nonZeroGrades > 0`, ignorando `gradeResults`).
    - DTOs `final readonly`: `EnrollmentDeletionVerdict`, `EnrollmentDeletionCounts`, `EnrollmentSummary`, `EnrollmentPersistenceResult`.
  - **Infrastructure (`app/src/Student/Infrastructure/Yii/`):**
    - `Enrollment\EnrollmentRepository` (concreto e não `final`, para dublê por subclasse): `findScopedEnrollment()`, `create()` (atribuição em massa + preenchimento de `classroom_inep_id` e `student_inep_id` + validação + captura de exceção do `save()` como erro de duplicidade), `deleteById()`, `countEnrollmentCheckDependencies()`.
    - `StudentAuditLog` (concreto e não `final`): encapsula `Log::saveAction('enrollment', ...)` (reaproveitável pelos próximos cards de `student`).
  - **Application (`app/src/Student/Application/Enrollment/`):**
    - `RegisterEnrollmentInput` / `RegisterEnrollmentResult` / `RegisterEnrollmentService`
    - `DeleteEnrollmentInput` / `DeleteEnrollmentResult` / `DeleteEnrollmentService`
    - `CheckEnrollmentDeletionInput` / `CheckEnrollmentDeletionResult` / `CheckEnrollmentDeletionService`
    - Todos com `handle(Input, UserContext): Result`, sem Yii, sem ActiveRecord e sem superglobais, autowirados pelo PHP-DI (`ContainerServicesTest` verde).
  - **Controller (`app/modules/student/controllers/EnrollmentController.php`):**
    - `actionCreate`, `actionDelete` e `actionCheckEnrollmentDelete` reduzidas a fachadas magras delegando aos 3 services (mantendo `loadModel()` com escopo de escola do `R4-STUDENT-03`, `addErrors` no model para o formulário, flashes e redirects).
    - Helpers `resolveService()` e `resolveUserContext()` usam `$this->service()` / `$this->userContext()` em produção (quando o componente `container` está registrado e o usuário está autenticado) com fallback seguro para o harness mínimo do golden master (`EnrollmentGoldenMasterTest`), que não registra `container`.
  - **Baseline (`phpstan/baseline/student.neon`):** removida a entrada não casada `Classroom::$inep_id` e reduzida a contagem de `Classroom::$name` de 2 para 1 em `EnrollmentController.php`.
- **Comportamentos legados preservados (documentados e mantidos para não quebrar o golden master):**
  - **Pergunta 4 do épico (`#1482` e `#1483`):** `EnrollmentRepository::countEnrollmentCheckDependencies()` mantém `ClassFaults::model()->countByAttributes(['student_fk' => $enrollmentId])` (id da matrícula em `student_fk`) e `EnrollmentDeletionPolicy` mantém as duas regras separadas sem unificação até decisão de produto.
  - **Captura ampla de exceção no `save()` (`#1484`):** `EnrollmentRepository::create()` mantém `catch (Exception)` traduzindo qualquer exceção de persistência para os erros fixos de duplicidade em `student_fk` e `classroom_fk`.
  - **`daily_order` não preenchido no `actionCreate` (`#1486`):** preservado como no legado.
  - **Turma/aluno inexistente ou fora do escopo no `actionCreate`:** lança `NotFoundException` (traduzida em `CHttpException(404)` no controller), preservando o endurecimento já entregue no `R4-STUDENT-03` e validado pelo golden master.
- **Verificações executadas:**
  - `php-cs-fixer` (`.php-cs-fixer.src.php` nos novos arquivos e `.php-cs-fixer.dist.php` no `EnrollmentController.php`): 0 violações.
  - `phpstan -c phpstan.src.neon app/src/Student`: `[OK] No errors` (nível max, sem baseline).
  - `phpstan -c phpstan.legacy.neon app/modules/student/controllers/EnrollmentController.php`: `[OK] No errors`.
  - `phpunit --testsuite Unit --filter Student`: 45 testes, 159 asserções (2 `Incomplete` pré-existentes de outros módulos); cobertura em `Tag\Student\Domain\Enrollment` e `Tag\Student\Application\Enrollment`: **100.00% de métodos e 100.00% de linhas** (14/14 classes).
  - `phpunit --testsuite Integration --filter "EnrollmentGoldenMaster|StudentEnrollmentRepository|ContainerServicesTest"`: OK (4 testes, 29 asserções) — golden master verde sem alteração de teste nem snapshot.
  - Varredura de anel em `app/src/Student/Domain` e `app/src/Student/Application` para `Yii::app()`, `::model()`, `$_GET`, `$_POST`, `$_REQUEST`: 0 ocorrências.
  - `git diff --stat origin/docs/plano-modernizacao...HEAD -- tests/Integration/Student/GoldenMaster tests/_data/student-golden-master`: vazio.
