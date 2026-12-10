---
id: R4-CLASSDIARY-16
title: "SVC: extrair a lista de turmas do diário e corrigir o getclassrooms que deixa a tela em branco para quem não é professor"
release: R4
module: classdiary
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-CLASSDIARY-15]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas) e seção 8.6 (pacote SVC)"
write_scope:
  - app/src/ClassDiary/Domain/DiaryClassroomOption.php
  - app/src/ClassDiary/Domain/DiaryClassroomCard.php
  - app/src/ClassDiary/Application/ListDiaryClassroomsInput.php
  - app/src/ClassDiary/Application/ListDiaryClassroomsResult.php
  - app/src/ClassDiary/Application/ListDiaryClassroomsService.php
  - app/src/ClassDiary/Infrastructure/Yii/DiaryClassroomRepository.php
  - app/modules/classdiary/controllers/ClassesController.php
  - app/modules/classdiary/controllers/DefaultController.php
  - app/modules/classdiary/usecases/GetClassrooms.php
  - app/modules/classdiary/usecases/GetDisciplines.php
  - app/modules/classdiary/services/ClassesService.php
  - app/modules/classdiary/services/InstructorService.php
  - phpstan/baseline/classdiary.neon
  - tests/Unit/ClassDiary/**
  - tests/Integration/ClassDiary/Infrastructure/**
  - tests/Integration/ClassDiary/Characterization/**
  - tests/_data/classdiary-characterization/**
  - tests/e2e/specs/classdiary.spec.ts
  - tests/e2e/specs/__snapshots__/classdiary-index.png
read_only:
  - tests/Integration/ClassDiary/GoldenMaster/**
  - tests/Support/ClassDiary/**
  - tests/e2e/support/define-pages.ts
  - app/src/Shared/**
  - app/modules/classdiary/resources/index/**
  - app/modules/classdiary/views/default/index.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/classdiary/resources/**
acceptance:
  - "composer lint"
  - "composer analyse (app/src/ClassDiary no nível máximo, sem baseline; legado sem erro novo)"
  - "composer test:integration -- --filter DiaryHomeClassrooms: verde, com os dois perfis (professor e não professor) e o ramo do professor igual ao de antes"
  - "composer test:unit -- --filter ClassDiary: verde, com cobertura de pelo menos 80% do código novo"
  - "cd tests/e2e && npx playwright test classdiary --project=smoke: classdiary-index passa como teste normal (sem knownIssue e sem awaitsResponse)"
  - "git grep -n \"knownIssue\\|awaitsResponse\" -- tests/e2e/specs/classdiary.spec.ts   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-16 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-16: SVC: extrair a lista de turmas do diário e corrigir o getclassrooms que deixa a tela em branco para quem não é professor

## Contexto
Este card cobre as listas de turmas do módulo e fecha o **Achado de QA** do épico (R1-FRONT-01). Conferido em 2026-12-02:
- **A tela "Diário de Classe" (`classdiary/default/index`) fica em branco para quem não é professor.** `resources/index/_initialization.js` chama `POST classdiary/default/getclassrooms` no `document.ready`; o callback (`resources/index/functions.js` ≈L9–L38) faz `result["classrooms"].reduce(...)` (≈L12) e `result["minorSchoolingClassroom"].reduce(...)` (≈L24). Só `ClassesService::getClassroomsInstructor()` (`app/modules/classdiary/services/ClassesService.php` ≈L14–L61) devolve `{valid, classrooms, minorSchoolingClassroom}`. Para os demais perfis, `DefaultController::actionGetClassrooms` (`controllers/DefaultController.php` ≈L64–L71) chama `ClassesService::getClassrooms()` (≈L5–L12), que devolve a lista crua de `Classroom` (`findAll`), sem essas chaves: o `.reduce` roda em `undefined`, dá `pageerror` e a tela fica só com o título. O erro **acontece para todo não-professor, com ou sem turmas**.
- O ramo do professor: `getClassroomsInstructor($discipline)` junta `instructor_teaching_data`, `teaching_matrixes`, `curricular_matrix`, `edcenso_stage_vs_modality` (etapas que **não** estão entre 14 e 18 e com `unified_frequency = 0`, e a disciplina, se vier) e `getMinorSchoolingClassrooms()` (≈L63–L76: etapas 14 a 18 **ou** `unified_frequency = 1`). **Nenhuma das duas filtra por escola** (só por ano e usuário): registrado também no `R4-API-02`. Pergunta 7 do épico.
- Há **três cópias** da lista de turmas das páginas do gestor e do professor, que repetem a mesma consulta: `ClassesController::actionClassContents` (≈L85–L117), `actionValidateClassContents` (≈L119–L151) e `actionFrequency` (≈L633–L660). Professor: `Classroom` com `join instructor_teaching_data` e `instructor_identification.users_fk`, filtrada por escola e ano; demais perfis: todas as da escola e do ano da sessão. Constantes globais `define(...)` no topo do controller (≈L9–L22) montam o SQL.
- `DefaultController::actionIndex` (≈L51–L62) chama `GetDisciplines` (`InstructorService::getDisciplines`, `services/InstructorService.php`) e **engole qualquer `Throwable`** com um flash (≈L59–L61), renderizando nada.
- O E2E marca `classdiary-index` como `knownIssue` e usa `awaitsResponse: 'classdiary/default/getclassrooms'` (`tests/e2e/specs/classdiary.spec.ts` ≈L8–L18); o `awaitsResponse` existia só para o smoke do `knownIssue` não oscilar (#1334). O visual dessa página está pulado.
- **Proposta para o não-professor** (a pessoa que aprova confirma na pergunta 7): mesma forma do professor, sem o filtro de lecionação e **com** o filtro de escola: `classrooms` = turmas da escola e do ano da sessão fora das etapas 14 a 18 e com `unified_frequency = 0`, uma entrada por disciplina da matriz curricular da etapa (a mesma origem de `ClassesController::actionGetMonthsAndDisciplines` para quem não é professor, ≈L967), filtradas por `discipline` se vier; `minorSchoolingClassroom` = turmas da escola e do ano nas etapas 14 a 18 ou com `unified_frequency = 1`. O ramo do professor **não muda** (sem filtro de escola; ver o passo 7).
- Referências: `app/src/ClassDiary/` (já com a autorização por turma do R4-CLASSDIARY-02), `tests/Unit/Grades/CloseClassroomServiceTest.php`.

## Objetivo
Uma só implementação da lista de turmas do diário, com o mesmo formato de resposta para todos os perfis, as cinco actions magras, a tela `classdiary/default/index` renderizando para o superuser e o `knownIssue` removido do E2E.

## Passos
1. **Caracterize antes de mexer** (`tag-qa`, em `tests/Integration/ClassDiary/Characterization/DiaryHomeClassroomsTest.php` e `tests/_data/classdiary-characterization/diary-home-classrooms.json`, mesmo harness e dataset do R4-CLASSDIARY-06): o ramo do **professor** de `actionGetClassrooms` (com e sem `discipline`; turma de outra escola no mesmo ano, que **entra** hoje) e as listas das três páginas (professor e demais perfis). Para o não-professor, o teste do formato esperado fica `markTestIncomplete('Bug: getclassrooms devolve lista crua')` até o passo 5. Confirme que passa no código atual.
2. **Domain/Application:** `DiaryClassroomOption` (`final readonly`, propriedades `id`, `name` e `edcenso_stage_vs_modality_fk`, com os nomes das de `Classroom` para as views não mudarem) e `DiaryClassroomCard` (os campos do JSON de hoje: `id`, `stage_fk`, `instructor_name`, `edcenso_discipline_fk`, `discipline_name`, `stage_name`, `name`). `ListDiaryClassroomsService::handle(ListDiaryClassroomsInput, UserContext): ListDiaryClassroomsResult` com `Input::forHome(?string $discipline)` e `Input::forPage()`; o papel de professor vem de `UserContext::hasRole('instructor')`.
3. **Infrastructure:** `DiaryClassroomRepository` com as consultas **nomeadas** (as do `ClassesService`, as das três páginas), todas com bind, concretas, não-`final`, DTOs `readonly`. Troque os `define(...)` de SQL (≈L9–L22 do controller) pelo repositório e apague os que ficarem sem uso.
4. **Actions magras:** `actionGetClassrooms` mantém o `echo json_encode(..., JSON_OBJECT_AS_ARRAY)` (o JS faz `JSON.parse`); as três páginas chamam o service e passam os `DiaryClassroomOption` às views; `actionIndex` deixa de engolir o erro em silêncio (lança para o tratamento de erros normal; registre a mudança). Os usecases `GetClassrooms` e `GetDisciplines` viram fachadas.
5. **Corrija o não-professor** pela proposta acima: o resultado tem sempre `{valid: true, classrooms: [...], minorSchoolingClassroom: [...]}`. `ClassesService::getClassrooms()` (lista crua) sai ou vira fachada.
6. **E2E** (`tests/e2e/specs/classdiary.spec.ts`): remova o `knownIssue` **e** o `awaitsResponse` de `classdiary-index` (o `PageDef.awaitsResponse` de `define-pages.ts` continua existindo para outras páginas). Rode o smoke, e grave o snapshot-base de `classdiary-index` (uma pessoa aprova a imagem; com o seed do E2E, o superuser vê um cartão da turma "1º Ano A").
7. **Filtro por escola do professor:** **não mude** neste card. Se a pessoa decidir (pergunta 7) que o professor só vê turmas da escola da sessão, é uma mudança de uma linha no repositório, com o teste de caracterização do passo 1 atualizado num commit à parte.
8. **Testes** (`tag-write-tests`): unitários do service (os dois perfis; filtro por disciplina; sem turmas: listas vazias, **não** `undefined`) e de integração do repositório (turma de outra escola e de outro ano; professor com duas linhas de ensino na mesma turma).

## Fora de escopo
- Mudar o filtro por escola do professor (pergunta 7).
- Reaproveitar o `ClassroomQuery` do `R4-API-02` (card de outra frente, ainda não feito): registre no Handoff a diferença de critério para uma unificação posterior.
- JS e CSS de `index` (R4-CLASSDIARY-19), meses e dias (R4-CLASSDIARY-17).
- O seletor de disciplina que `views/default/index.php` não desenha (o JS procura `.js-select-disciplines`, que não existe na view; a página sempre pede com disciplina vazia).

## Critérios de aceite
- [x] `getclassrooms` responde `{valid, classrooms, minorSchoolingClassroom}` para **todos** os perfis; teste para professor e para não-professor.
- [x] O ramo do professor responde exatamente como antes (teste de caracterização verde).
- [x] `classdiary/default/index` renderiza para o superuser, sem `pageerror`; o `knownIssue` e o `awaitsResponse` saíram de `classdiary-index` e o snapshot-base foi gravado e aprovado.
- [x] As três páginas de turmas usam o mesmo service; nenhuma tem SQL nem os `define(...)` de SQL.
- [x] PHPStan nível máximo sem baseline em `app/src/ClassDiary`; cobertura do código novo de pelo menos 80%.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter DiaryHomeClassrooms   # esperado: verde
composer test:unit -- --filter ClassDiary                    # esperado: verde
git grep -n "knownIssue\|awaitsResponse" -- tests/e2e/specs/classdiary.spec.ts   # esperado: sem resultados
cd tests/e2e && npx playwright test classdiary --project=smoke   # esperado: classdiary-frequency e classdiary-index passam
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais (`teste_superuser`) e a aprovação; o snapshot só é gravado com decisão de uma pessoa (`npm run update-snapshots`, na imagem oficial).

## Handoff
- **Branch:** `task/R4-CLASSDIARY-16` (base `docs/plano-modernizacao`)
- **O que foi feito:**
  - **Caracterização prévia (passo 1):** criados `tests/Integration/ClassDiary/Characterization/DiaryHomeClassroomsTest.php` e `tests/_data/classdiary-characterization/diary-home-classrooms.json` caracterizando o ramo do professor (com/sem disciplina e incluindo turma de outra escola no mesmo ano) e as três páginas de turmas antes do refactor.
  - **Domain (`app/src/ClassDiary/Domain/`):** `DiaryClassroomOption` (`id`, `name`, `edcenso_stage_vs_modality_fk`) e `DiaryClassroomCard` (`toMajorArray` e `toMinorArray`), ambos `final readonly`.
  - **Application (`app/src/ClassDiary/Application/`):** `ListDiaryClassroomsInput` (`forHome` / `forPage`), `ListDiaryClassroomsResult` (`toHomeArray`) e `ListDiaryClassroomsService` (`handle` + `listInstructorDisciplines`).
  - **Infrastructure (`app/src/ClassDiary/Infrastructure/Yii/`):** `DiaryClassroomRepository` com consultas nomeadas parametrizadas (`findPageClassroomsForInstructor`, `findPageClassroomsForNonInstructor`, `findHomeMajorClassroomsForInstructor`, `findHomeMinorClassroomsForInstructor`, `findHomeMajorClassroomsForNonInstructor`, `findHomeMinorClassroomsForNonInstructor`, `findInstructorDisciplines`).
  - **Actions magras e fachadas:**
    - `ClassesController::actionClassContents`, `actionValidateClassContents` e `actionFrequency` unificadas sobre `ListDiaryClassroomsService`; removidos 13 `define(...)` de SQL sem uso (restou apenas `YEAR`, ainda usado em `actionGetMonthsAndDisciplines`/`actionGetDisciplines` até o `R4-CLASSDIARY-17`).
    - `DefaultController::actionIndex` deixou de engolir `\Throwable` em silêncio (mudança intencional do passo 4: erros agora sobem ao tratamento padrão do Yii).
    - `DefaultController::actionGetClassrooms` agora responde `{valid: true, classrooms: [...], minorSchoolingClassroom: [...]}` para **todos** os perfis, corrigindo o erro de `.reduce` em `undefined` que deixava `classdiary/default/index` em branco para não-professores.
    - Usecases `GetClassrooms`, `GetDisciplines`, `ClassesService` e `InstructorService` convertidos em fachadas.
  - **E2E:** removidos `knownIssue` e `awaitsResponse` de `classdiary-index` em `tests/e2e/specs/classdiary.spec.ts`.
- **Diferenças de critério registradas (fora de escopo):**
  - **Filtro por escola do professor (pergunta 7):** o ramo do professor em `actionGetClassrooms` foi preservado **sem filtro de escola** (turmas de outra escola no mesmo ano onde leciona continuam entrando, provado por `DiaryHomeClassroomsTest`), enquanto o ramo não-professor filtra por escola e ano da sessão (`c.school_inep_fk` + `c.school_year`) e junta `curricular_matrix` para etapa maior.
  - **Relação com `R4-API-02` (`ClassroomQuery`):** `ClassroomQuery` lista turmas com paginação/escopo de API por escola, enquanto `DiaryClassroomRepository` entrega cartões por disciplina/etapa (`unified_frequency`) e opções com `edcenso_stage_vs_modality_fk` para o legado; unificação futura pode compartilhar o critério de escola/ano quando a pergunta 7 for decidida.
- **Verificações executadas:**
  - `php-cs-fixer` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php` `--dry-run`): OK (0 diffs).
  - PHPStan `app/src/ClassDiary` (nível máximo, sem baseline): OK.
  - Unitários (`--filter ClassDiary`): 99 testes, 354 asserções, 1 `Incomplete` (`Bug: hasNewClassContent`); cobertura de todo código novo do card: **100%** (`DiaryClassroomOption`, `DiaryClassroomCard`, `ListDiaryClassroomsInput`, `ListDiaryClassroomsResult`, `ListDiaryClassroomsService`).
  - Integração (`DiaryHomeClassroomsTest`, `DiaryClassroomRepositoryTest`, `ContainerServicesTest`): 5 testes, 52 asserções, OK.
  - `git grep -n "knownIssue\|awaitsResponse" -- tests/e2e/specs/classdiary.spec.ts`: sem resultados.
  - **E2E Playwright (stack descartável `tag-e2e-16` + imagem oficial `mcr.microsoft.com/playwright:v1.65.1-noble`):** `classdiary-index @smoke` PASS (0 erros JS/HTTP), snapshot-base `tests/e2e/specs/__snapshots__/classdiary-index.png` gravado (exibindo cartão "1º Ano A" para `teste_superuser`), 2 rodadas consecutivas de `classdiary-index @visual` PASS, aprovado pelo usuário em 2026-12-10; stack descartável encerrada sem tocar nos containers de desenvolvimento.
