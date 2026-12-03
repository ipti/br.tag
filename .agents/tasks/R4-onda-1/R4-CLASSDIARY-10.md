---
id: R4-CLASSDIARY-10
title: "GM: golden master do bloqueio de lançamentos (DiaryEntryLock e EntryLockController)"
release: R4
module: classdiary
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: bloqueado
depends_on: [R4-CLASSDIARY-06]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar regra crítica), seção 8.6 (pacote GM) e seção 8.5 (sempre com uma pessoa: frequência, notas e migrations)"
write_scope:
  - tests/Support/ClassDiary/EntryLockDataset.php
  - tests/Integration/ClassDiary/GoldenMaster/EntryLockGoldenMasterTest.php
  - tests/Integration/ClassDiary/GoldenMaster/EntryLockKnownBugsTest.php
  - tests/_data/classdiary-golden-master/entry-lock.json
  - tests/_data/classdiary-golden-master/entry-lock-diagnostics.json
  - tests/_data/schema.sql
read_only:
  - app/modules/classdiary/**
  - app/modules/grades/controllers/**
  - app/migrations/3.15.6/**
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
  - "composer test:integration -- --filter EntryLockGoldenMaster: verde no código atual, duas vezes seguidas, sem alterar o snapshot (git status --short tests/_data)"
  - "composer test:integration -- --filter EntryLockKnownBugs: os testes de comportamento esperado ficam incompletos"
  - "composer lint"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-10 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-10: GM: golden master do bloqueio de lançamentos (DiaryEntryLock e EntryLockController)

## Contexto
**Bloqueado por impedimento externo.** O bloqueio de lançamentos por escola, turma e ano letivo existe na branch `feat/bloqueio-lancamentos-ano-letivo` (PR #1220, aberto contra a `main`; 2 commits: `166df591e` e `e221200d8`) e **não está** na base `docs/plano-modernizacao`: `app/modules/classdiary/services/DiaryEntryLock.php`, `controllers/EntryLockController.php` e `views/entryLock/` não existem aqui (confirmado em 2026-12-02; os Handoffs de `R2-GRADES-05`, `06` e `07` registram o mesmo). Os cards R2 de notas refatoraram `actionSaveGradesRelease`, `actionCalculateFinalMedia` e `actionClassClosure` **sem** a trava, então a PR precisa ser reaplicada sobre `app/src/Grades` por uma pessoa. **Desbloqueio:** o arquivo `DiaryEntryLock.php` passa a existir na base e a migration `v3.15.6_diary_entry_lock_by_year.sql` está em `tests/_data/schema.sql` (ou o card a acrescenta). Pergunta 1 do épico.

Fatos da branch (commit `e221200d8`; **reconfira os números depois da integração**):
- **`DiaryEntryLock`** (`app/modules/classdiary/services/DiaryEntryLock.php`, 107 linhas): constantes `GRADE`, `FREQUENCY`, `LESSON`; `isLocked($classroomId, $type)` (≈L10) consulta `diary_entry_lock_year` por escola, ano **da turma** e tipo, com `classroom_fk IN (0, :classroom) ORDER BY classroom_fk DESC LIMIT 1` (a regra da turma vence a da escola; sem regra, liberado); `assertUnlocked` (≈L34) lança `CHttpException(403)`; `assertStudentsBelongToClassroom` (≈L42, 400) e `assertReportCardChanges` (≈L66, compara os valores novos com os gravados) servem às notas. A classe também é usada por `app/modules/grades/` (`DefaultController` ≈L246, ≈L306, ≈L578, ≈L693 e ≈L768; `EntryController` ≈L154, ≈L220 e ≈L359; `GetStudentGradesByDisciplineUsecase` ≈L334 e ≈L366).
- **Pontos de trava no diário:** `ClassesController` `actionSaveClassContents` (≈L481, `LESSON`), `actionSaveFrequencies` (≈L788), `actionSaveFrequency` (≈L837), `actionSaveJustifications` (≈L921) e `actionSaveJustification` (≈L935), todos `FREQUENCY`; `DefaultController` `actionSaveClassContents` (≈L200, `LESSON`), `actionSaveFresquency` (≈L302) e `actionStudentClassDiary` (≈L337, só no ramo da justificativa); `ClassFaultsController` por `assertScheduleUnlocked` (≈L125–L131, em `create`, `update` e `delete`). Não há trava em `actionStudentClassDiary` para `student_observation`.
- **`ClassesController::actionEntryLockStatus($classroomId)`** (≈L83): 404 se a turma não é da escola e do ano da sessão; devolve `{grade, frequency, lesson}`.
- **`EntryLockController`** (113 linhas, 1 action `actionIndex`, ≈L18): só `TagUtils::isAdmin()` (`accessRules`, ≈L10); token próprio na sessão (`diary_lock_token`, ≈L21–L27) além do CSRF; POST com `types` (`grade`, `frequency`, `lesson`), `schools[]`, `classrooms[]`, `operation` (`lock`, `unlock`, `inherit`; `inherit` só para turmas); `school_year` precisa ser o da sessão; grava `diary_entry_lock_year` numa transação (≈L64) com `DELETE`/`INSERT` por bind (`writeRule`, ≈L103); erros 400.
- **Migrations:** `app/migrations/3.15.6/v3.15.6_diary_entry_lock.sql` e `v3.15.6_diary_entry_lock_by_year.sql` (tabelas `diary_entry_lock`, `diary_entry_lock_year` com chave única `(school_inep_fk, school_year, classroom_fk, entry_type)`, e a cópia por ano). Migration é revisão humana obrigatória.
- O harness do R4-CLASSDIARY-06 chama as actions direto; para a trava, o `DiaryEntryLock` roda **dentro** da action, então o golden master o exercita.

## Objetivo
Um golden master grava quando e como o bloqueio recusa um lançamento (403, nada gravado) e como a tela de administração aplica regras, e passa no código integrado.

## Passos
1. **Pré-condição:** confirme que `DiaryEntryLock.php`, `EntryLockController.php` e a migration `3.15.6` estão na base (senão, o card continua `bloqueado`). Se `diary_entry_lock_year` não estiver em `tests/_data/schema.sql`, acrescente a tabela (única alteração fora dos testes novos; é revisão humana).
2. Dataset (`EntryLockDataset`): reuse escola, turmas e alunos; regras de `diary_entry_lock_year`: escola inteira bloqueada num tipo; turma liberada dentro da escola bloqueada (a regra da turma vence); turma bloqueada com a escola liberada; **outro ano** da mesma escola sem regra; os três tipos independentes.
3. Cenários (snapshot `entry-lock.json`: saída, desfecho no formato do R4-CLASSDIARY-06 com o `statusCode` das `CHttpException` de propósito (403, 404 e 400), linhas gravadas em `class_faults`/`class_contents`/`class_diaries`/`log` — esperado: **nada**; os avisos do PHP e a classe da exceção interna vão para `entry-lock-diagnostics.json`, como no R4-CLASSDIARY-06):
   - para cada ponto de trava do diário (as 5 actions de `ClassesController`, as 3 de `DefaultController` e as 3 de `ClassFaultsController`): turma bloqueada (403 e nada gravado) e turma liberada (passa e grava como antes);
   - `assertUnlocked` com os três tipos e um tipo inválido (`InvalidArgumentException`); turma inexistente (400); o isolamento entre anos;
   - `actionEntryLockStatus`: os três tipos, turma de outra escola e de outro ano (404);
   - `EntryLockController::actionIndex`: GET (monta a tela), POST de `lock`, `unlock` e `inherit` para escola e para turma, token errado (400), `school_year` diferente da sessão (400), `inherit` com escola (400), tipo inválido (400), turma de outro ano (400), rollback da transação num id inválido no meio da lista (nada fica gravado). O `$session['diary_lock_token']` precisa do componente `session` do harness.
4. Bugs conhecidos (`EntryLockKnownBugsTest`, `markTestIncomplete('Bug: ...')`): (a) `actionStudentClassDiary` não trava a observação do aluno (só a justificativa); (b) `assertUnlocked` usa o ano **da turma**, não o da sessão (decisão de produto); (c) a consulta de `isLocked` roda a cada chamada, sem cache (custo na tela de notas). Registre a issue sugerida de cada um.
5. Grave o snapshot **uma vez** com `GM_UPDATE=1` e aprovação humana.

## Fora de escopo
- Integrar a PR #1220 à base (é trabalho de uma pessoa; este card só a caracteriza).
- Alterar produção; extrair o service (R4-CLASSDIARY-18).
- As trilhas de notas que usam o bloqueio (`grades`; cobertas pelos golden masters R2).

## Critérios de aceite
- [ ] O snapshot passa no código integrado, duas vezes seguidas, sem mudar.
- [ ] Os 11 pontos de trava do diário estão cobertos nos dois estados (bloqueado: 403 e nada gravado; liberado: grava).
- [ ] A regra "turma vence escola" e o isolamento por ano estão no snapshot.
- [ ] `EntryLockController::actionIndex` está coberto nas três operações e nos erros 400.
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
test -f app/modules/classdiary/services/DiaryEntryLock.php && echo presente   # esperado: presente (senão o card segue bloqueado)
composer lint
composer test:integration -- --filter EntryLockGoldenMaster   # esperado: verde, duas vezes
git status --short tests/_data                                # esperado: limpo depois das duas execuções
composer test:integration -- --filter EntryLockKnownBugs      # esperado: incompletos
git diff --stat origin/docs/plano-modernizacao -- app themes   # esperado: vazio
```

## Handoff
_Preenchido por quem executar._

**Motivo do status `bloqueado` (R4-REFINE-01):** Bloqueado: depende da PR ipti/br.tag#1220 (trava de lançamentos: `DiaryEntryLock`, `EntryLockController` e a migration 3.15.6), que não está na base. Destrava quando a decisão 1 do épico integrar a PR.
