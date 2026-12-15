---
id: R5-TIMESHEET-09
title: "timesheet (GM-5): golden master das consultas (quadro, dias de um professor, disciplinas e professores)"
release: R5
module: timesheet
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-05, R5-TIMESHEET-04]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, golden master antes do refactor) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Timesheet/GoldenMaster/LegacyTimesheetQueriesRunner.php
  - tests/Integration/Timesheet/GoldenMaster/TimesheetQueriesGoldenMasterTest.php
  - tests/_data/timesheet-golden-master/queries.json
  - tests/_data/timesheet-golden-master/queries.accepted-divergences.json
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
  - app/components/ClassroomHelper.php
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
  - "composer test:integration -- --filter TimesheetQueriesGoldenMaster   (verde, duas vezes seguidas)"
  - "composer analyse"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-09 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-09: timesheet (GM-5): golden master das consultas (quadro, dias de um professor, disciplinas e professores)

## Contexto
Golden master das **quatro consultas** que alimentam as telas: `actionGetTimesheet` (≈L77–187, mais `getUnavailableDays` ≈L189–258), `actionGetFrequency` (≈L933), `actionGetDisciplines` (≈L991) e `actionGetInstructors` (≈L1060). São a saída que o JS do quadro e do substituto consomem; o card 14 as move para `app/src/Timesheet`. Depende do [R5-TIMESHEET-04](R5-TIMESHEET-04.md) (a turma já é da escola da sessão) e da base do [R5-TIMESHEET-05](R5-TIMESHEET-05.md).

**O que congelar:**
- `getTimesheet`: `{valid:false, error:calendar}` (turma sem calendário), `{valid:false, error:curricularMatrix}` (sem matriz), e o caso feliz: `calendarEvents` por dia (nome traduzido por `yii::t('timesheetModule.timesheet', ...)`), `disciplines` (com `workloadUsed` calculado de `VHA/60` e `workloadTotal`, `instructorName` do primeiro professor, **não** do `GROUP_CONCAT` do `changeSchedules`), `hardUnavailableDays` e `softUnavailableDays` por ano e mês, `schedules` aninhado por ano, mês, aula e dia, `daysPerMonth` (com `monthName` em inglês por `format('F')`) e `turn`. **O dia de hoje, o ano e a ordem dos arrays precisam ser determinísticos** (turma com calendário fixo).
- `getFrequency`: fundamental maior (`discipline`) e menor (`group by day`), com `class_day` (há substituto), a data `dd/mm/aaaa` (`generateDate`) e o dia da semana em português; instrutor inexistente (500 hoje, **defeito**).
- `getDisciplines`: papel `instructor` (só as dele, pelo ramo de `teaching_matrixes`) e demais (matriz da etapa e do ano); o HTML das `<option>` com o **escape duplo** e o atributo estranho do ramo do instrutor (≈L1011–1023): congele **byte a byte**.
- `getInstructors`: professores com `role = 9` na turma, no mesmo formato HTML escapado.

**Defeitos a registrar (divergências aceitas, não correção):** escape duplo das `<option>`; atributo `'option', [...]` inválido no ramo do instrutor; `disciplinesLabels[...]` indefinido para disciplina sem rótulo; `getTimesheet` com `schedules` vazio mas `disciplines` preenchido; `instructorName` do primeiro professor encontrado (`queryRow`), diferente do `GROUP_CONCAT` do `changeSchedules` (inconsistência entre as duas telas de carga).

## Objetivo
O formato exato das quatro consultas (JSON e HTML das `<option>`) fica congelado em snapshot para o card 14 mover o código sem diferença.

## Passos
1. Dataset: usa o construtor do card 05 (turma do menor e do maior, calendário com eventos 101, 102 e 104, matriz, professores, aulas, substituto em uma aula).
2. **`LegacyTimesheetQueriesRunner`:** cópia fiel das quatro actions (e do `getUnavailableDays`), devolvendo o corpo como `string` para a comparação byte a byte.
3. **Cenários:** os da lista do contexto; para `getDisciplines`, o papel `instructor` precisa do `authManager` do teste atribuindo o papel ao usuário da sessão falsa.
4. Snapshot em `tests/_data/timesheet-golden-master/queries.json`; defeitos em `queries.accepted-divergences.json`, com issue sugerida.
5. Duas execuções seguidas sem diferença (nada de data do sistema no snapshot).

## Fora de escopo
- Código em `app/**`; escritas (cards 05 a 08).
- Corrigir o escape e os atributos: issue.

## Critérios de aceite
- [ ] Os cenários das quatro consultas passam e o snapshot é estável (duas execuções).
- [ ] O HTML das `<option>` está congelado byte a byte, inclusive o escape duplo.
- [ ] Os defeitos preservados estão nas divergências aceitas com issue sugerida.

## Como verificar
```bash
composer test:integration -- --filter TimesheetQueriesGoldenMaster   # esperado: verde, duas vezes
composer lint && composer analyse
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
