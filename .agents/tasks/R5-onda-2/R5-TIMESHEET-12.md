---
id: R5-TIMESHEET-12
title: "timesheet (SVC-3): AddScheduleService e RemoveScheduleService (conteúdo e falta acompanham a aula)"
release: R5
module: timesheet
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-11, R5-TIMESHEET-07]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas: timesheet) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/modules/timesheet/controllers/TimesheetController.php
  - phpstan/baseline/timesheet.neon
  - app/src/Timesheet/**
  - tests/Unit/Timesheet/**
  - tests/Integration/Timesheet/ServiceParity/AddRemoveScheduleParityTest.php
  - tests/Integration/Timesheet/Security/TimesheetAccessRulesTest.php
  - tests/_data/timesheet-golden-master/add-remove.accepted-divergences.json
read_only:
  - app/src/Shared/**
  - app/src/Classroom/**
  - app/src/ClassDiary/**
  - app/components/utils/TagUtils.php
  - app/components/Controller.php
  - app/models/Schedule.php
  - app/models/Classroom.php
  - tests/Support/**
  - tests/Integration/Timesheet/GoldenMaster/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/timesheet/views/**
  - app/modules/timesheet/resources/**
  - frontend/**
  - sass/**
acceptance:
  - "composer analyse   (app/src/Timesheet no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Timesheet"
  - "composer test:integration -- --filter TimesheetAddRemoveScheduleGoldenMaster   (verde, snapshot inalterado)"
  - "composer test:integration -- --filter AddRemoveScheduleParity"
  - "php scripts/inventory-actions.php --module=timesheet   (actionAddSchedule e actionRemoveSchedule sem superglobal)"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-12 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-12: timesheet (SVC-3): AddScheduleService e RemoveScheduleService (conteúdo e falta acompanham a aula)

## Contexto
Terceiro service do [R5-TIMESHEET](R5-TIMESHEET.md): `actionAddSchedule` (77 linhas, 22 superglobais) e `actionRemoveSchedule` (71 linhas, 16 superglobais). Depende do [R5-TIMESHEET-11](R5-TIMESHEET-11.md) (reaproveita `WeeklyReplication`, o repositório de aulas e o `WorkloadCalculator`) e do golden master do [R5-TIMESHEET-07](R5-TIMESHEET-07.md). Mexe em conteúdo ministrado e falta (frequência): `human_review: obrigatoria`.

**Regras a levar para `Domain`:** `ScheduleReplication` (datas semanais até o fim do calendário, ou só a data, conforme `replicate` e `hardUnavailableDaySelected`); `ClassContentRelocation` (ao remover a aula com conteúdo, o conteúdo vai para a "próxima" aula do dia: a primeira outra aula do dia no fundamental menor; a primeira outra do dia da mesma disciplina no maior; a política do menor vem de `TagUtils::isStageMinorEducation`, **reuse a porta** do `ClassDiary`/`Classroom` se já existir e não duplique); `AbsenceCopy` (ao adicionar no menor, copia a falta de outra aula do dia); a carga devolvida. `Application`: `AddScheduleService` e `RemoveScheduleService`, na mesma transação. `Infrastructure/Yii`: aulas, conteúdos e faltas.

**Comportamento a manter:** linhas e respostas do snapshot do card 07, **incluindo** o defeito de remover a última aula do dia com conteúdo (hoje `null->id`; **preserve** o resultado registrado: o card 07 diz qual é). **Mudança deliberada (só em falha):** várias semanas gravadas numa transação (hoje, falha no meio deixa metade); vai para `add-remove.accepted-divergences.json`, com aprovação.

## Objetivo
`actionAddSchedule` e `actionRemoveSchedule` ficam magras e atômicas, com a regra de replicação, conteúdo e falta em `app/src/Timesheet`.

## Passos
1. **Rede:** golden master do card 07 verde antes de mexer (no Handoff).
2. **Domain com testes unitários** (replicação, realocação de conteúdo menor e maior, cópia de falta, carga). 80% de cobertura ou mais.
3. **Services e repositório**, uma transação por requisição; registro no container (rebase antes do PR).
4. **Action magra** com `Input` do `$_POST`; mesma resposta.
5. **Paridade** com o `LegacyAddRemoveScheduleRunner` e teste de falha com rollback; atualize as divergências aceitas.
6. `composer analyse` no nível máximo; limpe a baseline; `TimesheetAccessRulesTest` atualizado.

## Fora de escopo
- Trocar, substituto e consultas (cards 11, 13 e 14).
- Corrigir o conteúdo perdido na última aula do dia e a carga que só soma ao criar: issue.

## Critérios de aceite
- [ ] O golden master de adicionar e remover passa **sem regravar o snapshot** e a paridade passa.
- [ ] Adicionar e remover (replicados) são atômicos, com teste de falha; mudança registrada nas divergências aceitas.
- [ ] As duas actions sem superglobal nem SQL; 80% de cobertura; nível máximo sem baseline em `app/src/Timesheet`.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Timesheet
composer test:integration -- --filter "TimesheetAddRemoveScheduleGoldenMaster|AddRemoveScheduleParity"
php scripts/inventory-actions.php --module=timesheet
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
