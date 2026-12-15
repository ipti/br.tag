---
id: R5-COURSEPLAN-04
title: "courseplan (GM-1): golden master de salvar o plano (criar e editar, com aulas, habilidades e recursos) e a base de teste do módulo"
release: R5
module: courseplan
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-02]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 2, pacote GM)"
write_scope:
  - tests/Integration/CoursePlan/GoldenMaster/CoursePlanGoldenMasterTestCase.php
  - tests/Integration/CoursePlan/GoldenMaster/CoursePlanSaveGoldenMasterTest.php
  - tests/Integration/CoursePlan/GoldenMaster/LegacySaveCoursePlanRunner.php
  - tests/Support/Builders/CoursePlanGoldenMasterDatasetBuilder.php
  - tests/_data/courseplan-golden-master/save.snapshot.json
  - tests/_data/courseplan-golden-master/save.accepted-divergences.json
read_only:
  - app/modules/courseplan/controllers/CourseplanController.php
  - app/models/CoursePlan.php
  - app/models/CourseClass.php
  - tests/Support/IntegrationTestCase.php
  - tests/Integration/Classroom/GoldenMaster/ClassroomGoldenMasterTestCase.php
  - tests/_data/schema.sql
  - app/models/CourseClassHasClassResource.php
  - app/models/CourseClassHasClassAbility.php
  - app/models/CoursePlanDisciplineVsAbilities.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/**
  - phpunit.xml.dist
acceptance:
  - "composer test:integration -- --filter CoursePlanSaveGoldenMaster   (duas execuções seguidas, verde)"
  - "git status --short tests/_data   (sem alteração depois da segunda execução)"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-04 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-04: courseplan (GM-1): golden master de salvar o plano (criar e editar, com aulas, habilidades e recursos) e a base de teste do módulo

## Contexto
Primeiro golden master do [R5-COURSEPLAN](R5-COURSEPLAN.md) e o card que **abre a base de teste do módulo**: o `tests/Integration/CoursePlan/` e o `tests/Unit/CoursePlan/` ainda não existem (o contexto `app/src/CoursePlan` também não: o card 08 o cria). Roda **depois** do SEC-2 ([R5-COURSEPLAN-02](R5-COURSEPLAN-02.md)), porque o `actionSave` muda de forma (lista branca, bind, ids aninhados) e o snapshot tem de nascer sobre o código endurecido. Os cards 05, 06 e 07 reutilizam a base daqui (caso de teste, construtor do dataset e padrão do runner) e **só começam quando este mergear**.

**Alvo:** `CourseplanController::actionSave($id = null)` (`app/modules/courseplan/controllers/CourseplanController.php` ≈L303–431), chamado por `actionCreate` (≈L64) e `actionUpdate` (≈L86). Ele grava o plano e, num laço sobre `$_POST['course-class']`, as aulas (`course_class`), as habilidades (`course_class_has_class_ability` mais `course_plan_discipline_vs_abilities`) e os recursos (`course_class_has_class_resource`), com três `deleteAll` de limpeza, sem transação, termina em `redirect(['index'])` (flash de sucesso) e grava `Log::model()->saveAction('courseplan', ...)`.

**Modelo de teste:** o golden master de classroom (`tests/Integration/Classroom/GoldenMaster/`, `tests/Support/Builders/ClassroomGoldenMasterDatasetBuilder.php`, `LegacyCreateClassroomRunner.php`) e o de notas (`tests/Integration/Grades/GoldenMaster/GradesGoldenMasterTest.php`); skill `tag-golden-master`. O runner precisa tratar o `redirect` e o `Yii::app()->end()` da action (o do classroom faz o mesmo).

**Casos a caracterizar (com o dataset mínimo: 1 escola, 1 etapa, 1 disciplina, 1 usuário instrutor, habilidades e recursos de catálogo):**
1. Criar plano **sem aulas** (`course-class` vazio) e com 1 aula só de conteúdo.
2. Criar com **2 aulas**, cada uma com metodologia, 2 habilidades e 2 recursos (um existente do catálogo e um com quantidade).
3. Editar: **remover uma aula** (o `deleteAll` de ≈L419), **remover todas as habilidades** da aula (ramo `empty($abilities)`, ≈L363–365), **trocar habilidades** (o `not in` de ≈L368), **remover todos os recursos** (≈L409–412) e **trocar recursos** (≈L407).
4. Aula **"lazy"**: linha com só `id` (≈L346–352), que preserva conteúdo, habilidades e recursos.
5. **Plano `APROVADO` salvo de novo** (volta a `PENDENTE`, ≈L320) e data de início **vazia e inválida** (o fallback "hoje" de ≈L318 não roda: `dataConverter` devolve `false`, o plano falha na validação, a action redireciona ao índice com a flash de erro e **não grava aulas**).
6. Falha no meio: habilidade de catálogo inexistente ou recurso inexistente (depois do card 02 isso é 400; o snapshot registra o que o código **atual** faz, sem gravar nada).

Para cada caso o snapshot guarda: o estado final das cinco tabelas (colunas estáveis, sem `id` autoincrement nem timestamps, ordenado), a flash, o destino do redirect e as linhas de `log`. **Dados voláteis fora do snapshot.**

## Objetivo
Um teste que roda o `actionSave` atual sobre o dataset anonimizado e compara o resultado com um snapshot versionado, mais a base (caso de teste e dataset) que os outros golden masters do módulo reaproveitam.

## Passos
1. Leia a skill `tag-golden-master` e o golden master do classroom (card R4-CLASSROOM-05 e o Handoff dele). Confirme que o card 02 está mergeado.
2. Crie o `CoursePlanGoldenMasterTestCase` (base com o banco de teste, o login simulado do instrutor e do coordenador, o relógio fixo e a limpeza), o `CoursePlanGoldenMasterDatasetBuilder` (dataset **anonimizado e mínimo**, sem dado real) e o `LegacySaveCoursePlanRunner` (monta o POST, roda a action e devolve o estado e o redirect).
3. Escreva `CoursePlanSaveGoldenMasterTest` com os seis casos acima e gere `save.snapshot.json` **na primeira execução manual**; a segunda execução não pode alterar nada em `tests/_data`.
4. **Bugs preservados:** não corrija nada. Registre em `save.accepted-divergences.json` (nunca no snapshot) cada divergência aceita, com a issue sugerida: (a) data inválida vira erro silencioso em vez de "hoje"; (b) `situation` volta a `PENDENTE` em todo salvar; (c) `TLog::error('... salvo com sucesso')` na falha (mensagem trocada); (d) habilidades removidas deixam linhas órfãs em `course_plan_discipline_vs_abilities`; (e) remover aula apaga em cascata o conteúdo ministrado (`class_contents`), sem checagem no servidor; (f) sem transação: uma falha no meio deixa o plano pela metade.
5. Rode duas vezes seguidas e confira `git status --short tests/_data`.

## Fora de escopo
- Mudar produção, views ou JS. Este card só escreve em `tests/`.
- Os fluxos de situação, exclusão e consultas (cards 05, 06 e 07).
- Corrigir os defeitos do passo 4: viram issues, e o card 08 os trata conforme as perguntas do épico.

## Critérios de aceite
- [ ] Os seis casos têm snapshot determinístico (duas execuções, diferença zero).
- [ ] Nenhum dado real no dataset; nenhum `id` autoincrement ou timestamp no snapshot.
- [ ] As divergências aceitas estão em `save.accepted-divergences.json` com a issue sugerida.
- [ ] O caso de teste base e o construtor de dataset estão prontos para os cards 05 a 07.

## Como verificar
```bash
composer test:integration -- --filter CoursePlanSaveGoldenMaster      # esperado: verde, duas vezes
git status --short tests/_data                                          # esperado: sem alteração depois da segunda execução
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-04 --base=origin/docs/plano-modernizacao
```
Exige o container `tag-app` e o banco de teste (R1-TEST-01); se não estiverem disponíveis, diga no Handoff que os testes não rodaram.

## Handoff
_Preenchido por quem executar._
