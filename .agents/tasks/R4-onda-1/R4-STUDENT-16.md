---
id: R4-STUDENT-16
title: "student: extrair o TransferStudentService e a lista de turmas de destino do StudentController"
release: R4
module: student
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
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
- [ ] As duas actions não têm regra, SQL nem `Log` próprios.
- [ ] O golden master da transferência passa; qualquer caso alterado tem a aprovação da pergunta 7 citada em commit dedicado.
- [ ] `Domain` e `Application` sem Yii, ActiveRecord e superglobais; PHPStan max sem baseline.
- [ ] Cobertura do código novo >= 80%.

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
_Preenchido por quem executar._
