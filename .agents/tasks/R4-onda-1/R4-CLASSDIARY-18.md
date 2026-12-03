---
id: R4-CLASSDIARY-18
title: "SVC: levar o DiaryEntryLock e a tela de bloqueio de lançamentos para app/src/ClassDiary, mantendo o 403"
release: R4
module: classdiary
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: bloqueado
depends_on: [R4-CLASSDIARY-17, R4-CLASSDIARY-10]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas), seção 8.6 (pacote SVC) e seção 8.5 (sempre com uma pessoa: frequência, notas e migrations)"
write_scope:
  - app/src/ClassDiary/Domain/EntryType.php
  - app/src/ClassDiary/Domain/EntryLockRule.php
  - app/src/ClassDiary/Domain/EntryLockPolicy.php
  - app/src/ClassDiary/Application/AssertEntryUnlockedInput.php
  - app/src/ClassDiary/Application/AssertEntryUnlockedService.php
  - app/src/ClassDiary/Application/GetEntryLockStatusService.php
  - app/src/ClassDiary/Application/GetEntryLockOverviewService.php
  - app/src/ClassDiary/Application/ApplyEntryLockRulesInput.php
  - app/src/ClassDiary/Application/ApplyEntryLockRulesService.php
  - app/src/ClassDiary/Infrastructure/Yii/EntryLockRepository.php
  - app/modules/classdiary/services/DiaryEntryLock.php
  - app/modules/classdiary/controllers/EntryLockController.php
  - app/modules/classdiary/controllers/ClassesController.php
  - app/modules/classdiary/controllers/DefaultController.php
  - app/modules/classdiary/controllers/ClassFaultsController.php
  - phpstan/baseline/classdiary.neon
  - tests/Unit/ClassDiary/**
  - tests/Integration/ClassDiary/Infrastructure/**
  - tests/_data/classdiary-golden-master/entry-lock-diagnostics.json
read_only:
  - tests/Integration/ClassDiary/GoldenMaster/**
  - tests/_data/classdiary-golden-master/entry-lock.json
  - tests/Support/ClassDiary/**
  - app/src/Shared/**
  - app/modules/grades/**
  - app/migrations/3.15.6/**
  - app/modules/classdiary/views/entryLock/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/grades/**
  - tests/Integration/ClassDiary/GoldenMaster/**
  - tests/_data/classdiary-golden-master/entry-lock.json
acceptance:
  - "composer lint"
  - "composer analyse (app/src/ClassDiary no nível máximo, sem baseline; legado sem erro novo)"
  - "composer test:integration -- --filter EntryLockGoldenMaster: verde sem alterar o teste nem o snapshot de comportamento"
  - "composer test:integration -- --filter GradesGoldenMaster: verde (a fachada DiaryEntryLock continua servindo o módulo grades)"
  - "composer test:unit -- --filter ClassDiary: verde, com cobertura de pelo menos 80% do código novo"
  - "git grep -nE 'Yii::app\\(\\)|\\$_POST|\\$_GET|\\$_SESSION' -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-18 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-18: SVC: levar o DiaryEntryLock e a tela de bloqueio de lançamentos para app/src/ClassDiary, mantendo o 403

## Contexto
**Bloqueado por impedimento externo**, o mesmo do R4-CLASSDIARY-10: o bloqueio de lançamentos (PR #1220, branch `feat/bloqueio-lancamentos-ano-letivo`) não está em `docs/plano-modernizacao`. **Desbloqueio:** `app/modules/classdiary/services/DiaryEntryLock.php`, `controllers/EntryLockController.php` e a migration `v3.15.6_diary_entry_lock_by_year.sql` existem na base, e o golden master do R4-CLASSDIARY-10 está concluído. Pergunta 1 do épico. Os fatos abaixo são da branch (commit `e221200d8`); **reconfira os números de linha depois da integração**.

- **`DiaryEntryLock`** (107 linhas): `isLocked($classroomId, $type)` (≈L10) busca a regra em `diary_entry_lock_year` por escola, ano **da turma** e tipo, com `classroom_fk IN (0, :classroom) ORDER BY classroom_fk DESC LIMIT 1` (a regra da turma vence a da escola; sem regra, liberado); `assertUnlocked` (≈L34) lança `CHttpException(403, 'Este lançamento está bloqueado para a turma. Procure a administração.')`; `assertStudentsBelongToClassroom` (≈L42) e `assertReportCardChanges` (≈L66) servem **só às notas** e comparam valores gravados.
- **Quem chama:** o diário (`ClassesController`, `DefaultController` e `ClassFaultsController`, 11 pontos listados no R4-CLASSDIARY-10) **e o módulo `grades`** (`DefaultController`, `EntryController`, `GetStudentGradesByDisciplineUsecase`). Os cards R2 de notas refatoraram essas actions sem a trava; quando a PR for reaplicada, o `grades` passa a chamar `DiaryEntryLock::assertUnlocked`, `assertReportCardChanges` e `isLocked` **pelo nome da classe legada**. Por isso a classe **continua existindo como fachada** com os mesmos métodos estáticos e as mesmas mensagens, e este card **não edita** `app/modules/grades/**`.
- **`EntryLockController`** (113 linhas, 1 action `actionIndex`, ≈L18): só administrador (`TagUtils::isAdmin()` em `accessRules`); token próprio de sessão (`diary_lock_token`, ≈L21–L27) além do CSRF; POST com `types`, `schools[]`, `classrooms[]`, `operation` (`lock`, `unlock`, `inherit`, esta só para turma); grava `diary_entry_lock_year` numa transação (≈L64) com `DELETE`/`INSERT` por bind (`writeRule`, ≈L103); erros 400. `ClassesController::actionEntryLockStatus` (≈L83) devolve `{grade, frequency, lesson}`.
- O `R5-API-01` exige que a API respeite o bloqueio e responda 403 sem gravar: o service `AssertEntryUnlockedService` é a peça que ele reutiliza (hoje o `R5-API-01` cita `DiaryEntryLock::assertUnlocked(..., FREQUENCY)` e `DiaryEntryLock.php` ≈L34–L39).
- O **tipo de lançamento** é um conjunto fechado (`grade`, `frequency`, `lesson`): enum.

## Objetivo
A regra de bloqueio e a tela de administração vivem em `app/src/ClassDiary` com testes, `DiaryEntryLock` vira fachada compatível com o `grades`, e o 403 (e a mensagem) não mudam.

## Passos
1. **Pré-condição:** os arquivos acima existem na base e o golden master `EntryLockGoldenMaster` passa no código integrado; senão o card continua `bloqueado`. Reconfirme também o `GradesGoldenMaster` verde.
2. **Domain:** `EntryType` (enum `string`: `Grade = 'grade'`, `Frequency = 'frequency'`, `Lesson = 'lesson'`, com `tryFromLegacy()` que mantém o `InvalidArgumentException` de hoje para tipo desconhecido), `EntryLockRule` (escola, ano, turma `0` = escola, tipo, travado) e `EntryLockPolicy::isLocked(list<EntryLockRule> $rules, int $classroomId): bool` (a regra da turma vence a da escola; nenhuma regra = liberado), pura.
3. **Application:** `AssertEntryUnlockedService::handle(AssertEntryUnlockedInput(classroomId, EntryType), UserContext): void` lança `AccessDeniedException` (403, **mesma mensagem**); turma inexistente: `ValidationFailedException`/400 como hoje (`'Turma inválida.'`); `GetEntryLockStatusService` (os três tipos de uma turma da escola e do ano da sessão, 404 fora disso); `GetEntryLockOverviewService` (escolas, turmas do ano e regras para a tela); `ApplyEntryLockRulesService` com `ApplyEntryLockRulesInput::fromArray($_POST)` (valida tipos, destino e operação; `inherit` com escola é erro; escola e turma do ano da sessão) e `TransactionManager` (o legado já usa transação; preserve o rollback total).
4. **Infrastructure:** `EntryLockRepository` (as consultas de hoje, com bind, devolvendo DTOs `readonly`; concreto e não-`final`).
5. **Fachada:** `DiaryEntryLock` mantém `GRADE`, `FREQUENCY`, `LESSON`, `isLocked`, `assertUnlocked`, `assertStudentsBelongToClassroom` e `assertReportCardChanges` com a **mesma assinatura**; `isLocked` e `assertUnlocked` passam a delegar aos services (resolva o container via `Yii::app()->getComponent('container')` dentro da fachada, que é código legado); `assertStudentsBelongToClassroom` e `assertReportCardChanges` **ficam como estão** (são regra de notas, fora deste card).
6. **Controllers:** `EntryLockController::actionIndex` fica magra (token de sessão, `Input`, services, `redirect`/`render`); `ClassesController::actionEntryLockStatus` chama o service de status. Os 11 pontos de trava do diário podem continuar chamando `DiaryEntryLock::assertUnlocked(...)` (fachada): **não os troque** neste card (menos risco; o `R5-API-01` usa o service direto).
7. **Testes** (`tag-write-tests`): `EntryLockPolicy` (provider: turma vence escola, escola sem regra da turma, ano diferente, nenhum registro); `AssertEntryUnlockedService` e `ApplyEntryLockRulesService` com repositório em memória (`lock`/`unlock`/`inherit`, erros 400, rollback); integração do repositório. Rode o golden master do lock e o de notas **sem alterá-los**.
8. Rode os gates. O golden master de **comportamento** não muda; o arquivo de diagnósticos só se houver diferença de aviso, regravado à parte com a diferença no Handoff.

## Fora de escopo
- Integrar a PR #1220 à base (pessoa) e reaplicar a trava sobre `app/src/Grades` (a PR e o card dono do `grades`).
- Editar `app/modules/grades/**`, as views `entryLock/**`, o JS `entry-lock-notice.js` (R4-CLASSDIARY-24) e a migration.
- Mudar a regra "ano da turma × ano da sessão" ou o tipo de lançamento.

## Critérios de aceite
- [ ] `DiaryEntryLock::isLocked` e `assertUnlocked` delegam aos services; a mensagem e o status 403 são os mesmos; o `grades` continua funcionando sem edição (`GradesGoldenMaster` verde).
- [ ] O golden master do bloqueio passa **sem alteração** do teste e do snapshot de comportamento.
- [ ] `EntryLockController` tem uma action magra, com a operação transacional no service e os erros 400 preservados.
- [ ] `Domain` e `Application` sem `Yii::app()`, ActiveRecord nem superglobais; PHPStan nível máximo sem baseline; cobertura do código novo de pelo menos 80%.
- [ ] O Handoff registra o contrato do `AssertEntryUnlockedService` para o `R5-API-01`.

## Como verificar
```bash
test -f app/modules/classdiary/services/DiaryEntryLock.php && echo presente   # esperado: presente (senão o card segue bloqueado)
composer lint && composer analyse
composer test:integration -- --filter EntryLockGoldenMaster   # esperado: verde, sem alterar o snapshot de comportamento
composer test:integration -- --filter GradesGoldenMaster      # esperado: verde
composer test:unit -- --filter ClassDiary                     # esperado: verde
git grep -nE "Yii::app\(\)|\\\$_POST|\\\$_GET|\\\$_SESSION" -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   # esperado: sem resultados
```

## Handoff
_Preenchido por quem executar._

**Motivo do status `bloqueado` (R4-REFINE-01):** Bloqueado: depende da PR ipti/br.tag#1220 (trava de lançamentos), que não está na base. Destrava quando a decisão 1 do épico integrar a PR.
