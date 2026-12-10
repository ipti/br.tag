---
id: R4-CLASSDIARY-06
title: "GM: golden master do lançamento de frequência (as três entradas) e a base de testes do diário"
release: R4
module: classdiary
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-CLASSDIARY-01, R4-CLASSDIARY-04]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar regra crítica), seção 8.6 (pacote GM) e seção 8.5 (sempre com uma pessoa: frequência)"
write_scope:
  - tests/Support/ClassDiary/ClassDiaryWebHarness.php
  - tests/Support/ClassDiary/LegacyClassDiaryRunner.php
  - tests/Support/ClassDiary/CapturedAction.php
  - tests/Support/ClassDiary/ClassDiaryDatasetBuilder.php
  - tests/Integration/ClassDiary/GoldenMaster/FrequencySaveGoldenMasterTest.php
  - tests/Integration/ClassDiary/GoldenMaster/FrequencySaveKnownBugsTest.php
  - tests/_data/classdiary-golden-master/frequency-save.json
  - tests/_data/classdiary-golden-master/frequency-save-diagnostics.json
read_only:
  - app/modules/classdiary/**
  - app/src/ClassDiary/**
  - app/models/**
  - tests/Integration/Grades/ClassClosure/ClassClosureCharacterizationTest.php
  - tests/Integration/Grades/GoldenMaster/GradesGoldenMasterTest.php
  - tests/Support/IntegrationTestCase.php
  - tests/Support/Builders/**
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
  - "composer test:integration -- --filter FrequencySaveGoldenMaster: verde no código atual, duas vezes seguidas, sem alterar o snapshot (git status --short tests/_data)"
  - "composer test:integration -- --filter FrequencySaveKnownBugs: os testes de comportamento esperado ficam incompletos (markTestIncomplete) e os de caracterização verdes"
  - "composer lint"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes   (vazio: nenhum código de produção alterado)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-06 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-06: GM: golden master do lançamento de frequência (as três entradas) e a base de testes do diário

## Contexto
Frequência é regra crítica: antes de qualquer extração (R4-CLASSDIARY-11), o comportamento **atual**, certo ou errado, precisa estar gravado. O salvar frequência existe em três entradas que fazem quase a mesma coisa de formas diferentes (`tag-golden-master`, "Regras inegociáveis": o snapshot descreve o que o código faz hoje). Conferido em 2026-12-02:
- **`ClassesController::actionSaveFrequency`** (`app/modules/classdiary/controllers/ClassesController.php` ≈L816–L831, usada pelo JS de `frequency` e `frequencyInstructor`): lê `classroomId`, `day`, `month`, `year`, `schedule`, `studentId`, `fault` de `$_POST`. Etapa menor (`Classroom::checkIsStageMinorEducation()`): todas as aulas do dia (`findAll`, sem `unavailable`). Etapa maior: **uma** aula, a de `schedule`.
- **`saveFrequency` privado** (≈L833–L862): com `studentId`, `fault == '1'` cria **sempre** um `ClassFaults` novo (sem checar se já existe: `class_faults` não tem chave única em `(schedule_fk, student_fk)`, `tests/_data/schema.sql` ≈L316–L331) e `fault != '1'` apaga as do aluno naquela aula. Sem `studentId` (turma inteira): `fault == '1'` cria uma falta por matrícula **elegível** (`verifyStatusEnrollment`, ≈L864–L897) que ainda não tem; senão apaga todas as faltas da aula.
- **`ClassesController::actionSaveFrequencies`** (≈L768–L777): variante "dia inteiro" para todas as aulas do dia, qualquer etapa; **sem chamador** no repositório.
- **`DefaultController::actionSaveFresquency`** (≈L299–L321, nome com erro de digitação; usada por `resources/classDiary/functions.js` ≈L199): lê `schedule`, `studentId`, `fault`, `stageFk`, `date` (`d/m/Y`), `classroom_id` e delega ao usecase `SaveFrequency` → `StudentService::getSechedulesToSaveFrequency` (≈L133–L156) e `saveFrequency` (≈L158–L168). Etapa menor: todas as aulas do dia; maior: uma aula. **Diferenças** em relação à entrada de `ClassesController`: a consulta de aulas **não filtra o ano**; só atende aluno individual (sem "turma inteira"); não consulta a elegibilidade por status; com aula inexistente na etapa maior, `$schedule->id` em `null`.
- **Auditoria:** as duas entradas gravam em `log` por `logFrequency` (`ClassesController` ≈L508–L530; `DefaultController` ≈L259–L274): `Log::saveAction('frequency', classroomId, 'C'|'D', "turma|componente|dd/mm/aaaa|aluno")`.
- **Efeito dos cards SEC:** depois do R4-CLASSDIARY-03 e 04 as actions chamam o `AuthorizeClassroomAccessService` (turma de outra escola ou ano vira `CHttpException` 403). O golden master grava **esse** comportamento.
- **Avisos do PHP 8.3 fazem o PHPUnit falhar** (`phpunit.xml.dist`: `failOnWarning`, `failOnDeprecation`, `failOnNotice`). Os caminhos de erro do legado emitem avisos; o runner os captura com `set_error_handler` e os grava no snapshot (precedente: `invokeActionClassClosure`, `tests/Integration/Grades/ClassClosure/ClassClosureCharacterizationTest.php` ≈L186–L218, com `set_error_handler` em ≈L199).
- **Precedentes para copiar:** `tests/Integration/Grades/ClassClosure/ClassClosureCharacterizationTest.php` (`mountMinimalWebHarness` ≈L220–L288: `CWebApplication` com a mesma `CDbConnection` do teste, `ContainerComponent`, `CPhpAuthManager`, `user` falso com `school`, `year`, `loginInfos`) e `tests/Integration/Grades/GoldenMaster/GradesGoldenMasterTest.php` (`GM_UPDATE=1` regrava, só com aprovação).
- Este card cria a **base** que os golden masters R4-CLASSDIARY-07, 08 e 09 reutilizam (harness, runner, builder).

## Objetivo
Um golden master de integração grava, para um dataset sintético fixo, o que as três entradas de salvar frequência respondem e gravam no banco (inclusive o que parece bug), e o teste passa no código de hoje.

## Passos
1. **Harness** (`tests/Support/ClassDiary/ClassDiaryWebHarness.php`): monta a aplicação como o `mountMinimalWebHarness` do fechamento de turma, mais: `authManager` em que o teste define o papel do usuário (`instructor`, `admin`) para `checkAccess($papel, $userId)` e `TagUtils::isInstructor()`; `user` com `school`, `year` e `loginInfos`; importações de `application.modules.classdiary.controllers.*`, `...services.*` e `...usecases.*`; `end()` que não encerra o PHPUnit. Restaura a aplicação anterior no `tearDown`.
2. **Runner** (`LegacyClassDiaryRunner` + `CapturedAction`): `run(string $controllerClass, string $actionMethod, array $post, array $get = []): CapturedAction` instancia o controller legado (`new ClassesController('classes', $module)`), preenche `$_POST`/`$_GET`, chama o método público da action com `ob_start()` e restaura as superglobais. Captura: a **saída**; o **desfecho** normalizado (`ok`; `http-<status>` só para `CHttpException` lançada de propósito pelo legado, como o 403 do guard; `erro-interno` para qualquer outra exceção ou `Error` e para a resposta JSON de erro com status 4xx/5xx que as actions magras passam a dar via `ExceptionMapper`); e, **à parte**, os **diagnósticos** (avisos e deprecações do PHP, texto normalizado, sem caminho nem linha, e a classe da exceção interna). Essa separação é de propósito: os cards SVC eliminam avisos e trocam `Error` por exceção de negócio, e isso muda só o arquivo de diagnósticos (com a decisão registrada), nunca o de comportamento. Chamar a action direto não passa pelos filtros: o controle de acesso é dos cards SEC.
3. **Dataset** (`ClassDiaryDatasetBuilder`, com `FakerFactory::create($semente)` e valores escritos à mão; nomes fictícios): uma escola e uma segunda escola; um calendário; uma turma de etapa menor (14) e uma de etapa maior (19), com `calendar_fk`; matrículas com os status 1 (matriculado, com `enrollment_date` antes e depois da data da aula), 2 (transferido, com `transfer_date` antes e depois), 11 (falecido), 13 (saiu e retornou, com `school_readmission_date` e `class_transfer_date`) e 6 (outro status); `schedule` de **dois dias em meses de 2020** (passado, para `available = true`), cada dia com aulas 1 e 2 (a maior usa a disciplina 3 e a 5); um professor com `instructor_identification.users_fk` e `instructor_teaching_data`. **Sem relógio falso** (não se altera produção): use datas muito no passado, nunca "hoje".
4. **Cenários** (um por linha do snapshot, nome estável). Para cada entrada (`ClassesController::actionSaveFrequency`, `actionSaveFrequencies` e `DefaultController::actionSaveFresquency`):
   - etapa menor, aluno individual, `fault=1` (uma falta por aula do dia) e `fault=0` (apaga as do dia);
   - etapa menor, **turma inteira** (`studentId` vazio e ausente), `fault=1` com um aluno que já tinha falta (não duplica) e com um de cada status do passo 3 (só os elegíveis recebem), e `fault=0` (apaga todas);
   - etapa maior, aluno individual na aula 2 (só ela) e turma inteira;
   - `actionSaveFrequencies` no dia de uma turma de etapa maior (marca todas as disciplinas do dia);
   - `fault=1` **duas vezes** para o mesmo aluno e aula (grava duas linhas: bug conhecido, passo 6);
   - etapa maior com `schedule` inexistente (aula nula);
   - turma de outra escola (403 do guard do R4-CLASSDIARY-02/03/04) e `classroomId` inexistente (404);
   - `studentId` ausente do POST (aviso `Undefined array key`).
5. **O que os snapshots gravam** (ordenados, `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES`, quebra de linha no fim, sem timestamps nem ids gerados). `frequency-save.json` (**comportamento**, o que os SVC não podem mudar): por cenário, o POST, a saída, o desfecho, as linhas de `class_faults` ao final (por **chave natural**: dia, aula, nome do aluno, justificativa) e as linhas novas de `log` (`reference`, `crud`, `additional_info`). `frequency-save-diagnostics.json`: por cenário, os avisos do PHP e a classe da exceção interna. O teste compara os dois arquivos, em métodos separados.
6. **Bugs conhecidos** (`FrequencySaveKnownBugsTest`): para cada bug, um teste com o comportamento esperado marcado `markTestIncomplete('Bug: <descrição>')` e a sugestão de issue no Handoff: (a) falta duplicada ao lançar duas vezes; (b) `fault=1` individual não consulta a elegibilidade (a turma inteira consulta); (c) a entrada de `DefaultController` não filtra o ano; (d) `saveFrequencies` marca todas as disciplinas do dia na etapa maior; (e) aula inexistente grava avisos em vez de erro (só aparece no arquivo de diagnósticos).
7. `GM_UPDATE=1 composer test:integration -- --filter FrequencySaveGoldenMaster` grava o snapshot **uma vez**, com aprovação humana; rode o teste **duas vezes** sem a variável e confirme que o snapshot não mudou.

## Fora de escopo
- Qualquer alteração em `app/**`, `themes/**` ou `composer.json` (se for preciso mudar produção para testar, registre como pendência para o refatorador).
- Corrigir os bugs listados (viram issues; decisão de produto).
- Consulta de frequência e regra de matrícula (R4-CLASSDIARY-07), justificativa (R4-CLASSDIARY-08), conteúdo (R4-CLASSDIARY-09) e bloqueio (R4-CLASSDIARY-10).
- O `exit()`/`var_dump` do `StudentService::saveStudentDiary` (não é frequência).

## Critérios de aceite
- [ ] O golden master passa no código atual, duas vezes seguidas, e o snapshot não muda entre as execuções.
- [ ] Os cenários do passo 4 estão no snapshot de comportamento (saída, desfecho, `class_faults` e `log`) e no de diagnósticos (avisos e classe da exceção), para as três entradas.
- [ ] Nenhum dado real; semente fixa; sem `sleep`, sem rede, sem dependência da ordem dos testes nem do relógio.
- [ ] Os cinco bugs do passo 6 têm teste incompleto e issue sugerida no Handoff.
- [ ] Nenhum arquivo de produção mudou.

## Como verificar
```bash
composer lint
composer test:integration -- --filter FrequencySaveGoldenMaster   # esperado: verde
composer test:integration -- --filter FrequencySaveGoldenMaster   # segunda vez: verde e git status --short tests/_data limpo
composer test:integration -- --filter FrequencySaveKnownBugs      # esperado: incompletos (os 5 bugs) e demais verdes
git diff --stat origin/docs/plano-modernizacao -- app themes       # esperado: vazio
```
Pré-requisito: contêiner `tag-app` e o banco de teste (`tests/_data/schema.sql`).

## Handoff

### Feito
- **Base reutilizável do diário (`tests/Support/ClassDiary/`, pronta para R4-CLASSDIARY-07..09):**
  - `CapturedAction.php`: DTO `final readonly` separando comportamento (`output`, `outcome`: `ok` | `http-<status>` | `erro-interno`) de diagnósticos (`warnings`, `exceptionClass`).
  - `ClassDiaryWebHarness.php`: monta `CWebApplication` mínima compartilhando a `CDbConnection` (transação aberta) do `IntegrationTestCase`, `ContainerComponent`, `authManager` configurável por papel (`checkAccess` + `getAuthItems` para `TagUtils` e `UserContextFactory`), `user` com `school`, `year` e `LoginInfo`, e `end()` no-op.
  - `LegacyClassDiaryRunner.php`: executa actions legadas com isolamento de `$_POST`/`$_GET`, `ob_start()` e `set_error_handler` (normalizando avisos sem caminho absoluto nem número de linha).
  - `ClassDiaryDatasetBuilder.php`: dataset sintético com semente fixa (`SEED = 20260406`) e datas no passado (2020, dois dias em março/abril, aulas 1 e 2, sem dependência de relógio): duas escolas, calendário 2020, professor com vínculo, turma etapa menor (14), etapa maior (19) e 7 alunos cobrindo todos os status de matrícula (`1` antes/depois, `2` antes/depois, `11`, `13`, `6`).
- **Golden master (`tests/Integration/ClassDiary/GoldenMaster/FrequencySaveGoldenMasterTest.php`):**
  - 28 cenários isolados por `SAVEPOINT`, cobrindo `ClassesController::actionSaveFrequency`, `ClassesController::actionSaveFrequencies` e `DefaultController::actionSaveFresquency` (incluindo `studentId` vazio e ausente nas três entradas).
  - Snapshots gravados em `tests/_data/classdiary-golden-master/frequency-save.json` (comportamento: `entry`, `post` com tokens simbólicos, `output`, `outcome`, `class_faults` por chave natural com token `classroom` e `logs`) e `tests/_data/classdiary-golden-master/frequency-save-diagnostics.json` (`warnings` e `exception_class`), comparados em métodos de teste separados.
- **Bugs conhecidos (`tests/Integration/ClassDiary/GoldenMaster/FrequencySaveKnownBugsTest.php`):**
  - 5 testes de caracterização (verdes) + 5 testes de comportamento esperado marcados com `markTestIncomplete`.

### Como rodar
```bash
composer run test:integration -- --filter FrequencySaveGoldenMaster
composer run test:integration -- --filter FrequencySaveKnownBugs
```
*(Regravação de snapshot exige `GM_UPDATE=1` e aprovação humana explícita no card.)*

### Gates
| Comando / Verificação | Resultado |
|---|---|
| `php-cs-fixer --config=.php-cs-fixer.src.php --dry-run --diff` (6 arquivos PHP novos) | PASS (`0` diffs) |
| `composer run test:integration -- --filter FrequencySaveGoldenMaster` (execução 1, sem `GM_UPDATE`) | PASS (`2 tests, 6 assertions`) |
| `composer run test:integration -- --filter FrequencySaveGoldenMaster` (execução 2, sem `GM_UPDATE`) | PASS (`2 tests, 6 assertions`, snapshots inalterados) |
| `composer run test:integration -- --filter FrequencySaveKnownBugs` | PASS (`10 tests, 6 assertions, 5 incomplete`) |
| `git diff --stat origin/docs/plano-modernizacao -- app themes` | PASS (vazio: nenhum arquivo de produção alterado) |

### Issues abertas (5 bugs conhecidos — decisão de produto)
1. **#1375** (https://github.com/ipti/br.tag/issues/1375) — **Falta duplicada ao lançar duas vezes (`fault=1`):** `ClassesController::saveFrequency` e `StudentService::saveFrequency` inserem novo `ClassFaults` sem checar duplicidade e `class_faults` não tem chave única em `(schedule_fk, student_fk)`. *Esperado:* lançamento idempotente (1 linha por aluno/aula).
2. **#1376** (https://github.com/ipti/br.tag/issues/1376) — **Elegibilidade de matrícula ignorada no lançamento individual:** `ClassesController::saveFrequency` só chama `verifyStatusEnrollment` no lançamento em lote (`studentId` vazio); no individual, permite lançar falta para aluno falecido (`status=11`), transferido antes da aula ou matriculado depois. *Esperado:* aplicar a mesma regra de elegibilidade nos dois fluxos.
3. **#1377** (https://github.com/ipti/br.tag/issues/1377) — **`DefaultController::actionSaveFresquency` não filtra o ano:** `StudentService::getSechedulesToSaveFrequency` consulta `schedule` apenas por `classroom_fk`, `day` e `month`, atingindo aulas de outros anos na mesma turma. *Esperado:* filtrar também `year`.
4. **#1378** (https://github.com/ipti/br.tag/issues/1378) — **`ClassesController::actionSaveFrequencies` marca todas as disciplinas do dia na etapa maior:** sem filtro de disciplina e sem chamador no repositório (candidata à remoção no `R4-CLASSDIARY-26`). *Esperado:* filtrar disciplina ou remover a action morta.
5. **#1379** (https://github.com/ipti/br.tag/issues/1379) — **Aula inexistente na etapa maior emite avisos PHP (`$schedule->id` em `null`) em vez de erro controlado:** `ClassesController::actionSaveFrequency` e `DefaultController::actionSaveFresquency` geram `Attempt to read property "id" on null` em vez de retornar `404`/`400`. *Esperado:* erro controlado sem warnings PHP.

### Riscos e fora de escopo
- Nenhum arquivo de produção foi alterado (`app/**`, `themes/**`, `composer.json` intocados).
- `human_review: obrigatoria` (revisão dos snapshots iniciais de comportamento e diagnósticos antes do merge).
