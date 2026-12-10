---
id: R4-CLASSDIARY-07
title: "GM: golden master da consulta de frequência e da regra de matrícula por status (duas implementações)"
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
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar regra crítica), seção 8.6 (pacote GM) e seção 8.5 (sempre com uma pessoa: frequência e matrícula)"
write_scope:
  - tests/Support/ClassDiary/FrequencyQueryDataset.php
  - tests/Integration/ClassDiary/GoldenMaster/FrequencyQueryGoldenMasterTest.php
  - tests/Integration/ClassDiary/GoldenMaster/FrequencyEligibilityGoldenMasterTest.php
  - tests/Integration/ClassDiary/GoldenMaster/FrequencyQueryKnownBugsTest.php
  - tests/_data/classdiary-golden-master/frequency-query.json
  - tests/_data/classdiary-golden-master/frequency-query-diagnostics.json
  - tests/_data/classdiary-golden-master/frequency-eligibility.json
read_only:
  - app/modules/classdiary/**
  - app/src/ClassDiary/**
  - app/models/**
  - tests/Support/ClassDiary/ClassDiaryWebHarness.php
  - tests/Support/ClassDiary/LegacyClassDiaryRunner.php
  - tests/Support/ClassDiary/CapturedAction.php
  - tests/Support/ClassDiary/ClassDiaryDatasetBuilder.php
  - tests/Integration/ClassDiary/GoldenMaster/FrequencySaveGoldenMasterTest.php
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
  - "composer test:integration -- --filter FrequencyQueryGoldenMaster e --filter FrequencyEligibilityGoldenMaster: verdes no código atual, duas vezes seguidas, sem alterar os snapshots (git status --short tests/_data)"
  - "composer test:integration -- --filter FrequencyQueryKnownBugs: os testes de comportamento esperado ficam incompletos"
  - "composer lint"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-07 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-07: GM: golden master da consulta de frequência e da regra de matrícula por status (duas implementações)

## Contexto
A tela de frequência e o diário do professor mostram, por aluno e aula, se há falta, a justificativa, se a data já passou (`available`) e se o aluno **pode** ter falta naquele dia (`valid`, pelo status da matrícula). Há **duas** implementações dessa consulta e **duas** da regra de status, e elas divergem. Conferido em 2026-12-02:
- **`ClassesController::actionGetFrequency`** (`app/modules/classdiary/controllers/ClassesController.php` ≈L665–L738, JS de `frequency` e `frequencyInstructor`): lê `classroom`, `year`, `month`, `discipline` de `$_POST`; etapa maior filtra por disciplina (≈L672–L681), etapa menor agrupa por dia (≈L682–L690); para professor aplica o filtro de substituto (`getInstructorFilter`, ≈L740–L748: `substitute_instructor_fk is not null` se o papel de lecionação é 9, senão `is null`; usa `TagUtils::isSubstituteInstructor`, `app/components/utils/TagUtils.php` ≈L129). Devolve `{valid, students, scheduleDays, schedulePerDays, isMinor}` com `echo json_encode` (≈L731), ou `{valid: false, error}` sem matrículas (≈L733) ou sem aulas (≈L736). **`available`** compara `date('Y-m-d')` com a data da aula (≈L713) e **`valid`** vem de `verifyStatusEnrollment` (≈L716).
- **Defeito conhecido:** `'justification' => $classFault->justification` (≈L724) lê propriedade de `null` quando o aluno não tem falta (aviso `Attempt to read property "justification" on null` no PHP 8.3). O `R5-API-01` já o registra; o resultado numérico é `null`.
- **`StudentService::getFrequency`** (`services/StudentService.php` ≈L5–L84, pelo usecase `GetFrequency` e por `DefaultController::actionRenderFrequencyElementMobile`, ≈L285–L290): recebe `classroomFk`, `stageFk`, `disciplineFk`, `date` (`d/m/Y`) e devolve só **um dia**. **`available`** é diferente: `date('Y-m-d') >= <ano da sessão>-<mês>` (≈L42 e ≈L64), isto é, compara só ano e mês. Mesma leitura de `justification` em `null` (≈L49 e ≈L71). Se não há matrículas devolve `valid=false` com texto próprio (≈L79); se não há aula, outro texto (≈L82).
- **Regra de status duplicada.** `ClassesController::verifyStatusEnrollment` (≈L864–L897, método **público**): status `1` (matriculado) só vale se a data da aula for **posterior** a `enrollment_date`; `2` (transferido) vale se há `transfer_date` e a aula é até ela; `11` (falecido) nunca; `13` (saiu e retornou) usa `school_readmission_date` e `class_transfer_date` e vale se a aula é **antes** da readmissão e **depois** da transferência de turma (≈L885–L887; o épico pede para caracterizar, sem corrigir); qualquer outro status vale. `StudentService::verifyStatusEnrollment` (≈L86–L115, privado) **não tem o caso `1`**: matriculado sempre vale, ignora `enrollment_date`. Ou seja, a tela web e o diário mobile podem discordar para um aluno matriculado depois da data da aula.
- Este card cobre a **leitura**; a gravação é o R4-CLASSDIARY-06 (reuse harness, runner e builder dele, só leitura).

## Objetivo
Dois golden masters (consulta e regra de status) gravam o que as duas implementações respondem hoje para um dataset fixo, incluindo a divergência do status 1, e passam no código de hoje.

## Passos
1. Reuse `ClassDiaryWebHarness`, `LegacyClassDiaryRunner` e `ClassDiaryDatasetBuilder` do R4-CLASSDIARY-06 **sem editá-los**. Se faltar algo na base, registre no Handoff (o card do dono é o 06); os dados específicos deste fluxo ficam em `tests/Support/ClassDiary/FrequencyQueryDataset.php`.
2. **Consulta** (`FrequencyQueryGoldenMasterTest`; `frequency-query.json` grava a saída JSON/array e o desfecho, `frequency-query-diagnostics.json` grava os avisos do PHP e a classe da exceção interna, com a mesma separação e a mesma normalização de desfecho do R4-CLASSDIARY-06), por cenário:
   - `ClassesController::actionGetFrequency`: etapa menor e maior (com e sem `discipline`); turma sem matrículas; mês sem aulas; aluno com falta sem justificativa, com falta justificada e sem falta (o `null` do aviso); datas em **2020** (`available = true`) e em **2099** (`available = false`) no mesmo mês-calendário para exercitar `date('Y-m-d')`; professor titular e **substituto** (papel de lecionação 9), com aula do titular e do substituto na mesma turma; turma de outra escola (403 do guard);
   - `StudentService::getFrequency` (pelo usecase `GetFrequency::exec`, os mesmos argumentos que a action passa): etapa menor e maior, um dia, os mesmos alunos e faltas; sem matrículas; sem aula; ano da sessão menor e maior que o mês da aula (a comparação só por ano e mês);
   - `DefaultController::actionRenderFrequencyElementMobile`: o HTML do parcial `views/default/_frequencyElementMobile.php` para um cenário de etapa menor e um de etapa maior (o harness registra o módulo `classdiary` para o `renderPartial` achar a view; normalize espaços em branco e o `<style>` do fim).
3. **Regra de status** (`FrequencyEligibilityGoldenMasterTest`, snapshot `frequency-eligibility.json`): chame `ClassesController::verifyStatusEnrollment` (público) e a via `StudentService::getFrequency` (campo `valid`) para a **mesma matriz**: status 1 com `enrollment_date` antes, **igual** e depois da aula e sem `enrollment_date`; status 2 com `transfer_date` antes, igual, depois e ausente; 11; 13 com as quatro combinações de `school_readmission_date`/`class_transfer_date` (nulas e preenchidas, antes e depois da aula); status 3, 4, 5, 6 e `''`. O snapshot grava os dois resultados lado a lado por linha da matriz, de modo que a divergência do status 1 fique visível.
4. **Bugs conhecidos** (`FrequencyQueryKnownBugsTest`, `markTestIncomplete('Bug: ...')` com o comportamento esperado e issue sugerida no Handoff): (a) `justification` lido de `null` nas duas consultas; (b) as duas implementações discordam no status 1; (c) `available` por mês (`StudentService`) × por data (`ClassesController`); (d) o status 13 usa a readmissão e a transferência de turma de um jeito que só vale dentro de uma janela estreita (pergunta 5 do épico); (e) texto de erro diferente para o mesmo caso ("Matricule alunos nesta turma para trazer o Quadro de Frequência." × "...quadro de frequência.").
5. Grave os snapshots **uma vez** com `GM_UPDATE=1` e aprovação humana; rode duas vezes sem a variável e confirme que não mudam.

## Fora de escopo
- Alterar produção ou decidir qual regra de status prevalece (pergunta 5 do épico; o R4-CLASSDIARY-11 preserva as duas, com nome).
- A gravação de frequência (R4-CLASSDIARY-06), justificativa (R4-CLASSDIARY-08) e conteúdo (R4-CLASSDIARY-09).
- `DefaultController::actionRenderFrequencyElementDesktop` (view inexistente, sem chamador).

## Critérios de aceite
- [ ] Os três snapshots (comportamento da consulta, diagnósticos da consulta e matriz de status) passam no código atual, duas vezes seguidas, sem mudar.
- [ ] A matriz de status cobre todos os casos do passo 3 nas duas implementações, com a divergência do status 1 visível.
- [ ] `available` cobre passado e futuro nas duas implementações, sem depender do dia em que o teste roda (datas em 2020 e em 2099).
- [ ] Os cinco bugs do passo 4 têm teste incompleto e issue sugerida no Handoff.
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
composer lint
composer test:integration -- --filter FrequencyQueryGoldenMaster        # esperado: verde, duas vezes
composer test:integration -- --filter FrequencyEligibilityGoldenMaster   # esperado: verde, duas vezes
git status --short tests/_data                                           # esperado: limpo depois das duas execuções
composer test:integration -- --filter FrequencyQueryKnownBugs            # esperado: incompletos
git diff --stat origin/docs/plano-modernizacao -- app themes             # esperado: vazio
```

## Handoff

### Feito
- **Dataset complementar (`tests/Support/ClassDiary/FrequencyQueryDataset.php`):**
  - Reutiliza `ClassDiaryDatasetBuilder`, `ClassDiaryWebHarness`, `LegacyClassDiaryRunner` e `CapturedAction` do `R4-CLASSDIARY-06` sem editá-los.
  - Acrescenta turma sem matrículas (`emptyClassroomId`), aulas no futuro (`2099`, `available=false`), aula de professor substituto (`substitute_instructor`), faltas com e sem justificativa, e a matriz completa de 20 cenários de elegibilidade por status.
- **Golden master da consulta (`tests/Integration/ClassDiary/GoldenMaster/FrequencyQueryGoldenMasterTest.php`):**
  - 17 cenários cobrindo `ClassesController::actionGetFrequency` (10 cenários: etapa menor/maior, com/sem disciplina, 2020/2099, turma vazia, mês sem aula, professor titular `role=1` e substituto `role=9`, outra escola `403`), `StudentService::getFrequency` via `GetFrequency::exec` (5 cenários: menor/maior, ano da sessão `2020`/`2099`, turma vazia, dia sem aula) e `DefaultController::actionRenderFrequencyElementMobile` (2 cenários: HTML normalizado para etapa menor e maior).
  - Snapshots separados em `tests/_data/classdiary-golden-master/frequency-query.json` (comportamento com IDs normalizados em tokens simbólicos) e `tests/_data/classdiary-golden-master/frequency-query-diagnostics.json` (avisos PHP e exceções).
- **Golden master da matriz de elegibilidade (`tests/Integration/ClassDiary/GoldenMaster/FrequencyEligibilityGoldenMasterTest.php`):**
  - 20 linhas em `tests/_data/classdiary-golden-master/frequency-eligibility.json` comparando `ClassesController::verifyStatusEnrollment` × `StudentService::getFrequency` (`valid`), evidenciando `diverges: true` nos casos `status_01_enrollment_after` e `status_01_enrollment_equal`.
- **Bugs conhecidos (`tests/Integration/ClassDiary/GoldenMaster/FrequencyQueryKnownBugsTest.php`):**
  - 5 pares de testes (caracterização verde + comportamento esperado com `markTestIncomplete`).
- **Isolamento de processo:** `#[RunTestsInSeparateProcesses]` + `#[PreserveGlobalState(false)]` para evitar colisão da classe global `DefaultController` entre `classdiary` e `grades`.

### Como rodar
```bash
composer run test:integration -- --filter FrequencyQueryGoldenMaster
composer run test:integration -- --filter FrequencyEligibilityGoldenMaster
composer run test:integration -- --filter FrequencyQueryKnownBugs
```
*(Regravação de snapshots exige `GM_UPDATE=1` e aprovação humana explícita no card.)*

### Gates
| Comando / Verificação | Resultado |
|---|---|
| `php-cs-fixer --config=.php-cs-fixer.src.php --dry-run --diff` (4 arquivos PHP novos) | PASS (`0` diffs) |
| `phpstan/run-src.sh` | PASS (`[OK] No errors`) |
| `FrequencyQueryGoldenMaster` + `FrequencyEligibilityGoldenMaster` (execução 1, sem `GM_UPDATE`) | PASS (`3 tests, 30 assertions`) |
| `FrequencyQueryGoldenMaster` + `FrequencyEligibilityGoldenMaster` (execução 2, sem `GM_UPDATE`) | PASS (`3 tests, 30 assertions`, snapshots inalterados) |
| `FrequencyQueryKnownBugs` | PASS (`10 tests, 15 assertions, 5 incomplete`) |
| `git diff --stat origin/docs/plano-modernizacao -- app themes` | PASS (vazio: nenhum arquivo de produção alterado) |

### Issues abertas (5 bugs conhecidos — decisão de produto)
1. **#1386** (https://github.com/ipti/br.tag/issues/1386) — **Leitura de `$classFault->justification` em `null`:** `ClassesController::actionGetFrequency` e `StudentService::getFrequency` emitem `[WARNING] Attempt to read property "justification" on null` quando o aluno não tem falta. *Esperado:* acesso seguro (`$classFault?->justification`).
2. **#1387** (https://github.com/ipti/br.tag/issues/1387) — **Divergência no status `1` (MATRICULADO):** `ClassesController::verifyStatusEnrollment` rejeita aula com data `<= enrollment_date`, enquanto `StudentService::verifyStatusEnrollment` omite o `case '1'` e sempre devolve `true`. *Esperado:* decisão de produto unificando web e mobile.
3. **#1388** (https://github.com/ipti/br.tag/issues/1388) — **`available` por mês da sessão (`StudentService`) × por data da aula (`ClassesController`):** `StudentService::getFrequency` compara `date('Y-m-d') >= "<user->year>-<month>"`, ignorando o ano e o dia reais do `schedule`. *Esperado:* usar a data completa do `schedule`.
4. **#1389** (https://github.com/ipti/br.tag/issues/1389) — **Regra do status `13` (saiu e retornou):** exige `$scheduleDate < school_readmission_date && $scheduleDate > class_transfer_date`, liberando apenas uma janela estreita (e aceitando `class_transfer_date` nulo por coerção `DateTime > false` no PHP). *Esperado:* confirmar regra com produto (pergunta 5 do épico).
5. **#1390** (https://github.com/ipti/br.tag/issues/1390) — **Mensagem de erro divergente para turma sem matrículas:** `ClassesController` devolve `"Quadro de Frequência."` e `StudentService` devolve `"quadro de frequência."`. *Esperado:* mensagem unificada.

### Riscos e fora de escopo
- Nenhum arquivo de produção foi alterado (`app/**`, `themes/**`, `composer.json` e base do `R4-CLASSDIARY-06` intocados).
- `human_review: obrigatoria` (revisão dos 3 snapshots iniciais antes do merge).
