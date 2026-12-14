---
id: R4-STUDENT-16
title: "student: extrair o TransferStudentService e a lista de turmas de destino do StudentController"
release: R4
module: student
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-07, R4-STUDENT-15]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, extração de services) e seção 8.6 (onda 1, pacote SVC)"
write_scope:
  - app/src/Student/Domain/Transfer/**
  - app/src/Student/Application/Transfer/**
  - app/src/Student/Infrastructure/Yii/Transfer/**
  - tests/Unit/Student/Transfer/**
  - tests/Integration/Student/Transfer/**
  - app/modules/student/controllers/StudentController.php
  - phpstan/baseline/student.neon
  - tests/_data/student-golden-master/transfer-delete/**
read_only:
  - app/models/StudentEnrollment.php
  - app/models/StudentEnrollmentHistory.php
  - app/models/Classroom.php
  - app/src/Student/Infrastructure/Yii/Enrollment/**
  - app/src/Student/Infrastructure/Yii/StudentAuditLog.php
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
  - "composer test:integration -- --filter 'StudentTransferGoldenMaster|TransferStudent'   (só os casos parciais do snapshot mudam, e só com a aprovação da pergunta 7, num commit dedicado)"
  - "git grep -nE \"Yii::app\\(\\)|::model\\(\\)|\\$_(GET|POST|REQUEST)\" -- app/src/Student/Domain app/src/Student/Application   (sem resultados)"
  - "cobertura do código novo >= 80%"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-16 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-16: student: extrair o TransferStudentService e a lista de turmas de destino do StudentController

## Contexto
Transferir aluno é matrícula, regra crítica: só começa com o golden master do R4-STUDENT-07 verde no código atual.

Fatos conferidos em 2026-12-02, no estado atual do código (depois do PR #1354: detalhe no Contexto do R4-STUDENT-07):
- `StudentController::actionTransfer` (≈L643–730): valida a matrícula de origem (≈L656–660); grava um `StudentEnrollmentHistory` da origem (≈L661–672); marca a origem `status = 2`, `transfer_date`, `current_enrollment = 0` e registra `Log` `U` (≈L674–687); procura matrícula do aluno na turma de destino e, se existe, grava o histórico dela e a reaproveita (≈L689–705); preenche e grava a destino com `status = 1`, `daily_order`, `enrollment_date = transfer_date`, `current_enrollment = 1` (≈L706–719); sempre mostra o flash `success` e redireciona para `update` (≈L720–721). **Nada disso está em transação**, e a data inválida lança `Error` depois do primeiro histórico (≈L674–678).
- O mesmo "histórico de matrícula" (status, `enrollment_date` e, conforme o status 2 ou 13, `transfer_date`, `class_transfer_date`, `school_readmission_date`) é montado duas vezes na action (≈L661–671 e ≈L691–702) e uma terceira na alteração de matrícula (R4-STUDENT-13).
- `actionGetTransferClassrooms` (≈L738–750): turmas da escola pedida, do ano da sessão, com vaga, rótulo "(+N Vaga/Vagas)", escapado com `htmlspecialchars`; INEP inexistente já responde 400/404 desde o R4-STUDENT-02.
- A view `views/student/transfer.php` e o JS de transferência não mudam aqui (R4-STUDENT-20).

## Objetivo
`actionTransfer` e `actionGetTransferClassrooms` ficam magras e delegam a `TransferStudentService` e `ListTransferClassroomsService`, sem mudar o golden master (exceto o que a pergunta 7 aprovar).

## Passos
1. Confirme o golden master do R4-STUDENT-07 verde no código atual e o R4-STUDENT-15 integrado.
2. **Domain** (`Tag\Student\Domain\Transfer`): `EnrollmentHistorySnapshot::fromEnrollment(...)` (a regra de quais datas entram conforme o status, escrita uma vez) e `TransferOutcome` (enum: `Transferred`, `OriginNotSelected`). Sem Yii nem ActiveRecord.
3. **Infrastructure** (`Tag\Student\Infrastructure\Yii\Transfer\TransferRepository`, concreto e não `final`): carregar o aluno e a matrícula de origem (e conferir que é dele), gravar histórico, marcar a origem, procurar e reaproveitar ou criar a destino (`daily_order` pelo repositório de matrícula do R4-STUDENT-12), listar turmas com vaga. A conversão de `transfer_date` mantém o comportamento atual (data inválida lança exceção). `StudentAuditLog` (R4-STUDENT-12) para o `Log`.
4. **Application** (`Tag\Student\Application\Transfer`): `TransferStudentInput` (aluno, origem, escola e turma de destino, data `d/m/Y`, observação, data de hoje), `TransferStudentResult` (desfecho, id da matrícula nova ou reaproveitada, **e se a destino foi gravada**) e `TransferStudentService::handle(Input, UserContext): Result`; `ListTransferClassroomsInput/Result/Service` (turmas com vaga e rótulo de vagas). **Preserve** o flash de sucesso mesmo com a destino não gravada (a action o lê do `Result`) e a ausência de checagem de lotação e ano do destino; registre no Handoff.
5. **Action magra:** monta os Inputs, chama os services e traduz em flash, redirect e as `<option>` (mantém `htmlspecialchars` e o rótulo "Vaga/Vagas").
6. Testes unitários (`tests/Unit/Student/Transfer/`): `EnrollmentHistorySnapshot` (status 1, 2 e 13), o service com repositório dublê (origem inválida, destino existente, destino novo, destino não gravada) e a lista de turmas (1 vaga, várias, lotada). Integração do repositório em `tests/Integration/Student/Transfer/`.
7. **Atomicidade (passo condicional).** Com a pergunta 7 do épico respondida no Handoff, coloque origem, históricos e destino numa transação e faça a destino inválida desfazer tudo e **não** mostrar sucesso; regrave **só** os casos afetados de `tests/_data/student-golden-master/transfer-delete/` num commit dedicado que cita a aprovação. Sem aprovação, entregue o service preservando o comportamento.
8. Rode o golden master. Atualize `phpstan/baseline/student.neon`.

## Fora de escopo
- A alteração de status da matrícula (R4-STUDENT-13) e a exclusão (R4-STUDENT-17).
- Validar lotação e ano do destino (decisão de produto, pergunta 7).
- O JS e a view da transferência (R4-STUDENT-20 e 29).
- Alterar `app/models/**`, os testes do golden master e os outros snapshots.

## Critérios de aceite
- [x] As duas actions não têm regra, SQL nem `Log` próprios.
- [x] O golden master da transferência passa; qualquer caso alterado tem a aprovação da pergunta 7 citada em commit dedicado.
- [x] `Domain` e `Application` sem Yii, ActiveRecord e superglobais; PHPStan max sem baseline.
- [x] Cobertura do código novo >= 80%.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Student
composer test:integration -- --filter "StudentTransferGoldenMaster|TransferStudent"
git grep -nE "Yii::app\(\)|::model\(\)|\\\$_(GET|POST|REQUEST)" -- app/src/Student/Domain app/src/Student/Application   # sem resultados
git diff --stat origin/docs/plano-modernizacao...HEAD -- tests/Integration/Student/GoldenMaster   # vazio (o teste não muda)
php scripts/check-task-scope --branch=task/R4-STUDENT-16 --base=origin/docs/plano-modernizacao
```
Teste de navegador (transferir aluno de turma e de escola) segue `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação.

## Handoff
- **O que foi feito:**
  - **Domain (`app/src/Student/Domain/Transfer/`):**
    - `EnrollmentHistorySnapshot::fromEnrollment(...)`: centraliza a regra de quais datas entram em `StudentEnrollmentHistory` conforme o status (`2` → `transfer_date`; `13` → `class_transfer_date` e `school_readmission_date`; demais → apenas `status` e `enrollment_date`).
    - `TransferOutcome` (enum: `Transferred`, `OriginNotSelected`), `TransferClassroomOption` (`seatsLabel()` → `'Vaga'`/`'Vagas'`) e `TransferPersistenceResult` (`final readonly`).
  - **Infrastructure (`app/src/Student/Infrastructure/Yii/Transfer/TransferRepository.php`):**
    - Concreto e não `final`: `transfer()` (com escopo por escola incluindo herança RBAC de `admin`/`superuser`, histórico da origem e da destino reaproveitada via `EnrollmentHistorySnapshot`, atualização da origem e gravação/reaproveitamento da destino) e `listAvailableClassrooms()`.
  - **Application (`app/src/Student/Application/Transfer/`):**
    - `TransferStudentInput` / `TransferStudentResult` / `TransferStudentService` (`handle(Input, UserContext): Result`, autowirado pelo PHP-DI).
    - `ListTransferClassroomsInput` / `ListTransferClassroomsResult` / `ListTransferClassroomsService` (`handle(Input, UserContext): Result`, autowirado pelo PHP-DI).
  - **Controller (`app/modules/student/controllers/StudentController.php`):**
    - `actionTransfer` e `actionGetTransferClassrooms` reduzidas a fachadas magras delegando aos dois services, preservando `htmlspecialchars(...)`, rótulo `(+N Vaga/Vagas)`, flashes e redirects.
  - **Baseline (`phpstan/baseline/student.neon`):** removidas 4 entradas não casadas (`activeEnrollmentsCount`, `capacity`, `name`, `school_year`) e reduzida a contagem de `Classroom::$id` de 2 para 1 em `StudentController.php`.
- **Comportamentos legados preservados (Passo 7 / Pergunta 7 do épico):**
  - Sem decisão de produto para a **Pergunta 7** (atomicidade transacional da transferência, validação de lotação/ano da turma de destino e erro quando a matrícula de destino não grava), o service preserva integralmente o comportamento do golden master `R4-STUDENT-07` (`tests/_data/student-golden-master/transfer-delete/` **100% intocado**):
    - Flash `'success'` (`'transferred enrollment'`) exibido mesmo se `$result->destinationSaved === false`;
    - Ausência de checagem de lotação/ano da turma de destino no `actionTransfer`;
    - `Error` disparado em `transfer_date` inválida após gravar o primeiro histórico;
    - Sem transação nova envolvendo origem, históricos e destino.
- **Verificações executadas:**
  - `php-cs-fixer` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php`): 0 violações.
  - `phpstan -c phpstan.src.neon app/src/Student`: `[OK] No errors` (nível max, sem baseline).
  - `phpstan -c phpstan.legacy.neon app/modules/student/controllers/StudentController.php`: `[OK] No errors`.
  - `phpunit --testsuite Unit --filter Student`: 79 testes, 329 asserções (cobertura **96,67%–100%** em todas as classes novas de `Domain/Transfer` e `Application/Transfer`).
  - `phpunit --testsuite Integration --filter "StudentTransferDeleteGoldenMaster|TransferStudent|ContainerServicesTest"`: OK (3 testes, 32 assertions) — golden master verde sem alteração de teste nem snapshot.
  - `git grep -nE 'Yii::app\(\)|::model\(\)|\$_(GET|POST|REQUEST)' -- app/src/Student/Domain app/src/Student/Application`: 0 ocorrências.
  - `git diff --stat origin/docs/plano-modernizacao...HEAD -- tests/Integration/Student/GoldenMaster tests/_data/student-golden-master`: vazio.
