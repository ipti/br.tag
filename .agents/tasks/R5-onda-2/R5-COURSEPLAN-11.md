---
id: R5-COURSEPLAN-11
title: "courseplan (SVC-4): consultas de listagem, pendentes, disciplinas, habilidades e recursos em app/src/CoursePlan (fecha o SQL cru do inventário)"
release: R5
module: courseplan
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-10, R5-COURSEPLAN-07]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, item 4: courseplan) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/CoursePlan/Application/CoursePlanQueries.php
  - app/src/CoursePlan/Application/ListCoursePlansService.php
  - app/src/CoursePlan/Application/ListPendingCoursePlansService.php
  - app/src/CoursePlan/Application/ListStagesService.php
  - app/src/CoursePlan/Application/ListDisciplinesService.php
  - app/src/CoursePlan/Application/AbilityTreeService.php
  - app/src/CoursePlan/Infrastructure/Yii/CoursePlanQueryRepository.php
  - app/src/CoursePlan/Infrastructure/Yii/CurricularMatrixQueryRepository.php
  - app/src/CoursePlan/Infrastructure/Yii/AbilityQueryRepository.php
  - app/modules/courseplan/controllers/CourseplanController.php
  - phpstan/baseline/courseplan.neon
  - tests/Unit/CoursePlan/Application/ListCoursePlansServiceTest.php
  - tests/Unit/CoursePlan/Application/AbilityTreeServiceTest.php
  - tests/Integration/CoursePlan/ServiceParity/CoursePlanQueriesParityTest.php
  - tests/Integration/CoursePlan/Security/CoursePlanAccessRulesTest.php
  - tests/_data/courseplan-golden-master/queries.accepted-divergences.json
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
  - app/components/ClassroomHelper.php
  - app/components/utils/TagUtils.php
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
  - tests/_data/courseplan-golden-master/*.snapshot.json
acceptance:
  - "composer lint && composer analyse   (app/src/CoursePlan no nível máximo, sem baseline)"
  - "composer test:unit -- --filter CoursePlan"
  - "composer test:integration -- --filter 'CoursePlanQueriesGoldenMaster|CoursePlanQueriesParity'   (o golden master do card 07 passa sem alteração)"
  - "php scripts/inventory-actions.php --module=courseplan   (actionsWithRawSql 0 e actionsWithDynamicSql 0; withoutAccessControl 0)"
  - "git grep -n 'createCommand' -- app/modules/courseplan   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-11 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-11: courseplan (SVC-4): consultas de listagem, pendentes, disciplinas, habilidades e recursos em app/src/CoursePlan (fecha o SQL cru do inventário)

## Contexto
Último card SVC do [R5-COURSEPLAN](R5-COURSEPLAN.md): tira o SQL do `CourseplanController` (hoje 7 actions com SQL cru no inventário, mais `getStages()` e `getInstructors()`) para `app/src/CoursePlan`. Depois do [R5-COURSEPLAN-10](R5-COURSEPLAN-10.md) (mesmo controller e mesma baseline do PHPStan: rebase antes de começar) e do golden master do card 07 (**árbitro**). Os pontos estão descritos no card 07.

**Estado do código** (`app/modules/courseplan/controllers/CourseplanController.php`): `getStages()` (≈L104) e `actionGetDisciplines` (≈L203) bifurcam por papel (instrutor × demais); `actionIndex` (≈L550) e `actionPendingPlans` (≈L654) montam `CDbCriteria` com condições **em texto** (já com bind), repetindo o ramo do instrutor quatro vezes; `getInstructors()` (≈L121) lista autores de planos pendentes sem filtro de escola; as consultas de habilidades (≈L234–298) e de recursos (≈L494 e ≈L765) leem `CourseClassAbilities` e `CourseClassResources`.

**Atenção às views:** `index.php`, `pendingPlans.php`, `_table.php` e `_table_pendingPlans.php` consomem um `CActiveDataProvider` do `CGridView`. **Não** mude o formato do que a view recebe neste card (o `CActiveDataProvider` continua montado no controller a partir de um `CDbCriteria` que o service devolve, ou o card se limita a mover as consultas de apoio): as views são dos cards de JS e de CSS.

## Objetivo
Nenhuma action do módulo tem SQL cru nem `createCommand`; as consultas vivem em `Tag\CoursePlan` com testes, e a saída que a tela recebe é a mesma do golden master.

## Passos
1. Confirme o golden master do card 07 verde.
2. **Application:** `ListStagesService` (etapas do usuário: instrutor × demais), `ListDisciplinesService` (idem; com o `CHtml::encode` do rótulo e `isMinorEducation` **no controller**, para o `Domain` não importar `ClassroomHelper`), `ListCoursePlansService` e `ListPendingCoursePlansService` (critério por papel numa **única** regra, que elimina a repetição do ramo do instrutor) e `AbilityTreeService` (estrutura inicial, próxima e busca por código).
3. **Infrastructure/Yii:** repositórios de consulta com bind e `QueryBuilder`/`CDbCriteria`; preserve a ordem, o ano por `YEAR(start_date)` e o efeito de `pendingPlans` delegar a `getDisciplines`.
4. **`getInstructors()` sem escola:** sem decisão (pergunta 9 do épico), **preserve** (divergência aceita); com decisão, filtre pela escola da sessão e atualize o snapshot de divergência.
5. **Controller:** só monta entrada, chama o service e devolve JSON ou renderiza. `checkResourceExists`, `getResources` e `addResources` passam por um service simples (`addResources` já foi tratada no card 02; aqui só a leitura).
6. **Testes:** unitários de `ListCoursePlansService` (critério por papel) e `AbilityTreeService` (fakes); `CoursePlanQueriesParityTest` com o dataset do card 07.
7. Apague da baseline do PHPStan o que sair e confira `inventory-actions.php`.

## Fora de escopo
- Mudar o que as views recebem (cards 13 a 18) e a regra de papéis (card 01).
- Corrigir `getInstructors` e o `like` de habilidade sem filtro de etapa sem decisão.
- `app/src/ClassDiary/**` (somente leitura: o `ListCoursePlansService` de lá é outro).

## Critérios de aceite
- [ ] O golden master do card 07 passa sem alterar o snapshot.
- [ ] `php scripts/inventory-actions.php --module=courseplan`: `actionsWithRawSql` 0 e `actionsWithDynamicSql` 0.
- [ ] `git grep createCommand -- app/modules/courseplan` sem resultados.
- [ ] `app/src/CoursePlan` no nível máximo, sem baseline, 80% de cobertura nas regras.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter CoursePlan
composer test:integration -- --filter "CoursePlanQueriesGoldenMaster|CoursePlanQueriesParity"
php scripts/inventory-actions.php --module=courseplan
git grep -n "createCommand" -- app/modules/courseplan                  # esperado: sem resultados
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-11 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
