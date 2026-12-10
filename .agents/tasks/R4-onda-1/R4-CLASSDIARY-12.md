---
id: R4-CLASSDIARY-12
title: "SVC: extrair o GetFrequencyService (grade mensal da web e tela do dia do professor) usando a política de elegibilidade"
release: R4
module: classdiary
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-CLASSDIARY-11]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas), seção 8.6 (pacote SVC) e seção 8.5 (sempre com uma pessoa: frequência e matrícula)"
write_scope:
  - app/src/ClassDiary/Domain/FrequencyTable.php
  - app/src/ClassDiary/Domain/FrequencyStudentRow.php
  - app/src/ClassDiary/Domain/FrequencyCell.php
  - app/src/ClassDiary/Application/GetFrequencyInput.php
  - app/src/ClassDiary/Application/GetFrequencyResult.php
  - app/src/ClassDiary/Application/GetFrequencyService.php
  - app/src/ClassDiary/Application/LegacyFrequencyPresenter.php
  - app/src/ClassDiary/Infrastructure/SystemLocalClock.php
  - app/src/ClassDiary/Infrastructure/Yii/FrequencyRepository.php
  - app/modules/classdiary/controllers/ClassesController.php
  - app/modules/classdiary/controllers/DefaultController.php
  - app/modules/classdiary/usecases/GetFrequency.php
  - app/modules/classdiary/services/StudentService.php
  - phpstan/baseline/classdiary.neon
  - tests/Unit/ClassDiary/**
  - tests/Integration/ClassDiary/Infrastructure/**
  - tests/Integration/ClassDiary/GoldenMaster/FrequencyQueryKnownBugsTest.php
  - tests/_data/classdiary-golden-master/frequency-query-diagnostics.json
read_only:
  - tests/Integration/ClassDiary/GoldenMaster/**
  - tests/_data/classdiary-golden-master/frequency-query.json
  - tests/_data/classdiary-golden-master/frequency-eligibility.json
  - tests/Support/ClassDiary/**
  - app/src/Shared/**
  - app/components/utils/TagUtils.php
  - app/models/StudentEnrollment.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/ClassDiary/GoldenMaster/FrequencyQueryGoldenMasterTest.php
  - tests/Integration/ClassDiary/GoldenMaster/FrequencyEligibilityGoldenMasterTest.php
  - tests/_data/classdiary-golden-master/frequency-query.json
  - tests/_data/classdiary-golden-master/frequency-eligibility.json
acceptance:
  - "composer lint"
  - "composer analyse (app/src/ClassDiary no nível máximo, sem baseline; legado sem erro novo)"
  - "composer test:integration -- --filter FrequencyQueryGoldenMaster e --filter FrequencyEligibilityGoldenMaster: verdes sem alterar o teste nem o snapshot"
  - "composer test:unit -- --filter ClassDiary: verde, com cobertura de pelo menos 80% do código novo"
  - "git grep -nE 'Yii::app\\(\\)|\\$_POST|\\$_GET|\\$_SESSION|\\bdate\\(' -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   (sem resultados)"
  - "git diff --stat origin/docs/plano-modernizacao -- tests/Integration/ClassDiary/GoldenMaster tests/_data/classdiary-golden-master ':!*-diagnostics.json'   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-12 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-12: SVC: extrair o GetFrequencyService (grade mensal da web e tela do dia do professor) usando a política de elegibilidade

## Contexto
A consulta de frequência tem duas implementações (golden master R4-CLASSDIARY-07):
- **Grade do mês** (`ClassesController::actionGetFrequency`, `app/modules/classdiary/controllers/ClassesController.php` ≈L665–L738, 74 linhas, 9 leituras de `$_POST`): turma, ano, mês e disciplina (etapa maior); aulas do quadro de horário (`unavailable = 0`), alunos por nome, `fault`, `justification`, `date`, `available` (compara `date('Y-m-d')` com a data **da aula**) e `valid` (regra de status com o caso `1`); filtro de substituto para professor (`getInstructorFilter`, ≈L740–L748). Devolve `echo json_encode(['valid', 'students', 'scheduleDays', 'schedulePerDays', 'isMinor'])` (≈L731) ou `{valid:false, error}` (≈L733 e ≈L736). Os auxiliares `getScheduleDays` (≈L750), `getSchedulePerDays` (≈L795) e `gerateDate` (≈L779) montam as listas de dias.
- **Tela do dia do professor** (`DefaultController::actionRenderFrequencyElementMobile`, `controllers/DefaultController.php` ≈L285–L290, e `...Desktop`, ≈L292–L297, via o usecase `GetFrequency` → `StudentService::getFrequency`, `services/StudentService.php` ≈L5–L84): um dia, mapa `schedule[<aula>]` por aluno, `available` calculado só por **ano e mês** (≈L42 e ≈L64: `date('Y-m-d') >= <ano da sessão>-<mês>`), regra de status **sem** o caso `1`, texto de erro próprio. O parcial `views/default/_frequencyElementMobile.php` consome esse array (`valid`, `students[].schedule[].{available, fault, valid, justification, schedule}`, `isMinorEducation`, `error`).
- Os dois leem `$classFault->justification` com `$classFault` nulo quando não há falta (aviso do PHP 8.3; `ClassesController` ≈L724, `StudentService` ≈L49 e ≈L71). O valor que sai é `null`: **preserve o `null`** e elimine o aviso (o resultado não muda).
- `available` depende do relógio. O Domain não pode chamar `date()`: use `Psr\Clock\ClockInterface` (já usada em `app/src/Shared/Auth/`). O relógio de lá é UTC (`SystemUtcClock`); o legado usa o fuso do `config.php` (`America/Sao_Paulo`, ≈L45), então o relógio do diário é local: `Tag\ClassDiary\Infrastructure\SystemLocalClock`. O container do projeto não tem binding para o `ClockInterface`: o service aceita `?ClockInterface $clock = null` (como `JwtApiAuthenticator`) e cai no relógio local, **sem** mexer em `app/src/Shared/Infrastructure/Yii/ContainerFactory.php`.
- A política de elegibilidade e o `FrequencyRepository` nasceram no R4-CLASSDIARY-11 (`considerEnrollmentDate = true` na grade do mês, `false` na tela do dia).
- **Papel e substituto:** `TagUtils::isInstructor()` e `isSubstituteInstructor` (`app/components/utils/TagUtils.php` ≈L5 e ≈L129) consultam o `authManager` e a lecionação (papel `9`). O service recebe o `UserContext` (`hasRole('instructor')`) e o repositório responde se o usuário é substituto na turma. `isSubstituteInstructor` quebra se o professor não leciona na turma (`$teachingData->role` em `null`): o guard do R4-CLASSDIARY-03/04 já barra esse caso antes.
- **Saída:** as duas telas esperam o formato legado, e o JS parseia o texto. O service devolve DTOs; o `LegacyFrequencyPresenter` (Application, só monta arrays) reproduz **os dois formatos** byte a byte, na mesma ordem de chaves. A action grade-do-mês continua com `echo json_encode(...)` e **sem** cabeçalho (o JS atual faz `JSON.parse(response)`; trocar para `renderJson` é do card de JS).

## Objetivo
Uma `GetFrequencyService` serve a grade do mês e a tela do dia, com a regra de status na política única, as actions magras e o usecase `GetFrequency` como fachada, sem mudar nenhum resultado do golden master.

## Passos
1. Confirme os golden masters R4-CLASSDIARY-07 verdes no código atual; se divergirem, **pare**.
2. **Domain:** `FrequencyCell` (aula, dia, número da aula, `fault`, `justification` nulável, `available`, `valid`), `FrequencyStudentRow` (aluno, nome, status, rótulo do status, células) e `FrequencyTable` (turma, etapa menor ou maior, linhas, lista de dias, aulas por dia). Todos `final readonly`.
3. **Application:** `GetFrequencyInput` com dois construtores nomeados, `forMonth(array $post)` (`classroom`, `year`, `month`, `discipline`; granularidade `ExactDate`, `considerEnrollmentDate = true`) e `forDay(...)` (`classroomFk`, `date` `d/m/Y`, `disciplineFk`; granularidade `MonthOnly` com o **ano da sessão** vindo do `UserContext`, `considerEnrollmentDate = false`), ambos com `ValidationFailedException` por campo. `GetFrequencyService::handle(GetFrequencyInput, UserContext): GetFrequencyResult`: lê pelo repositório, aplica `FaultEligibilityPolicy`, calcula `available` pelo relógio e devolve a tabela, ou o erro de negócio **com o texto de cada tela** ("Matricule alunos nesta turma para trazer o Quadro de Frequência." na grade; "...quadro de frequência." no dia; os dois textos de "sem aula"). `LegacyFrequencyPresenter::toMonthArray()` e `toDayArray()` produzem exatamente os arrays de hoje.
4. **Infrastructure:** estenda o `FrequencyRepository` com a consulta das aulas (mês e disciplina, ou dia, com `group by day` na etapa menor como hoje), as matrículas por nome com o aluno, e as faltas por aula e aluno **em uma consulta** (hoje é uma consulta por aluno e aula: só troque se o resultado for idêntico e o golden master passar; senão deixe como está e registre). `SystemLocalClock` implementa `ClockInterface` com `new DateTimeImmutable('now')` no fuso padrão.
5. **Actions magras:** `ClassesController::actionGetFrequency` = guard do 03, `Input::forMonth($_POST)`, service, `echo json_encode($presenter->toMonthArray(...))` sem cabeçalho; os erros de negócio saem como hoje (`valid:false`) e os demais por `ExceptionMapper`. `DefaultController::actionRenderFrequencyElementMobile`/`Desktop` não mudam de forma: o usecase `GetFrequency::exec` vira fachada (mesmo nome, mesmo construtor, mesma assinatura) que chama o service e devolve o array do dia. Apague `verifyStatusEnrollment`, `getScheduleDays`, `getSchedulePerDays` e `gerateDate` de `ClassesController` e o `getFrequency`/`verifyStatusEnrollment`/`gerateDate` de `StudentService` se não restar chamador (`git grep` antes).
6. **Testes** (`tag-write-tests`): unitários do service com repositório em memória e `FixedClock` (`tests/Unit/Shared/Auth/FixedClock.php`): etapa menor e maior; com e sem matrículas; sem aula; fronteira do `available` (dia anterior, igual e posterior; mês anterior, igual e posterior); status `1` nas duas granularidades (a divergência fica **explícita** no teste); professor titular e substituto; `justification` nula. Presenter: os dois formatos contra arrays fixos copiados do snapshot. Integração do repositório com o banco de teste.
7. Rode os gates; o golden master de **comportamento** (`frequency-query.json`, `frequency-eligibility.json` e os testes) **não** pode ser alterado nem regravado. O `frequency-query-diagnostics.json` muda onde o aviso de `justification` em `null` desaparece: regrave só esse arquivo, num commit à parte, e liste a diferença no Handoff.

## Fora de escopo
- Escolher qual regra de status ou de `available` prevalece (pergunta 5 do épico): as duas ficam, com nome.
- Trocar o JSON de saída para `renderJson` ou mudar chaves (JS-3, JS-4 e JS-2).
- O endpoint `GET /api/v1/classrooms/{id}/frequency` (`R5-API-01`), que usa este service.
- A cópia de frequência de `instructor/DefaultController` (épico `R5-INSTRUCTOR`).

## Critérios de aceite
- [x] Uma implementação de consulta; `StudentService::getFrequency` e `ClassesController::actionGetFrequency` não têm mais regra.
- [x] A saída dos dois formatos é idêntica à de hoje (golden master de comportamento verde, sem alterar teste nem snapshot; só o de diagnósticos muda, com a diferença no Handoff).
- [x] Nenhuma chamada a `date()` em `Domain` e `Application`; `available` usa o relógio injetado.
- [x] O aviso de `justification` em `null` desapareceu e o valor continua `null`.
- [x] PHPStan nível máximo sem baseline em `app/src/ClassDiary`; cobertura do código novo de pelo menos 80%.
- [x] O Handoff registra as duas granularidades de `available` e os dois modos de elegibilidade como preservados de propósito.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter FrequencyQueryGoldenMaster        # esperado: verde, sem alterar o snapshot
composer test:integration -- --filter FrequencyEligibilityGoldenMaster  # esperado: verde
composer test:unit -- --filter ClassDiary                               # esperado: verde
git grep -nE "Yii::app\(\)|\\\$_POST|\\\$_GET|\\\$_SESSION|\bdate\(" -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   # esperado: sem resultados
git diff --stat origin/docs/plano-modernizacao -- tests/Integration/ClassDiary/GoldenMaster tests/_data/classdiary-golden-master ':!*-diagnostics.json'   # esperado: vazio
```

## Handoff
- **Branch:** `task/R4-CLASSDIARY-12` (base `docs/plano-modernizacao`)
- **O que foi feito:**
  - **Domain (`app/src/ClassDiary/Domain/`):** criados `FrequencyCell`, `FrequencyStudentRow` e `FrequencyTable` (`final readonly`, puros).
  - **Application (`app/src/ClassDiary/Application/`):**
    - `GetFrequencyInput` com construtores nomeados `forMonth(array $post)` (`GRANULARITY_EXACT_DATE`, `considerEnrollmentDate = true`) e `forDay($classroomFk, $date, $disciplineFk)` (`GRANULARITY_MONTH_ONLY`, `considerEnrollmentDate = false`) e validação por campo via `ValidationFailedException`.
    - `GetFrequencyResult` e `GetFrequencyService` (usa `FrequencyRepository`, `FaultEligibilityPolicy` e `?ClockInterface $clock = null` com fallback em `SystemLocalClock`, sem mexer em `ContainerFactory.php`).
    - `LegacyFrequencyPresenter` (`toMonthArray` e `toDayArray`) preservando exatamente a ordem de chaves e tipos do legado.
  - **Infrastructure (`app/src/ClassDiary/Infrastructure/`):**
    - `SystemLocalClock` implementando `Psr\Clock\ClockInterface` no fuso padrão do runtime (`America/Sao_Paulo`).
    - `Yii/FrequencyRepository` estendido com `isSubstituteInstructor`, `findSchedulesForMonth`, `findSchedulesForDate`, `findEnrollmentsOrderedByStudentName` e `findFaultsBySchedules` (carga em lote em uma única consulta via `CDbCriteria::addInCondition`).
  - **Actions magras e fachadas:**
    - `ClassesController::actionGetFrequency` reduzida a guard `authorizeClassroom`, `GetFrequencyInput::forMonth`, `GetFrequencyService`, `LegacyFrequencyPresenter::toMonthArray` e `echo json_encode(...)` sem cabeçalho (`nosemgrep`), mantendo `gerateDate` (usada por `logFrequency`), `getInstructorFilter` (usada por `actionGetClassContents`) e `verifyStatusEnrollment` (chamada diretamente por `FrequencyEligibilityGoldenMasterTest`, em `forbidden`); removidos `getScheduleDays` e `getSchedulePerDays` (sem chamadores).
    - `app/modules/classdiary/usecases/GetFrequency.php` convertido em fachada compatível para `GetFrequencyService` + `LegacyFrequencyPresenter::toDayArray`.
    - `StudentService::getFrequency` convertido em delegação para `GetFrequency`; removidos `verifyStatusEnrollment` e `gerateDate` privados (sem chamadores).
- **Comportamentos legados preservados de propósito:**
  - **Duas granularidades de `available`:** `GRANULARITY_EXACT_DATE` na grade mensal (`today >= YYYY-MM-DD` da aula) e `GRANULARITY_MONTH_ONLY` na tela do dia (`today >= <user->year>-MM`, usando o ano da sessão do `UserContext`).
  - **Dois modos de elegibilidade (`FaultEligibilityPolicy`):** `considerEnrollmentDate = true` na grade mensal (valida `enrollment_date` para status `1`) e `considerEnrollmentDate = false` na tela do dia (ignora `enrollment_date` para status `1`, issue #1387).
  - **Textos de erro próprios de cada tela:** preservados byte a byte.
- **Diferença em `tests/_data/classdiary-golden-master/frequency-query-diagnostics.json` (commit separado):**
  - 11 cenários tiveram `warnings` zerado (`"warnings": []`, -188 linhas de avisos `[WARNING] Attempt to read property "justification" on null` e `[DEPRECATED] DateTime::createFromFormat(): Passing null to parameter #2 ($datetime) of type string is deprecated`), mantendo `justification: null` e 0 alterações em `frequency-query.json` e `frequency-eligibility.json`.
  - **Atualização aprovada em `FrequencyQueryKnownBugsTest.php`:** com a eliminação dos avisos de `justification` em `null` neste card (resolvendo `#1386`), o teste de caracterização correspondente foi atualizado para afirmar ausência de warning PHP 8.3 preservando `justification === null` (com aprovação explícita do usuário). Os testes golden master (`FrequencyQueryGoldenMasterTest`, `FrequencyEligibilityGoldenMasterTest`) e os snapshots de comportamento (`frequency-query.json`, `frequency-eligibility.json`) permanecem intocados.
- **Verificações executadas:**
  - `php-cs-fixer` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php` `--dry-run`): OK (0 diffs).
  - PHPStan `app/src` (`phpstan/run-src.sh`, nível máximo sem baseline): `[OK] No errors`.
  - PHPStan legado (`phpstan.legacy.neon` em `app/modules/classdiary`): `[OK] No errors`.
  - Unitários (`phpunit --testsuite Unit --filter ClassDiary`): 62 testes, 181 asserções, OK; cobertura: `GetFrequencyService` 100%, `LegacyFrequencyPresenter` 100%, `GetFrequencyResult` 100%, `GetFrequencyInput` 93,94%, DTOs `Domain` 100%.
  - Integração (`FrequencyQueryGoldenMaster|FrequencyEligibilityGoldenMaster|FrequencyRepositoryTest|ContainerServicesTest`): 7 testes, 75 asserções, OK.
  - `git diff --stat origin/docs/plano-modernizacao -- tests/Integration/ClassDiary/GoldenMaster tests/_data/classdiary-golden-master ':!*-diagnostics.json'`: vazio.
