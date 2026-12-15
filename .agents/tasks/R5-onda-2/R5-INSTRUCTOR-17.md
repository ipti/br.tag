---
id: R5-INSTRUCTOR-17
title: "instructor (SVC-5): InstructorTeachingHistoryService para os dois históricos e a aba de vínculos"
release: R5
module: instructor
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-16, R5-INSTRUCTOR-11]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, item 4: instructor) e seção 8.6 (onda 2, SVC-n)"
write_scope:
  - app/src/Instructor/Domain/TeachingLink.php
  - app/src/Instructor/Domain/TeachingLinkSummary.php
  - app/src/Instructor/Application/InstructorTeachingHistoryInput.php
  - app/src/Instructor/Application/InstructorTeachingHistoryResult.php
  - app/src/Instructor/Application/InstructorTeachingHistoryService.php
  - app/src/Instructor/Application/InstructorTeachingHistoryReader.php
  - app/src/Instructor/Infrastructure/Yii/YiiInstructorTeachingHistoryReader.php
  - app/modules/instructor/controllers/DefaultController.php
  - phpstan/baseline/instructor.neon
  - tests/Unit/Instructor/Domain/TeachingLinkSummaryTest.php
  - tests/Unit/Instructor/Application/InstructorTeachingHistoryServiceTest.php
  - tests/Integration/Instructor/ServiceParity/InstructorTeachingHistoryParityTest.php
  - tests/Integration/Instructor/ServiceParity/InstructorTeachingHistoryInfrastructureTest.php
  - tests/_data/instructor-golden-master/history.accepted-divergences.json
read_only:
  - app/models/InstructorTeachingData.php
  - app/models/Classroom.php
  - app/src/Shared/Db/SqlRowMapper.php
  - tests/Integration/Instructor/GoldenMaster/**
  - tests/_data/instructor-golden-master/history.snapshot.json
  - app/modules/instructor/views/default/printHistory.php
  - app/modules/instructor/views/default/printYearHistory.php
  - app/modules/instructor/views/default/_history.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/Instructor/GoldenMaster/**
  - tests/_data/instructor-golden-master/history.snapshot.json
acceptance:
  - "composer analyse   (app/src/Instructor no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Instructor && composer test:integration -- --filter 'InstructorTeachingHistory|InstructorHistoryGoldenMaster'"
  - "Cobertura de pelo menos 80% no código novo"
  - "git grep -n \"createCommand\" -- app/modules/instructor/controllers   (só as consultas da frequência, que o card 18 tira)"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-17 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-17: instructor (SVC-5): InstructorTeachingHistoryService para os dois históricos e a aba de vínculos

## Contexto
Quinto SVC do [R5-INSTRUCTOR](R5-INSTRUCTOR.md): as duas fichas impressas (`actionPrintHistory` ≈L841–929 e `actionPrintYearHistory` ≈L936–1033) são cópias uma da outra (≈90 linhas cada, com a mesma consulta de vínculos, o mesmo laço de cálculo e a mesma consulta de faltas; as diferenças são o filtro `teaching_id`, o filtro de ano, a ordem das faltas e o `totalFaultDays` do ano), e `actionUpdate` monta uma versão curta (≈L347–363, só a lista) para a aba "Histórico". Concentra as três em um `InstructorTeachingHistoryService`, sem mudar um número (golden master do [card 11](R5-INSTRUCTOR-11.md)).

**Cálculo por vínculo:** hoje vem dos métodos do model `InstructorTeachingData` (`getGivenClassesByDiscipline`, `getTotalGivenMinorStage`, `getTotalSchedulesAssigned`, arquivo com dono: **não** o edite). O `Infrastructure/Yii` chama esses métodos como o controller chama; **não** reescreva a conta (quando o épico dono do model os mover, o reader troca). Como cada vínculo faz até seis consultas (**N+1**), o card **pode** juntar as consultas de dias distintos e de faltas por turma **se** o golden master continuar idêntico; sem ganho comprovado pelo snapshot, mantenha as consultas e registre a oportunidade no Handoff.

## Objetivo
Os dois históricos e a aba de vínculos saem de `app/src/Instructor` e os controllers só repassam os dados à view, sem mudar nenhuma ficha.

## Passos
1. **Domain:** `TeachingLink` (valor: o vínculo com escola, turma, ano, período, etapa, cargo e contrato) e `TeachingLinkSummary` (as contas `classes_given`, `total_schedules`, `total_distinct_days`, `faults_count`; a regra "etapa menor soma de um jeito, maior de outro" fica explícita e testada).
2. **Application:** `InstructorTeachingHistoryService` com dois casos (`forProfessor(id, teachingId?)` e `forYear(id, year)`) e um terceiro para a aba (lista simples), usando o `InstructorTeachingHistoryReader` (interface). O `Result` devolve **os mesmos arrays** que as views leem hoje (chaves `itd_id`, `classes_by_discipline`, `faults`...) por um método `toViewArray()` ou equivalente, para **não editar as views** (o escape é do SEC-6 e o CSS é dos cards 24 e 26).
3. **Infrastructure/Yii:** `YiiInstructorTeachingHistoryReader` com as consultas atuais (bind) e as chamadas aos métodos do model.
4. **Controller:** as duas actions ficam `loadModel` (para 404 e para a view), service, `layout` e `render` (a troca de layout é do card 24); `actionUpdate` usa o caso da aba. Sem `createCommand` para histórico.
5. **Testes:** unitários do resumo e do service (com reader falso), `InstructorTeachingHistoryInfrastructureTest` e **paridade** com o `LegacyInstructorHistoryRunner` do card 11 contra `history.snapshot.json`, **sem alterá-lo**. Divergências em `history.accepted-divergences.json`.
6. **PHPStan:** nível máximo em `app/src/Instructor`, sem baseline.

## Fora de escopo
- Editar `InstructorTeachingData` ou `Classroom` (arquivos com dono) e as views (SEC-6, CSS).
- Mudar a fórmula das aulas dadas ou o conteúdo das fichas.
- Frequência do professor (card 18).

## Critérios de aceite
- [ ] As duas fichas e a aba usam o service; as duas actions não têm `createCommand` de histórico; golden master 11 verde sem alterar o snapshot.
- [ ] Paridade verde; divergências (se houver) com issue e responsável.
- [ ] `app/src/Instructor` passa no PHPStan nível máximo sem baseline; cobertura de pelo menos 80%.

## Como verificar
```bash
composer analyse && composer lint
composer test:unit -- --filter Instructor
composer test:integration -- --filter 'InstructorTeachingHistory|InstructorHistoryGoldenMaster'
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-17 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
