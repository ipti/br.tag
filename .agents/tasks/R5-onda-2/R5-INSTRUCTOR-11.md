---
id: R5-INSTRUCTOR-11
title: "instructor (GM-4): golden master dos históricos de lecionação (ficha por vínculo, ficha anual e aba de histórico)"
release: R5
module: instructor
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-08, R5-INSTRUCTOR-06]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/Instructor/GoldenMaster/InstructorHistoryGoldenMasterTest.php
  - tests/Integration/Instructor/GoldenMaster/LegacyInstructorHistoryRunner.php
  - tests/Support/Builders/InstructorHistoryGoldenMasterScenarios.php
  - tests/_data/instructor-golden-master/history.snapshot.json
read_only:
  - app/modules/instructor/controllers/DefaultController.php
  - app/models/InstructorTeachingData.php
  - app/models/Classroom.php
  - tests/Integration/Instructor/GoldenMaster/InstructorGoldenMasterTestCase.php
  - tests/Support/Builders/InstructorGoldenMasterDatasetBuilder.php
  - tests/_data/schema.sql
forbidden:
  - composer.json
  - app/**
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - phpunit.xml.dist
acceptance:
  - "composer test:integration -- --filter InstructorHistoryGoldenMaster (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio: nenhum arquivo de produção mudou)"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-11 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-11: instructor (GM-4): golden master dos históricos de lecionação (ficha por vínculo, ficha anual e aba de histórico)

## Contexto
Quarto golden master do [R5-INSTRUCTOR](R5-INSTRUCTOR.md). O épico pede "saída do `printHistory` e do `printYearHistory` (dados, não só HTML)": este card grava os **dados** que as três telas usam, não o HTML (o HTML é o visual do E2E, card 19). As três consultas:
- `actionPrintHistory` (`app/modules/instructor/controllers/DefaultController.php` ≈L841–929): vínculos do professor, com filtro opcional `teaching_id`, ordenados por ano decrescente, escola e turma, e, **por vínculo**, `classes_by_discipline`, `classes_given`, `total_schedules`, `total_distinct_days`, `faults` e `faults_count`.
- `actionPrintYearHistory` (≈L936–1033): os vínculos de **um ano** (ordem escola e turma), o mesmo cálculo por vínculo, e `totalFaultDays` do ano.
- A aba "Histórico" do `actionUpdate` (≈L347–363): `teachingHistory`, só a lista de vínculos (sem os cálculos), usada por `_history.php`.

**O cálculo por vínculo vive em `app/models/InstructorTeachingData.php`** (arquivo com dono; só leitura): `getGivenClassesByDiscipline` (≈L149), `getTotalGivenMinorStage` (≈L186) e `getTotalSchedulesAssigned` (≈L209) leem `class_contents`, `schedule` e a matriz curricular; a etapa "menor" decide qual fórmula vale (`Classroom::checkIsStageMinorEducation`). **Dependência entre épicos:** o cálculo lê `schedule` e `class_contents`; se o R5-TIMESHEET mudar colunas ou chaves dessas tabelas (o épico dele só renomeia a **classe** `Schedule`, o que não afeta este código, que usa SQL e a tabela), o golden master é o que avisa. A ligar na consolidação.

## Objetivo
Um snapshot JSON dos dados das duas fichas e da aba de histórico em cada cenário, e um teste que o confere.

## Passos
1. **Cenários** (base do card 08, fábricas de turma, matriz, quadro de horário, conteúdo e falta): (a) professor com um vínculo em turma de etapa menor (fórmula "menor"); (b) em etapa maior com duas disciplinas (`classes_by_discipline`); (c) vínculo sem aula dada nem quadro (zeros); (d) dois anos letivos (ordem do `printHistory`, filtro do `printYearHistory`); (e) faltas em dias distintos e duas faltas no mesmo dia (`MIN(justification)`, `GROUP BY`); (f) `teaching_id` informado (só aquele vínculo) e `teaching_id` de outro professor (vazio); (g) vínculo cuja turma foi apagada (`classroom` nulo: `isMinorStage` falso); (h) aula com `unavailable = 1` (não conta); (i) professor sem nenhum vínculo.
2. **Runner** `LegacyInstructorHistoryRunner`: cópia literal das duas consultas e dos laços de cálculo (≈L852–921 e ≈L941–1023) e da consulta da aba (≈L347–363), **chamando os métodos do model** como o controller chama; grave warnings e exceções. Os `echo`/`render` não entram.
3. **Snapshot** `history.snapshot.json`: por cenário e por tela, a lista de vínculos com os campos calculados (números como inteiros), `faults` e `totalFaultDays`. Rótulos no lugar de ids, sem timestamps.
4. **Teste** `InstructorHistoryGoldenMasterTest`: recalcula e compara (`GM_UPDATE=1` só com aprovação humana). **Duas execuções** e `git status --short tests/_data` limpo.
5. **Bugs e divergências aceitas:** o que o snapshot mostrar de estranho vira `markTestIncomplete('Bug: <issue>')` com a issue sugerida; **não** corrija. Suspeitas lidas no código, a confirmar com dados: `total_distinct_days` (`COUNT(DISTINCT CONCAT(month,'-',day))` por turma, sem ano) conta uma vez o mesmo dia e mês de anos diferentes se a turma tiver quadro em mais de um ano; as faltas do `printHistory` saem ordenadas por `year, month, day` e as do `printYearHistory` por `month, day`; o cálculo não distingue professor substituto.

## Fora de escopo
- Qualquer alteração em `app/**`, no model `InstructorTeachingData` ou no HTML das fichas.
- O service (card 17) e a paridade (nasce lá).

## Critérios de aceite
- [ ] O teste passa duas vezes e o snapshot não muda.
- [ ] Os nove cenários estão no snapshot, com a regra de cada um citada no teste.
- [ ] Nenhum dado real nem id gerado; nenhum arquivo de produção mudou.
- [ ] A dependência do cálculo com `schedule` e `class_contents` está no Handoff.

## Como verificar
```bash
composer test:integration -- --filter InstructorHistoryGoldenMaster      # esperado: verde (duas vezes)
git status --short tests/_data                                             # esperado: vazio
git diff --stat origin/docs/plano-modernizacao -- app themes               # esperado: vazio
composer lint
```

## Handoff
_Preenchido por quem executar._
