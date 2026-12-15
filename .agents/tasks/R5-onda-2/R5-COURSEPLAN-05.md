---
id: R5-COURSEPLAN-05
title: "courseplan (GM-2): golden master do ciclo de situação do plano (validar, devolver com observação e liberar para edição)"
release: R5
module: courseplan
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-04, R5-COURSEPLAN-01]
size: P
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/CoursePlan/GoldenMaster/CoursePlanSituationGoldenMasterTest.php
  - tests/Integration/CoursePlan/GoldenMaster/LegacyCoursePlanSituationRunner.php
  - tests/Support/Builders/CoursePlanSituationDatasetBuilder.php
  - tests/_data/courseplan-golden-master/situation.snapshot.json
  - tests/_data/courseplan-golden-master/situation.accepted-divergences.json
read_only:
  - app/modules/courseplan/controllers/CourseplanController.php
  - app/models/CoursePlan.php
  - app/models/CourseClass.php
  - tests/Support/IntegrationTestCase.php
  - tests/Integration/Classroom/GoldenMaster/ClassroomGoldenMasterTestCase.php
  - tests/_data/schema.sql
  - tests/Integration/CoursePlan/GoldenMaster/CoursePlanGoldenMasterTestCase.php
  - tests/Support/Builders/CoursePlanGoldenMasterDatasetBuilder.php
  - tests/_data/courseplan-golden-master/save.snapshot.json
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
  - "composer test:integration -- --filter CoursePlanSituationGoldenMaster   (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-05 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-05: courseplan (GM-2): golden master do ciclo de situação do plano (validar, devolver com observação e liberar para edição)

## Contexto
Segundo golden master do [R5-COURSEPLAN](R5-COURSEPLAN.md): as transições de **situação** do plano. Reusa a base do [R5-COURSEPLAN-04](R5-COURSEPLAN-04.md) (caso de teste e dataset, **somente leitura aqui**) e roda em paralelo com os cards 06 e 07. Fica **depois do SEC-1** porque as actions passam a exigir papel e a escola da sessão.

**Alvos** (`app/modules/courseplan/controllers/CourseplanController.php`):
- `actionValidatePlan($id)` (≈L726–747): sem `approval_field` no POST só desenha `formValidate` (nenhuma gravação). Com `approval_field == 'true'` põe `APROVADO`; com qualquer outro valor **não muda a situação** e grava só a `observation` (é assim que o plano é "devolvido": continua `PENDENTE`, com observação). O `save()` do modelo falha em silêncio se `observation` passar de 500 caracteres (resposta 200 vazia). Não grava `Log`.
- `actionEnableCoursePlanEdition($id)` (≈L749–763): põe `PENDENTE`, mostra a flash e volta à lista; não grava `Log`.
- O "ciclo" do épico (`PENDENTE`, aprovado, devolvido, liberado) tem só **dois valores efetivos**: o enum do banco tem um terceiro, `REJEITADO` (`tests/_data/schema.sql`, tabela `course_plan`), que nenhum código escreve nem lê; "devolvido" não é um estado, é `PENDENTE` com observação.
- Efeito colateral de outro lugar: salvar um plano `APROVADO` volta a `PENDENTE` (card 04).

**Casos:** (1) aprovar plano `PENDENTE`; (2) aprovar já aprovado; (3) devolver com observação (situação mantém, observação grava); (4) devolver com observação de 501 caracteres (falha silenciosa); (5) liberar edição de `APROVADO`; (6) liberar edição de `PENDENTE`; (7) abrir o formulário de validação (sem gravação); (8) a observação anterior **não** é limpa ao aprovar nem ao liberar. Cada caso guarda situação, observação, flash, destino e linhas de `log` (esperado: nenhuma).

## Objetivo
Snapshot determinístico das transições de situação, para o `ValidateCoursePlanService` e o `EnableCoursePlanEditionService` (card 09) provarem que nada mudou.

## Passos
1. Confirme o card 04 mergeado e o caso de teste dele verde.
2. Estenda o dataset **sem editar** o construtor do card 04: `CoursePlanSituationDatasetBuilder` compõe o dele e acrescenta o plano aprovado e o plano com observação longa.
3. `LegacyCoursePlanSituationRunner` roda as duas actions com o usuário coordenador da escola; `CoursePlanSituationGoldenMasterTest` compara com `situation.snapshot.json`.
4. Registre em `situation.accepted-divergences.json` (com issue sugerida): `REJEITADO` morto no enum; devolver não é estado; observação anterior não limpa; ações sem `Log` (a coordenação não deixa rastro de quem aprovou); falha silenciosa da observação longa.
5. Rode duas vezes.

## Fora de escopo
- Mudar produção ou a regra de aprovação (o épico proíbe).
- Papéis e dono (já no card 01).

## Critérios de aceite
- [ ] Os oito casos têm snapshot determinístico.
- [ ] As divergências aceitas estão no arquivo próprio, com a issue sugerida.
- [ ] Nada fora de `tests/` foi alterado.

## Como verificar
```bash
composer test:integration -- --filter CoursePlanSituationGoldenMaster    # esperado: verde, duas vezes
git status --short tests/_data                                             # esperado: sem alteração depois da segunda execução
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-05 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
