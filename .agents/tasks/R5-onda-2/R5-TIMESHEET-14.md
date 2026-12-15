---
id: R5-TIMESHEET-14
title: "timesheet (SVC-5): consultas do quadro e dos substitutos em app/src/Timesheet (fecha o SQL cru do inventário)"
release: R5
module: timesheet
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-13, R5-TIMESHEET-09]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas: timesheet) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/modules/timesheet/controllers/TimesheetController.php
  - phpstan/baseline/timesheet.neon
  - app/src/Timesheet/**
  - tests/Unit/Timesheet/**
  - tests/Integration/Timesheet/ServiceParity/TimesheetQueriesParityTest.php
  - tests/Integration/Timesheet/Security/TimesheetAccessRulesTest.php
  - tests/_data/timesheet-golden-master/queries.accepted-divergences.json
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
  - app/components/ClassroomHelper.php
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
  - "composer test:integration -- --filter TimesheetQueriesGoldenMaster   (verde, snapshot inalterado)"
  - "composer test:integration -- --filter TimesheetQueriesParity"
  - "php scripts/inventory-actions.php --module=timesheet   (actionsWithRawSql 0)"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-14 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-14: timesheet (SVC-5): consultas do quadro e dos substitutos em app/src/Timesheet (fecha o SQL cru do inventário)

## Contexto
Fecha o pacote SVC do [R5-TIMESHEET](R5-TIMESHEET.md): tira do controller o SQL cru restante, que está nas consultas `actionGetTimesheet` (110 linhas, 4 consultas), `actionGetDisciplines` (68 linhas, 4 consultas), `actionGetFrequency` (57 linhas) e `actionGetInstructors` (28 linhas), mais o `getUnavailableDays` privado e o `generateDate`. Depois do [R5-TIMESHEET-13](R5-TIMESHEET-13.md) (mesmo controller) e do golden master do [R5-TIMESHEET-09](R5-TIMESHEET-09.md). **O inventário de hoje (2026-12-15) tem 4 actions com SQL cru** (`getTimesheet`, `generateTimesheet`, `changeSchedules` e `getDisciplines`); as duas do meio já saíram nos cards 10 e 11, e este leva as outras duas a **zero**.

**Desenho:** `Application`: `GetTimesheetService` (devolve a estrutura que a tela consome), `ListFrequencyDaysService`, `ListDisciplinesOptionsService` e `ListInstructorsOptionsService`; `Domain`: `UnavailableDays` (do card 10) e `CalendarMonths` (o `daysPerMonth`); `Infrastructure/Yii`: os repositórios com as consultas atuais. A `generateTimesheet` continua chamando a consulta do quadro por `GetTimesheetService`.

**Comportamento a manter, byte a byte:** o JSON das quatro respostas e o **HTML das `<option>`** (com o escape duplo e o atributo inválido do ramo do instrutor), congelados no card 09. **Não** corrija o escape neste card: ele é de quem decidir, com o JS (card 16).

## Objetivo
As consultas do quadro e dos substitutos saem do controller para `app/src/Timesheet`, com a saída idêntica à congelada pelo golden master, e o inventário do módulo chega a zero actions com SQL cru.

## Passos
1. **Rede:** golden master do card 09 verde antes de mexer.
2. **Services e repositórios**, com `Domain` de datas e meses testado; o HTML das `<option>` continua montado exatamente como hoje (em `Infrastructure` ou numa classe de apresentação, **não** no `Domain`).
3. **Actions magras** (entrada no `Input`, saída igual); a `generateTimesheet` passa a usar o service de consulta.
4. **Paridade** com o `LegacyTimesheetQueriesRunner`; o snapshot não pode mudar.
5. `composer analyse` no nível máximo para `app/src/Timesheet`; limpe a baseline; `TimesheetAccessRulesTest` confere que o controller não tem `createCommand` nem superglobal.
6. Registre no Handoff o inventário final (`actionsWithRawSql 0`, superglobais por action) e o tamanho do controller antes e depois.

## Fora de escopo
- Corrigir o escape duplo e a montagem de HTML em PHP; a regra do instrutor em `getDisciplines`.
- Views, JS e CSS.

## Critérios de aceite
- [ ] O golden master das consultas passa sem regravar o snapshot e a paridade passa.
- [ ] `php scripts/inventory-actions.php --module=timesheet` mostra `actionsWithRawSql 0` e nenhum `createCommand` no controller.
- [ ] 80% de cobertura no código novo; nível máximo sem baseline em `app/src/Timesheet`.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Timesheet
composer test:integration -- --filter "TimesheetQueriesGoldenMaster|TimesheetQueriesParity"
php scripts/inventory-actions.php --module=timesheet     # esperado: actionsWithRawSql 0
git grep -n "createCommand\|\$_POST\|\$_GET" -- app/modules/timesheet/controllers   # esperado: sem resultados
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
