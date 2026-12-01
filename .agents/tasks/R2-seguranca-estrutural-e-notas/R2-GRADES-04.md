---
id: R2-GRADES-04
title: "Extrair a FinalMediaPolicy do CalculateFinalMediaUsecase"
release: R2
module: grades
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R2-GRADES-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, extração 3)"
write_scope:
  - app/src/Grades/Domain/FinalMediaPolicy.php
  - app/src/Grades/Domain/FinalMediaInput.php
  - app/src/Grades/Domain/FinalMediaResult.php
  - app/src/Grades/Domain/CalculationKind.php
  - tests/Unit/Grades/**
  - app/modules/grades/usecases/CalculateFinalMediaUsecase.php
read_only:
  - app/src/Grades/Domain/FormulaCalculator.php
  - app/models/GradeUnity.php
  - app/models/GradeResults.php
  - tests/Integration/Grades/GoldenMaster/**
  - tests/_data/grades-golden-master/**
forbidden:
  - composer.json
  - app/config/main.php
  - app/models/**
  - themes/**
  - "phpstan*.neon"
  - tests/Integration/Grades/GoldenMaster/**
  - tests/_data/grades-golden-master/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "composer test:unit -- --filter Grades"
  - "composer test:integration -- --filter GradesGoldenMaster"
---

# R2-GRADES-04: Extrair a FinalMediaPolicy do CalculateFinalMediaUsecase

## Contexto
O `CalculateFinalMediaUsecase` (`app/modules/grades/usecases/CalculateFinalMediaUsecase.php`, 244 linhas) mistura a regra de decisão com leituras e gravações de ActiveRecord. Este card move **só a decisão** para o domínio. As leituras (`GradeUnity`, `Grade`, `GradeCalculation`) e o `save()` ficam na fachada até o R2-GRADES-05.

O que o código faz hoje:
- **Escolha pelo nome da fórmula** (`gradeCalculationFk->name`): `'Média Semestral'` (≈L27), `'Peso'` (≈L44) e qualquer outra (≈L59). O nome é dado, não código; mantenha o mapeamento num só lugar (`CalculationKind::fromName`) e registre a dívida.
- **Média Semestral (≈L28–43):** `max(sem_avarage_N, sem_rec_partial_N)` com `sem_rec_partial` não numérico virando 0. O `!== null` das ≈L34 e L38 só funciona porque `max(null, 0)` devolve o primeiro valor (confirme, ver abaixo). Depois aplica a fórmula `Média`, buscada por nome (≈L42).
- **Peso (≈L45–58):** os pesos vêm das `GradeUnity` da regra, com peso nulo valendo 1 (≈L55).
- **Seleção de notas (≈L168–243):** `extractGrades` aplica a recuperação parcial com `max($grade, $recuperação)` e, no caso `Peso`, só na menor nota do semestre (`isLowestGradeOnSemester`, com os desempates por peso).
- **Recuperação final (≈L65–98 e L114–141):** só se `has_final_recovery` e `final_media < approvation_media` (≈L114–119). A nota de entrada depende de `final_recovery_avarage_formula == 'Médias dos Semestres'` (≈L75). A nota de recuperação vem de `getFinalRevoveryGrade()` (≈L143–158), que lê `->grade` do resultado de um `find()` que pode ser nulo; no PHP 8 isso é warning, devolve `null`, e `null` conta como 0.
- **Pesos da recuperação final (≈L131–134):** `[weight_final_recovery, weight_final_media]` são aplicados às notas `[média, recuperação]` na ordem do `array_push` (≈L126). Pode estar invertido. **Não corrija**; registre para o R2-GRADES-08 (confirmar com o produto).
- **Chamadores:** `DefaultController` ≈L372, L734 e L817, e `EntryController` ≈L188. O `actionSaveGradesRelease` **não** passa `$gradesStudent` (≈L372–376), então a seleção por recuperação parcial se comporta como sem recuperação nesse fluxo. Preserve.

## Objetivo
A decisão da média final (qual fórmula, quais notas, quando e como aplicar a recuperação final) vive em `Tag\Grades\Domain`, pura e testada, e o usecase antigo delega a ela sem mudar resultado.

## Passos
1. Confirme o golden master verde no código atual.
2. Modele a entrada em DTOs puros (`FinalMediaInput`): tipo de cálculo (`CalculationKind`), notas por unidade com semestre, peso e ordem da recuperação parcial, médias semestrais e recuperações semestrais, `approvation_media`, `has_final_recovery` e a configuração da recuperação final (fórmula, pesos, nota lançada, `final_recovery_avarage_formula`). Saída: `FinalMediaResult` com `finalMedia` e `recFinal` (nulo quando não houve recuperação final). Nada de `Yii::app()` nem ActiveRecord em `Domain/`.
3. Implemente `FinalMediaPolicy::calculate(FinalMediaInput): FinalMediaResult` usando o `FormulaCalculator` (R2-GRADES-02). Mova para ela `extractGrades`, `applyPartialRecovery`, `isLowestGradeOnSemester`, `shouldApplyFinalRecovery` e `applyFinalRecovery`.
4. Reproduza, sem consertar: `max` com `null`, nota de recuperação nula valendo 0, peso nulo valendo 1, a ausência de `$gradesStudent`, e a regra com `has_final_recovery` sem unidade `RF` (no código atual cai em soma com nota nula; confirme com o golden master).
5. Na fachada, mantenha a assinatura `__construct($gradesResult, $gradeRule, $countUnities, $gradesStudent = null)` e o `exec()`: carregue os dados do ActiveRecord, monte o `FinalMediaInput`, chame a política e grave `final_media` e `rec_final` (≈L102–112) como hoje.
6. Testes unitários em `tests/Unit/Grades/FinalMediaPolicyTest.php`: as três formas de cálculo; recuperação parcial por semestre; `Subistituir Menor Nota` com empate de nota e de peso; recuperação final nas três variantes (Média, Peso, Médias dos Semestres); fronteira da média igual à de aprovação; os casos nulos acima. Os comportamentos suspeitos viram teste incompleto `markTestIncomplete('Bug: R2-GRADES-08')`.
7. Rode os gates. Se o golden master divergir, **pare** e registre.

## Fora de escopo
- Repositórios, transação e o service `RecalculateFinalMedia` (R2-GRADES-05).
- Corrigir os pesos da recuperação final ou renomear fórmulas.
- Alterar controllers, `GradeUnity` e demais models.

## Critérios de aceite
- [x] `FinalMediaPolicy` e os DTOs estão em `app/src/Grades/Domain`, sem Yii nem ActiveRecord, com PHPStan max sem baseline.
- [x] Os testes unitários cobrem as três formas, as três variantes de recuperação final e os casos nulos.
- [x] O golden master passa sem alteração do teste e do snapshot.
- [x] O mapeamento por nome existe num único ponto.
- [x] Os comportamentos suspeitos (pesos da recuperação final, ausência de `$gradesStudent`) estão no Handoff como issue sugerida.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Grades
composer test:integration -- --filter GradesGoldenMaster
git grep -n "Yii::app\|GradeUnity::model\|->save(" -- app/src/Grades/Domain   # esperado: sem resultados
```
- Confirmar: `php -r 'var_dump(max(null, 0), max(0, null), max(null, 5));'` no container (PHP 8.3), que fixa o `max` com `null` assumido nos testes.
- Confirmar: `GradeUnity.weight_final_recovery` e `weight_final_media` (semântica de cada coluna) com o produto ou na tela de estrutura de notas, antes de abrir a issue de inversão.

## Handoff

### O que foi entregue (branch `task/R2-GRADES-04`)
- `app/src/Grades/Domain/CalculationKind.php`: enum `string` (`SemesterAverage`, `Weighted`, `Other`) com o **único ponto de mapeamento por nome** (`CalculationKind::fromName(?string $name)`). **Dívida registrada:** a escolha da estratégia ainda depende do texto da coluna `grade_calculation.name` (`'Média Semestral'`, `'Peso'`) em vez de identificador estrutural.
- `app/src/Grades/Domain/FinalMediaInput.php`: DTO puro `final readonly` com `@phpstan-type UnitSpec` e `@phpstan-type FinalRecoverySpec` + helper imutável `withFinalRecovery(?array)`.
- `app/src/Grades/Domain/FinalMediaResult.php`: DTO puro `final readonly` (`float $finalMedia`, `?float $recFinal = null`).
- `app/src/Grades/Domain/FinalMediaPolicy.php`: política pura de domínio usando `FormulaCalculator` (R2-GRADES-02), contendo `calculate()`, `calculateBaseFinalMedia()`, `shouldApplyFinalRecovery()`, `calculateFinalRecovery()`, seleção de notas com recuperação parcial, desempates de `isLowestGradeOnSemester`, lançamento de `Tag\Shared\Exception\BusinessRuleException` (HTTP 422 no `ExceptionMapper`, compatível com `catch (Exception)` no legado) quando a lista de notas está vazia, e todas as variantes de recuperação final sem dependência de Yii ou ActiveRecord.
- `app/modules/grades/usecases/CalculateFinalMediaUsecase.php`: convertido em fachada fina preservando `__construct($gradesResult, $gradeRule, $countUnities, $gradesStudent = null)` e `exec()`, mantendo a ordem de persistência (`saveFinalMedia` antes da recuperação final, preservando cenário `14b_edge_zero_weights_rf_division_by_zero`) e as 3 leituras cobertas por `phpstan/baseline/grades.neon`.
- `tests/Unit/Grades/FinalMediaPolicyTest.php`: suite unitária pura (sem DB/Yii) cobrindo `CalculationKind::fromName`, as três formas de cálculo (`Média Semestral`, `Peso`, demais fórmulas), recuperação parcial por semestre e `max(null, 0)`/`max(null, '0')`/`max(null, 5)`, `Subistituir Menor Nota` com empates de nota, de peso igual e peso nulo (incluindo menor nota isolada com `weight = null`), caracterização de `CalculationKind::Other` com `unitSpecs` + `partialRecoveryGrades`, as três variantes de recuperação final (`Média`, `Peso`, `Médias dos Semestres`, `Média Anual`, `Médias dos Semestres` com `semRecPartial` e `Other` ignorando `averageFormula`), fronteira `finalMedia === approvationMedia`, nota RF nula, `hasFinalRecovery = true` sem unidade `RF`, `DivisionByZeroError` em pesos `0/0` na RF, ausência de `$gradesStudent` (`unitSpecs === null`), `BusinessRuleException` para semestres vazios e teste incompleto `markTestIncomplete('Bug: R2-GRADES-08')`.

### Confirmações executadas em PHP 8.3, no legado e na UI
1. **Probe PHP 8.3 (`max` com `null`) no container `tag-app`:**
   - `max(null, 0)` -> `NULL`
   - `max(0, null)` -> `int(0)`
   - `max(null, '0')` -> `string(1) "0"` (diferente de `int(0)`, entra na média!)
   - `max(null, '0.0')` -> `string(3) "0.0"`
   - `max(null, 5)` -> `int(5)`
   - `max(null, -1)` -> `int(-1)`
   - Probe `$weight != null`: `null`, `0`, `0.0` e `""` avaliam `false` (viram `1`); `"0"`, `"0.0"`, `1`, `"1"`, `"2.5"` avaliam `true`. Reproduzido com comparação estrita em `FinalMediaPolicy::calculateBaseFinalMedia()`.
2. **Equivalência verificada diretamente contra `git show docs/plano-modernizacao:app/modules/grades/usecases/CalculateFinalMediaUsecase.php`:**
   - `extractGrades()` original (L183–195) tinha apenas `if ($hasRecovery && $calcType === 'Média Semestral')` (ramo inalcançável, pois `exec()` despacha `'Média Semestral'` nas L27–43 sem chamar `extractGrades()`) e `if ($hasRecovery && $calcType === 'Peso')`. Não existia ramo `else` para `CalculationKind::Other` — caracterizado em `FinalMediaPolicyTest::testOtherCalculationKindDoesNotApplyPartialRecoveryFromUnitSpecs()`.
   - `exec()` original (L75–93) verificava explicitamente `$gradeUnity->gradeCalculationFk->name == 'Média Semestral' && $gradeUnity->final_recovery_avarage_formula == 'Médias dos Semestres'` usando `max(sem_avarage_N, sem_rec_partial_N)`.
   - `shouldApplyFinalRecovery()` original (L118) já fazia `(float) $gradeRule->approvation_media`, e `isLowestGradeOnSemester()` original (L229) já usava comparação estrita `$otherWeight === null`.
3. **Descoberta crítica sobre `GradeUnity.weight_final_recovery` e `weight_final_media`:**
   - Em `app/modules/grades/views/structure/gradesStructure.php:155-160`:
     - o rótulo **"Peso da média anual"** está ligado ao input `.weight-final-recovery` -> `js/admin/grades-structure.js:566` (`WeightfinalRecovery`) -> `StructureController.php:439` grava em **`weight_final_recovery`**;
     - o rótulo **"Peso da recuperação final"** está ligado ao input `.weight-final-media` -> `js/admin/grades-structure.js:567` (`WeightfinalMedia`) -> `StructureController.php:438` grava em **`weight_final_media`**.
   - Portanto, a inversão na tela/JS/controller **cancela** a aparente inversão em `CalculateFinalMediaUsecase` (`[weight_final_recovery, weight_final_media]` aplicado a `[$finalMedia, $finalRecoveryGrade]`): em produção, `weight_final_recovery` armazena o peso da média anual e `weight_final_media` armazena o peso da recuperação final. **NÃO inverter o backend isoladamente** sob pena de quebrar o cálculo em produção!

### Issues sugeridas (comportamentos suspeitos / dívidas preservadas)
1. **Nomenclatura invertida de `weight_final_recovery` x `weight_final_media` (UI + JS + Controller + Colunas + Policy):** alinhar ou renomear em conjunto (UI `gradesStructure.php`, `grades-structure.js`, `StructureController.php`, migração de dados/colunas e `FinalMediaPolicy`) somente após decisão de produto/R2-GRADES-08 — nunca alterar apenas um lado.
2. **Ausência de `$gradesStudent` em `DefaultController::actionSaveGradesRelease` (~L372–376):** ao omitir o 4o argumento de `CalculateFinalMediaUsecase`, `$unitSpecs` chega nulo e a recuperação parcial por unidade deixa de ser aplicada nesse fluxo (diferente de `actionSaveGrades` e `EntryController`). Verificar com o produto se deve passar `$gradesStudent` também em `actionSaveGradesRelease`.
3. **Regra com `has_final_recovery = 1` sem unidade `type = 'RF'`:** o legado cai no default `GradeFormula::Sum` com `[$finalMedia, null]` (mantendo `$finalMedia` como `rec_final`, sem lançar erro nem pular `saveFinalRecoveryMedia`). Confirmar se deveria ignorar RF ou validar na estrutura de notas.
4. **Mapeamento de estratégia por nome (`grade_calculation.name`):** centralizado em `CalculationKind::fromName()`; substituir por identificador estrutural quando o catálogo `grade_calculation` for normalizado.

### Gates executados
| Gate | Resultado |
| --- | --- |
| `php-cs-fixer --config=.php-cs-fixer.src.php --dry-run --diff` | OK (0 diffs) |
| `php-cs-fixer --config=.php-cs-fixer.dist.php --dry-run --diff` (usecase + unit test) | OK (0 diffs) |
| `parallel-lint` (arquivos novos e alterados) | OK (10/10 sem erro de sintaxe) |
| `sh phpstan/run-src.sh --memory-limit=1G` (`level: max` + strict + disallowed) | OK (`[OK] No errors`) |
| `phpstan analyse -c phpstan.legacy.neon ... CalculateFinalMediaUsecase.php` | OK (`[OK] No errors`) |
| `phpunit --testsuite Unit --filter Grades` | OK (68 tests, 124 assertions, 2 incomplete `R2-GRADES-08`) |
| `phpunit --testsuite Integration --filter GradesGoldenMaster` | OK (1 test, 3 assertions — golden master e snapshot intocados) |
| `phpunit` (suite completa) | OK (217 tests, 528 assertions, 7 incomplete esperados) |
| `git grep -En 'Yii::app\|GradeUnity::model\|->save\(\|@phpstan-ignore' -- app/src/Grades/Domain` | OK (0 ocorrências) |
| `scripts/check-task-scope --validate-cards` + `ScopeChecker` (6 arquivos de código/teste) | OK (124 cards válidos, 0 violações) |

### Riscos e observações para revisão humana (`human_review: obrigatoria`)
- **Risco alto (motor de média final e RF):** todos os 24 cenários determinísticos do golden master (`GradesGoldenMasterTest`) passaram sem qualquer alteração no teste ou no snapshot.
- **Ordem de persistência na fachada:** `CalculateFinalMediaUsecase::exec()` persiste `final_media` antes de calcular a recuperação final para preservar o comportamento em erros de divisão por zero nos pesos da RF (cenário `14b`).
- **Mudança de comportamento evitada intencionalmente:** a ordem `[weightFinalRecovery, weightFinalMedia]`, a semântica de `max(null, 0)`, peso nulo/0/vazio -> 1, `unitSpecs === null` e `hasFinalRecovery` sem unidade `RF` foram mantidos fiéis ao legado.
- **Revisão sugerida:** conferir a fachada em `CalculateFinalMediaUsecase.php` e a política em `FinalMediaPolicy.php` antes do merge em `docs/plano-modernizacao` (e antes de iniciar `R2-GRADES-05`).
