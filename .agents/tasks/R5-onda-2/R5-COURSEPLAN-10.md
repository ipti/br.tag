---
id: R5-COURSEPLAN-10
title: "courseplan (SVC-3): DeleteCoursePlanService com a regra de plano usado em conteúdo ministrado"
release: R5
module: courseplan
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-09, R5-COURSEPLAN-06]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, item 4: courseplan) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/CoursePlan/Domain/CoursePlanUsage.php
  - app/src/CoursePlan/Application/DeleteCoursePlanService.php
  - app/src/CoursePlan/Application/DeleteCoursePlanResult.php
  - app/src/CoursePlan/Infrastructure/Yii/CoursePlanWriteRepository.php
  - app/src/CoursePlan/Infrastructure/Yii/CoursePlanUsageReader.php
  - app/modules/courseplan/controllers/CourseplanController.php
  - phpstan/baseline/courseplan.neon
  - tests/Unit/CoursePlan/Domain/CoursePlanUsageTest.php
  - tests/Unit/CoursePlan/Application/DeleteCoursePlanServiceTest.php
  - tests/Integration/CoursePlan/ServiceParity/DeleteCoursePlanParityTest.php
  - tests/Integration/CoursePlan/Security/CoursePlanAccessRulesTest.php
  - tests/_data/courseplan-golden-master/delete.accepted-divergences.json
read_only:
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Shared/Auth/UserContext.php
  - app/src/Shared/Auth/SchoolScope.php
  - app/src/Grades/Application/CloseClassroomService.php
  - app/models/CoursePlan.php
  - app/models/CourseClass.php
  - app/src/ClassDiary/**
  - tests/Integration/Classroom/ServiceParity/**
  - tests/Integration/CoursePlan/GoldenMaster/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/CoursePlan/GoldenMaster/**
  - tests/_data/courseplan-golden-master/*.snapshot.json
  - app/src/ClassDiary/**
  - tests/_data/courseplan-golden-master/save.snapshot.json
  - tests/_data/courseplan-golden-master/situation.snapshot.json
acceptance:
  - "composer lint && composer analyse   (app/src/CoursePlan no nível máximo, sem baseline)"
  - "composer test:unit -- --filter CoursePlan"
  - "composer test:integration -- --filter 'CoursePlanDeleteGoldenMaster|DeleteCoursePlanParity'   (o golden master do card 06 passa sem alteração)"
  - "git grep -nE 'Yii::app\\(\\)|\\$_(POST|GET|REQUEST)' -- 'app/src/CoursePlan/Domain/*' 'app/src/CoursePlan/Application/*'   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-10 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-10: courseplan (SVC-3): DeleteCoursePlanService com a regra de plano usado em conteúdo ministrado

## Contexto
Terceiro card SVC do [R5-COURSEPLAN](R5-COURSEPLAN.md): excluir plano. `human_review: obrigatoria` porque a exclusão apaga em cascata aulas, habilidades, recursos e o vínculo com turmas, e **só a checagem desta action** impede de apagar conteúdo ministrado (`class_contents` tem `ON DELETE CASCADE` sobre `course_class`). Depois do [R5-COURSEPLAN-09](R5-COURSEPLAN-09.md) (mesmos arquivos: rebase antes de começar) e do golden master do card 06 (**árbitro**).

**Estado do código:** `actionDeletePlan` (`app/modules/courseplan/controllers/CourseplanController.php` ≈L516–545) carrega o plano, percorre as aulas e as relações `classContents`, e: se alguma aula foi usada, flash de erro e volta; senão `delete()`, `Log::saveAction('courseplan', $id, 'D', ...)` e flash de sucesso. O `delete()` do ActiveRecord roda fora de transação própria (uma única instrução, então a atomicidade é do banco).

## Objetivo
`actionDeletePlan` só chama o `DeleteCoursePlanService`; a regra "plano usado em conteúdo ministrado não se exclui" vive em `Domain`, com leitura de uso por consulta (sem carregar todas as aulas).

## Passos
1. Confirme o golden master do card 06 verde.
2. **`Domain/CoursePlanUsage`:** `isUsed(int $classContentCount): bool` e a mensagem de recusa; `DeleteCoursePlanService::handle(planId, UserContext)` devolve `DeleteCoursePlanResult` (`deleted` | `inUse` | `notFound`) e grava o log pela mesma porta do card 08.
3. **`Infrastructure`:** `CoursePlanUsageReader` com **um** `COUNT` por plano (em vez de percorrer `courseClasses` e `classContents` em PHP); preserve o resultado (recusa quando **qualquer** aula tem conteúdo).
4. **Regra aberta (pergunta 5 do épico):** sem decisão, o vínculo com turma (`classroom_has_course_plan`) **continua sendo apagado em cascata** (divergência aceita do card 06); com decisão, a regra nova entra com teste e a divergência é atualizada.
5. **Controller:** `actionDeletePlan` com o `Input`, o service, a flash e o `redirect`. Teste unitário do `Domain` e do service (fakes); `DeleteCoursePlanParityTest` com o dataset do card 06.

## Fora de escopo
- Bloquear exclusão por vínculo com turma sem a decisão da pergunta 5.
- Mudar `ON DELETE CASCADE` (migration; fora do épico) e o `classdiary`.
- Views, JS e CSS.

## Critérios de aceite
- [ ] O golden master do card 06 passa sem alterar o snapshot.
- [ ] A recusa de plano usado e a exclusão de plano livre têm teste unitário e de paridade.
- [ ] `app/src/CoursePlan` no nível máximo, sem baseline, 80% de cobertura nas regras.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter CoursePlan
composer test:integration -- --filter "CoursePlanDeleteGoldenMaster|DeleteCoursePlanParity"
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-10 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
