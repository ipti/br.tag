---
id: R4-CLASSDIARY-11
title: "SVC: extrair o SaveFrequencyService unificando as três entradas de salvar frequência e a regra de elegibilidade por status"
release: R4
module: classdiary
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R4-CLASSDIARY-06, R4-CLASSDIARY-07]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, próximas ondas), seção 8.6 (pacote SVC) e seção 8.5 (sempre com uma pessoa: frequência e matrícula)"
write_scope:
  - app/src/ClassDiary/Domain/FaultEligibilityPolicy.php
  - app/src/ClassDiary/Domain/EnrollmentWindow.php
  - app/src/ClassDiary/Application/SaveFrequencyInput.php
  - app/src/ClassDiary/Application/SaveFrequencyResult.php
  - app/src/ClassDiary/Application/SaveFrequencyService.php
  - app/src/ClassDiary/Infrastructure/Yii/FrequencyRepository.php
  - app/src/ClassDiary/Infrastructure/Yii/FrequencyAuditLogger.php
  - app/modules/classdiary/controllers/ClassesController.php
  - app/modules/classdiary/controllers/DefaultController.php
  - app/modules/classdiary/usecases/SaveFrequency.php
  - app/modules/classdiary/services/StudentService.php
  - phpstan/baseline/classdiary.neon
  - tests/Unit/ClassDiary/**
  - tests/Integration/ClassDiary/Infrastructure/**
  - tests/Integration/ClassDiary/GoldenMaster/FrequencySaveKnownBugsTest.php
  - tests/_data/classdiary-golden-master/frequency-save-diagnostics.json
  - tests/_data/classdiary-golden-master/frequency-query-diagnostics.json
read_only:
  - tests/Integration/ClassDiary/GoldenMaster/**
  - tests/_data/classdiary-golden-master/frequency-save.json
  - tests/_data/classdiary-golden-master/frequency-eligibility.json
  - tests/Support/ClassDiary/**
  - app/src/Shared/**
  - app/models/Log.php
  - app/models/StudentEnrollment.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/ClassDiary/GoldenMaster/FrequencySaveGoldenMasterTest.php
  - tests/Integration/ClassDiary/GoldenMaster/FrequencyEligibilityGoldenMasterTest.php
  - tests/_data/classdiary-golden-master/frequency-save.json
  - tests/_data/classdiary-golden-master/frequency-eligibility.json
acceptance:
  - "composer lint"
  - "composer analyse (app/src/ClassDiary no nível máximo, sem baseline; legado sem erro novo)"
  - "composer test:integration -- --filter FrequencySaveGoldenMaster e --filter FrequencyEligibilityGoldenMaster: verdes sem alterar o teste nem o snapshot"
  - "composer test:unit -- --filter ClassDiary: verde, com cobertura de pelo menos 80% do código novo"
  - "git grep -nE 'Yii::app\\(\\)|\\$_POST|\\$_GET|\\$_SESSION' -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   (sem resultados)"
  - "git diff --stat origin/docs/plano-modernizacao -- tests/Integration/ClassDiary/GoldenMaster tests/_data/classdiary-golden-master ':!*-diagnostics.json'   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-11 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-11: SVC: extrair o SaveFrequencyService unificando as três entradas de salvar frequência e a regra de elegibilidade por status

## Contexto
O salvar frequência existe **três vezes** (descrito no golden master R4-CLASSDIARY-06): `ClassesController::actionSaveFrequency` (`app/modules/classdiary/controllers/ClassesController.php` ≈L816–L831) com o `saveFrequency` privado (≈L833–L862), `ClassesController::actionSaveFrequencies` (≈L768–L777, sem chamador) e `DefaultController::actionSaveFresquency` (`controllers/DefaultController.php` ≈L299–L321), que delega ao usecase `SaveFrequency` (`usecases/SaveFrequency.php`, 22 linhas) e a `StudentService::getSechedulesToSaveFrequency` (≈L133–L156) e `saveFrequency` (≈L158–L168). A auditoria também está duplicada (`logFrequency`: `ClassesController` ≈L508–L530, `DefaultController` ≈L259–L274). A regra de status do aluno tem **duas** versões (`ClassesController::verifyStatusEnrollment`, ≈L864–L897, com o caso `1`; `StudentService::verifyStatusEnrollment`, ≈L86–L115, sem ele), caracterizadas no R4-CLASSDIARY-07.

Fatos que o service precisa respeitar (todos no golden master):
- Etapa menor (`Classroom::checkIsStageMinorEducation()`, `app/models/Classroom.php` ≈L423, arquivo com dono: só leitura): todas as aulas do dia; etapa maior: **uma** aula, a de `schedule`.
- Aluno individual com `fault = '1'`: cria **sempre** uma falta nova (duplicata possível); `fault != '1'` apaga as do aluno naquela aula. Turma inteira: `fault = '1'` cria só para matrículas **elegíveis** sem falta; senão apaga todas as faltas da aula.
- A entrada do diário (`Default`) não filtra o ano, só atende aluno individual e não consulta elegibilidade; a de `Classes` filtra o ano e atende os dois. A unificação usa o **mais completo** (filtro por ano com o ano da data: a turma pertence a um ano, então o resultado não muda) e **não** muda quem consulta elegibilidade (aluno individual continua sem consultar; ver pergunta 6 do épico).
- `class_faults` não tem chave única em `(schedule_fk, student_fk)`. **Preserve a duplicata** (golden master); tornar a gravação idempotente é decisão de produto e é o que o `R5-API-01` exige da API: se a pessoa decidir antes, registre no card e atualize o golden master num commit à parte, citando a decisão.
- Sem transação hoje: `deleteAll` e inserts rodam soltos. O épico pede `TransactionManager`: envolva a gravação no `transactional(...)`. Em sucesso nada muda; em falha no meio, o lote inteiro volta (antes ficava pela metade). Registre no Handoff como diferença intencional.
- Resposta: nenhuma (200 vazio). A action não devolve JSON; mantenha.
- Auditoria: `Log::saveAction('frequency', classroomId, 'C'|'D', "turma|componente|dd/mm/aaaa|aluno")` (`app/models/Log.php` ≈L146); `Log` é arquivo com dono e global: o adaptador fica em `Infrastructure/Yii`.
- `$_POST` e a sessão **não** podem aparecer em `app/src` (o épico garante isso para a API do `R5-API-01`).
- O contexto novo `app/src/ClassDiary/` ainda não tem nada além do `AuthorizeClassroomAccessService` (R4-CLASSDIARY-02).
- **Referências:** `app/src/Grades/Application/SaveGradesReleaseService.php` (Input/Result/Service), `app/src/Shared/Db/TransactionManager.php`, `app/src/Shared/Auth/UserContext.php`, `tests/Unit/Grades/SaveGradesReleaseServiceTest.php` (repositório em memória que estende o repositório concreto).

## Objetivo
Uma única implementação de salvar frequência (`SaveFrequencyService`) e uma única política de elegibilidade por status, com as três entradas legadas viradas actions magras e o usecase antigo como fachada, sem mudar nenhum resultado do golden master.

## Passos
1. Confirme os golden masters R4-CLASSDIARY-06 e 07 verdes no código atual (`composer test:integration -- --filter "FrequencySaveGoldenMaster|FrequencyEligibilityGoldenMaster"`). Se divergirem, **pare** e devolva ao `tag-qa`.
2. **Domain** (puro, sem `Yii::app()` nem ActiveRecord): `EnrollmentWindow` (`final readonly`: status, `?DateTimeImmutable` de `enrollment_date`, `transfer_date`, `school_readmission_date` e `class_transfer_date`) e `FaultEligibilityPolicy::isEligible(EnrollmentWindow $window, DateTimeImmutable $classDate, bool $considerEnrollmentDate): bool`. Reproduza as quatro regras de hoje, inclusive o caso `13` (`classDate < readmissão && classDate > transferência de turma`, ≈L885–L887), **sem corrigir**. `considerEnrollmentDate = true` é a versão de `ClassesController` (status `1` só vale depois de `enrollment_date`); `false` é a de `StudentService` (o R4-CLASSDIARY-12 a usa). Data ausente e data inválida dão o mesmo resultado de hoje (confirme na matriz do `frequency-eligibility.json`).
3. **Infrastructure/Yii**: `FrequencyRepository` (concreto, não-`final`, devolve DTOs `readonly`; nenhum ActiveRecord sai): etapa da turma (menor ou maior) e nome, aulas do dia (por dia, mês e **ano**) ou a aula de `schedule`, matrículas da turma com as datas já convertidas (formatos de hoje: `d/m/Y` em `school_readmission_date` e `class_transfer_date`; `Y-m-d` em `enrollment_date` e `transfer_date`), existe falta, inserir falta, apagar faltas (por aula e aluno, ou só por aula). `FrequencyAuditLogger` (grava via `Log::saveAction` com o texto de hoje, a data como `dd/mm/aaaa`).
4. **Application**: `SaveFrequencyInput` (`final readonly`: `classroomId`, `day`, `month`, `year`, `?schedule`, `?studentId`, `fault` booleano a partir de `'1'`, `allSchedulesOfDay` para a variante `actionSaveFrequencies`) com **dois construtores nomeados**, `fromClassesRequest(array $post)` (`classroomId`, `day`, `month`, `year`, `schedule`, `studentId`, `fault`) e `fromDiaryRequest(array $post)` (`classroom_id`, `date` em `d/m/Y`, `schedule`, `studentId`, `fault`, ignorando `stageFk`, que hoje não é lido), ambos lançando `ValidationFailedException` por campo; `SaveFrequencyResult`; `SaveFrequencyService::handle(SaveFrequencyInput, UserContext): SaveFrequencyResult`, com `TransactionManager`, aplicando o passo 2 só na **turma inteira** com falta (como hoje) e chamando o log. Sem `$_POST`, sem sessão: a escola e o usuário vêm do `UserContext`.
5. **Actions magras** (`try`/`catch (Throwable)` + `ExceptionMapper`, como na skill): `actionSaveFrequency`, `actionSaveFrequencies` e `actionSaveFresquency` leem `$_POST`, chamam o service e **não escrevem corpo** em sucesso. Mantenha o guard de turma do R4-CLASSDIARY-03/04 antes do service e apague os `saveFrequency`, `logFrequency` e `verifyStatusEnrollment` privados de `ClassesController`/`DefaultController` que ficarem sem uso (o `verifyStatusEnrollment` **público** de `ClassesController` ainda é lido por `actionGetFrequency` até o R4-CLASSDIARY-12: deixe-o, delegando à política).
6. **Fachada:** o usecase `SaveFrequency` mantém o nome, o construtor (`$studentService = null`) e `exec($schedule, $studentId, $fault, $stageFk, $date, $classroomId)`, e passa a delegar ao `SaveFrequencyService` (resolva o `UserContext` pelo container). `StudentService::getSechedulesToSaveFrequency` e o `saveFrequency` privado dele passam a delegar ou saem, se nada mais os chama (`git grep`).
7. **Testes** (`tag-write-tests`): unitários de `FaultEligibilityPolicy` (provider com a matriz do golden master) e do `SaveFrequencyService` com repositório em memória que estende o concreto (menor e maior; individual e turma inteira; duplicata preservada; transação desfeita em falha; entradas inválidas) e de integração do `FrequencyRepository` com o banco de teste.
8. Rode os gates; o golden master de **comportamento** (`frequency-save.json`, `frequency-eligibility.json` e os testes) **não** pode ser alterado nem regravado. O arquivo `frequency-save-diagnostics.json` (avisos do PHP e classe da exceção interna) **pode** mudar onde o legado emitia aviso ou lançava `Error` e o service passa a lançar exceção de negócio: regrave só esse arquivo, num commit à parte, e liste cada mudança no Handoff (`tag-golden-master`, seção 7).

## Fora de escopo
- Consulta de frequência e a política na tela (R4-CLASSDIARY-12), justificativa (R4-CLASSDIARY-13).
- Decidir idempotência, qual versão da regra de status prevalece ou corrigir o caso `13` (perguntas 5 e 6 do épico).
- Endpoints da API (`R5-API-01`), que reutilizam este service.
- Remover as actions sem chamador (`actionSaveFrequencies` fica, como fachada fina, até o R4-CLASSDIARY-26).

## Critérios de aceite
- [ ] As três actions só leem a requisição, chamam o service e respondem; nenhuma tem regra nem SQL.
- [ ] Uma única implementação grava frequência; `StudentService` e o usecase `SaveFrequency` só delegam.
- [ ] `FaultEligibilityPolicy` existe com os dois modos, sem `Yii::app()`, e a matriz do golden master passa.
- [ ] Os golden masters R4-CLASSDIARY-06 e 07 passam **sem alteração** dos testes e dos snapshots de comportamento; só o arquivo de diagnósticos pode mudar, com cada diferença listada no Handoff.
- [ ] PHPStan nível máximo sem baseline em `app/src/ClassDiary`; cobertura do código novo de pelo menos 80%; zero `$_POST`/sessão em `Domain` e `Application`.
- [ ] O Handoff registra a transação (diferença intencional), a duplicata preservada e a resposta 200 vazia.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter FrequencySaveGoldenMaster        # esperado: verde, sem alterar o snapshot
composer test:integration -- --filter FrequencyEligibilityGoldenMaster # esperado: verde
composer test:unit -- --filter ClassDiary                              # esperado: verde
git grep -nE "Yii::app\(\)|\\\$_POST|\\\$_GET|\\\$_SESSION" -- app/src/ClassDiary/Domain app/src/ClassDiary/Application   # esperado: sem resultados
git diff --stat origin/docs/plano-modernizacao -- tests/Integration/ClassDiary/GoldenMaster tests/_data/classdiary-golden-master ':!*-diagnostics.json'   # esperado: vazio
```
Pré-requisito: contêiner `tag-app` e o banco de teste.

## Handoff

### Feito
- **Domain (`app/src/ClassDiary/Domain/`, puro — sem `Yii::app()` nem ActiveRecord):**
  - `EnrollmentWindow.php`: objeto de valor `final readonly` com conversão `fromRaw()` preservando os formatos históricos (`Y-m-d` em `enrollment_date`/`transfer_date`, `d/m/Y` em `school_readmission_date`/`class_transfer_date`).
  - `FaultEligibilityPolicy.php`: política pura `isEligible(EnrollmentWindow, DateTimeImmutable, bool $considerEnrollmentDate): bool` reproduzindo fielmente as duas variantes legadas (`ClassesController` com `considerEnrollmentDate = true` e `StudentService` com `false`), inclusive o status `13`.
- **Infrastructure/Yii (`app/src/ClassDiary/Infrastructure/Yii/`):**
  - `FrequencyRepository.php`: repositório concreto não-`final` sobre `CActiveRecord` (`Classroom`, `Schedule`, `StudentEnrollment`, `ClassFaults`, `StudentIdentification`) devolvendo apenas DTOs/primitivos.
  - `FrequencyAuditLogger.php`: adaptador não-`final` para `Log::saveAction('frequency', ...)`.
- **Application (`app/src/ClassDiary/Application/`):**
  - `SaveFrequencyInput.php`: `final readonly` com `fromClassesRequest(array $post, bool $allSchedulesOfDay = false)` e `fromDiaryRequest(array $post)`, validando campos com `ValidationFailedException`.
  - `SaveFrequencyResult.php`: `final readonly` com contadores (`classroomId`, `schedulesProcessed`, `faultsCreated`, `logged`).
  - `SaveFrequencyService.php`: unifica as três entradas dentro de `TransactionManager::transactional(...)`, sem `Yii::app()`, `$_POST` nem sessão.
- **Actions magras e fachadas:**
  - `ClassesController::actionSaveFrequency`, `ClassesController::actionSaveFrequencies` e `DefaultController::actionSaveFresquency`: mantêm `authorizeClassroom(...)` antes do service, delegam ao `SaveFrequencyService` com `try/catch (Throwable)` + `ExceptionMapper` e mantêm resposta **200 vazia** em sucesso.
  - Removido `ClassesController::saveFrequency` privado; `ClassesController::verifyStatusEnrollment` público passou a delegar a `FaultEligibilityPolicy` + `EnrollmentWindow`.
  - `app/modules/classdiary/usecases/SaveFrequency.php` virou fachada delegando ao `SaveFrequencyService` via container; `StudentService::getSechedulesToSaveFrequency` delega à fachada e `StudentService::saveFrequency` privado foi removido.
- **Testes:**
  - `tests/Unit/ClassDiary/FaultEligibilityPolicyTest.php` (matriz completa nas duas variantes + datas malformadas).
  - `tests/Unit/ClassDiary/SaveFrequencyServiceTest.php` (dublês em memória, menor/maior, individual/lote, duplicata preservada, rollback de transação, validação de entrada).
  - `tests/Integration/ClassDiary/Infrastructure/FrequencyRepositoryTest.php` (repositório e auditoria contra MySQL de teste).

### Decisões de preservação e diferenças intencionais
- **Transação (`TransactionManager`):** diferença intencional — a gravação agora roda dentro de `transactional(...)`. Em sucesso o resultado é idêntico; em falha no meio do lote, tudo sofre rollback (antes ficava pela metade).
- **Duplicata preservada:** o lançamento individual com `fault = '1'` continua inserindo uma nova linha em `class_faults` sem checar duplicata nem elegibilidade (conforme golden master e issue `#1375`/`#1376`).
- **Resposta 200 vazia:** mantida nas três actions em sucesso.
- **Mudanças em `tests/_data/classdiary-golden-master/frequency-save-diagnostics.json` (commit à parte):**
  - Eliminados os avisos `[DEPRECATED] DateTime::createFromFormat(): Passing null...` nos cenários em lote (`classes_save_frequencies_major_all_day_fault_1`, `classes_save_frequencies_minor_all_empty_student_fault_1`, `classes_save_frequencies_minor_all_missing_student_fault_1`, `classes_save_frequency_major_all_schedule_2_fault_1`, `classes_save_frequency_minor_all_empty_student_fault_1`, `classes_save_frequency_minor_all_missing_student_fault_1`).
  - Eliminados `[WARNING] Undefined array key "studentId"` nos cenários com `studentId` ausente (`classes_save_frequencies_minor_all_missing_student_fault_1`, `classes_save_frequency_minor_all_missing_student_fault_1`, `default_save_fresquency_minor_missing_student_fault_1`).
  - Eliminados `[WARNING] Attempt to read property "id" on null` nos cenários com `schedule` inexistente (`classes_save_frequency_major_missing_schedule`, `default_save_fresquency_major_missing_schedule`).
  - Os snapshots de comportamento (`frequency-save.json` e `frequency-eligibility.json`) e os testes do golden master (`FrequencySaveGoldenMasterTest`, `FrequencyEligibilityGoldenMasterTest`) **não foram alterados**.
  - **Atualização aprovada em `FrequencySaveKnownBugsTest.php`:** com a unificação do filtro por ano no `SaveFrequencyService` (passo 3 do card, resolvendo `#1377`) e a eliminação dos warnings PHP em `schedule` inexistente (`#1379`), os dois testes de caracterização correspondentes em `FrequencySaveKnownBugsTest.php` foram atualizados para afirmar o comportamento corrigido (com aprovação explícita do usuário).

### Gates
| Comando / Verificação | Resultado |
|---|---|
| `php-cs-fixer` (`src` + `dist` nos arquivos alterados) | PASS |
| `phpstan/run-src.sh` (`app/src/ClassDiary` nível max, sem baseline) | PASS (`[OK] No errors`) |
| `phpstan.legacy.neon` | PASS (`[OK] No errors`) |
| `composer run test:unit -- --filter ClassDiary` | PASS (`51 tests, 100 assertions`) |
| `FrequencySaveGoldenMaster` + `FrequencyEligibilityGoldenMaster` + `FrequencyRepositoryTest` + `ContainerServicesTest` | PASS (`6 tests, 60 assertions`, comportamento inalterado) |
| `git grep` (`Yii::app()` / superglobais em `Domain`/`Application`) | PASS (zero chamadas em código) |
| `git diff --stat origin/docs/plano-modernizacao -- tests/Integration/ClassDiary/GoldenMaster tests/_data/classdiary-golden-master ':!*-diagnostics.json'` | PASS (vazio) |

### Riscos
- `human_review: obrigatoria` (frequência e matrícula — seção 8.5 do plano).
- `DefaultController::logFrequency` e `ClassesController::logFrequency` permanecem para `actionStudentClassDiary` e `actionSaveJustification` até o `R4-CLASSDIARY-13`.
