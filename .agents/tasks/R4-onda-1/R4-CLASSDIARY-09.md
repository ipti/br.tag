---
id: R4-CLASSDIARY-09
title: "GM: golden master do conteúdo ministrado (consultar e salvar, nas duas telas) e do plano de curso do diário"
release: R4
module: classdiary
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-CLASSDIARY-06]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar regra crítica) e seção 8.6 (pacote GM)"
write_scope:
  - tests/Support/ClassDiary/ContentDataset.php
  - tests/Integration/ClassDiary/GoldenMaster/ClassContentsGoldenMasterTest.php
  - tests/Integration/ClassDiary/GoldenMaster/ClassContentsKnownBugsTest.php
  - tests/_data/classdiary-golden-master/class-contents.json
  - tests/_data/classdiary-golden-master/class-contents-diagnostics.json
read_only:
  - app/modules/classdiary/**
  - app/src/ClassDiary/**
  - app/models/**
  - tests/Support/ClassDiary/ClassDiaryWebHarness.php
  - tests/Support/ClassDiary/LegacyClassDiaryRunner.php
  - tests/Support/ClassDiary/CapturedAction.php
  - tests/Support/ClassDiary/ClassDiaryDatasetBuilder.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/classdiary/**
  - app/src/**
acceptance:
  - "composer test:integration -- --filter ClassContentsGoldenMaster: verde no código atual, duas vezes seguidas, sem alterar o snapshot (git status --short tests/_data)"
  - "composer test:integration -- --filter ClassContentsKnownBugs: os testes de comportamento esperado ficam incompletos"
  - "composer lint"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-09 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-09: GM: golden master do conteúdo ministrado (consultar e salvar, nas duas telas) e do plano de curso do diário

## Contexto
O conteúdo ministrado liga cada aula do quadro de horário (`schedule`) a aulas do plano de curso (`class_contents` → `course_class`), com o diário geral do dia (`schedule.diary`) e o diário por aluno (`class_diaries`). Há **duas telas** que gravam e leem isso com formatos de dados diferentes. Conferido em 2026-12-02:
- **Tela do gestor, coordenador e professor** (`classes/classContents` e `classes/validateClassContents`, JS `legacy/classes/class-contents/_initialization.js`):
  - **`ClassesController::actionGetClassContents`** (`app/modules/classdiary/controllers/ClassesController.php` ≈L156–L282, 127 linhas e 6 consultas SQL cruas com `bindParam`): lê `classroom`, `month`, `year`, `discipline` de `getPost`; devolve por dia `available`, `diary`, `students` (id, nome, diário) e `contents` (ids das aulas do plano), mais as aulas do plano de curso (`courseClasses`), `isMinorEducation`, `totalClasses` e `totalClassContents` (≈L271–L278). Para **professor** (`TagUtils::isInstructor()`, ≈L178) as aulas do plano só vêm dos planos dele (`cp.users_fk`); para os demais, de qualquer plano da escola. Etapa menor soma planos sem disciplina (`discipline_fk IS NULL`, ≈L209–L221). Sem aula no mês: `{valid: false, error}` (≈L280).
  - **`ClassesController::actionSaveClassContents`** (≈L460–L490): recebe `classContents` (lista de `{day, diary, contents[], students[{id, diary}]}`), `classroom`, `month`, `year`, `discipline` de `$_POST`. Por dia: grava `schedule.diary` (`''` vira `NULL`), grava ou apaga o diário de cada aluno (`saveClassDiary`, ≈L610–L624: `diary != ''` cria ou atualiza, senão apaga), **apaga as aulas do dia dos planos do usuário logado** (`deleteAll('id IN (...)')`, ≈L571–L581) e insere as que ainda não existem (≈L583–L594, a conferência de "já existe" não olha o dono do plano). Fecha com `Log::saveBatchAction('class', ...)` (≈L483–L489), que decide C, U ou D pela contagem antes e depois.
- **Tela do professor** (`default/classDiary`, JS `resources/classDiary/functions.js`):
  - **`DefaultController::actionGetClassesContents`** (`controllers/DefaultController.php` ≈L186–L192, usecase `GetClassContents` → `ClassesService::getClassContents`, `services/ClassesService.php` ≈L85–L158): recebe `classroomFk`, `stageFk`, `date` (`d/m/Y`), `disciplineFk`. **`$courseClasses` só é definido dentro do ramo do professor** (≈L101–L143) e é lido fora dele (≈L152): para quem não é professor sai um aviso `Undefined variable` e `courseClasses` nulo (o PHPStan legado já registra: `phpstan/baseline/classdiary.neon`, "Variable $courseClasses might not be defined").
  - **`DefaultController::actionSaveClassContents`** (≈L194–L230): lê `getPost` de `stageFk`, `date`, `disciplineFk`, `classroomFk`, `classContent`, `hasNewClassContent`, `content`, `methodology`, `coursePlanId`, `abilities`. Se `hasNewClassContent` é verdadeiro, cria uma aula no plano (`SaveNewClassContent` → `ClassesService::saveNewClassContent`, ≈L215–L242: próxima ordem = `MAX(order)+1`, grava as habilidades) e acrescenta o id novo à lista; depois chama `SaveClassContents` → `ClassesService::saveClassContents` (≈L169–L213: apaga as aulas do professor no dia e insere **todas** as da lista, sem conferir duplicata) e registra o lote no log (≈L216–L229).
  - **Atenção:** o JS manda `hasNewClassContent` como booleano; o jQuery serializa `false` como a **string `"false"`**, que no PHP é verdadeira. Toda gravação normal passa por `saveNewClassContent` com campos vazios (a validação do `CourseClass` exige `order`, `content` e `course_plan_fk`, então o `save()` falha em silêncio) e depois itera `foreach ($abilities)` com `null` (aviso). Caracterize com `"false"`, `"true"` e a chave ausente.
  - **`DefaultController::actionClassDiary`** (≈L73–L88) e **`actionRenderAccordion`** (≈L276–L283): `GetCoursePlans` e `GetAbilities` (`services/CourseClassService.php` ≈L39 e ≈L71) e `GetCourseClasses` (`≈L5–L37`, que **imprime** `json_encode(['data' => ...])` com índice `order - 1`: com ordens não consecutivas o JSON vira objeto em vez de lista).
- Reuse a base do R4-CLASSDIARY-06 (harness, runner, builder); aqui entra o dataset de planos de curso e conteúdo.
- Datas determinísticas: use 2020 (passado) e 2099 (futuro); nada de "hoje".

## Objetivo
Um golden master grava o que as duas telas de conteúdo ministrado leem e gravam hoje (inclusive o `"false"` do `hasNewClassContent` e as variáveis indefinidas), e passa no código atual.

## Passos
1. `ContentDataset` (em `tests/Support/ClassDiary/`): dois professores (`users` + `instructor_identification` + `instructor_teaching_data`), planos de curso (`course_plan`) de cada um (com `school_inep_fk`, `modality_fk` = etapa da turma, `discipline_fk`, `start_date` de 2020) e um plano da etapa menor **sem disciplina**; aulas do plano (`course_class`, ordens 1, 2, 3 e uma com salto 1, 3); habilidades (`course_class_abilities`); conteúdos já gravados (`class_contents`) de cada professor no mesmo dia; diários por aluno e `schedule.diary` preenchidos.
2. **Leitura** (`class-contents.json` grava entrada, saída e desfecho; `class-contents-diagnostics.json` grava os avisos do PHP e a classe da exceção interna, com a separação e a normalização de desfecho do R4-CLASSDIARY-06):
   - `ClassesController::actionGetClassContents`: menor e maior; professor e não professor; mês sem aula; com e sem `discipline` (soma de `totalClasses` e `totalClassContents`); datas de 2020 e 2099 (`available`); turma de outra escola (403 do guard);
   - `DefaultController::actionGetClassesContents` (e `GetClassContents::exec`): menor e maior, professor e não professor (aviso e `courseClasses` nulo), data sem aula;
   - `GetCoursePlans::exec` e `GetAbilities::exec` para menor e maior; `actionRenderAccordion` com plano de ordens consecutivas e com salto (lista × objeto no JSON).
3. **Escrita**, para cada cenário o que ficou em `class_contents`, `class_diaries`, `schedule.diary`, `course_class` e `course_class_has_class_ability` (chave natural, sem ids) e as linhas novas de `log`:
   - `ClassesController::actionSaveClassContents`: menor e maior; dia com aulas, com diário geral e com diário de dois alunos (um cria, um atualiza, um apaga com `''`); dia **sem** `contents` (aviso); dia que não existe no quadro de horário (ignorado); o professor B salva e as aulas do professor A no mesmo dia **permanecem**; o professor A salva e só as dele são substituídas; log C (antes zero), U e D (depois zero);
   - `DefaultController::actionSaveClassContents`: `hasNewClassContent` = `"false"`, `"true"` e ausente; com aula nova válida (plano, conteúdo, metodologia e duas habilidades: nova `course_class` com a próxima ordem) e inválida (campos vazios); `classContent` nulo (aviso) e com a lista; menor e maior; data em formato inválido (erro); log.
4. Bugs conhecidos (`ClassContentsKnownBugsTest`, `markTestIncomplete('Bug: ...')`, com issue sugerida): (a) `hasNewClassContent = "false"` aciona o salvar de aula nova; (b) `$courseClasses` indefinido para quem não é professor; (c) as duas telas gravam o mesmo dado com regras diferentes (a de `ClassesController` não duplica, a de `ClassesService` insere tudo); (d) o diário geral do dia é gravado por `Classes` e **não** por `Default`; (e) `GetCourseClasses` imprime em vez de devolver (índice esparso vira objeto); (f) `ClassContents` apagado só pelo dono do plano, mas a conferência de duplicata olha todos.
5. Grave o snapshot **uma vez** com `GM_UPDATE=1` e aprovação humana; rode duas vezes sem a variável e confirme que não muda.

## Fora de escopo
- Alterar produção ou decidir qual tela "vence" (o R4-CLASSDIARY-14 unifica o núcleo comum e preserva as diferenças, com nome).
- O CRUD do plano de curso (`courseplan`, épico R5-COURSEPLAN).
- Frequência, justificativa e bloqueio (R4-CLASSDIARY-06 a 10).

## Critérios de aceite
- [ ] Os dois snapshots (comportamento e diagnósticos) passam no código atual, duas vezes seguidas, sem mudar.
- [ ] As duas telas estão cobertas na leitura e na escrita, para professor e não professor, etapa menor e maior, com o `"false"` do `hasNewClassContent`.
- [ ] O professor B não apaga as aulas do professor A (e vice-versa), provado pelo snapshot.
- [ ] Os seis bugs do passo 4 têm teste incompleto e issue sugerida.
- [ ] Nenhum arquivo de produção mudou; nenhum dado real; nenhuma dependência do relógio.

## Como verificar
```bash
composer lint
composer test:integration -- --filter ClassContentsGoldenMaster   # esperado: verde, duas vezes
git status --short tests/_data                                    # esperado: limpo depois das duas execuções
composer test:integration -- --filter ClassContentsKnownBugs      # esperado: incompletos
git diff --stat origin/docs/plano-modernizacao -- app themes       # esperado: vazio
```

## Handoff

### Feito
- **Dataset complementar (`tests/Support/ClassDiary/ContentDataset.php`):**
  - Compõe `ClassDiaryDatasetBuilder` (R4-CLASSDIARY-06) sem alterá-lo, acrescentando segundo professor (`Teacher B` com `users`, `instructor_identification` e `instructor_teaching_data`), 6 planos de curso (Teacher A e Teacher B, etapa menor com e sem disciplina, etapa maior, e plano com salto de ordem `1, 3`), 13 `course_class`, 4 habilidades (`course_class_abilities`), `class_contents` de ambos os professores no mesmo dia (`10/03/2020`), `schedule.diary` e `class_diaries` iniciais, e aulas futuras (`20/03/2099`, `available = false`) sem colisão com `10/03/2020`.
- **Golden master (`tests/Integration/ClassDiary/GoldenMaster/ClassContentsGoldenMasterTest.php`):**
  - **32 cenários** isolados por `SAVEPOINT` (18 de leitura + 14 de escrita):
    - **Leitura:** `ClassesController::actionGetClassContents` (8 cenários: menor/maior, admin/instructor, sem disciplina, mês vazio, futuro 2099, outra escola `403`), `DefaultController::actionGetClassesContents` (4 cenários: menor/maior, professor/não professor com `$courseClasses` indefinido, data vazia), `GetCoursePlans::exec` (2), `GetAbilities::exec` (2) e `DefaultController::actionRenderAccordion` (2: plano consecutivo e plano com salto — ambos hoje lançam `CException` porque `CourseClass` não tem coluna `objective` no schema).
    - **Escrita:** `ClassesController::actionSaveClassContents` (7 cenários: menor CRUD completo de diários, maior mês novo log `C`, limpeza total log `D`, dia sem chave `contents`, dia inexistente, Teacher B preserva aulas de Teacher A, Teacher A substitui só as próprias) e `DefaultController::actionSaveClassContents` (7 cenários: `hasNewClassContent = "false"` com plano vazio `400` e com plano válido entrando em `SaveNewClassContent`, `hasNewClassContent = "true"` válido com nova `course_class` e 2 habilidades, ausente menor/maior, `classContent = null` e data inválida `Error`).
  - Snapshots separados em `tests/_data/classdiary-golden-master/class-contents.json` (comportamento com chaves naturais e tokens simbólicos sem IDs gerados) e `tests/_data/classdiary-golden-master/class-contents-diagnostics.json` (avisos PHP e exceções).
- **Bugs conhecidos (`tests/Integration/ClassDiary/GoldenMaster/ClassContentsKnownBugsTest.php`):**
  - 6 pares de testes (caracterização verde + comportamento esperado com `markTestIncomplete`).

### Como rodar
```bash
composer run test:integration -- --filter ClassContentsGoldenMaster
composer run test:integration -- --filter ClassContentsKnownBugs
```
*(Regravação de snapshots exige `GM_UPDATE=1` e aprovação humana explícita no card.)*

### Gates
| Comando / Verificação | Resultado |
|---|---|
| `php-cs-fixer --config=.php-cs-fixer.src.php` (3 arquivos PHP novos) | PASS (`0` diffs) |
| `phpstan/run-src.sh` | PASS (`[OK] No errors`) |
| `ClassContentsGoldenMaster` (execução 1, sem `GM_UPDATE`) | PASS (`2 tests, 6 assertions`) |
| `ClassContentsGoldenMaster` (execução 2, sem `GM_UPDATE`) | PASS (`2 tests, 6 assertions`, snapshots inalterados) |
| `ClassContentsKnownBugs` | PASS (`12 tests, 8 assertions, 6 incomplete`) |
| `git diff --stat origin/docs/plano-modernizacao -- app themes` | PASS (vazio: nenhum arquivo de produção alterado) |

### Issues abertas (6 bugs conhecidos — decisão de produto)
1. **#1397** (https://github.com/ipti/br.tag/issues/1397) — **`hasNewClassContent = "false"` é truthy no PHP e aciona `SaveNewClassContent`:** o jQuery serializa `false` como string `"false"`, disparando a criação de aula nova (com `authorizeCoursePlan` retornando `400` se plano vazio ou iterando `$abilities === null` se plano válido). *Esperado:* interpretar `"false"`/`"0"` como falso.
2. **#1398** (https://github.com/ipti/br.tag/issues/1398) — **`$courseClasses` indefinido para não professor em `ClassesService::getClassContents`:** só é atribuído dentro de `if (checkAccess('instructor'))`, emitindo `[WARNING] Undefined variable $courseClasses` e devolvendo `null`. *Esperado:* inicializar como `[]` ou definir regra explícita para não professores.
3. **#1399** (https://github.com/ipti/br.tag/issues/1399) — **Divergência de deduplicação em `class_contents`:** `ClassesController::saveSchedule` evita duplicatas, mas `ClassesService::saveClassContents` insere toda a lista sem checar duplicidade. *Esperado:* deduplicação consistente.
4. **#1400** (https://github.com/ipti/br.tag/issues/1400) — **Diário geral (`schedule.diary`) ignorado por `DefaultController::actionSaveClassContents`:** gravado apenas por `ClassesController`. *Esperado:* alinhar contrato entre as duas telas.
5. **#1401** (https://github.com/ipti/br.tag/issues/1401) — **`CourseClassService::getCourseClasses` imprime direto (`echo json_encode`), lê propriedade inexistente `CourseClass::$objective` (`CException`) e indexa por `$order - 1` (esparso vira objeto JSON):** *Esperado:* devolver lista estruturada usando colunas reais do schema.
6. **#1402** (https://github.com/ipti/br.tag/issues/1402) — **Inconsistência de propriedade do plano em `ClassesController::saveSchedule`:** apaga apenas `class_contents` do dono (`coursePlanFk.users_fk`), mas a checagem de duplicata e a inserção não validam dono do plano. *Esperado:* política de propriedade consistente entre delete e insert.

### Riscos e fora de escopo
- Nenhum arquivo de produção foi alterado (`app/**`, `themes/**`, `composer.json` e base do `R4-CLASSDIARY-06` intocados).
- `human_review: obrigatoria` (revisão dos snapshots iniciais antes do merge).
