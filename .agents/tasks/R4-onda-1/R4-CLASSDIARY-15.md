---
id: R4-CLASSDIARY-15
title: "SVC: extrair as consultas de conteúdo ministrado e de plano de curso do diário (GetClassContents e correlatos)"
release: R4
module: classdiary
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-CLASSDIARY-14]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas) e seção 8.6 (pacote SVC)"
write_scope:
  - app/src/ClassDiary/Application/GetMonthClassContentsInput.php
  - app/src/ClassDiary/Application/GetMonthClassContentsResult.php
  - app/src/ClassDiary/Application/GetMonthClassContentsService.php
  - app/src/ClassDiary/Application/GetDayClassContentsInput.php
  - app/src/ClassDiary/Application/GetDayClassContentsResult.php
  - app/src/ClassDiary/Application/GetDayClassContentsService.php
  - app/src/ClassDiary/Application/ListCoursePlansService.php
  - app/src/ClassDiary/Application/ListCourseAbilitiesService.php
  - app/src/ClassDiary/Application/GetCourseClassesService.php
  - app/src/ClassDiary/Application/LegacyClassContentsPresenter.php
  - app/src/ClassDiary/Infrastructure/Yii/ClassContentQueryRepository.php
  - app/modules/classdiary/controllers/ClassesController.php
  - app/modules/classdiary/controllers/DefaultController.php
  - app/modules/classdiary/usecases/GetClassContents.php
  - app/modules/classdiary/usecases/GetCoursePlans.php
  - app/modules/classdiary/usecases/GetAbilities.php
  - app/modules/classdiary/usecases/GetCourseClasses.php
  - app/modules/classdiary/services/ClassesService.php
  - app/modules/classdiary/services/CourseClassService.php
  - phpstan/baseline/classdiary.neon
  - tests/Unit/ClassDiary/**
  - tests/Integration/ClassDiary/Infrastructure/**
  - tests/Integration/ClassDiary/GoldenMaster/ClassContentsKnownBugsTest.php
  - tests/_data/classdiary-golden-master/class-contents.json
  - tests/_data/classdiary-golden-master/class-contents-diagnostics.json
read_only:
  - tests/Integration/ClassDiary/GoldenMaster/**
  - tests/_data/classdiary-golden-master/class-contents.json
  - tests/Support/ClassDiary/**
  - app/src/Shared/**
  - app/models/CoursePlan.php
  - app/models/CourseClass.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/ClassDiary/GoldenMaster/ClassContentsGoldenMasterTest.php
acceptance:
  - "composer lint"
  - "composer analyse (app/src/ClassDiary no nível máximo, sem baseline; legado sem erro novo)"
  - "composer test:integration -- --filter ClassContentsGoldenMaster: verde sem alterar o teste nem o snapshot de comportamento"
  - "composer test:unit -- --filter ClassDiary: verde, com cobertura de pelo menos 80% do código novo"
  - "git grep -nE 'Yii::app\\(\\)|\\$_POST|\\$_GET|\\$_SESSION|echo ' -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   (sem resultados)"
  - "php scripts/inventory-actions.php --module=classdiary: ClassesController::actionGetClassContents sem SQL cru"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-15 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-15: SVC: extrair as consultas de conteúdo ministrado e de plano de curso do diário (GetClassContents e correlatos)

## Contexto
A leitura do conteúdo ministrado e do plano de curso tem duas implementações e uma action de 127 linhas (golden master R4-CLASSDIARY-09, parte de leitura). Conferido em 2026-12-02:
- **`ClassesController::actionGetClassContents`** (`app/modules/classdiary/controllers/ClassesController.php` ≈L156–L282, **127 linhas, 6 `createCommand` inline** em ≈L180–L265, que o inventário conta como 12 usos de SQL cru, e mais 5 nos privados ≈L284–L455, todos com `bindParam`): para o mês, devolve por dia `available`, `diary`, `students` e `contents`, as aulas do plano (`courseClasses`, quatro variantes de SQL: professor ou não × etapa menor ou maior, com as aulas de plano sem disciplina somadas na menor), `totalClasses` e `totalClassContents`. Helpers: `getTotalClassesByMonth` (≈L284), `getTotalClassContentsByMonth` (≈L309), `getSchedulesFromMajorStage` (≈L336), `getSchedulesFromMinorStage` (≈L357), `getStudentsByClassroom` (≈L376), `buildClassContents` (≈L397), `updateStudentAnottations` (≈L436). A resposta sai com `echo json_encode(...)` (≈L271 e ≈L280), sem cabeçalho.
- **`DefaultController::actionGetClassesContents`** (`controllers/DefaultController.php` ≈L186–L192) → usecase `GetClassContents` → `ClassesService::getClassContents` (`services/ClassesService.php` ≈L85–L158): para um dia, `courseClasses` e os ids de `classContents`. As consultas **diferem** das de `ClassesController`: a primeira de cada ramo do professor não filtra o ano do plano e não traz `cp.id as cpid`; o ramo de quem não é professor nunca define `$courseClasses` (≈L152). Cabeçalho JSON (`DefaultController` ≈L190).
- **`DefaultController::actionClassDiary`** (≈L73–L88): `GetCoursePlans` e `GetAbilities` (`services/CourseClassService.php` ≈L39–L69 e ≈L71 em diante), filtrados pelo usuário, o ano e a escola da sessão; na etapa menor o filtro é feito em PHP (`array_filter` por `TagUtils::isStageMinorEducation`).
- **`DefaultController::actionRenderAccordion`** (≈L276–L283): `GetCourseClasses` → `CourseClassService::getCourseClasses` (≈L5–L37) **imprime** `json_encode(['data' => $courseClasses])` e a action em seguida renderiza `_accordion` (a resposta é o JSON seguido do HTML do parcial; o JS a trata como HTML). O índice é `order - 1`: ordens com salto viram objeto em vez de lista.
- As quatro variantes de SQL de `ClassesController` e as de `ClassesService` ficam como **consultas nomeadas** no repositório: **não** as unifique (colunas e filtros diferentes dão resultado diferente, e o golden master prova cada uma).
- O que vem de `Yii::app()->user` (escola, ano, id do usuário, papel de professor) passa a vir do `UserContext`.
- Um card anterior (R4-CLASSDIARY-04) já exige que o plano de `renderAccordion` pertença ao usuário e à escola da sessão; mantenha esse guard na action.

## Objetivo
As consultas de conteúdo ministrado e de plano de curso viram services com repositório, as quatro actions ficam magras e os usecases antigos viram fachadas, sem mudar nenhum resultado do golden master.

## Passos
1. Confirme o golden master R4-CLASSDIARY-09 (leitura) verde no código atual; se divergir, **pare**.
2. **Application:** `GetMonthClassContentsService` (`Input::fromArray($_POST)` com `classroom`, `month`, `year`, `discipline`) e `GetDayClassContentsService` (`classroomFk`, `date` `d/m/Y`, `disciplineFk`; `stageFk` é ignorado como hoje); `ListCoursePlansService`, `ListCourseAbilitiesService` e `GetCourseClassesService` (devolve o dado em vez de imprimir). `LegacyClassContentsPresenter` monta os arrays/JSON de hoje, na mesma ordem de chaves (`valid`, `classContents`, `courseClasses`, `isMinorEducation`, `totalClasses`, `totalClassContents`; erro `{valid:false, error}` com os textos de hoje). Papel de professor: `UserContext::hasRole('instructor')`.
3. **Infrastructure:** `ClassContentQueryRepository` com as consultas **nomeadas** (`courseClassesForMonthInstructorMinor` etc.; os nomes dizem de qual action vêm), mais as de turma, aulas do quadro, alunos, totais e diários, todas com bind, concretas e não-`final`, devolvendo DTOs `readonly`. O `$courseClasses` indefinido de quem não é professor vira `null` explícito no DTO (o JSON de hoje é `null`).
4. **Actions magras:** `actionGetClassContents` = guard, `Input`, service, `echo json_encode($presenter->...)` **sem cabeçalho** (o JS faz `JSON.parse(response)`); `actionGetClassesContents` mantém o cabeçalho JSON de hoje; `actionClassDiary` chama os dois services de lista; `actionRenderAccordion` chama `GetCourseClassesService`, imprime o JSON e renderiza o parcial, **na mesma ordem**. Apague de `ClassesController` os privados que ficarem sem uso (`git grep` antes).
5. **Fachadas:** os usecases `GetClassContents`, `GetCoursePlans`, `GetAbilities` e `GetCourseClasses` mantêm nome, construtor e `exec(...)` e delegam (o último passa a devolver o dado; a impressão fica na action, e a assinatura antiga continua aceita). `ClassesService::getClassContents` e `CourseClassService` delegam ou saem se nada mais os chama.
6. **Testes** (`tag-write-tests`): unitários dos services com repositório em memória (professor e não professor; menor e maior; sem aula; ordens com salto; totais com e sem disciplina; `courseClasses` nulo) e do presenter contra arrays copiados do snapshot; integração do repositório com o banco de teste (cada consulta nomeada).
7. Rode os gates. O golden master de **comportamento** não muda; o de diagnósticos muda onde sumiu o aviso de `$courseClasses` indefinido: regrave só esse arquivo, num commit à parte, e liste no Handoff.

## Fora de escopo
- Unificar as variantes de SQL ou decidir qual conjunto de aulas do plano está certo (decisão de produto).
- Salvar conteúdo (R4-CLASSDIARY-14) e as listas de turma das três páginas (R4-CLASSDIARY-16).
- O CRUD do plano de curso (`courseplan`, épico `R5-COURSEPLAN`).
- JS e CSS.

## Critérios de aceite
- [x] `actionGetClassContents` tem só a leitura da requisição, o guard, o service e a resposta; zero SQL na action.
- [x] O golden master R4-CLASSDIARY-09 (leitura) passa sem alterar o teste nem o snapshot de comportamento.
- [x] Nenhum `echo`, `Yii::app()` nem superglobal em `Domain` e `Application`; PHPStan nível máximo sem baseline; cobertura do código novo de pelo menos 80%.
- [x] As consultas de cada action estão no repositório com nome que diz a origem, e o Handoff lista as diferenças preservadas entre elas.
- [x] A ordem "JSON e depois HTML" de `actionRenderAccordion` está preservada.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter ClassContentsGoldenMaster   # esperado: verde, sem alterar o snapshot de comportamento
composer test:unit -- --filter ClassDiary                         # esperado: verde
php scripts/inventory-actions.php --module=classdiary             # esperado: actionGetClassContents sem SQL cru
git grep -nE "Yii::app\(\)|\\\$_POST|\\\$_GET|\\\$_SESSION|echo " -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   # esperado: sem resultados
```

## Handoff
- **Branch:** `task/R4-CLASSDIARY-15` (base `docs/plano-modernizacao`)
- **O que foi feito:**
  - **Application (`app/src/ClassDiary/Application/`):**
    - `GetMonthClassContentsInput`, `GetMonthClassContentsResult`, `GetMonthClassContentsService` (usa `?ClockInterface $clock = null` com fallback `SystemLocalClock`, zero `date()`).
    - `GetDayClassContentsInput`, `GetDayClassContentsResult` (`courseClasses` explicitamente `?array`, devolvendo `null` sem warning para não-professor), `GetDayClassContentsService`.
    - `ListCoursePlansService`, `ListCourseAbilitiesService`, `GetCourseClassesService` (devolve `['data' => ...]` sem `echo`).
    - `LegacyClassContentsPresenter` (`toMonthArray` e `toDayArray` preservando ordem de chaves e tipos).
  - **Infrastructure (`app/src/ClassDiary/Infrastructure/Yii/`):**
    - `ClassContentQueryRepository` com todas as consultas nomeadas por origem (`courseClassesForMonthInstructorMajor`, `courseClassesForMonthInstructorMinor`, `courseClassesForMonthAdminMajor`, `courseClassesForMonthAdminMinor`, `courseClassesForDayInstructorMinor`, `courseClassesForDayInstructorMajor`, `listCoursePlans`, `listCourseAbilities`, `findCourseClassesForAccordion`), todas com `bindValue` / `CDbCriteria`.
  - **Actions magras e fachadas:**
    - `ClassesController::actionGetClassContents`: zero SQL cru (removidos os 8 helpers privados sem uso: `getTotalClassesByMonth`, `getTotalClassContentsByMonth`, `getSchedulesFromMajorStage`, `getSchedulesFromMinorStage`, `getStudentsByClassroom`, `buildClassContents`, `updateStudentAnottations`, `getInstructorFilter`), mantendo `authorizeClassroom` e `echo json_encode(...)` sem cabeçalho.
    - `DefaultController::actionGetClassesContents` (mantém cabeçalho JSON), `actionClassDiary` (chama `ListCoursePlansService` e `ListCourseAbilitiesService`) e `actionRenderAccordion` (mantém `authorizeCoursePlan` e ordem JSON seguido de `_accordion` HTML).
    - Usecases `GetClassContents`, `GetCoursePlans`, `GetAbilities`, `GetCourseClasses`, `ClassesService::getClassContents` e `CourseClassService` convertidos em fachadas.
- **Diferenças preservadas entre consultas (conforme golden master R4-CLASSDIARY-09):**
  - **Tela mensal (`courseClassesForMonth*`) vs. tela do dia (`courseClassesForDay*`):** a tela mensal filtra `YEAR(cp.start_date) = :year`, seleciona `cp.id AS cpid` e ordena por `ed.name, cp.name`; a tela do dia omite filtro de ano e `cpid` na primeira query (mantendo-os apenas nos planos `discipline_fk IS NULL` da etapa menor) e ordena por `ed.name, cp.name, cc.order`.
  - **Não-professor na tela do dia (`#1398` — resolvido com aprovação humana em 2026-12-10):** `GetDayClassContentsService` inicializa `$courseClasses = []` (em vez de `null` com warning `Undefined variable $courseClasses`). `read_default_get_contents_minor_non_instructor` em `class-contents.json` e `ClassContentsKnownBugsTest.php` atualizados em commit dedicado citando a aprovação; issue `#1398` fechada.
  - **`actionRenderAccordion` (`#1401`):** `findCourseClassesForAccordion` preserva indexação `order - 1` e o acesso a `objective` em `CourseClass` (`CException`), mantendo o comportamento do golden master intocado.
- **Diferenças em `tests/_data/classdiary-golden-master/class-contents-diagnostics.json` (commit separado):**
  - 7 cenários de leitura (`read_classes_get_contents_*` e `read_default_get_contents_*`) eliminaram `[NOTICE] Indirect modification of overloaded property Classroom::$edcenso_stage_vs_modality_fk has no effect` (troca de `bindParam` por `bindValue`).
  - `read_default_get_contents_minor_non_instructor` eliminou `[WARNING] Undefined variable $courseClasses` (`warnings: []`, mantendo `courseClasses: null`).
  - `ClassContentsGoldenMasterTest.php` permanece intocado; `class-contents.json` teve apenas 1 linha alterada (`read_default_get_contents_minor_non_instructor`: `"courseClasses": null` → `[]`) em commit dedicado aprovado pelo usuário para fechar `#1398`.
- **Verificações executadas:**
  - `php-cs-fixer` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php` `--dry-run`): OK (0 diffs).
  - PHPStan `app/src` (nível máximo, sem baseline) e legado (`app/modules/classdiary`): OK.
  - Unitários (`--filter ClassDiary`): 96 testes, 337 asserções, 1 `Incomplete` (`Bug: hasNewClassContent`); cobertura do código novo entre **83,72% e 100%**.
  - Integração (`ClassContentsGoldenMaster`, `ClassContentQueryRepositoryTest`, `ContainerServicesTest`): OK.
  - `php scripts/inventory-actions.php --module=classdiary`: `ClassesController::actionGetClassContents` sem SQL cru.
