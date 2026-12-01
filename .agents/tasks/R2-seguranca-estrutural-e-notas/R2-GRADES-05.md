---
id: R2-GRADES-05
title: "Criar o RecalculateFinalMediaService, os repositórios e a actionCalculateFinalMedia magra"
release: R2
module: grades
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R2-GRADES-03, R2-GRADES-04]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, extração 4 e action magra) e seção 2 (bugs de negócio)"
write_scope:
  - app/src/Grades/**
  - phpstan/baseline/grades.neon
  - tests/Unit/Grades/**
  - tests/Integration/Grades/Infrastructure/**
  - app/modules/grades/controllers/DefaultController.php
  - app/modules/grades/usecases/CalculateFinalMediaUsecase.php
  - app/modules/grades/usecases/ChageStudentStatusByGradeUsecase.php
read_only:
  - app/src/Shared/**
  - app/components/Controller.php
  - app/modules/grades/resources/**
  - app/modules/classdiary/services/DiaryEntryLock.php
  - tests/Integration/Grades/GoldenMaster/**
forbidden:
  - composer.json
  - app/config/main.php
  - app/components/Controller.php
  - app/models/**
  - themes/**
  - "phpstan*.neon"
  - tests/Integration/Grades/GoldenMaster/**
  - tests/_data/grades-golden-master/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "composer test:unit -- --filter Grades"
  - "composer test:integration -- --filter Grades"
  - "Cobertura do código novo em app/src/Grades de pelo menos 80%"
---

# R2-GRADES-05: Criar o RecalculateFinalMediaService, os repositórios e a actionCalculateFinalMedia magra

## Contexto
`DefaultController::actionCalculateFinalMedia` (`app/modules/grades/controllers/DefaultController.php` ≈L765–827) é a action que o botão "calcular média" chama. Ela faz tudo: trava, regra, matrículas, frequência, usecases, transação e erro.

Fatos verificados:
- **Trava:** `DiaryEntryLock::assertUnlocked` fica **fora** do `try` (≈L768).
- **Regra da turma:** a `CDbCriteria` com join em `grade_rules_vs_edcenso_stage_vs_modality` e `classroom_vs_grade_rules` (≈L781–787) se repete em `actionClassClosure` (≈L711–717) e em `CalculateGradeResultsUsecase` (≈L27–35). **Cuidado:** `actionSaveGradesRelease` (≈L316) acha a regra por `findByAttributes(['edcenso_stage_vs_modality_fk' => ...])`, que é outra consulta. Não unifique em silêncio.
- **Matrículas:** em turma multietapa com `isClassroomStage == 0` filtra por etapa (≈L790–800).
- **Por matrícula (≈L801–821):** `GetGradeUnitiesByDisciplineUsecase`, `GetStudentGradesResultUsecase`, frequência (por disciplina ou total, conforme `TagUtils::isStageMinorEducation`, ≈L810–815), `CalculateFinalMediaUsecase` e, só se `rule_type === 'N'`, `ChageStudentStatusByGradeUsecase`.
- **O erro some:** `catch (Exception $e)` faz `rollback`, `TLog::error` e termina sem resposta, ou seja, **200 com corpo vazio** (≈L823–826). `Error` (`DivisionByZeroError`, `TypeError`) **não** é `Exception`: escapa do `catch` e vira 500 em branco, porque `config.php` ≈L36–37 desliga o exception handler em produção.
- **JS que chama a action:** `app/modules/grades/resources/legacy/grades/_initialization.js` ≈L195–218 e `.../legacy/gradesRelease/_initialization.js` ≈L306–333. Os dois já têm `error:`, com mensagem específica para 403 e genérica para o resto, então tratam resposta não-200. O segundo envia `classroomId` e `disciplineId`, e a action lê `classroom` e `discipline`. `js/enrollment/gradesRelease/_initialization.js` ≈L311 chama outra action (`grades/entry/calculateFinalMedia`).
- **Contratos:** o plano (seção 8.1) fixa `UserContext`, `ExceptionMapper`, `TransactionManager` e `Controller::service()`, `userContext()` e `renderJson()` como contratos do coordenador. **Confirmar:** que eles existem. Se faltar algum, **pare** e abra card de contrato.

## Objetivo
O recálculo da média final é um service com testes, a action fica magra, e uma falha volta com o status HTTP certo em vez de 200 vazio.

## Passos
1. Confirme os contratos acima e o golden master verde. `Controller.php` tem dono: não o edite.
2. `GradeRulesRepository::forClassroomStage(int $classroomId, int $stage): GradeRulesData` com a `CDbCriteria` da ≈L781–787 (parâmetros ligados) e `GradeResultRepository` (leitura e gravação de `grade_results` por matrícula e disciplina). Eles devolvem DTOs; nenhum ActiveRecord sai de `Infrastructure/Yii`.
3. `RecalculateFinalMediaInput::fromArray()` valida `classroom`, `stage` (vazio vale a etapa da turma, ≈L777–779), `discipline` e `isClassroomStage` e lança `ValidationFailed` com os erros por campo. `RecalculateFinalMediaService::handle(Input, UserContext): Result` roda o fluxo por matrícula com `FinalMediaPolicy` e `SituationPolicy` (a persistência continua pelas fachadas dos usecases, se for mais seguro), dentro de `TransactionManager::transactional()`. Reproduza a frequência e a regra `rule_type === 'N'`.
4. Falhas: o service **não** engole exceção. Mapeie pelo `ExceptionMapper` (404, 422, 403, 409; o resto 500 com Sentry) e registre a decisão para `DivisionByZeroError` (pesos somando zero) e `UndefinedRuleTypeException`, que hoje chegam como 500 em branco. Decida com a pessoa revisora.
5. A trava (`DiaryEntryLock::assertUnlocked`) fica na action, como hoje (usa `CHttpException`).
6. A action: `service(...)->handle(Input::fromArray(...), $this->userContext())` e `renderJson(['valid' => true])`. O corpo antes era vazio e o JS ignora `data`.
7. Registre no Handoff, sem alterar o JS (que é do módulo): o que precisa mudar. Em especial: o 403 e o erro genérico já são tratados; um 401 cai no `ajaxError` do `common.js`; o desencontro `classroomId` × `classroom` do `gradesRelease`.
8. Fachadas: `CalculateFinalMediaUsecase` e `ChageStudentStatusByGradeUsecase` seguem funcionando para os outros chamadores.
9. Testes: unitários do service com repositórios em memória (sucesso, regra `C` sem status, turma multietapa, falha no meio com rollback, input inválido); integração dos repositórios; golden master verde.

## Fora de escopo
- `actionSaveGradesRelease` (R2-GRADES-06) e `actionClassClosure` (R2-GRADES-07).
- Editar o JS do módulo e o `EntryController`.
- Unificar as duas consultas de regra de nota.
- Corrigir os bugs da seção 2 do plano.

## Critérios de aceite
- [x] `actionCalculateFinalMedia` tem só leitura da entrada, chamada ao service e resposta.
- [x] Uma falha no cálculo responde com status 4xx ou 5xx e **desfaz** a transação; nenhum caminho devolve 200 vazio.
- [x] A consulta da regra por turma e etapa existe uma só vez no repositório, parametrizada.
- [x] O golden master passa sem alteração; cobertura do código novo de pelo menos 80%.
- [x] O Handoff lista o que o JS precisa mudar (ou que nada precisa).

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Grades
composer test:integration -- --filter Grades
curl -i -X POST -b "PHPSESSID=<sessão>" "http://localhost/?r=grades/default/calculateFinalMedia" -d "classroom=<turma>&stage=&discipline=<disciplina>&isClassroomStage=0"
# esperado: 200 com {"valid":true}; com disciplina inválida, 4xx ou 5xx (antes: 200 vazio)
```
- Confirmar: qual view carrega `legacy/gradesRelease/_initialization.js` e se o botão `#close-grades-diary` chega à action com parâmetros errados.
- Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar.

## Handoff

### O que foi entregue (branch `task/R2-GRADES-05`)
- **Ajuste de `write_scope` aprovado antes da execução:** expandido para `app/src/Grades/**` (seguindo `R3-FOODS-02.md`, para permitir DTOs puros `readonly` sem arrays soltos) e `phpstan/baseline/grades.neon` (necessário porque `phpstan.legacy.neon` usa `reportUnmatchedIgnoredErrors: true` e a limpeza de `DefaultController::actionCalculateFinalMedia` reduziu 7 ocorrências herdadas de `Classroom::$id`, `$edcenso_stage_vs_modality_fk` e `$activeStudentEnrollments`).
- **DTOs puros de domínio (`app/src/Grades/Domain/`):**
  - `ClassroomStageContext.php`
  - `GradeRulesData.php`
  - `EnrollmentGradeContext.php`
  - `GradeResultData.php`
- **Camada de Aplicação (`app/src/Grades/Application/`):**
  - `RecalculateFinalMediaInput.php`: DTO `final readonly` com `fromArray()`, validando `classroom`, `discipline`, `stage` (opcional; vazio vira `null` e usa a etapa da turma) e `isClassroomStage` (`bool`), lançando `ValidationFailedException` com erros por campo.
  - `RecalculateFinalMediaResult.php`: DTO `final readonly` (`classroomId`, `stageId`, `disciplineId`, `processedEnrollments`, `valid`).
  - `RecalculateFinalMediaService.php`: `handle(Input, UserContext): Result` executando dentro de `TransactionManager::transactional()` com `FinalMediaPolicy`, `SituationPolicy`, `GradeRulesRepository` e `GradeResultRepository`; sem `Yii::app()`, sem ActiveRecord e sem engolir exceções. Resolvido automaticamente pelo container PHP-DI (`ContainerServicesTest` verde sem tocar `ContainerFactory`).
- **Repositórios Yii (`app/src/Grades/Infrastructure/Yii/`):**
  - `GradeRulesRepository.php`: `findClassroomContext()` e `forClassroomStage()` (consulta única e parametrizada com `CDbCriteria` + carga determinística `ORDER BY gu.id ASC` de unidades, pesos e RF); devolve apenas DTOs `readonly`.
  - `GradeResultRepository.php`: `findActiveEnrollmentsForCalculation()`, `findOrCreateForEnrollmentDiscipline()` (inclui nota da unidade `RF`), `saveFinalMedia()`, `saveFinalRecoveryMedia()`, `saveSituation()` e `syncEnrollmentStatus()` (replica `ChangeEnrollmentStatusUsecase` sem o warning de `$this->gradeResult->status`); devolve apenas DTOs `readonly`.
- **Action magra e baseline:**
  - `app/modules/grades/controllers/DefaultController.php`: `actionCalculateFinalMedia()` reduzida a leitura de `$_POST` via `RecalculateFinalMediaInput::fromArray()`, chamada ao `RecalculateFinalMediaService`, `renderJson(['valid' => $result->valid])` e `catch (Throwable)` via `ExceptionMapper::map()` + `renderJson($error->body, $error->status)` (nunca mais devolve 200 vazio).
  - `phpstan/baseline/grades.neon`: decrementadas apenas as 3 entradas removidas de `DefaultController.php` (`activeStudentEnrollments` 3->1, `edcenso_stage_vs_modality_fk` 11->9, `id` 7->4).
- **Fachadas preservadas:** `CalculateFinalMediaUsecase` e `ChageStudentStatusByGradeUsecase` permanecem intactas e funcionando para todos os outros chamadores (`actionSaveGradesRelease`, `actionClassClosure`, `EntryController`) e para o golden master.
- **Testes novos:**
  - `tests/Unit/Grades/RecalculateFinalMediaInputTest.php`
  - `tests/Unit/Grades/RecalculateFinalMediaServiceTest.php` (fakes em memória + `FakeTransactionManager` + verificação do `ExceptionMapper` com `SpyExceptionReporter`)
  - `tests/Integration/Grades/Infrastructure/GradeRulesRepositoryTest.php`
  - `tests/Integration/Grades/Infrastructure/GradeResultRepositoryTest.php` (inclui teste ponta a ponta de `RecalculateFinalMediaService` com `YiiTransactionManager`)

### Decisões de preservação e fatos verificados
1. **`DiaryEntryLock`:** não existe na branch `docs/plano-modernizacao` (`app/modules/classdiary/services/DiaryEntryLock.php` ausente no repositório) e `DefaultController::actionCalculateFinalMedia` não tinha trava; nada foi inventado.
2. **Decisão aprovada sobre `DivisionByZeroError` e `UndefinedRuleTypeException` (Passo 4):**
   - `DivisionByZeroError` (pesos da RF somando zero) continua propagando do domínio/service, desfaz a transação e é traduzido pelo `ExceptionMapper` para **HTTP 500 `internal_error`** com envio ao Sentry (nunca mais 200 vazio nem página em branco; golden master `14b` preservado).
   - `UndefinedRuleTypeException` não ocorre no fluxo de `actionCalculateFinalMedia` (é lançada apenas por `CalculateGradeResultsUsecase`, escopo de `R2-GRADES-06`/`07`).
3. **Paridade com o legado preservada:**
   - Regra `rule_type !== 'N'` calcula e salva `final_media`, mas não altera `situation` nem `student_enrollment.status`.
   - Turma multietapa filtra matrículas pela etapa informada apenas quando `isClassroomStage` é falso.
   - Anos iniciais (`TagUtils::isStageMinorEducation`) usam `totalStudentEnrolmentFrequency()`; demais etapas usam `studentEnrolmentFrequencyPerDiscipline($disciplineId)`.
   - Frequência legada (`null`, `0`, `0.0`, `''` -> `null`; `'0'` -> `0.0`), status de matrícula não permitido preservado em `grade_results.situation`, notas incompletas gravando `MATRICULADO`, e `approvationMedia ?? -INF` na `SituationPolicy` foram mantidos fiéis até decisão em `R2-GRADES-08`.
   - `saveFinalMedia` continua persistindo antes de `calculateFinalRecovery`.
4. **Acesso / 401 vs 403:** em requisições AJAX de visitante, `Controller::init()` (`app/components/Controller.php:61-66`) já intercepta e devolve `401` antes da action; `accessRules()` exige `@`; caso `userContext()` seja chamado sem login, `AccessDeniedException` é mapeada para `403`.

### O que o JS do módulo precisa mudar (registrado sem editar JS neste card)
1. **`app/modules/grades/resources/legacy/grades/_initialization.js` (L194–213, carregado por `views/default/grades.php`, onde `#close-grades-diary` existe):**
   - Na branch `docs/plano-modernizacao`, o `$.ajax` **não possui callback `error:`** (apenas `beforeSend`, `success` e `complete`).
   - Quando a action agora responder `4xx`/`5xx`, o `complete` oculta `.js-grades-loading`, **mas não restaura `opacity` nem `pointer-events`** de `.js-grades-container, .grades-buttons` e não exibe alerta ao usuário.
   - **Ação sugerida em card de front:** adicionar `error: function (xhr)` restaurando `opacity: ""`, `pointer-events: ""` e exibindo `xhr.responseJSON?.message` (ou mensagem padrão para 403/500) em `alertValidationError(...)`.
2. **`app/modules/grades/resources/legacy/gradesRelease/_initialization.js` (L301–322, carregado por `views/default/gradesRelease.php:9`):**
   - Confirmado: `views/default/gradesRelease.php` **não renderiza** o botão `#close-grades-diary`, portanto o handler nas L301–322 está órfão nessa tela.
   - Ainda assim, o handler envia as chaves erradas (`classroomId` e `disciplineId` em vez de `classroom`, `stage`, `discipline`, `isClassroomStage`) e não tem `error:` nem `complete:`.
   - **Ação sugerida em card de front:** remover o handler morto ou corrigir as chaves + adicionar `error:`/`complete:` caso o botão volte a existir em `gradesRelease.php`.
3. **401 em AJAX:** continua tratado globalmente por `Controller::init()` (`401`) + `ajaxError` do `common.js`.

### Gates e cobertura executados
| Gate | Resultado |
| --- | --- |
| `php-cs-fixer --config=.php-cs-fixer.src.php --dry-run --diff` | OK (0 diffs) |
| `php-cs-fixer --config=.php-cs-fixer.dist.php --dry-run --diff` (controller + testes novos) | OK (0 diffs) |
| `parallel-lint` (arquivos novos e alterados) | OK (25/25 sem erro de sintaxe) |
| `sh phpstan/run-src.sh --memory-limit=1G` (`level: max` + strict + disallowed) | OK (`[OK] No errors`) |
| `phpstan analyse -c phpstan.legacy.neon ... app/modules/grades` | OK (`[OK] No errors`) |
| `phpunit --testsuite Unit --filter Grades` | OK (104 tests, 226 assertions, 2 incomplete `R2-GRADES-08`) |
| `phpunit --testsuite Integration --filter Grades` (inclui `GradesGoldenMaster` + repositórios) | OK (12 tests, 68 assertions, 5 incomplete `R2-GRADES-08`; golden master e snapshot intocados) |
| `phpunit tests/Integration/Shared/ContainerServicesTest.php` | OK (1 test, 2 assertions — `RecalculateFinalMediaService` resolvido via PHP-DI) |
| `phpunit` (suite completa) | OK (277 tests, 735 assertions, 12 incomplete esperados) |
| Cobertura PCOV (`phpunit --coverage-text --filter Grades`) em `app/src/Grades` | **97,1% de linhas** (`RecalculateFinalMediaInput` 100%, `Result` 100%, `Service` 100%, `GradeResultRepository` 94,40%, `GradeRulesRepository` 93,89%, DTOs 100%) — acima da meta de 80% |
| `git grep` pureza em `Domain`/`Application` e `@phpstan-ignore` em `app/src/Grades` | OK (0 ocorrências) |
| `scripts/check-task-scope --validate-cards` + `ScopeChecker` | OK (127 cards válidos, 0 violações de escopo) |

### Riscos e observações para revisão humana (`human_review: obrigatoria`)
- **Risco alto:** `DefaultController::actionCalculateFinalMedia` agora devolve `200 {"valid":true}` no sucesso e `4xx`/`5xx` JSON em falhas (antes devolvia `200` vazio em `Exception` e `500` em branco em `Error`). Como `legacy/grades/_initialization.js` nesta branch ainda não tem `error:` para destravar `pointer-events` em falhas, recomenda-se priorizar o ajuste do JS em seguida.
- **Verificação HTTP via `curl` / E2E de navegador:** não executada contra sessão web ao vivo (exige URL/credenciais/aprovação conforme `.agents/rules/e2e-testing.md`); toda a camada de serviço, transação, repositórios e mapeamento de erros foi verificada via PHPUnit Unit + Integration com MySQL 8.0 real.
- **Cast de chaves inteiras do ActiveRecord:** durante os testes de integração confirmou-se que `CActiveRecord::save()` preenche `$record->id` com string vinda de `PDO::lastInsertId()`; os repositórios normalizam todas as chaves via `getAttribute()` + `toInt()` para segurança sob `declare(strict_types=1)`.
