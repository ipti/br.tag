---
id: R5-COURSEPLAN-06
title: "courseplan (GM-3): golden master de excluir o plano (usado e não usado em conteúdo ministrado)"
release: R5
module: courseplan
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-04, R5-COURSEPLAN-01]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/CoursePlan/GoldenMaster/CoursePlanDeleteGoldenMasterTest.php
  - tests/Integration/CoursePlan/GoldenMaster/LegacyDeleteCoursePlanRunner.php
  - tests/Support/Builders/CoursePlanDeleteDatasetBuilder.php
  - tests/_data/courseplan-golden-master/delete.snapshot.json
  - tests/_data/courseplan-golden-master/delete.accepted-divergences.json
read_only:
  - app/modules/courseplan/controllers/CourseplanController.php
  - app/models/CoursePlan.php
  - app/models/CourseClass.php
  - tests/Support/IntegrationTestCase.php
  - tests/Integration/Classroom/GoldenMaster/ClassroomGoldenMasterTestCase.php
  - tests/_data/schema.sql
  - tests/Integration/CoursePlan/GoldenMaster/CoursePlanGoldenMasterTestCase.php
  - tests/Support/Builders/CoursePlanGoldenMasterDatasetBuilder.php
  - app/models/ClassContents.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/**
  - phpunit.xml.dist
  - tests/Integration/CoursePlan/GoldenMaster/CoursePlanGoldenMasterTestCase.php
  - tests/Support/Builders/CoursePlanGoldenMasterDatasetBuilder.php
acceptance:
  - "composer test:integration -- --filter CoursePlanDeleteGoldenMaster   (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-06 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-06: courseplan (GM-3): golden master de excluir o plano (usado e não usado em conteúdo ministrado)

## Contexto
Terceiro golden master do [R5-COURSEPLAN](R5-COURSEPLAN.md): **excluir plano**. `human_review: obrigatoria` porque a exclusão alcança o conteúdo ministrado do diário de classe (que alimenta frequência por conteúdo). Reusa a base do [R5-COURSEPLAN-04](R5-COURSEPLAN-04.md) (somente leitura) e roda em paralelo com os cards 05 e 07, depois do SEC-1 (`deletePlan` passa a ser POST com papel e escola).

**Alvo:** `CourseplanController::actionDeletePlan($id)` (`app/modules/courseplan/controllers/CourseplanController.php` ≈L516–545). Percorre `$coursePlan->courseClasses` e, se **alguma** aula tem `classContents` (conteúdo ministrado em turma), marca o plano como usado, avisa com a flash "Não se pode remover um plano de aula utilizado em alguma turma." e volta à lista. Senão `delete()` do modelo, `Log::model()->saveAction('courseplan', $id, 'D', $name)` e a flash de sucesso.

**Fatos do banco que o teste precisa exercitar** (`tests/_data/schema.sql`):
- `course_class.course_plan_fk`, `class_contents.course_class_fk`, `course_class_has_class_ability`, `course_class_has_class_resource`, `course_plan_discipline_vs_abilities` e `classroom_has_course_plan.course_plan_fk` têm `ON DELETE CASCADE`: excluir o plano apaga tudo isso junto.
- A mensagem diz "utilizado em alguma turma", mas a verificação é **só** por `class_contents`. Um plano ligado a turma por `classroom_has_course_plan` e sem conteúdo ministrado **é excluído, e o vínculo some em cascata**. É um bug (ou uma regra a decidir: pergunta 5 do épico) que o snapshot registra.

**Casos:** (1) plano sem aulas; (2) plano com aulas sem conteúdo ministrado (habilidades e recursos somem junto); (3) plano com aula usada em `class_contents` (recusa, nada muda); (4) plano com duas aulas, só a segunda usada (recusa); (5) plano ligado a turma por `classroom_has_course_plan`, sem conteúdo (exclui e o vínculo some); (6) id inexistente (404). O snapshot guarda as linhas restantes das tabelas afetadas, a flash, o destino e o `log`.

## Objetivo
Snapshot determinístico da exclusão, para o `DeleteCoursePlanService` (card 10) provar que nada mudou.

## Passos
1. Confirme o card 04 mergeado. Estenda o dataset sem editar o construtor dele (`CoursePlanDeleteDatasetBuilder` compõe o do card 04 e acrescenta aulas com `class_contents` e o vínculo com a turma).
2. `LegacyDeleteCoursePlanRunner` roda a action por POST, com o instrutor dono (e o coordenador, no caso 5); o teste compara com `delete.snapshot.json`.
3. Registre em `delete.accepted-divergences.json` (com issue sugerida): mensagem "turma" × verificação por conteúdo; vínculo com turma apagado em cascata; cascata alcançando o conteúdo ministrado (só protegido pela checagem da action).
4. Rode duas vezes.

## Fora de escopo
- Mudar produção; decidir a regra de exclusão (pergunta 5 do épico) e `app/models/CoursePlan.php::delete`.
- Mudar o `classdiary`.

## Critérios de aceite
- [ ] Os seis casos têm snapshot determinístico.
- [ ] A divergência "vínculo com a turma some em cascata" está registrada com a issue sugerida.
- [ ] Nada fora de `tests/` foi alterado.

## Como verificar
```bash
composer test:integration -- --filter CoursePlanDeleteGoldenMaster       # esperado: verde, duas vezes
git status --short tests/_data
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-06 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
