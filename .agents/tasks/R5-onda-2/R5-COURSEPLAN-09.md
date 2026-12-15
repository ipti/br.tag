---
id: R5-COURSEPLAN-09
title: "courseplan (SVC-2): ValidateCoursePlanService e EnableCoursePlanEditionService com a máquina de situação em Domain"
release: R5
module: courseplan
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-08, R5-COURSEPLAN-05]
size: P
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, item 4: courseplan) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/CoursePlan/Domain/CoursePlanSituation.php
  - app/src/CoursePlan/Domain/CoursePlanReview.php
  - app/src/CoursePlan/Application/ValidateCoursePlanInput.php
  - app/src/CoursePlan/Application/ValidateCoursePlanService.php
  - app/src/CoursePlan/Application/EnableCoursePlanEditionService.php
  - app/src/CoursePlan/Infrastructure/Yii/CoursePlanWriteRepository.php
  - app/modules/courseplan/controllers/CourseplanController.php
  - phpstan/baseline/courseplan.neon
  - tests/Unit/CoursePlan/Domain/CoursePlanSituationTest.php
  - tests/Unit/CoursePlan/Domain/CoursePlanReviewTest.php
  - tests/Unit/CoursePlan/Application/ValidateCoursePlanServiceTest.php
  - tests/Unit/CoursePlan/Application/EnableCoursePlanEditionServiceTest.php
  - tests/Integration/CoursePlan/ServiceParity/CoursePlanSituationParityTest.php
  - tests/Integration/CoursePlan/Security/CoursePlanAccessRulesTest.php
  - tests/_data/courseplan-golden-master/situation.accepted-divergences.json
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
acceptance:
  - "composer lint && composer analyse   (app/src/CoursePlan no nível máximo, sem baseline)"
  - "composer test:unit -- --filter CoursePlan"
  - "composer test:integration -- --filter 'CoursePlanSituationGoldenMaster|CoursePlanSituationParity|CoursePlanSaveGoldenMaster'   (os golden masters passam sem alteração)"
  - "git grep -nE 'Yii::app\\(\\)|\\$_(POST|GET|REQUEST)' -- 'app/src/CoursePlan/Domain/*' 'app/src/CoursePlan/Application/*'   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-09 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-09: courseplan (SVC-2): ValidateCoursePlanService e EnableCoursePlanEditionService com a máquina de situação em Domain

## Contexto
Segundo card SVC do [R5-COURSEPLAN](R5-COURSEPLAN.md). Depois do [R5-COURSEPLAN-08](R5-COURSEPLAN-08.md) (que criou `app/src/CoursePlan`, o `CoursePlanSituation` e o `CoursePlanWriteRepository`) e do golden master do card 05. **Edita os mesmos arquivos do card 08**: nunca rodam juntos (rebase no 08 antes de começar).

**Estado do código** (`app/modules/courseplan/controllers/CourseplanController.php`): `actionValidatePlan` (≈L726–747) lê `approval_field` e `observation`, desenha `formValidate` quando não há `approval_field`, põe `APROVADO` se for `'true'`, grava a observação e salva; `actionEnableCoursePlanEdition` (≈L749–763) põe `PENDENTE`. **Só dois estados são usados** (o enum do banco tem `REJEITADO`, morto), e "devolver" é manter `PENDENTE` com observação. Nenhuma das duas grava `Log` (preservar; divergência do card 05).

## Objetivo
As duas transições de situação ficam num `Domain` testado (`PENDENTE` ↔ `APROVADO`, com a observação), atrás de dois services, e as actions só desenham a tela e respondem.

## Passos
1. Confirme os golden masters dos cards 04 e 05 verdes.
2. **`Domain/`:** acrescente a `CoursePlanSituation` as transições (`approve()`, `returnToEdition()`), e `CoursePlanReview` (decisão `approve` | `keepPending` + observação de até 500 caracteres). **Preserve** o que o snapshot fixa: observação longa não é rejeitada pela regra (ela falha na validação do modelo, em silêncio: o repositório devolve o `false` do `save`).
3. **`Application/`:** `ValidateCoursePlanService` e `EnableCoursePlanEditionService`, recebendo o plano **já carregado pelo controller** (o `loadPlanOfSession` do card 01 continua no controller) ou o id e o contexto da escola, o que o card 01 deixou; sem `Yii::app()`.
4. **Controller:** `actionValidatePlan` continua desenhando o formulário em GET; no POST chama o service. `actionEnableCoursePlanEdition` chama o service, põe a flash e redireciona.
5. **Testes:** unitários das transições e da observação; `CoursePlanSituationParityTest` (mesmo dataset do card 05). Apague da baseline do PHPStan o que sair.

## Fora de escopo
- Acrescentar `REJEITADO` ou log de auditoria (a pergunta 7 do épico decide; sem decisão, nada muda).
- Papéis (já no card 01) e a atomicidade do salvar (card 08).
- Views, JS e CSS.

## Critérios de aceite
- [ ] Os golden masters dos cards 04 e 05 passam sem alterar o snapshot.
- [ ] A máquina de situação está em `Domain` com teste unitário de cada transição e cobertura de 80% nas regras.
- [ ] `app/src/CoursePlan` no nível máximo do PHPStan, sem baseline.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter CoursePlan
composer test:integration -- --filter "CoursePlanSituationGoldenMaster|CoursePlanSituationParity|CoursePlanSaveGoldenMaster"
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-09 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
