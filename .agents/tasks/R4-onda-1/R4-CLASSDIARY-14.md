---
id: R4-CLASSDIARY-14
title: "SVC: extrair o SaveClassContentsService unificando o salvar conteúdo ministrado das duas telas"
release: R4
module: classdiary
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-CLASSDIARY-13, R4-CLASSDIARY-09]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas) e seção 8.6 (pacote SVC)"
write_scope:
  - app/src/ClassDiary/Domain/ClassContentPlan.php
  - app/src/ClassDiary/Application/SaveClassContentsInput.php
  - app/src/ClassDiary/Application/SaveClassContentsResult.php
  - app/src/ClassDiary/Application/SaveClassContentsService.php
  - app/src/ClassDiary/Application/CreateCourseClassService.php
  - app/src/ClassDiary/Application/CreateCourseClassInput.php
  - app/src/ClassDiary/Infrastructure/Yii/ClassContentRepository.php
  - app/src/ClassDiary/Infrastructure/Yii/ClassContentAuditLogger.php
  - app/modules/classdiary/controllers/ClassesController.php
  - app/modules/classdiary/controllers/DefaultController.php
  - app/modules/classdiary/usecases/SaveClassContents.php
  - app/modules/classdiary/usecases/SaveNewClassContent.php
  - app/modules/classdiary/services/ClassesService.php
  - phpstan/baseline/classdiary.neon
  - tests/Unit/ClassDiary/**
  - tests/Integration/ClassDiary/Infrastructure/**
  - tests/Integration/ClassDiary/GoldenMaster/ClassContentsKnownBugsTest.php
  - tests/_data/classdiary-golden-master/class-contents-diagnostics.json
read_only:
  - tests/Integration/ClassDiary/GoldenMaster/**
  - tests/_data/classdiary-golden-master/class-contents.json
  - tests/Support/ClassDiary/**
  - app/src/Shared/**
  - app/models/Log.php
  - app/models/ClassContents.php
  - app/models/CourseClass.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/ClassDiary/GoldenMaster/ClassContentsGoldenMasterTest.php
  - tests/_data/classdiary-golden-master/class-contents.json
acceptance:
  - "composer lint"
  - "composer analyse (app/src/ClassDiary no nível máximo, sem baseline; legado sem erro novo)"
  - "composer test:integration -- --filter ClassContentsGoldenMaster: verde sem alterar o teste nem o snapshot de comportamento"
  - "composer test:unit -- --filter ClassDiary: verde, com cobertura de pelo menos 80% do código novo"
  - "git grep -nE 'Yii::app\\(\\)|\\$_POST|\\$_GET|\\$_SESSION' -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   (sem resultados)"
  - "git diff --stat origin/docs/plano-modernizacao -- tests/Integration/ClassDiary/GoldenMaster tests/_data/classdiary-golden-master ':!*-diagnostics.json'   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-14 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-14: SVC: extrair o SaveClassContentsService unificando o salvar conteúdo ministrado das duas telas

## Contexto
O salvar conteúdo existe **duas vezes**, com formatos de dados diferentes e um núcleo comum (golden master R4-CLASSDIARY-09). Conferido em 2026-12-02:
- **Tela do mês** (`ClassesController::actionSaveClassContents`, `app/modules/classdiary/controllers/ClassesController.php` ≈L460–L490, com `saveSchedule` ≈L562–L595, `saveClassContents` ≈L597–L608, `saveClassDiary` ≈L610–L624, `loadSchedulesByStage` ≈L532–L554 e `countClassContents` ≈L492–L502): `classContents` = lista de `{day, diary, contents[], students[{id, diary}]}`; grava `schedule.diary`, o diário de cada aluno e as aulas do plano do dia; as aulas do dia dos planos **do usuário** são apagadas e só as que ainda não existem (de qualquer dono) são inseridas; o log em lote (`Log::saveBatchAction('class', ...)`, ≈L483–L489) conta as aulas da turma no mês (e na disciplina, na etapa maior) antes e depois.
- **Tela do dia do professor** (`DefaultController::actionSaveClassContents`, `controllers/DefaultController.php` ≈L194–L230, `countTeacherClassContents` ≈L236–L253): recebe `classContent` (lista de ids), `date` (`d/m/Y`), `disciplineFk`, `classroomFk` e, se `hasNewClassContent` for verdadeiro, `content`, `methodology`, `coursePlanId`, `abilities`. Cria antes a aula do plano (`SaveNewClassContent` → `ClassesService::saveNewClassContent`, `services/ClassesService.php` ≈L215–L242: próxima `order` = `MAX + 1`, grava as habilidades). Depois `SaveClassContents` → `ClassesService::saveClassContents` (≈L169–L213): apaga as aulas do usuário no dia e insere **todas** as da lista (sem conferir duplicata). O log conta só as aulas **do professor** no dia.
- **Bug preservado:** `hasNewClassContent` chega como a string `"false"` (jQuery serializa o booleano), e `"false"` é verdadeira no PHP: toda gravação normal passa por `saveNewClassContent`, que falha em silêncio (campos obrigatórios vazios) e depois itera `$abilities` nulo (aviso). O `Input` **reproduz a verdade do PHP** (`'false'` é verdadeiro) com um comentário `// BUG PRESERVADO` e teste de caracterização; o teste do comportamento esperado fica `markTestIncomplete('Bug: hasNewClassContent')`. O JS migrado (R4-CLASSDIARY-20) continua mandando o mesmo valor, porque migrar não muda comportamento; corrigir o `"false"` (no JS ou no servidor) é decisão de produto (pergunta 10 do épico).
- `ClassContents` vem de `app/models/ClassContents.php`; ambos os `deleteAll` por `IN (...)` já viraram `addInCondition` nos cards SEC (R4-CLASSDIARY-03 e 04).
- Sem transação hoje (o `deleteAll` e os inserts rodam soltos). Pela decisão do épico, o service usa `TransactionManager`: em sucesso nada muda, e em falha no meio o lote inteiro volta. Diferença intencional, no Handoff.
- Resposta: nenhuma (200 vazio) nas duas actions. Mantenha.
- Referências: `app/src/Grades/Application/SaveGradesReleaseService.php`, `app/src/Shared/Db/TransactionManager.php`, `tests/Unit/Grades/SaveGradesReleaseServiceTest.php`.

## Objetivo
Um `SaveClassContentsService` com o núcleo comum e as duas variantes explícitas, as duas actions magras e os usecases antigos como fachadas, sem mudar nenhum resultado do golden master.

## Passos
1. Confirme o golden master R4-CLASSDIARY-09 verde (parte de **escrita**) no código atual; se divergir, **pare**.
2. **Domain** (puro): `ClassContentPlan` decide, dada a lista pedida, as aulas já ligadas à aula do quadro de horário (de qualquer dono) e o modo (`skipAlreadyLinked` verdadeiro na tela do mês, falso na do dia), quais ids inserir. Sem `Yii::app()`.
3. **Application:**
   - `SaveClassContentsInput` com `fromMonthRequest(array $post)` (`classContents`, `classroom`, `month`, `year`, `discipline`) e `fromDayRequest(array $post)` (`date`, `disciplineFk`, `classroomFk`, `classContent`, `hasNewClassContent`, `content`, `methodology`, `coursePlanId`, `abilities`; `stageFk` é ignorado como hoje), ambos com `ValidationFailedException`. A data inválida do dia hoje derruba com erro: preserve como erro.
   - `SaveClassContentsService::handle(Input, UserContext): Result`: para cada dia, na ordem de hoje: diário do dia e dos alunos (só a tela do mês), apagar as aulas do usuário, inserir pelo `ClassContentPlan`, dentro do `TransactionManager`; a criação da aula nova do plano (`CreateCourseClassService`, a partir de `SaveNewClassContent`) acontece **antes** e dentro da mesma transação. O dono das aulas apagadas é o `UserContext::userId`.
   - Auditoria: `ClassContentAuditLogger` com os dois modos de contagem (mês: aulas da turma no mês/disciplina; dia: aulas do professor no dia) e `Log::saveBatchAction` com os textos de hoje (`Log::disciplineLabel`, `Log::monthName`, ou a data).
4. **Infrastructure:** `ClassContentRepository` (aulas do quadro por etapa e dia como `loadSchedulesByStage`; apagar por `addInCondition`; inserir; conferir; contar; atualizar `schedule.diary`; upsert e apagar `class_diaries`; criar `course_class` e `course_class_has_class_ability` com `MAX(order)+1`), concreto e não-`final`, DTOs `readonly`.
5. **Actions magras:** `ClassesController::actionSaveClassContents` e `DefaultController::actionSaveClassContents` = guard (R4-CLASSDIARY-03/04), `Input::from...($_POST)`, service e resposta vazia, com `ExceptionMapper`. Apague os privados do legado que ficarem sem uso (`saveSchedule`, `saveClassContents`, `saveClassDiary`, `loadSchedulesByStage`, `countClassContents`, `countTeacherClassContents`), com `git grep` antes.
6. **Fachadas:** os usecases `SaveClassContents` e `SaveNewClassContent` mantêm nome, construtor e `exec(...)` e delegam aos services; `ClassesService::saveClassContents` e `saveNewClassContent` delegam ou saem se não houver mais chamador.
7. **Testes** (`tag-write-tests`): `ClassContentPlan` (provider); o service com repositório em memória (as duas variantes; professor A e B no mesmo dia; sem `contents`; dia ausente do quadro; aula nova com ordem `MAX + 1`; falha no meio desfaz tudo); `hasNewClassContent` = `"false"`, `"true"` e ausente (o bug preservado e o teste incompleto); integração do repositório.
8. Rode os gates. O golden master de **comportamento** não muda; o de diagnósticos (`class-contents-diagnostics.json`) muda onde havia aviso (`foreach` em `null`, índice indefinido): regrave só esse arquivo, num commit à parte, e liste cada diferença no Handoff.

## Fora de escopo
- Consultas de conteúdo e plano de curso (R4-CLASSDIARY-15).
- Corrigir o `"false"` do `hasNewClassContent`, unificar a regra de duplicata ou o diário geral do dia entre as duas telas (decisão de produto).
- JS e CSS.

## Critérios de aceite
- [x] As duas actions só leem a requisição, chamam o service e respondem; `ClassesService` e os dois usecases só delegam.
- [x] O golden master R4-CLASSDIARY-09 (escrita) passa **sem alteração** do teste e do snapshot de comportamento; o de diagnósticos só muda com cada diferença no Handoff.
- [x] O professor B não apaga as aulas do professor A, provado por teste unitário e pelo golden master.
- [x] PHPStan nível máximo sem baseline em `app/src/ClassDiary`; cobertura do código novo de pelo menos 80%; zero `$_POST` e sessão em `Domain`/`Application`.
- [x] O Handoff registra a transação (diferença intencional), o `"false"` preservado e as duas regras de duplicata mantidas, com nome.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter ClassContentsGoldenMaster   # esperado: verde, sem alterar o snapshot de comportamento
composer test:unit -- --filter ClassDiary                         # esperado: verde
git grep -nE "Yii::app\(\)|\\\$_POST|\\\$_GET|\\\$_SESSION" -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   # esperado: sem resultados
git diff --stat origin/docs/plano-modernizacao -- tests/Integration/ClassDiary/GoldenMaster tests/_data/classdiary-golden-master ':!*-diagnostics.json'   # esperado: vazio
```

## Handoff
- **Branch:** `task/R4-CLASSDIARY-14` (base `docs/plano-modernizacao`)
- **O que foi feito:**
  - **Domain (`app/src/ClassDiary/Domain/`):** `ClassContentPlan` puro com os dois modos explícitos (`skipAlreadyLinked = true` na tela mensal vs. `false` na tela do dia).
  - **Application (`app/src/ClassDiary/Application/`):**
    - `CreateCourseClassInput` e `CreateCourseClassService` (nova aula do plano com `order = MAX(order) + 1` e vínculo de habilidades).
    - `SaveClassContentsInput` (`fromMonthRequest` e `fromDayRequest`), `SaveClassContentsResult` e `SaveClassContentsService` (unifica as duas telas, executa exclusão restrita ao dono `UserContext::userId`, inserção via `ClassContentPlan`, diários na tela mensal e criação opcional de nova aula dentro da mesma transação via `TransactionManager`).
  - **Infrastructure (`app/src/ClassDiary/Infrastructure/Yii/`):**
    - `ClassContentRepository` (ActiveRecord / `CDbCriteria` parametrizado e `addInCondition`, sem vazar AR) e `ClassContentAuditLogger` (`Log::saveBatchAction('class', ...)` para mês e dia).
  - **Actions magras e fachadas:**
    - `ClassesController::actionSaveClassContents` e `DefaultController::actionSaveClassContents` reduzidas a guards (`authorizeClassroom` / `authorizeCoursePlan`), `SaveClassContentsInput` e `SaveClassContentsService`; removidos helpers privados sem chamadores (`countClassContents`, `loadSchedulesByStage`, `saveSchedule`, `saveClassContents`, `saveClassDiary`, `countTeacherClassContents`).
    - Usecases `SaveClassContents` e `SaveNewClassContent` convertidos em fachadas compatíveis via container DI; `ClassesService::saveClassContents` e `saveNewClassContent` apenas delegam.
- **Diferenças intencionais e comportamentos legados preservados de propósito:**
  - **Transação (`TransactionManager`):** diferença intencional aprovada no plano; em sucesso o resultado é idêntico ao legado, e em falha no meio o lote inteiro sofre rollback (provado em `SaveClassContentsServiceTest::testFailureMidTransactionRollsBack`).
  - **`hasNewClassContent = "false"` (`#1397`):** preservado como truthy (`// BUG PRESERVADO`) em `SaveClassContentsInput::fromDayRequest` e `DefaultController::actionSaveClassContents`, com teste de caracterização e `testHasNewClassContentStringFalseExpectedBehavior` (`markTestIncomplete`).
  - **Duas regras de duplicata (`#1399`):** `skipAlreadyLinked = true` na tela mensal (não duplica e pula conteúdos já vinculados de qualquer dono) vs. `skipAlreadyLinked = false` na tela do dia (preserva duplicação do legado).
  - **Diário geral (`schedule.diary`, `#1400`):** atualizado apenas na tela mensal (`updateDiaries = true`), ignorado na tela do dia (`updateDiaries = false`).
  - **Propagação de exceções em `actionSaveClassContents` (omissão intencional de `ExceptionMapper`):** ambas as actions propagam exceções sem `try/catch` (mesmo padrão de `actionSaveJustifications`), necessário para preservar `output: ""` e `outcome: "erro-interno"` em `write_default_save_invalid_date` no snapshot `class-contents.json`.
- **Diferenças em `tests/_data/classdiary-golden-master/class-contents-diagnostics.json` (commit separado):**
  1. `write_classes_save_day_without_contents_key`: eliminados `[WARNING] Undefined array key "contents"` e `[WARNING] foreach() argument must be of type array|object, null given` (`warnings: []`).
  2. `write_default_save_has_new_string_false_valid_plan`: eliminado `[WARNING] foreach() argument must be of type array|object, null given` (`warnings: []`).
  3. `write_default_save_invalid_date`: `exception_class` mudou de `"Error"` para `"Tag\\Shared\\Exception\\ValidationFailedException"`.
  4. `write_default_save_null_class_content`: eliminado `[WARNING] foreach() argument must be of type array|object, null given` (`warnings: []`).
  - `tests/_data/classdiary-golden-master/class-contents.json` e `ClassContentsGoldenMasterTest.php` permanecem intocados.
  - **Atualização aprovada em `ClassContentsKnownBugsTest.php` (Codex P1):** com aprovação explícita do usuário (2026-12-10), `testHasNewClassContentStringFalseTriggersNewClassBranchCurrentBehavior` foi reconciliado para provar que `hasNewClassContent = "false"` ainda entra no ramo de nova aula (disparando `authorizeCoursePlan("")` -> `http-400`) sem depender do warning `foreach(null)` agora eliminado; a issue `#1397` e `testHasNewClassContentStringFalseShouldBeTreatedAsFalseExpectedBehavior` seguem abertas. `ClassContentsGoldenMasterTest.php` e `class-contents.json` permanecem intocados.
- **Verificações executadas:**
  - `php-cs-fixer` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php` `--dry-run`): OK (0 diffs).
  - PHPStan `app/src` (nível máximo, sem baseline) e legado (`app/modules/classdiary`): OK.
  - Unitários (`--filter ClassDiary`): 89 testes, 285 asserções, 1 `Incomplete` (`Bug: hasNewClassContent`); cobertura: `ClassContentPlan` 100%, `CreateCourseClassInput` 100%, `CreateCourseClassService` 100%, `SaveClassContentsInput` 97,04%, `SaveClassContentsResult` 100%, `SaveClassContentsService` 98,52%.
  - Integração (`ClassContentsGoldenMaster`, `ClassContentRepositoryTest`, `ContainerServicesTest`): 5 testes, OK.
