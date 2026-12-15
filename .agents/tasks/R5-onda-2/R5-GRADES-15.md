---
id: R5-GRADES-15
title: "grades (SVC-4): criar o GetStudentGradesService para a leitura de notas por unidade (getGrades) em app/src/Grades"
release: R5
module: grades
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-14, R5-GRADES-06]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, piloto grades) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/Grades/**
  - app/modules/grades/controllers/DefaultController.php
  - app/modules/grades/usecases/GetStudentGradesByDisciplineUsecase.php
  - app/modules/grades/usecases/GetGradeUnitiesByDisciplineUsecase.php
  - app/modules/grades/usecases/StudentGradesResult.php
  - app/modules/grades/usecases/StructClassromGradeResult.php
  - app/modules/grades/usecases/GradeUnityResult.php
  - app/modules/grades/usecases/GradeByModalityResult.php
  - app/modules/grades/usecases/GradePartialRecoveryResult.php
  - app/modules/grades/usecases/GetStudentGradesResultUsecase.php
  - tests/Unit/Grades/**
  - tests/Integration/Grades/Services/**
  - tests/Integration/Grades/Security/**
  - phpstan/baseline/grades.neon
read_only:
  - app/src/Shared/**
  - app/modules/grades/usecases/**
  - app/components/utils/TagUtils.php
  - app/modules/api/**
  - app/modules/grades/GradesRoutes.php
  - tests/Integration/Grades/GoldenMaster/**
  - tests/Integration/Shared/ContainerServicesTest.php
  - tests/Support/**
  - tests/_data/grades-golden-master/snapshot.json
  - tests/_data/grades-flows-golden-master/**
  - tests/_data/grades-structure-golden-master/**
  - app/modules/grades/views/default/grades.php
  - app/modules/grades/resources/legacy/grades/functions.js
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/config/api.php
acceptance:
  - "composer analyse (app/src/Grades no nível máximo, sem baseline novo; `phpstan/baseline/grades.neon` só diminui)"
  - "composer test:integration -- --filter 'GetGradesGoldenMaster' (o snapshot não muda; nenhuma regravação)"
  - "composer test:integration -- --filter GradesGoldenMaster (o golden master do R2 segue verde)"
  - "composer test:unit -- --filter Grades (cobertura das regras novas de pelo menos 80%)"
  - "git grep -nE '\\$_(POST|GET|REQUEST|SESSION)|Yii::app\\(\\)->user' -- app/src/Grades (vazio: service não lê superglobal nem sessão)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-15 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-15: grades (SVC-4): criar o GetStudentGradesService para a leitura de notas por unidade (getGrades) em app/src/Grades

## Contexto
Quarto card SVC do [R5-GRADES](R5-GRADES.md). Move para `app/src/Grades/Application` a leitura que alimenta a tela "Notas": `DefaultController::actionGetGrades` (≈L578–596) e o `GetStudentGradesByDisciplineUsecase` (418 linhas, o maior do módulo), com `GetGradeUnitiesByDisciplineUsecase` (59 linhas; `GROUP BY gu.id` sem `ORDER BY`, a razão do `big_tables` nos testes) e as classes de resultado (`StudentGradesResult`, `StructClassromGradeResult`, `GradeUnityResult`, `GradeByModalityResult`, `GradePartialRecoveryResult`, `GetStudentGradesResultUsecase`). A saída é `CJSON::encode` de **objetos** com propriedades públicas: o `Result` novo precisa de `toArray()` que reproduza **exatamente** o JSON (nomes de campo, ordem, `null` contra `''`), conferido contra o `GetGradesGoldenMaster`.

O `ORDER BY` que falta é bug conhecido (R2-GRADES-08): **não** acrescente; o golden master roda com `big_tables = ON`.


**Alinhamento com o R5-API-02:** o [R5-API-02](R5-API-02.md) (consulta e lançamento de notas para o app) deve **usar** o service deste card em vez de reimplementar. O `Input` e o `Result` daqui são o contrato; o R5-API-02 só os chama (com `UserContext` do token) e mapeia `UndefinedRuleTypeException` para 422. Isso exige `depends_on` do R5-API-02 neste card (ligação na consolidação do R5-REFINE-01) e a escolha do segundo a mergear rebasar no primeiro, porque os dois declaram `app/src/Grades/**`.

## Objetivo
`getGrades` fica magro e o `GetStudentGradesService` devolve o mesmo JSON do usecase legado, sem sessão nem `$_POST`.

## Passos
1. **Input e Result:** `GetStudentGradesInput::fromArray()` (`classroomId`, `disciplineId`, `unityId`, `stageId` vazio ou inteiro, `isClassroomStage` com `0` como padrão **sem** o `TypeError` do legado: registre a diferença no Handoff como mudança de 500 para valor padrão, e prefira manter o erro se a pessoa responsável não aprovar); `GetStudentGradesResult` com `toArray()` idêntico ao JSON legado.
2. **Domain:** as regras de montagem (média da unidade, modalidades, recuperação do semestre, situação) em classes puras recebendo dados lidos. **Infrastructure/Yii:** as consultas (`CDbCriteria` com bind) em repositório; o ano e a escola, se usados, vêm do `UserContext`.
3. **Application:** o service; `GetGradeUnitiesByDisciplineUsecase` e as classes de resultado viram fachadas ou somem quando não houver chamador (`git grep`).
4. **Action:** `actionGetGrades` valida os três parâmetros (400 como hoje), resolve a etapa da turma quando `stage` vem vazio **dentro do service** (hoje faz no controller, ≈L589–592) e responde `CJSON::encode($result->toArray())`.
5. **Testes:** unitários do domínio e do service com repositórios em memória e `FakeTransactionManager`; um teste de **paridade** (`tests/Integration/Grades/Services/`) que roda o legado e o service sobre o dataset do golden master e compara; o golden master não é regravado.
6. **Baseline do PHPStan:** apague as entradas que deixaram de existir (`reportUnmatchedIgnoredErrors` ligado). **Rebase antes do PR**: `phpstan/baseline/grades.neon` e `app/src/Grades/**` são compartilhados com o R5-API-02.

## Fora de escopo
- Mudar qualquer regra de nota, arredondamento, situação ou mensagem (divergência do golden master vai para uma pessoa).
- Corrigir os bugs do R2-GRADES-08 e os registrados nos golden masters (ficam preservados).
- A gravação (card 14), o boletim (card 16) e o endpoint `GET /classrooms/{id}/grades` da API (R5-API-02).
- Nenhum arquivo em `app/models/**` muda (arquivo com dono): se a extração exigir mudar um model, pare e abra card de contrato.

## Critérios de aceite
- [ ] O golden master do R2 e o do card de origem seguem verdes, com o snapshot **sem alteração**.
- [ ] Nenhuma superglobal, sessão ou `Yii::app()->user` em `app/src/Grades`.
- [ ] A action tem poucas linhas (montar `Input`, chamar o service, responder) e não tem consulta nem regra.
- [ ] Cobertura de pelo menos 80% nas regras novas e `composer analyse` sem baseline novo.
- [ ] O JSON de `getGrades` é idêntico ao do `GetGradesGoldenMaster` em todos os cenários (comparação campo a campo, ordem dos alunos incluída).

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Grades
composer test:integration -- --filter 'GetGradesGoldenMaster'                 # esperado: verde, snapshot sem alteração
composer test:integration -- --filter GradesGoldenMaster      # esperado: verde
git status --short tests/_data                                # esperado: vazio
git grep -nE '\$_(POST|GET|REQUEST|SESSION)|Yii::app\(\)->user' -- app/src/Grades   # esperado: vazio
php scripts/inventory-actions.php --module=grades             # esperado: actions do card sem SQL cru nem superglobal
```
Requer os contêineres `tag-app` e `mysql-test`. Notas exigem revisão humana. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
