---
id: R5-COURSEPLAN-07
title: "courseplan (GM-4): golden master das consultas (listagem por papel, pendentes, aulas, disciplinas, habilidades e recursos)"
release: R5
module: courseplan
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-04, R5-COURSEPLAN-01]
size: M
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/CoursePlan/GoldenMaster/CoursePlanQueriesGoldenMasterTest.php
  - tests/Integration/CoursePlan/GoldenMaster/LegacyCoursePlanQueriesRunner.php
  - tests/Support/Builders/CoursePlanQueriesDatasetBuilder.php
  - tests/_data/courseplan-golden-master/queries.snapshot.json
  - tests/_data/courseplan-golden-master/queries.accepted-divergences.json
read_only:
  - app/modules/courseplan/controllers/CourseplanController.php
  - app/models/CoursePlan.php
  - app/models/CourseClass.php
  - tests/Support/IntegrationTestCase.php
  - tests/Integration/Classroom/GoldenMaster/ClassroomGoldenMasterTestCase.php
  - tests/_data/schema.sql
  - tests/Integration/CoursePlan/GoldenMaster/CoursePlanGoldenMasterTestCase.php
  - tests/Support/Builders/CoursePlanGoldenMasterDatasetBuilder.php
  - app/components/ClassroomHelper.php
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
  - "composer test:integration -- --filter CoursePlanQueriesGoldenMaster   (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-07 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-07: courseplan (GM-4): golden master das consultas (listagem por papel, pendentes, aulas, disciplinas, habilidades e recursos)

## Contexto
Quarto golden master do [R5-COURSEPLAN](R5-COURSEPLAN.md): as **consultas** que a tela usa por AJAX e para a lista. O inventário mostra 7 actions com SQL cru no `CourseplanController`: `getDisciplines` (4 pontos), `getAbilities`, `getAbilitiesInitialStructure`, `index` (4) e `pendingPlans` (4), mais `getStages()` e `getInstructors()` (`createCommand` ≈L107 e ≈L116, ≈L128), todos já com bind. O card 11 tira tudo isso do controller e precisa deste snapshot. Reusa a base do [R5-COURSEPLAN-04](R5-COURSEPLAN-04.md) (somente leitura) e roda em paralelo com os cards 05 e 06.

**Alvos** (`app/modules/courseplan/controllers/CourseplanController.php`, linhas de hoje):
- `getStages()` (≈L104) e `actionGetDisciplines` (≈L203): ramo **instrutor** (só etapa e disciplina das matrizes dele, `teaching_matrixes` ↔ `instructor_teaching_data`) e ramo **demais perfis** (toda a matriz curricular do ano). A resposta traz `CHtml::encode` do rótulo e `isMinorEducation`.
- `actionIndex` (≈L550): sem filtro renderiza a página; com `stage` (e `discipline`) devolve a tabela; instrutor vê **só os planos dele na escola da sessão**, os demais veem todos da escola; o ano é `YEAR(start_date)` do ano da sessão.
- `actionPendingPlans` (≈L654): filtros `instructor`, `stage` e `discipline`, só `situation = 'PENDENTE'` da escola; quando vem `stage` sem `instructor`, **delega a `actionGetDisciplines`** (efeito colateral que o card 11 deve preservar); `getInstructors()` (≈L121) lista autores de planos pendentes **sem filtro de escola** (vazamento entre escolas: registrar como divergência e issue).
- `actionGetCourseClasses` (≈L131) e `actionGetCourseClassDetail` (≈L158): a saída JSON das aulas (ordem, `deleteButton` `js-unavailable` quando há conteúdo ministrado) e do detalhe (metodologia, habilidades com disciplina, recursos).
- `actionGetAbilities` (≈L234, busca por código `like`), `actionGetAbilitiesInitialStructure` (≈L256) e `actionGetAbilitiesNextStructure` (≈L284): estrutura em árvore da BNCC (`parent_fk`), `selectTitle` pelo primeiro item.
- `actionGetResources` (≈L494) e `actionCheckResourceExists` (≈L765).

## Objetivo
Snapshot determinístico da saída de cada consulta, para o card 11 mover as consultas para `app/src/CoursePlan` sem mudar o que a tela recebe.

## Passos
1. Confirme o card 04 mergeado. `CoursePlanQueriesDatasetBuilder` compõe o dataset base e acrescenta: 2 escolas, instrutor com matriz (etapa/disciplina) e outro sem, coordenador, planos `PENDENTE` e `APROVADO`, aulas com e sem conteúdo ministrado, árvore de habilidades de 3 níveis e recursos.
2. `LegacyCoursePlanQueriesRunner` chama cada action com o perfil adequado e captura a saída (JSON, HTML da tabela normalizado, ou a lista de planos). Normalize ids autoincrement e datas.
3. Casos: um por action, nos dois ramos (instrutor e demais perfis) onde houver; busca de habilidade sem resultado; estrutura sem `discipline`; `checkResourceExists` com nome existente e novo; `getCourseClasses` com plano inexistente e com plano de outra escola (404, depois do card 01).
4. `queries.accepted-divergences.json`: `getInstructors` sem escola; `getAbilities` sem filtro por etapa apesar do `join`; `index`/`pendingPlans` com `discipline` fora da etapa.
5. Rode duas vezes.

## Fora de escopo
- Mudar produção. Corrigir os desvios (issue).
- A listagem do `classdiary` (`ListCoursePlansService`, já em `app/src/ClassDiary`).

## Critérios de aceite
- [ ] Cada action de consulta tem pelo menos um caso por ramo de papel, com snapshot determinístico.
- [ ] `getInstructors` sem filtro de escola está registrado como divergência aceita, com a issue sugerida (a decisão é da pergunta 9 do épico).
- [ ] Nada fora de `tests/` foi alterado.

## Como verificar
```bash
composer test:integration -- --filter CoursePlanQueriesGoldenMaster      # esperado: verde, duas vezes
git status --short tests/_data
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-07 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
