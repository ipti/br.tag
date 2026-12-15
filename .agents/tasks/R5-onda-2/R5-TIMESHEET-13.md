---
id: R5-TIMESHEET-13
title: "timesheet (SVC-4): serviços do professor substituto por dia, com a transação fechada em todo caminho"
release: R5
module: timesheet
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-12, R5-TIMESHEET-08]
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
  - tests/Integration/Timesheet/ServiceParity/SubstituteInstructorParityTest.php
  - tests/Integration/Timesheet/Security/TimesheetAccessRulesTest.php
  - tests/_data/timesheet-golden-master/substitute.accepted-divergences.json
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
  - app/models/SubstituteInstructor.php
  - app/models/InstructorTeachingData.php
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
  - "composer test:integration -- --filter TimesheetSubstituteInstructorGoldenMaster   (verde, snapshot inalterado)"
  - "composer test:integration -- --filter SubstituteInstructorParity"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-13 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-13: timesheet (SVC-4): serviços do professor substituto por dia, com a transação fechada em todo caminho

## Contexto
Quarto service do [R5-TIMESHEET](R5-TIMESHEET.md): `actionAddSubstituteInstructorDay` (25 linhas) com o método privado `saveSubstituteInstructorDay` (≈72 linhas, ex-action, tornado privado no [R5-TIMESHEET-02](R5-TIMESHEET-02.md)) e `actionDeleteSubstituteInstructorDay` (86 linhas). **As únicas duas actions do módulo que já usam transação**, mas com defeitos: a transação de `add` abre **antes** do `isset` e não fecha no 400; a de `delete` não fecha quando `scheduleSaved` é falso e o `catch` só pega `Exception`; `save` engole falhas e a action responde 200. Depende do [R5-TIMESHEET-12](R5-TIMESHEET-12.md) (mesmo controller e `app/src/Timesheet`) e do golden master do [R5-TIMESHEET-08](R5-TIMESHEET-08.md). **Cruza com o [R5-INSTRUCTOR](R5-INSTRUCTOR.md):** o `SubstituteInstructor` e a frequência do professor aparecem nos dois módulos; **a ligar na consolidação** (nenhum card do `R5-INSTRUCTOR` existe ainda); este card não toca `app/modules/instructor/**`.

**Desenho:** `Domain`: `SubstituteDayScope` (a aula, no maior; todas as aulas do dia, no menor, reusando a política de etapa menor já existente) e `SubstituteLifecycle` (quando o registro `SubstituteInstructor` é criado, reaproveitado ou apagado por não ter mais aula). `Application`: `AddSubstituteInstructorDayService` e `RemoveSubstituteInstructorDayService`, com `TransactionManager` (commit em sucesso, rollback em qualquer falha, **fechado em todo caminho**). `Infrastructure/Yii`: aulas, `InstructorTeachingData` e `SubstituteInstructor`.

**Comportamento a manter:** os registros e as respostas de sucesso do snapshot do card 08, inclusive os 400 por parâmetro ausente. **Mudanças deliberadas, só nos casos de falha:** a transação sempre fecha (rollback no 400 e no `scheduleSaved` falso); falha de gravação deixa de responder 200 (passa a 500 ou 400 com `{valid:false}`; decisão da pessoa que aprova, pergunta 4 do épico; **sem decisão, preserve o 200** e registre o defeito). Vão para `substitute.accepted-divergences.json`.

## Objetivo
Adicionar e remover o substituto de um dia viram services atômicos, com a transação fechada em todo caminho e a regra de menor e maior em `app/src/Timesheet`.

## Passos
1. **Rede:** golden master do card 08 verde antes de mexer.
2. **Domain com testes unitários:** escopo do dia (menor e maior), ciclo de vida do registro. 80% de cobertura ou mais.
3. **Services e repositório** com `TransactionManager`; teste que prova rollback em cada ponto de falha e que nenhuma transação fica aberta (`FakeTransactionManager`).
4. **Actions magras:** `schedule` e `instructorId` entram no `Input`; o 400 de parâmetro ausente vem **antes** de abrir transação (e a resposta é a mesma).
5. **Paridade** com o `LegacySubstituteInstructorRunner`; atualize as divergências aceitas.
6. `composer analyse` no nível máximo; limpe a baseline; `TimesheetAccessRulesTest` atualizado.

## Fora de escopo
- Mudar a regra de menor e maior ou o modelo `SubstituteInstructor` (arquivo com dono).
- As consultas `getFrequency`, `getDisciplines` e `getInstructors` (card 14).
- Alinhar com o `R5-INSTRUCTOR` (consolidação).

## Critérios de aceite
- [ ] O golden master do substituto passa **sem regravar o snapshot** (só as divergências de falha mudam, aprovadas).
- [ ] Nenhuma transação fica aberta em nenhum caminho (teste); as duas actions sem superglobal.
- [ ] 80% de cobertura; nível máximo sem baseline em `app/src/Timesheet`.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Timesheet
composer test:integration -- --filter "TimesheetSubstituteInstructorGoldenMaster|SubstituteInstructorParity"
php scripts/inventory-actions.php --module=timesheet
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
