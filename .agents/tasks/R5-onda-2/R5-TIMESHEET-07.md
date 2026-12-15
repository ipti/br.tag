---
id: R5-TIMESHEET-07
title: "timesheet (GM-3): golden master de adicionar e remover aula (conteúdo e falta acompanham)"
release: R5
module: timesheet
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-05]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, golden master antes do refactor) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Timesheet/GoldenMaster/LegacyAddRemoveScheduleRunner.php
  - tests/Integration/Timesheet/GoldenMaster/TimesheetAddRemoveScheduleGoldenMasterTest.php
  - tests/_data/timesheet-golden-master/add-remove.json
  - tests/_data/timesheet-golden-master/add-remove.accepted-divergences.json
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
  - app/components/utils/TagUtils.php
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
  - "composer test:integration -- --filter TimesheetAddRemoveScheduleGoldenMaster   (verde, duas vezes seguidas)"
  - "composer analyse"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-07 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-07: timesheet (GM-3): golden master de adicionar e remover aula (conteúdo e falta acompanham)

## Contexto
Golden master de **adicionar** (`actionAddSchedule`, ≈L662–738) e **remover** (`actionRemoveSchedule`, ≈L590–660) aula do [R5-TIMESHEET](R5-TIMESHEET.md). Frequência e conteúdo ministrado dependem disso (regra de matrícula e frequência): `human_review: obrigatoria`. Usa a base do [R5-TIMESHEET-05](R5-TIMESHEET-05.md); roda em paralelo com 06, 08 e 09.

**Remover:** a partir da data escolhida e semana a semana (`+7 days`) até o fim do calendário (ou só a data, se `replicate` for 0 ou o dia for "duro"), apaga a aula do `schedule` informado, acumula a carga devolvida (`-VHA/60` para aulas não indisponíveis) e, **se a aula removida tinha `class_contents`**, recria o conteúdo no "próximo" `schedule` do dia: no fundamental menor (`TagUtils::isStageMinorEducation`) é a primeira outra aula do dia; no maior, a primeira outra aula do dia **da mesma disciplina** (≈L618–653). Se não existir outra aula no dia, `$secondScheduleInTheDay` é `null` e `->id` derruba a action: **defeito a registrar**. As faltas não são movidas (o comentário diz que ficam em todas as aulas do dia).

**Adicionar:** semana a semana até o fim do calendário (ou só a data); cria a aula quando não há uma no mesmo dia e número (`schedule`) e o dia não é "duro" (ou `hardUnavailableDaySelected`); marca `unavailable = 1` em dia "suave" ou soma a carga; **no fundamental menor**, copia para a nova aula as `class_faults` de outra aula do mesmo dia (≈L709–721). Devolve `{valid, adds, disciplines}`.

**Armadilhas a registrar:** (a) o `for` usa `$date = $selectedDate` por referência de objeto e `modify` o altera (inofensivo, mas congela a ordem); (b) o recálculo de carga em `addSchedule` só soma quando cria (aulas já existentes não contam); (c) `removeSchedule` não confere `replicate`/`hardUnavailableDaySelected` ausentes (aviso de índice); (d) a gravação não é atômica (várias semanas, uma falha deixa parte feita).

## Objetivo
Adicionar e remover aula, com a replicação semanal, o remanejamento de conteúdo e a cópia de falta, ficam congelados em snapshot.

## Passos
1. Dataset: turma do fundamental menor (etapa que `TagUtils::isStageMinorEducation` aceita) e outra do maior, com quadro, `class_contents` e `class_faults` em algumas aulas, calendário com dia "duro" e "suave".
2. **`LegacyAddRemoveScheduleRunner`:** cópia fiel das duas actions.
3. **Cenários:** remover uma aula sem `replicate`; remover com `replicate` até o fim; remover aula com conteúdo (menor e maior; com e sem outra aula no dia: **defeito**); remover em dia "duro"; adicionar uma aula nova sem `replicate`; adicionar com `replicate` (pula as semanas em que já existe aula no mesmo número); adicionar em dia "suave" (`unavailable = 1`, sem carga); adicionar em dia "duro" com `hardUnavailableDaySelected`; adicionar no menor com falta no dia (a falta é copiada) e no maior (não é). Compare `schedule`, `class_contents`, `class_faults`, o JSON e o `Log`.
4. Snapshot em `tests/_data/timesheet-golden-master/add-remove.json`; defeitos em `add-remove.accepted-divergences.json` com issue sugerida.
5. Duas execuções seguidas sem diferença.

## Fora de escopo
- Código em `app/**`; os demais fluxos (cards 05, 06, 08 e 09).
- Corrigir o conteúdo perdido ao remover a última aula do dia: issue.

## Critérios de aceite
- [ ] Todos os cenários passam e o snapshot é estável (duas execuções).
- [ ] A cópia de conteúdo ao remover e de falta ao adicionar está caracterizada para menor e maior.
- [ ] Cada defeito preservado está nas divergências aceitas com issue sugerida.

## Como verificar
```bash
composer test:integration -- --filter TimesheetAddRemoveScheduleGoldenMaster   # esperado: verde, duas vezes
composer lint && composer analyse
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
