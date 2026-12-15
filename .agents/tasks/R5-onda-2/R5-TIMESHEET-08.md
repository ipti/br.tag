---
id: R5-TIMESHEET-08
title: "timesheet (GM-4): golden master do professor substituto por dia (adicionar, remover e aula inexistente)"
release: R5
module: timesheet
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-05]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, golden master antes do refactor) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Timesheet/GoldenMaster/LegacySubstituteInstructorRunner.php
  - tests/Integration/Timesheet/GoldenMaster/TimesheetSubstituteInstructorGoldenMasterTest.php
  - tests/_data/timesheet-golden-master/substitute.json
  - tests/_data/timesheet-golden-master/substitute.accepted-divergences.json
read_only:
  - app/components/Controller.php
  - app/components/utils/TagUtils.php
  - app/components/auth/TRole.php
  - app/models/Schedule.php
  - app/models/Classroom.php
  - tests/Support/IntegrationTestCase.php
  - tests/Support/YiiTestBootstrapper.php
  - tests/Support/Builders/ClassroomGoldenMasterDatasetBuilder.php
  - tests/Integration/Classroom/GoldenMaster/ClassroomGoldenMasterTestCase.php
  - app/modules/timesheet/controllers/TimesheetController.php
  - tests/Integration/Timesheet/GoldenMaster/TimesheetGoldenMasterTestCase.php
  - tests/Support/Builders/TimesheetGoldenMasterDatasetBuilder.php
  - app/models/SubstituteInstructor.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/**
  - app/src/**
acceptance:
  - "composer test:integration -- --filter TimesheetSubstituteInstructorGoldenMaster   (verde, duas vezes seguidas)"
  - "composer analyse"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-08 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-08: timesheet (GM-4): golden master do professor substituto por dia (adicionar, remover e aula inexistente)

## Contexto
Golden master do **professor substituto por dia**: `actionAddSubstituteInstructorDay` (≈L740) com o corpo de `saveSubstituteInstructorDay` (que o [R5-TIMESHEET-02](R5-TIMESHEET-02.md) tornou método privado) e `actionDeleteSubstituteInstructorDay` (≈L846). Frequência de professor: `human_review: obrigatoria`. Usa a base do [R5-TIMESHEET-05](R5-TIMESHEET-05.md); roda em paralelo com 06, 07 e 09. **Dependa do card 02 estar mesclado** (via 05 e 03) para chamar o corpo como método privado, por reflexão.

**Adicionar:** lê `schedule` e `instructorId` do POST; abre transação; chama `saveSubstituteInstructorDay`: acha o `InstructorTeachingData` do professor na turma da aula, cria ou reaproveita o `SubstituteInstructor` e, no **fundamental maior** (`checkIsStageMinorEducation() === false`), grava `substitute_instructor_fk` só na aula; no **menor**, grava em **todas as aulas do dia**. Responde 200 `{valid:true}`. Sem `schedule` ou `instructorId`, responde 400 `{valid:false}` **sem fechar a transação aberta** (≈L745, defeito).

**Remover:** zera `substitute_instructor_fk` (da aula no maior, do dia todo no menor) e **apaga o `SubstituteInstructor` se nenhuma outra aula o usa** (≈L905–913); transação com commit; se alguma gravação falhar, cai no 400 sem `rollback` explícito quando `scheduleSaved` é falso (≈L915–930: o `commit` só acontece com sucesso e o resto fica sem fechar: defeito).

**Armadilhas a registrar:** (a) o corpo de `saveSubstituteInstructorDay` engole falhas (apenas `TLog::error`) e a action responde 200 mesmo assim; (b) `$teachingData` nulo (professor sem vínculo com a turma) derruba com 500; (c) `if ($isMinor == true)` e `=== false` com `checkIsStageMinorEducation()` que pode devolver outro tipo; (d) `getFrequency` (card 09) é quem lista as aulas e marca `class_day`.

## Objetivo
Adicionar e remover o substituto de um dia, nas duas modalidades (menor e maior) e nos casos de falha, ficam congelados em snapshot.

## Passos
1. Dataset: turma do menor e do maior com quadro e professor titular com `InstructorTeachingData`; um segundo professor (o substituto) com vínculo na mesma turma; aulas já com substituto.
2. **`LegacySubstituteInstructorRunner`:** cópia fiel do corpo das duas actions (incluindo o `saveSubstituteInstructorDay` antigo), com a transação do teste (nada de commit real).
3. **Cenários:** adicionar no maior (uma aula) e no menor (todas as do dia); adicionar o mesmo substituto duas vezes (reaproveita o registro); remover quando ainda há outra aula com o mesmo registro (o `SubstituteInstructor` fica) e quando é a última (é apagado); parâmetros ausentes (400); professor sem vínculo (500, **defeito**); aula inexistente (**defeito**). Compare `schedule.substitute_instructor_fk`, `substitute_instructor`, o corpo e o status.
4. Snapshot em `tests/_data/timesheet-golden-master/substitute.json`; defeitos em `substitute.accepted-divergences.json` com issue sugerida (a transação não fechada incluída).
5. Duas execuções seguidas sem diferença.

## Fora de escopo
- Código em `app/**` (o card 13 move para service e decide a atomicidade); `getFrequency` e as listas (card 09).
- Corrigir o 200 com falha silenciosa e a transação aberta: issue.

## Critérios de aceite
- [ ] Menor e maior, adicionar e remover (com e sem outra aula usando o registro) passam e o snapshot é estável.
- [ ] Os defeitos (transação aberta, 200 com falha, professor sem vínculo) estão nas divergências aceitas com issue sugerida.

## Como verificar
```bash
composer test:integration -- --filter TimesheetSubstituteInstructorGoldenMaster   # esperado: verde, duas vezes
composer lint && composer analyse
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
