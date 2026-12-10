---
id: R4-CLASSDIARY-13
title: "SVC: extrair o SaveJustificationService e os serviços da observação do aluno (diário individual)"
release: R4
module: classdiary
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-CLASSDIARY-12, R4-CLASSDIARY-08]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas), seção 8.6 (pacote SVC) e seção 8.5 (sempre com uma pessoa: frequência)"
write_scope:
  - app/src/ClassDiary/Application/SaveJustificationInput.php
  - app/src/ClassDiary/Application/SaveJustificationResult.php
  - app/src/ClassDiary/Application/SaveJustificationService.php
  - app/src/ClassDiary/Application/SaveStudentObservationInput.php
  - app/src/ClassDiary/Application/SaveStudentObservationService.php
  - app/src/ClassDiary/Application/GetStudentDiaryInput.php
  - app/src/ClassDiary/Application/GetStudentDiaryResult.php
  - app/src/ClassDiary/Application/GetStudentDiaryService.php
  - app/src/ClassDiary/Infrastructure/Yii/JustificationRepository.php
  - app/src/ClassDiary/Infrastructure/Yii/StudentDiaryRepository.php
  - app/src/ClassDiary/Infrastructure/Yii/FrequencyRepository.php
  - app/modules/classdiary/controllers/ClassesController.php
  - app/modules/classdiary/controllers/DefaultController.php
  - app/modules/classdiary/usecases/SaveJustification.php
  - app/modules/classdiary/usecases/SaveStudentDiary.php
  - app/modules/classdiary/usecases/GetStudentFault.php
  - app/modules/classdiary/usecases/GetStudentDiary.php
  - app/modules/classdiary/usecases/GetStudent.php
  - app/modules/classdiary/services/StudentService.php
  - phpstan/baseline/classdiary.neon
  - tests/Unit/ClassDiary/**
  - tests/Integration/ClassDiary/Infrastructure/**
  - tests/Integration/ClassDiary/GoldenMaster/JustificationKnownBugsTest.php
  - tests/_data/classdiary-golden-master/justification-diagnostics.json
read_only:
  - tests/Integration/ClassDiary/GoldenMaster/**
  - tests/_data/classdiary-golden-master/justification.json
  - tests/Support/ClassDiary/**
  - app/src/Shared/**
  - app/models/Log.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/ClassDiary/GoldenMaster/JustificationGoldenMasterTest.php
  - tests/_data/classdiary-golden-master/justification.json
acceptance:
  - "composer lint"
  - "composer analyse (app/src/ClassDiary no nível máximo, sem baseline; legado sem erro novo)"
  - "composer test:integration -- --filter JustificationGoldenMaster: verde sem alterar o teste nem o snapshot de comportamento"
  - "composer test:unit -- --filter ClassDiary: verde, com cobertura de pelo menos 80% do código novo"
  - "git grep -nE 'Yii::app\\(\\)|\\$_POST|\\$_GET|\\$_SESSION|var_dump|exit' -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   (sem resultados)"
  - "git diff --stat origin/docs/plano-modernizacao -- tests/Integration/ClassDiary/GoldenMaster tests/_data/classdiary-golden-master ':!*-diagnostics.json'   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-13 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-13: SVC: extrair o SaveJustificationService e os serviços da observação do aluno (diário individual)

## Contexto
A justificativa de falta e a observação do aluno (golden master R4-CLASSDIARY-08) estão em duas entradas e em quatro usecases quase vazios:
- **`ClassesController::actionSaveJustification`** (`app/modules/classdiary/controllers/ClassesController.php` ≈L912–L931) e **`actionSaveJustifications`** (≈L899–L910, sem chamador): lógica inline, uma consulta de `ClassFaults` por aula, `justification = '' ? null : texto`, `save()` e `logFrequency(..., 'U')`.
- **`DefaultController::actionStudentClassDiary`** (`controllers/DefaultController.php` ≈L323–L353): mistura **ler** (`GetStudent`, `GetStudentFault`, `GetStudentDiary`), **gravar** a justificativa (`SaveJustification` → `StudentService::saveJustification`, `services/StudentService.php` ≈L170–L197), **gravar** a observação (`SaveStudentDiary` → `StudentService::saveStudentDiary`, ≈L268–L307), registrar o log (`logFrequency`, ≈L338) e redirecionar para `classDiary` (≈L349) ou renderizar `studentClassDiary` (≈L352).
- **Falta inexistente:** a leitura de `ClassFaults::find(...)` em `null` seguida de `$classFault->justification = ...` lança `Error` (500) nas três variantes (`ClassesController` ≈L904, ≈L919 e ≈L925; `StudentService` ≈L183 e ≈L194). O service novo lança uma **exceção de negócio** (o desfecho continua "erro interno" no golden master; a diferença vai para o arquivo de diagnósticos).
- **Limite silencioso:** `ClassFaults::rules()` limita `justification` a 200 caracteres (`app/models/ClassFaults.php` ≈L64) e a tela aceita 500 (`views/default/studentClassDiary.php` ≈L27): `save()` falha em silêncio. **Preserve** (não lance exceção; o repositório devolve "não gravou" e o service segue, como hoje) e registre no Handoff. Decisão de produto: pergunta 10 do épico.
- **`saveStudentDiary` com `var_dump($errors); exit();`** quando o `save()` falha (≈L296–L303): despeja os erros na resposta e encerra. O R4-CLASSDIARY-08 registrou que não dá para testar `exit()`. **Este card preserva o comportamento** (o `tag-extract-service` manda preservar até o defeito): o service devolve um resultado com os erros de validação (sem lançar exceção) e a **fachada legada** (o método de `StudentService` ou o usecase `SaveStudentDiary`, fora de `app/src`) continua fazendo o `var_dump($errors); exit();` como hoje, sem `exit` em `app/src`. Trocar isso por `ValidationFailedException` muda o status e o corpo da resposta de um caminho que o golden master não caracteriza: só acontece em passo à parte (passo 8), **com a decisão da pergunta 10(c) registrada por escrito**.
- **Etapa:** menor altera todas as aulas do dia (sem `unavailable`), maior a aula de `schedule` (golden master). A entrada de `DefaultController` não filtra o ano; a de `ClassesController` filtra.
- **Auditoria** (`Log::saveAction('frequency', ..., 'U', ...)`): o `FrequencyAuditLogger` do R4-CLASSDIARY-11 já a faz.
- Os cinco usecases (`SaveJustification`, `SaveStudentDiary`, `GetStudentFault`, `GetStudentDiary`, `GetStudent`) têm cerca de 22 linhas e só delegam a `StudentService`.

## Objetivo
A justificativa e a observação do aluno são services com testes, as três actions ficam magras e os usecases antigos viram fachadas, sem mudar nenhum resultado do golden master (inclusive o `var_dump`/`exit` do erro de gravação da observação, que a fachada legada mantém até a decisão da pergunta 10(c)).

## Passos
1. Confirme o golden master R4-CLASSDIARY-08 verde no código atual; se divergir, **pare**.
2. **Application:**
   - `SaveJustificationInput` com `fromClassesRequest(array $post)` (`classroomId`, `day`, `month`, `year`, `schedule`, `studentId`, `justification`, mais o indicador da variante "dia inteiro" de `actionSaveJustifications`) e `fromDiaryRequest(array $get)` (`studentId`, `classroomId`, `schedule`, `date` `d/m/Y`, `justification`; `stageFk` é ignorado como hoje); `SaveJustificationService::handle(...)`: seleciona a(s) aula(s) como o legado, procura a falta (`NotFoundException`/`BusinessRuleException` se não existir), grava a justificativa (`''` vira `null`) e audita `U`.
   - `SaveStudentObservationInput`/`Service`: observação diferente de `''` cria ou atualiza `class_diaries`; `''` apaga (as duas variantes de seleção de aula do legado: menor sem `group by` por `schedule`, maior por disciplina).
   - `GetStudentDiaryInput`/`Service`/`Result`: aluno, se há falta na aula (`studentFault`) e a observação, para a página.
3. **Infrastructure:** `JustificationRepository` (achar falta por aula e aluno; gravar justificativa, devolvendo se gravou) e `StudentDiaryRepository` (achar, criar, atualizar e apagar o diário por aula e aluno). Reuse `FrequencyRepository` para escolher as aulas; estenda-o se faltar. Concretos, não-`final`, DTOs `readonly`.
4. **Actions magras:** `actionSaveJustification` e `actionSaveJustifications` = guard do R4-CLASSDIARY-03, `Input::fromClassesRequest($_POST)`, service, resposta vazia como hoje. `actionStudentClassDiary` mantém a ordem de hoje (primeiro grava justificativa e observação do POST, depois redireciona ou renderiza) chamando os três services; a assinatura com 7 argumentos de GET e o `redirect` ficam.
5. **Fachadas:** os cinco usecases mantêm nome, construtor e `exec(...)`, e delegam aos services (resolva o `UserContext` pelo container); os métodos correspondentes de `StudentService` delegam ou saem se nada mais os chama (`git grep`).
6. **Testes** (`tag-write-tests`): unitários dos três services com repositórios em memória (menor e maior; falta inexistente; texto de 201 caracteres preservado como "não gravou"; observação criar, atualizar e apagar; entradas inválidas) e de integração dos dois repositórios.
7. Rode os gates (e de novo depois do passo 8, se ele rodar). Os arquivos de **comportamento** do golden master não mudam. O `justification-diagnostics.json` muda onde o legado lançava `Error` (agora exceção de negócio): regrave só esse arquivo, num commit à parte, e liste cada diferença no Handoff.
8. **Troca do `var_dump`/`exit` (passo condicional).** Só com a decisão da pergunta 10(c) registrada por escrito no Handoff (quem decidiu e quando): faça o service lançar `ValidationFailedException` (a action mapeia pelo `ExceptionMapper`), tire o `var_dump`/`exit` da fachada e, **em commit dedicado que cita a aprovação**, registre a diferença no arquivo de diagnósticos do golden master. Sem a decisão, **não faça este passo**: o legado fica como está.

## Fora de escopo
- Mudar o limite de 200 para 500, o texto de erro ou o contrato da tela (pergunta 10 do épico).
- Bloqueio de lançamento (R4-CLASSDIARY-18).
- Frequência (R4-CLASSDIARY-11 e 12) e conteúdo (R4-CLASSDIARY-14 e 15).
- O HTML da página `studentClassDiary.php` (CSS e escape já tratados nos cards SEC e CSS).

## Critérios de aceite
- [x] `actionSaveJustification`, `actionSaveJustifications` e `actionStudentClassDiary` só leem a requisição, chamam services e respondem; `StudentService` e os cinco usecases só delegam.
- [x] O golden master R4-CLASSDIARY-08 passa **sem alteração** do teste e do snapshot de comportamento; o de diagnósticos só muda como descrito, com cada diferença no Handoff.
- [x] Nenhum `var_dump`, `exit`, `Yii::app()` nem superglobal em `Domain` e `Application`; PHPStan nível máximo sem baseline; cobertura do código novo de pelo menos 80%.
- [x] O Handoff registra o limite de 200 caracteres preservado, a falta inexistente como exceção de negócio, o `var_dump`/`exit` preservado na fachada e, se o passo 8 rodou, a decisão da pergunta 10(c) e o commit dedicado.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter JustificationGoldenMaster   # esperado: verde, sem alterar o snapshot de comportamento
composer test:unit -- --filter ClassDiary                         # esperado: verde
git grep -nE "Yii::app\(\)|\\\$_POST|\\\$_GET|\\\$_SESSION|var_dump|exit" -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   # esperado: sem resultados
git diff --stat origin/docs/plano-modernizacao -- tests/Integration/ClassDiary/GoldenMaster tests/_data/classdiary-golden-master ':!*-diagnostics.json'   # esperado: vazio
```

## Handoff
- **Branch:** `task/R4-CLASSDIARY-13` (base `docs/plano-modernizacao`)
- **O que foi feito:**
  - **Application (`app/src/ClassDiary/Application/`):**
    - `SaveJustificationInput` (`fromClassesRequest` e `fromDiaryRequest`), `SaveJustificationResult` e `SaveJustificationService` (unifica `ClassesController::actionSaveJustification`, `actionSaveJustifications` e `DefaultController::actionStudentClassDiary` / `SaveJustification::exec`, reutilizando `FrequencyAuditLogger` para auditar `'U'`).
    - `SaveStudentObservationInput` e `SaveStudentObservationService` (cria, atualiza e apaga `class_diaries` sem `var_dump` nem `exit` em `app/src`).
    - `GetStudentDiaryInput`, `GetStudentDiaryResult` e `GetStudentDiaryService` (nome do aluno, existência de falta na aula e observação individual).
  - **Infrastructure (`app/src/ClassDiary/Infrastructure/Yii/`):**
    - `JustificationRepository` (`findFaultId`, `updateJustification` usando `ClassFaults` AR sem vazar AR).
    - `StudentDiaryRepository` (`findDiaryText`, `saveDiary`, `deleteDiary` usando `ClassDiaries` AR sem vazar AR).
    - `FrequencyRepository` estendido com `findSchedulesForDayWithoutYear`, `findScheduleWithoutYear`, `findFirstAvailableScheduleForDate` e `findAvailableScheduleForFault`.
  - **Actions magras e fachadas:**
    - `ClassesController::actionSaveJustification` e `actionSaveJustifications` delegam ao `SaveJustificationService`; removidos `logFrequency` e `gerateDate` (sem chamadores).
    - `DefaultController::actionStudentClassDiary` delega aos três services mantendo a ordem exata (leitura → gravar justificativa → gravar observação → redirect ou render); removido `DefaultController::logFrequency` (sem chamadores).
    - Os cinco usecases (`SaveJustification`, `SaveStudentDiary`, `GetStudentFault`, `GetStudentDiary`, `GetStudent`) viraram fachadas via container DI; `StudentService` passou a delegar todos os métodos às fachadas.
- **Comportamentos legados preservados de propósito:**
  - **Limite silencioso de 200 caracteres (`#1393`):** `JustificationRepository::updateJustification` delega a `ClassFaults::save()` e devolve `saved: false` sem lançar exceção quando o texto excede 200 caracteres.
  - **Falta inexistente como exceção de negócio (`#1392`):** `SaveJustificationService` lança `Tag\Shared\Exception\NotFoundException` em vez do `Error` PHP 8.3 (acesso a propriedade em `null`), mantendo `outcome: erro-interno` e `output: ""` no golden master.
  - **Passo 8 executado — decisão da pergunta 10(c) (`#1394`):** aprovado por Igor Gonçalves (usuário/PO) em **2026-12-10**. `SaveStudentObservationService` passa a lançar `ValidationFailedException` quando `ClassDiaries::save()` falha; `DefaultController::actionStudentClassDiary` mapeia pelo `ExceptionMapper` + `renderJson`; `var_dump($errors); exit();` removido de `DefaultController`, `SaveStudentDiary` e `StudentService`. Commit dedicado cita esta aprovação; `justification-diagnostics.json` permanece sem alterações adicionais (o caminho de falha de validação não era executável no golden master). Issue `#1394` fechada.
  - **Etapa menor sem filtro `unavailable = 0` (`#1395`):** preservado na gravação de justificativa.
- **Diferença em `tests/_data/classdiary-golden-master/justification-diagnostics.json` (commit separado):**
  - 4 cenários alteraram `exception_class` de `"Error"` para `"Tag\\Shared\\Exception\\NotFoundException"` (`warnings: []` inalterado):
    1. `classes_save_justification_major_no_fault`
    2. `classes_save_justification_minor_no_fault`
    3. `classes_save_justifications_minor_no_fault`
    4. `default_student_class_diary_post_justification_no_fault`
  - `tests/_data/classdiary-golden-master/justification.json` e `JustificationGoldenMasterTest.php` permanecem intocados.
  - **Atualização aprovada em `JustificationKnownBugsTest.php`:** com aprovação explícita do usuário (2026-12-10), `testMissingFaultThrowsInternalErrorCurrentBehavior` foi atualizado de `Error::class` para `NotFoundException::class` (mantendo a issue `#1392` aberta e `testMissingFaultShouldReturnControlledErrorExpectedBehavior` incompleto, pois o endpoint ainda não devolve 404/400 controlado). `JustificationGoldenMasterTest.php` e `justification.json` permanecem intocados.
- **Verificações executadas:**
  - `php-cs-fixer` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php` `--dry-run`): OK (0 diffs).
  - PHPStan `app/src` (nível máximo, sem baseline) e legado (`app/modules/classdiary`): `[OK] No errors`.
  - Unitários (`--filter ClassDiary`): 76 testes, 245 asserções, OK; cobertura do código novo: `SaveJustificationService` 90,14%, `SaveJustificationInput` 92,59%, `SaveJustificationResult` 100%, `SaveStudentObservationService` 100%, `SaveStudentObservationInput` 86,27%, `GetStudentDiaryService` 100%, `GetStudentDiaryResult` 100%, `GetStudentDiaryInput` 85,11%.
  - Integração (`JustificationGoldenMaster`, `JustificationAndDiaryRepositoryTest`, `ContainerServicesTest`): 5 testes, 36 asserções, OK.
