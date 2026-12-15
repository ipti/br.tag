---
id: R5-TIMESHEET-11
title: "timesheet (SVC-2): ChangeSchedulesService e inversão de indisponibilidade em app/src/Timesheet"
release: R5
module: timesheet
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-10, R5-TIMESHEET-06]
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
  - tests/Integration/Timesheet/ServiceParity/ChangeSchedulesParityTest.php
  - tests/Integration/Timesheet/Security/TimesheetAccessRulesTest.php
  - tests/_data/timesheet-golden-master/change.accepted-divergences.json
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
  - "composer test:integration -- --filter TimesheetChangeSchedulesGoldenMaster   (verde, snapshot inalterado)"
  - "composer test:integration -- --filter ChangeSchedulesParity"
  - "php scripts/inventory-actions.php --module=timesheet   (actionChangeSchedules e actionChangeUnavailableSchedule sem SQL cru nem superglobal)"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-11 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-11: timesheet (SVC-2): ChangeSchedulesService e inversão de indisponibilidade em app/src/Timesheet

## Contexto
Segundo service do [R5-TIMESHEET](R5-TIMESHEET.md): troca de duas aulas (`actionChangeSchedules`, 171 linhas, **25 superglobais** e 6 consultas cruas, a maior action do módulo) e a inversão de indisponibilidade (`actionChangeUnavailableSchedule`, 12 linhas). Depende do [R5-TIMESHEET-10](R5-TIMESHEET-10.md) (abre `app/src/Timesheet` e o `UnavailableDays`, reaproveitado aqui) e do golden master do [R5-TIMESHEET-06](R5-TIMESHEET-06.md).

**Desenho:** `Domain`: `ScheduleSwap` (troca de campos entre duas aulas, ou mudança de uma só quando a outra não existe), `WeeklyReplication` (a lista de datas `+7 days` até o fim), `LastRecordedDatePolicy` (a recusa por falta ou conteúdo: recebe as duas últimas datas e devolve se pode), `WorkloadCalculator` (carga por disciplina a partir de `VHA / 60`). `Application`: `ChangeSchedulesService` e `ToggleScheduleUnavailabilityService`, na mesma transação, com `TransactionManager`. `Infrastructure/Yii`: o repositório de aulas (as consultas `findByAttributes`/`save`/`delete` e as consultas de última falta e de último conteúdo, hoje `createCommand` em ≈L432–433, e a carga em ≈L524–566, com `CHtml::encode` dos nomes, mantido).

**Comportamento a manter:** as linhas e a resposta do snapshot do card 06 (troca, "move", recusa, aulas apagadas em dia duro), **inclusive o resultado do caso "sem falta e sem conteúdo"** que o card 06 caracterizou, e o formato de `{valid:false, lastClassFaultDate, lastClassContentDate}`. **Mudança deliberada (só em falha):** as gravações e as exclusões passam a ser **atômicas** (hoje, falha no meio deixa parte trocada); o snapshot de falha muda e vai para `change.accepted-divergences.json`, com aprovação.

**Atenção:** a consulta da última falta/conteúdo ordena por `month DESC, day DESC` sem o ano. Preserve (registrado como defeito no card 06); **não** conserte aqui.

## Objetivo
`actionChangeSchedules` e `actionChangeUnavailableSchedule` ficam magras e atômicas, com a regra de troca, replicação, recusa e carga em `app/src/Timesheet`.

## Passos
1. **Rede:** golden master do card 06 verde antes de mexer (guarde no Handoff).
2. **Domain com testes unitários** (troca, "move", replicação por semana até o fim do calendário, recusa por última falta ou conteúdo, recálculo de `unavailable` e exclusão em dia duro, cálculo de carga). Cobertura de 80% ou mais.
3. **Services e repositório**; a transação cobre trocas, recálculo e exclusões. Registre no container (arquivo compartilhado, rebase antes do PR).
4. **Action magra:** os campos de `$_POST` viram `ChangeSchedulesInput`/`ToggleScheduleInput`; a saída é a mesma. A validação de entrada e de escola do card 03 continua no controller (ou passa ao `Input` com o mesmo resultado HTTP).
5. **Paridade** com o `LegacyChangeSchedulesRunner` (card 06) e teste de falha que mostra o rollback; atualize `change.accepted-divergences.json`.
6. `composer analyse` no nível máximo para `app/src/Timesheet`; limpe a baseline; atualize `TimesheetAccessRulesTest` (as duas actions sem SQL nem superglobal).

## Fora de escopo
- Adicionar e remover (card 12), substituto (card 13), consultas (card 14).
- Corrigir a ordenação sem ano, a data vazia sem falta, o `format('m')`: issue.

## Critérios de aceite
- [ ] O golden master de trocar passa **sem regravar o snapshot** (só as divergências de falha mudam, com aprovação) e a paridade passa.
- [ ] Trocar e mover são atômicos (teste de falha).
- [ ] As duas actions sem `createCommand` nem superglobal; 80% de cobertura; nível máximo sem baseline em `app/src/Timesheet`.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Timesheet
composer test:integration -- --filter "TimesheetChangeSchedulesGoldenMaster|ChangeSchedulesParity"
php scripts/inventory-actions.php --module=timesheet
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
