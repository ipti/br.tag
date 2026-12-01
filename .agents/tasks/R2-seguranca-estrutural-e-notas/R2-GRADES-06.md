---
id: R2-GRADES-06
title: "Extrair o SaveGradesReleaseService da actionSaveGradesRelease preservando o bug da frequência"
release: R2
module: grades
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R2-GRADES-05]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, extração 5) e seção 2 (bug da frequência)"
write_scope:
  - app/src/Grades/**
  - phpstan/baseline/grades.neon
  - tests/Unit/Grades/**
  - tests/Integration/Grades/Infrastructure/**
  - app/modules/grades/controllers/DefaultController.php
  - app/modules/grades/resources/legacy/gradesRelease/_initialization.js
read_only:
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

# R2-GRADES-06: Extrair o SaveGradesReleaseService da actionSaveGradesRelease preservando o bug da frequência

## Contexto
`DefaultController::actionSaveGradesRelease` (`app/modules/grades/controllers/DefaultController.php` ≈L299–409) grava o lançamento de notas do diário e recalcula a situação. Ela usa `$_POST` direto (`discipline`, `classroom`, `students`, `rule`, ≈L301–304).

Comportamento atual, a preservar:
- `DiaryEntryLock::assertReportCardChanges(...)` abre a action (≈L306).
- A regra vem de `GradeRules::findByAttributes(['edcenso_stage_vs_modality_fk' => etapa da turma])` (≈L316–318), que **não** é a consulta com join das outras actions.
- Por aluno (≈L320–405): `GetStudentGradesResultUsecase`; grava `rec_final` e `final_concept`; nas unidades grava `grade_concept_N` (regra `C`) ou `grade_N`, mais `grade_faults_N` e `given_classes_N`; `validate()` falha com `CHttpException('400', ...)` (≈L347–352); `save()`.
- **Frequência (≈L360–364):** `round((($given - $faults) / $given ?: 1) * 100)`. Pela precedência, o `?: 1` age sobre a divisão: quem faltou a todas as aulas (resultado 0) vira 100%. O valor **nunca é usado** (ver a seguir), então o defeito é latente.
- **Bug da frequência (≈L379–386):** `new ChageStudentStatusByGradeUsecase($gradeResult, $gradeRules, count($std['grades']), $frequency)` passa a frequência na posição de `$stage`. O `$frequency` do construtor fica `null`, e a decisão de situação (`$frequency >= '75' || $frequency == null`) ignora a frequência real.
- **Média final sem `$gradesStudent`** (≈L372–376): a recuperação parcial não entra no cálculo neste fluxo, ao contrário de `actionCalculateFinalMedia` e `actionClassClosure`.
- Sem todos os valores: `situation = 'MATRICULADO'` e `final_media = null` (≈L388–391). Com `final_concept` preenchido e todos os valores: `APROVADO` (≈L393–395). Fecha com `save()`, `Log::saveAction('grade', ...)` (≈L407) e `{"valid":true}`.
- **Não há transação:** uma falha no meio deixa os alunos anteriores salvos.
- **Outros chamadores:** `EntryController` (≈L196–200 e ≈L381–385) chama o mesmo usecase com argumentos que não batem com o construtor; isso é investigado no R2-GRADES-08, não aqui.

## Objetivo
O lançamento de notas é um service com testes e a action fica magra, **sem mudar nenhum resultado**, nem o bug da frequência, que fica explícito e rastreado até a decisão de produto (R2-GRADES-08).

## Passos
1. Confirme o golden master verde (inclusive o cenário da frequência ignorada no `actionSaveGradesRelease`) e o card R2-GRADES-05 concluído.
2. `SaveGradesReleaseInput::fromArray()` valida a entrada que hoje é lida sem checagem (`$_POST['students']`, etc.) e lança `ValidationFailed` com os erros por campo.
3. `SaveGradesReleaseService::handle(Input, UserContext): Result` com a mesma sequência por aluno, usando `FinalMediaPolicy` e `SituationPolicy` e o `GradeResultRepository` (amplie-o). Reproduza o `validate()` que falha com 400, a busca de regra do ≈L316 (um método próprio do repositório, com nome que deixe claro que é outra consulta) e o `MATRICULADO` / `APROVADO` dos ≈L388–395.
4. **Bug preservado, explícito:** chame a situação com `frequency: null` e um comentário `// BUG PRESERVADO: a frequência não entra no cálculo deste fluxo. Ver R2-GRADES-08.` Não calcule a frequência (ela é descartada hoje). Escreva dois testes: um de caracterização (aluno com frequência baixa e média suficiente sai `APROVADO`) e outro com o comportamento esperado (`REPROVADO`), marcado `markTestIncomplete('Bug: R2-GRADES-08')`.
5. Passe `gradesStudent` vazio à média final, como hoje, com comentário e o mesmo teste incompleto.
6. **Sem transação:** preserve o comportamento atual (gravação por aluno). Registre no Handoff a sugestão de usar `TransactionManager` depois, como o `saveGrades` já faz.
7. A action: `DiaryEntryLock::assertReportCardChanges` (como hoje), `service(...)->handle(Input::fromArray($_POST), $this->userContext())` e `renderJson(['valid' => true])`. `Log::saveAction` fica na action ou num port; não pode ficar em `Domain`.
8. Mapeamento de erro: o legado devolve 400 em falha de validação. O `ExceptionMapper` traduz `ValidationFailed` em 422. Confirme no JS que chama a action se ele distingue 400 de 422 e registre.
9. Testes: unitários do service com repositórios em memória (regra `N` e `C`, todos os valores e valores faltando, `final_concept`, validação com falha, o bug da frequência) e integração do repositório; golden master verde.

## Fora de escopo
- Corrigir a frequência, a precedência do `?: 1` e a ausência do `gradesStudent` (R2-GRADES-08).
- `actionSaveGrades`, `EntryController` e o restante do JS do módulo (fora do tratamento de erro de `#save` aprovado pelo usuário).
- Fazer o service transacional.

## Critérios de aceite
- [x] A action tem só a trava, a leitura da entrada, a chamada ao service e a resposta.
- [x] O golden master passa sem alteração; o comportamento da frequência ignorada está igual ao de antes.
- [x] O `frequency: null` está comentado, com os dois testes do passo 4.
- [x] A busca de regra do ≈L316 está isolada e identificada como diferente das demais.
- [x] Cobertura do código novo de pelo menos 80% e PHPStan max sem baseline em `app/src`.
- [x] O Handoff registra o 400 contra 422, a falta de transação e o `gradesStudent` ausente.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Grades
composer test:integration -- --filter Grades
git grep -n "_POST" -- app/src/Grades   # esperado: sem resultados
```
- Confirmar: qual tela envia `rule` e `students` para essa action (`grades/views/default/gradesRelease.php` e o JS do módulo) e o formato exato dos campos, antes de escrever o `Input`.
- Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar.

## Handoff

### O que foi entregue (branch `task/R2-GRADES-06`)
- **Ajustes de `write_scope` aprovados pelo usuário antes da execução:**
  - `app/src/Grades/**` (permite `GradeRulesRepository::forStageDirectLegacy()` e os DTOs `readonly` puros em `Domain/`);
  - `phpstan/baseline/grades.neon` (necessário porque `phpstan.legacy.neon` usa `reportUnmatchedIgnoredErrors: true` e a limpeza de `DefaultController::actionSaveGradesRelease` reduziu `Classroom::$edcenso_stage_vs_modality_fk` de 9 para 8);
  - `app/modules/grades/resources/legacy/gradesRelease/_initialization.js` (inclusão do tratamento `error(xhr)` + `complete` no handler `#save`).
- **DTOs puros de domínio (`app/src/Grades/Domain/`):**
  - `ReleaseGradeEntry.php`
  - `ReleaseStudentGrades.php`
  - `EnrollmentStatusInfo.php`
- **Camada de Aplicação (`app/src/Grades/Application/`):**
  - `SaveGradesReleaseInput.php`: DTO `final readonly` com `fromArray()`, validando `classroom`, `discipline`, `rule` e `students[*]` (`enrollmentId`, `recFinal`, `finalConcept`, `grades[0..7]`) e lançando `ValidationFailedException` com erros por campo.
  - `SaveGradesReleaseResult.php`: DTO `final readonly` (`classroomId`, `disciplineId`, `processedStudents`, `valid`).
  - `SaveGradesReleaseService.php`: `handle(Input, UserContext): Result` usando `FinalMediaPolicy`, `SituationPolicy`, `GradeRulesRepository::forStageDirectLegacy()` e `GradeResultRepository`; resolvido automaticamente pelo container PHP-DI (`ContainerServicesTest` verde).
- **Repositórios Yii (`app/src/Grades/Infrastructure/Yii/`):**
  - `GradeRulesRepository::forStageDirectLegacy(int $stageId): ?GradeRulesData`: consulta isolada e explicitamente documentada como diferente de `forClassroomStage()` (consulta direta na coluna `grade_rules.edcenso_stage_vs_modality_fk`, como no legado L326–328).
  - `GradeResultRepository`: adicionados `saveReleaseGrades()` (com `$record->validate()` lançando `ValidationFailedException`), `clearFinalMediaAndSaveSituation()` e `findEnrollmentStatusInfo()`; zero ActiveRecord saindo de `Infrastructure/Yii`.
- **Action magra, baseline e JS:**
  - `app/modules/grades/controllers/DefaultController.php`: `actionSaveGradesRelease()` reduzida a leitura via `SaveGradesReleaseInput::fromArray($_POST)`, chamada ao `SaveGradesReleaseService`, `Log::saveAction('grade', ...)`, `renderJson(['valid' => $result->valid])` e `catch (Throwable)` via `ExceptionMapper::map()`.
  - `phpstan/baseline/grades.neon`: decremento único em `DefaultController.php` (`Classroom::$edcenso_stage_vs_modality_fk` 9 -> 8).
  - `app/modules/grades/resources/legacy/gradesRelease/_initialization.js`: adicionado `error(xhr)` (ignora 401, exibe `xhr.responseJSON?.message` ou fallback em `.js-grades-alert` e destrava `opacity`/`pointer-events`) e `complete` (oculta `.js-grades-loading`) no handler `#save`.
- **Testes novos:**
  - `tests/Unit/Grades/SaveGradesReleaseInputTest.php`
  - `tests/Unit/Grades/SaveGradesReleaseServiceTest.php` (inclui os dois pares de testes exigidos nos Passos 4 e 5: caracterização + `markTestIncomplete('Bug: R2-GRADES-08')` para frequência ignorada e `$gradesStudent` ausente)
  - `tests/Integration/Grades/Infrastructure/GradeRulesRepositoryTest.php` (`forStageDirectLegacy`)
  - `tests/Integration/Grades/Infrastructure/GradeResultRepositoryTest.php` (`saveReleaseGrades`, `clearFinalMediaAndSaveSituation`, `findEnrollmentStatusInfo` e ponta a ponta de `SaveGradesReleaseService`)

### Decisões de preservação e pendências registradas
1. **`DiaryEntryLock`:** confirmado ausente na branch `docs/plano-modernizacao` (`app/modules/classdiary/services/DiaryEntryLock.php` não existe e `actionSaveGradesRelease` não chamava trava); nada foi inventado.
2. **Bug da frequência preservado (Passo 4):** `SaveGradesReleaseService` chama `SituationPolicy::decide(..., frequency: null, ...)` com comentário explícito `// BUG PRESERVADO: a frequência não entra no cálculo deste fluxo. Ver R2-GRADES-08.` sem calcular a fórmula quebrada `((given - faults) / given ?: 1) * 100`. Coberto por teste de caracterização + teste incompleto `R2-GRADES-08`.
3. **Ausência de `$gradesStudent` preservada (Passo 5):** `FinalMediaInput` recebe `unitSpecs: null` com comentário explícito `// BUG PRESERVADO: $gradesStudent não é passado neste fluxo, então a recuperação parcial por unidade é ignorada. Ver R2-GRADES-08.`, coberto por teste de caracterização + teste incompleto `R2-GRADES-08`.
4. **400 vs 422 na validação (Passo 8):** o legado lançava `CHttpException(400)` quando `$gradeResult->validate()` falhava; agora tanto `SaveGradesReleaseInput::fromArray()` quanto `GradeResultRepository::saveReleaseGrades()` lançam `ValidationFailedException`, mapeada pelo `ExceptionMapper` para **HTTP 422 `validation_failed`** com `message` e `errors` por campo. Confirmado em `app/modules/grades/views/default/gradesRelease.php` + `legacy/gradesRelease/_initialization.js:224-275` que o JS não distinguia 400 de 422 (antes sequer tinha callback `error:`); com o ajuste aplicado no JS, qualquer `4xx`/`5xx` (exceto `401`) exibe `xhr.responseJSON?.message` em `.js-grades-alert` e destrava a interface.
5. **Falta de transação preservada (Passo 6):** o service não usa `TransactionManager`, mantendo a gravação aluno a aluno do legado (se o 2º aluno falha na validação, o 1º permanece gravado — coberto em teste unitário). **Sugestão para issue futura (`R2-GRADES-08` ou melhoria posterior):** envolver o lote de `SaveGradesReleaseService` em `TransactionManager::transactional()`, alinhando-o a `actionSaveGrades` e `RecalculateFinalMediaService`.
6. **Consulta de regra legada isolada (`forStageDirectLegacy`):** mantida separada de `forClassroomStage()` para não alterar comportamento em turmas cujo vínculo está apenas em `grade_rules.edcenso_stage_vs_modality_fk`; avaliar unificação futura com o produto.

### Gates e cobertura executados
| Gate | Resultado |
| --- | --- |
| `php-cs-fixer --config=.php-cs-fixer.src.php --dry-run --diff` | OK (0 diffs) |
| `php-cs-fixer --config=.php-cs-fixer.dist.php --dry-run --diff` (controller + testes) | OK (0 diffs) |
| `parallel-lint` (33 arquivos PHP) + `node --check` (`gradesRelease/_initialization.js`) | OK |
| `sh phpstan/run-src.sh --memory-limit=1G` (`level: max` + strict + disallowed) | OK (`[OK] No errors`) |
| `phpstan analyse -c phpstan.legacy.neon ... app/modules/grades` | OK (`[OK] No errors`) |
| `phpunit --testsuite Unit --filter Grades` | OK (117 tests, 285 assertions, 4 incomplete `R2-GRADES-08`) |
| `phpunit --testsuite Integration --filter Grades` (inclui `GradesGoldenMaster` + repositórios) | OK (15 tests, 94 assertions, 5 incomplete `R2-GRADES-08`; golden master e snapshot intocados) |
| `phpunit tests/Integration/Shared/ContainerServicesTest.php` | OK (1 test, 3 assertions — `SaveGradesReleaseService` resolvido via PHP-DI) |
| `phpunit` (suite completa) | OK (375 tests, 963 assertions, 14 incomplete esperados) |
| Cobertura PCOV (`phpunit --coverage-text --filter Grades`) em `app/src/Grades` | **97,9% de linhas** (`SaveGradesReleaseService` 100%, `SaveGradesReleaseInput` 97,5%, `Result` 100%, `GradeResultRepository` 95,63%, `GradeRulesRepository` 95,59%, DTOs 100%) — acima da meta de 80% |
| `git grep -n "_POST" -- app/src/Grades` e `@phpstan-ignore` | OK (0 ocorrências) |
| `scripts/check-task-scope --validate-cards` + `ScopeChecker` | OK (128 cards válidos, 0 violações de escopo) |

### Riscos e observações para revisão humana (`human_review: obrigatoria`)
- **Risco alto:** fluxo de lançamento de notas do diário; todos os 24 cenários do golden master (incluindo `23_flow_save_grades_release`) passam sem alteração.
- **Mudança de código de status de validação:** falha em `$gradeResult->validate()` passa de HTTP `400` para HTTP `422` (`validation_failed` JSON), já tratado de forma uniforme no callback `error(xhr)` de `legacy/gradesRelease/_initialization.js`.
- **E2E de navegador ao vivo:** não executado (exige URL, credenciais e aprovação conforme `.agents/rules/e2e-testing.md`); toda a camada de serviço, validação, repositórios e persistência foi testada em Unit + Integration com MySQL 8.0 real.
