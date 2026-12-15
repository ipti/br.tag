---
id: R5-TIMESHEET-06
title: "timesheet (GM-2): golden master de trocar duas aulas e marcar indisponibilidade"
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
  - tests/Integration/Timesheet/GoldenMaster/LegacyChangeSchedulesRunner.php
  - tests/Integration/Timesheet/GoldenMaster/TimesheetChangeSchedulesGoldenMasterTest.php
  - tests/_data/timesheet-golden-master/change.json
  - tests/_data/timesheet-golden-master/change.accepted-divergences.json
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
  - "composer test:integration -- --filter TimesheetChangeSchedulesGoldenMaster   (verde, duas vezes seguidas)"
  - "composer analyse"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-06 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-06: timesheet (GM-2): golden master de trocar duas aulas e marcar indisponibilidade

## Contexto
Golden master da **troca de aulas** (`actionChangeSchedules`, ≈L418–588) e da **indisponibilidade** (`actionChangeUnavailableSchedule`, ≈L405–416) do [R5-TIMESHEET](R5-TIMESHEET.md). Reaproveita a base e o construtor do [R5-TIMESHEET-05](R5-TIMESHEET-05.md); roda em paralelo com os cards 07, 08 e 09 (arquivos de teste diferentes).

**`changeSchedules`:** trocar a aula `firstSchedule` pela `secondSchedule` (dia, mês, ano, `schedule` = número da aula do dia), com ou sem `replicate`. Lê a **última falta** e o **último conteúdo** da turma (≈L432–435, `order by month DESC, day DESC`, sem ordenar por ano) e recusa quando alguma das duas datas é ≤ à última falta ou ao último conteúdo, devolvendo `{valid:false, lastClassFaultDate, lastClassContentDate}`. Senão, para cada semana (`+7 days`) até o fim do calendário (ou só a data, sem `replicate`): se as duas aulas existem, **troca** dia, mês, ano, dia da semana e número; se só uma existe, **move** (muda dia, mês, ano, `week_day` e `schedule`); recalcula `unavailable` pelos dias "suaves" (101 e 104); apaga as aulas que caíram num dia "duro" (102); devolve a lista de mudanças e a carga horária por disciplina (consulta de ≈L524–566, com `CHtml::encode` nos nomes).

**`changeUnavailableSchedule`:** inverte `unavailable` da aula `$_POST['schedule']` e devolve `{unavailable, disciplines:[{disciplineId, workloadUsed: ±horas}]}`, com horas = `VHA / 60` (`InstanceConfig`).

**Armadilhas a registrar (divergências aceitas, não correção):** (a) quando **não há falta nem conteúdo**, `$lastClassFaultDay` é `false`/`null` e a linha ≈L434 monta `new Datetime(null . '-' . ...)` com data vazia **antes** da conferência de nulo (≈L438): confirme em teste o que acontece de verdade (data de hoje ou exceção) e congele; (b) `order by month DESC, day DESC` ignora o ano (turma que cruza dois anos); (c) no ramo "move" o mês é gravado com `format('m')` (com zero à esquerda) e nos demais com `format('n')`; (d) o `unavailable` recalculado só olha eventos suaves, e a exclusão por dia duro acontece **depois** das gravações e **sem transação** (falha no meio deixa metade trocada).

## Objetivo
Trocar duas aulas (com e sem replicação, com a recusa por falta ou conteúdo) e inverter a indisponibilidade ficam congelados em snapshot sobre dados anônimos.

## Passos
1. Dataset: turma com quadro gerado (use o construtor do card 05 com aulas fixas, não o sorteio), calendário com eventos 101, 102 e 104, e, quando preciso, `class_faults` e `class_contents` em datas conhecidas.
2. **`LegacyChangeSchedulesRunner`:** cópia fiel das duas actions (a troca, a movimentação, o recálculo, a exclusão por dia duro e a consulta de carga horária), para o card 11 compará-la com o service.
3. **Cenários de `changeSchedules`:** troca simples sem `replicate`; troca com `replicate` até o fim do calendário; mover (só uma das aulas existe), nos dois sentidos; destino em dia "suave" (a aula fica `unavailable = 1`); destino em dia "duro" (a aula é apagada); recusa por falta; recusa por conteúdo; **sem falta e sem conteúdo** (item (a) do contexto); troca entre dois meses. **`changeUnavailableSchedule`:** marcar e desmarcar, e `unavailable` de aula de disciplina diferente. Compare as linhas de `schedule` antes e depois, o JSON e o `Log`.
4. Snapshot em `tests/_data/timesheet-golden-master/change.json`; defeitos em `change.accepted-divergences.json` com issue sugerida.
5. Duas execuções seguidas sem diferença.

## Fora de escopo
- Código em `app/**`; gerar (05), adicionar e remover (07), substituto (08) e consultas (09).
- Decidir se a troca passa a ser atômica: isso é do card 11 e da pergunta 4 do épico (o snapshot de falha vira divergência aceita).

## Critérios de aceite
- [ ] Todos os cenários passam e o snapshot é estável.
- [ ] O caso "sem falta e sem conteúdo" está caracterizado (resultado real registrado).
- [ ] Cada defeito preservado está em `change.accepted-divergences.json` com issue sugerida.

## Como verificar
```bash
composer test:integration -- --filter TimesheetChangeSchedulesGoldenMaster   # esperado: verde, duas vezes
composer lint && composer analyse
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
