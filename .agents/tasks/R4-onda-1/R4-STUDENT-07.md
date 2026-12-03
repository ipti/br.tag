---
id: R4-STUDENT-07
title: "student: golden master da transferência e da exclusão (actionTransfer, getTransferClassrooms, actionDelete e getGradesAndFrequency)"
release: R4
module: student
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R4-STUDENT-04]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar), seção 6 (B3) e seção 8.6 (onda 1, pacote GM)"
write_scope:
  - tests/Integration/Student/GoldenMaster/StudentTransferGoldenMasterTest.php
  - tests/Integration/Student/GoldenMaster/StudentDeleteGoldenMasterTest.php
  - tests/Integration/Student/GoldenMaster/StudentTransferDeleteKnownBugsTest.php
  - tests/Support/Builders/StudentTransferGoldenMasterDatasetBuilder.php
  - tests/_data/student-golden-master/transfer-delete/**
read_only:
  - app/modules/student/controllers/StudentController.php
  - app/modules/student/models/**
  - app/models/**
  - tests/Integration/Student/GoldenMaster/StudentGoldenMasterTestCase.php
  - tests/Integration/Student/GoldenMaster/TestableStudentController.php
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
  - "composer test:integration -- --filter 'StudentTransferGoldenMaster|StudentDeleteGoldenMaster'   (verde no código atual, duas execuções seguidas, snapshots sem alteração)"
  - "composer test:integration -- --filter StudentTransferDeleteKnownBugs   (só testes incompletos, com o link da issue)"
  - "composer lint"
  - "git diff --stat origin/docs/plano-modernizacao...HEAD -- app/   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-07 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-07: student: golden master da transferência e da exclusão (actionTransfer, getTransferClassrooms, actionDelete e getGradesAndFrequency)

## Contexto
Transferência e exclusão mexem na matrícula e apagam dados: são o segundo grupo de regra crítica do `StudentController`, depois do cadastro. Este card usa a base do R4-STUDENT-04 e caracteriza o controller **depois** do R4-STUDENT-02 (papel, POST e bind).

O que as actions fazem hoje (conferido em 2026-12-02, no estado atual do código (depois do PR #1354); o comportamento atual é o que se grava):
- **`actionTransfer` (≈L643–730):** só as matrículas ativas do aluno (`isActive()`) aparecem como origem (≈L648–653). Com POST: `origin_enrollment_id` precisa ser do aluno, senão flash `error` e `redirect` para `transfer` (≈L656–660). **Grava um `StudentEnrollmentHistory` da origem antes de qualquer mudança** (≈L661–672), depois marca a origem com `status = 2`, `transfer_date = date_create_from_format('d/m/Y', ...)->format('Y-m-d')` (data inválida ou ausente é `Error`, depois de o histórico já estar gravado, ≈L674–678) e `current_enrollment = 0` (≈L679), e registra `Log` `U` (≈L680–687). No destino (≈L689–705): se já existe matrícula do aluno na turma, grava o histórico dela e **a reaproveita**; senão cria uma. Preenche `status = 1`, `daily_order`, `enrollment_date = transfer_date` da origem e `current_enrollment = 1` (≈L706–715); `validate()` e `save()` (≈L717–719). **O flash `success` ("transferred enrollment") e o `redirect` para `update` saem mesmo quando o destino não valida** (≈L720–721): a origem fica transferida e o aluno sem matrícula nova. A escola e a turma de destino vêm do POST sem checagem (nem lotação nem ano).
- **`actionGetTransferClassrooms` (≈L738–750):** devolve `<option>` das turmas da escola pedida, do ano da sessão e com vaga (`capacity > activeEnrollmentsCount`), com o rótulo "(+N Vaga/Vagas)". INEP inexistente é `Error`.
- **`actionDelete` (≈L762–806):** apaga, **sem transação**, as matrículas (o `beforeDelete` do model remove as tabelas de frequência), os documentos, as restrições e a ficha, nesta ordem; vacinas, transtornos e IMC ficam por conta das chaves estrangeiras. Sucesso: flash `success` e `redirect` para `index`. Qualquer `Throwable` (inclusive o `CHttpException(404)` que a própria action lança quando uma matrícula não apaga) cai no `catch`: flash `error` ("Esse aluno não pode ser excluído...") e `redirect('?r=student/student')`, com **o que já foi apagado continuando apagado** (≈L795–805).
- **`actionGetGradesAndFrequency` (≈L131–171):** sem `enrollmentId`, `{success: false}`. Conta faltas (`ClassFaults` ligada a `schedule` da turma pelo id do **aluno**) e notas (`Grade` com nota diferente de nulo e de zero); sem nenhuma das duas, **apaga o histórico e a matrícula** e responde `success: true`; senão, `success: false` com a mensagem de bloqueio. **Ignora `GradeResults`**, que a `actionCheckEnrollmentDelete` do `EnrollmentController` consulta (R4-STUDENT-06): duas regras diferentes para o mesmo bloqueio.
- A action termina com `Yii::app()->end()`: a base de testes precisa tratá-lo (passo 2).

## Objetivo
Transferência, lista de turmas de destino, exclusão de aluno e exclusão de matrícula pela ficha têm snapshot do comportamento atual (inclusive os estados parciais) e teste verde.

## Passos
1. Confirme os R4-STUDENT-02 e 04 integrados e `git diff --stat origin/docs/plano-modernizacao -- app/` vazio. Liste as regras no Handoff.
2. **Base.** Reaproveite `StudentGoldenMasterTestCase` e `TestableStudentController`. Como `getGradesAndFrequency` e o ramo de erro chamam `Yii::app()->end()`, a aplicação de teste do R4-STUDENT-04 precisa lançar uma exceção capturada pelo teste no lugar de encerrar o processo; se faltar, registre a pendência para o `tag-refactorer` do card dono da base (não altere os arquivos do R4-STUDENT-04 daqui).
3. **Dataset** (`StudentTransferGoldenMasterDatasetBuilder`, semente fixa; nunca `ClassroomDataBuilder`): duas escolas, turmas do ano (uma lotada), um aluno com matrícula ativa, um com matrícula já existente no destino, um com notas, um com faltas, um com `grade_results` apenas e um sem nada.
4. **Casos de transferência:** destino livre; destino com matrícula já existente (histórico e reaproveitamento); origem de outro aluno; origem ausente; data inválida (o snapshot grava a exceção e o histórico já gravado); destino que não valida (flash de sucesso mesmo assim); turma lotada ou de outro ano; `getTransferClassrooms` com 1 e com várias vagas, escola sem turma e INEP inexistente.
5. **Casos de exclusão:** aluno sem matrícula; com matrícula sem dependência; com matrícula bloqueada por nota ou frequência (estado parcial); `getGradesAndFrequency` sem id, sem faltas e sem notas (apaga), com falta, com nota, só com `grade_results` (apaga, ao contrário do `checkEnrollmentDelete`).
6. Snapshots em `tests/_data/student-golden-master/transfer-delete/` (formato do R4-STUDENT-04). Rode duas vezes e confira `git status --short tests/_data` sem mudança.
7. **Defeitos** (`StudentTransferDeleteKnownBugsTest`, `markTestIncomplete('Bug: <issue>')`): sucesso exibido quando o destino não valida; data inválida deixa histórico e origem inconsistentes; destino sem checagem de lotação e ano; exclusão parcial sem transação; `getGradesAndFrequency` ignora `GradeResults`; `getGradesAndFrequency` com nome de leitura e efeito de exclusão. Liste as issues sugeridas, sem corrigir.

## Fora de escopo
- Qualquer alteração em `app/**`.
- Cadastro e atualização (R4-STUDENT-04 e 05) e a tela de matrícula (R4-STUDENT-06).
- Corrigir os defeitos.

## Critérios de aceite
- [ ] Golden masters verdes no código atual, duas vezes, sem alterar os snapshots.
- [ ] Os casos dos passos 4 e 5 estão nos snapshots, com os estados parciais.
- [ ] Cada defeito tem teste incompleto com issue sugerida.
- [ ] Nenhum arquivo de `app/` mudou.

## Como verificar
```bash
composer test:integration -- --filter "StudentTransferGoldenMaster|StudentDeleteGoldenMaster"   # verde; rode duas vezes
git status --short tests/_data/student-golden-master                                            # sem mudança entre as execuções
composer test:integration -- --filter StudentTransferDeleteKnownBugs                            # só incompletos
composer lint
git diff --stat origin/docs/plano-modernizacao...HEAD -- app/                                    # vazio
php scripts/check-task-scope --branch=task/R4-STUDENT-07 --base=origin/docs/plano-modernizacao
```
Requer `tag-app` e `mysql-test`. Sem teste de navegador.

## Handoff
_Preenchido por quem executar._
