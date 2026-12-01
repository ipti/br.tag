---
id: R2-GRADES-02
title: "Extrair o FormulaCalculator e o enum GradeFormula do ApplyFormulaOnGradesUsecase"
release: R2
module: grades
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R2-GRADES-01, R1-BASE-07]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, extração 1) e seção 3"
write_scope:
  - app/src/Grades/Domain/FormulaCalculator.php
  - app/src/Grades/Domain/GradeFormula.php
  - tests/Unit/Grades/**
  - app/modules/grades/usecases/ApplyFormulaOnGradesUsecase.php
read_only:
  - app/models/GradeCalculation.php
  - app/modules/grades/usecases/**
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

# R2-GRADES-02: Extrair o FormulaCalculator e o enum GradeFormula do ApplyFormulaOnGradesUsecase

## Contexto
Primeiro passo do piloto de services (`app/src/Grades`) e primeiro teste unitário do projeto. O `ApplyFormulaOnGradesUsecase` (`app/modules/grades/usecases/ApplyFormulaOnGradesUsecase.php`, 75 linhas) é quase puro. Ele é chamado só por `CalculateFinalMediaUsecase::applyCalculation()` (≈L160–166), que o usa na média final e na recuperação final. Comportamento atual de `exec()` (≈L32–74):
- `empty($this->grades)` lança `Exception('Não foram adicionadas notas...')` (≈L34–36).
- O `switch` é feito sobre `$this->calculation->id`, com as constantes `GradeCalculation::OP_*` (`app/models/GradeCalculation.php` ≈L18–22): 1 soma, 2 média, 3 média ponderada, 4 maior, 5 menor. O `default` **cai na soma** (≈L40–41).
- Soma e média usam `floatval` em cada nota. Maior, menor e ponderada usam os valores crus.
- A ponderada acumula `nota * peso` e a soma dos pesos e divide (≈L62–70). Com pesos somando zero, o `/` do PHP 8 lança `DivisionByZeroError` (que **não** é `Exception`). Peso ausente na posição vira `null`, e `null` conta como 0 (hoje só emite warning, e `config.php` ≈L35 desliga `error_reporting` em produção).
- O resultado é **truncado** para uma casa: `floor($result * 10) / 10` (≈L73). O `CalculateNumericGradeUsecase`, por contraste, usa `round`; essa diferença é o bug do R2-GRADES-08 e **não** se corrige aqui.

O golden master do R2-GRADES-01 é o árbitro. Ele não pode ser alterado por este card.

## Objetivo
A regra de cálculo vive em `Tag\Grades\Domain`, pura e testada, e o usecase antigo vira uma fachada que delega a ela sem mudar nenhum resultado.

## Passos
1. Confirme que o golden master está verde no código atual (`composer test:integration -- --filter GradesGoldenMaster`). Se não estiver, pare.
2. Crie `Tag\Grades\Domain\GradeFormula` (enum `int` com `Sum = 1`, `Average = 2`, `WeightedAverage = 3`, `Max = 4`, `Min = 5`) com `fromId(int): self`. Id desconhecido devolve `Sum`, para preservar o `default` do `switch`; comente isso e registre no Handoff.
3. Crie `Tag\Grades\Domain\FormulaCalculator` (`final`, `declare(strict_types=1)`, sem `Yii::app()`, sem ActiveRecord): `calculate(GradeFormula $formula, array $grades, array $weights = []): float`.
   - Reproduza a conversão do legado fórmula por fórmula (`floatval` em soma e média; maior, menor e ponderada sobre os valores originais). Se o PHPStan max não aceitar, converta com `(float)` e registre a diferença possível (nota `''`: no legado `'' * peso` pode lançar `TypeError`; no novo vira 0.0). O golden master diz se há divergência observável.
   - Preserve o truncamento `floor($result * 10) / 10` e **não** proteja a divisão por zero: o teste afirma `DivisionByZeroError`. Registre a decisão no Handoff.
   - Tipos para o PHPStan max (`non-empty-list`, `list<float|int|string|null>`), sem `@phpstan-ignore` e sem baseline.
4. Teste unitário (PHPUnit, sem banco e sem Yii) em `tests/Unit/Grades/FormulaCalculatorTest.php`: cada fórmula, truncamento contra arredondamento (6.95 → 6.9; 7.99 → 7.9), maior e menor com nulo, peso nulo, pesos somando zero, peso ausente, id desconhecido, nota nula e zero. Use o `Clock` falso se precisar de data (não deve precisar).
5. Transforme o `ApplyFormulaOnGradesUsecase` em fachada. Mantenha a classe, o construtor `($calculation, $weights = [])`, `setGrades()`, `setWeights()` e o `exec()`. Mantenha o `Exception` de notas vazias. Troque o `switch` por `FormulaCalculator::calculate(GradeFormula::fromId((int) $this->calculation->id), ...)`.
6. Rode os gates. Se o golden master divergir, **pare** e registre, sem ajustar teste nem código para bater.

## Fora de escopo
- Corrigir ou unificar o arredondamento entre `ApplyFormula` e `CalculateNumericGradeUsecase` (R2-GRADES-08).
- Mexer em `SituationPolicy`, `FinalMediaPolicy` ou nos demais usecases.
- Remover a fachada (acontece só depois da última extração).

## Critérios de aceite
- [x] `FormulaCalculator` e `GradeFormula` estão em `app/src/Grades/Domain` sem `Yii::app()` nem ActiveRecord, com `declare(strict_types=1)` e PHPStan max sem baseline.
- [x] Os testes unitários cobrem as cinco fórmulas, o truncamento e a divisão por zero com a exceção atual.
- [x] O golden master passa **sem alteração** do teste e do snapshot.
- [x] Os chamadores do `ApplyFormulaOnGradesUsecase` não foram alterados.
- [x] O Handoff lista as decisões de preservação (`default` em soma, divisão por zero, nota vazia).

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Grades
composer test:integration -- --filter GradesGoldenMaster
git diff --stat main -- tests/Integration/Grades/GoldenMaster tests/_data   # esperado: vazio
git grep -n "Yii::app\|\$_POST" -- app/src/Grades/Domain   # esperado: sem resultados
```
- Confirmar: rode `php -r 'echo 1 / 0;'`, `php -r 'var_dump(min([null, 5]));'` e `php -r 'echo "" * 1;'` no container (PHP 8.3) para fixar o comportamento que os testes assumem (`DivisionByZeroError`, `null` como menor valor e `TypeError` com string vazia).

## Handoff
- **Branch:** `task/R2-GRADES-02` (baseada em `docs/plano-modernizacao`).
- **Arquivos criados/alterados (100% dentro do `write_scope`; chamadores e golden master intocados):**
  - `app/src/Grades/Domain/GradeFormula.php` — enum `int` (`Sum = 1`, `Average = 2`, `WeightedAverage = 3`, `Max = 4`, `Min = 5`) com `fromId(int): self`.
  - `app/src/Grades/Domain/FormulaCalculator.php` — classe `final`, `declare(strict_types=1)`, pura (zero `Yii::app()`, ActiveRecord ou superglobais), tipagem PHPStan nível `max` sem `@phpstan-ignore` nem baseline (`non-empty-list<float|int|string|null>`, `list<float|int|string|null>`).
  - `app/modules/grades/usecases/ApplyFormulaOnGradesUsecase.php` — convertido em fachada preservando nome, construtor `($calculation, $weights = [], ?FormulaCalculator $calculator = null)`, `setGrades()`, `setWeights()`, `exec()` e a `Exception('Não foram adicionadas notas antes de excutar o caso de uso', 1)` para lista vazia.
  - `tests/Unit/Grades/FormulaCalculatorTest.php` — 23 testes unitários (sem banco e sem Yii) cobrindo `GradeFormula::fromId`, as 5 fórmulas, truncamento (`6.95`, `7.99`, `5.55`, `5.95`, `6.94`), `max`/`min` com `null`, pesos nulos/ausentes, `DivisionByZeroError` em 4 cenários de pesos somando zero, e notas nulas/zero/string vazia.
- **Decisões de preservação registradas (sem corrigir bugs de negócio do `R2-GRADES-08`):**
  1. **`default` → `Sum`:** `GradeFormula::fromId(int $id)` usa `self::tryFrom($id) ?? self::Sum`, preservando o `default: case GradeCalculation::OP_SUM` do `switch` legado (inclusive quando `$this->calculation` chega `null` no cenário `21_edge_final_recovery_without_rf_unity` — a fachada extrai `$formulaId = 0`, caindo em `Sum`).
  2. **Truncamento (`floor`):** preservado `floor($result * 10) / 10` (divergência contra `round()` do `CalculateNumericGradeUsecase` permanece para decisão de produto em `R2-GRADES-08`).
  3. **Divisão por zero:** `WeightedAverage` não protege `$weightTotal == 0`, preservando `DivisionByZeroError` (confirmado no PHP 8.3 do container: `1 / 0` → `DivisionByZeroError: Division by zero`, e no cenário `14b_edge_zero_weights_rf_division_by_zero` do golden master).
  4. **Pesos nulos/ausentes:** `$weights[$index] ?? 0.0` trata peso nulo ou ausente como `0.0` (sem alterar resultado e eliminando warning de índice indefinido).
  5. **`max()` e `min()` com `null`:** executados sobre os valores crus antes da conversão `(float)` (confirmado no PHP 8.3: `min([null, 5]) === null` e `min([null, -1]) === null` → `(float) null === 0.0`, idêntico a `floor(null * 10) / 10 === 0.0`).
  6. **Nota vazia `''`:** confirmada no PHP 8.3 que no legado `"" * 1` lança `TypeError: Unsupported operand types: string * int`. Para atender PHPStan nível `max` sem `@phpstan-ignore`, `FormulaCalculator` converte cada nota com `(float) $grade` em `WeightedAverage` (e em `Sum`/`Average`, equivalente ao `floatval` legado), fazendo `''` valer `0.0`. O golden master de 24 cenários passou sem nenhuma divergência observável.
- **Verificações executadas:**
  - Probes PHP 8.3 no container: `1 / 0` → `DivisionByZeroError`, `min([null, 5]) === null`, `max([null, 5]) === 5`, `min([null, -1]) === null`, `"" * 1` → `TypeError`.
  - `php-cs-fixer` (`.php-cs-fixer.src.php` + `.php-cs-fixer.dist.php` na fachada): 0 diffs (exit 0).
  - `phpstan/run-src.sh` (nível `max` + strict rules + disallowed calls): `[OK] No errors`.
  - `phpstan analyse -c phpstan.legacy.neon app/modules/grades/usecases/ApplyFormulaOnGradesUsecase.php`: `[OK] No errors`.
  - `phpunit --testsuite Unit --filter Grades`: `OK (23 tests, 34 assertions)` em 0.033s.
  - `phpunit --testsuite Integration --filter GradesGoldenMaster`: `OK (1 test, 3 assertions)` sem alteração no teste nem no `snapshot.json`.
  - `phpunit` completo: `Tests: 150, Assertions: 392, Incomplete: 5` (exit 0).
  - `git diff --stat docs/plano-modernizacao -- tests/Integration/Grades/GoldenMaster tests/_data`: vazio.
  - `scripts/check-task-scope --validate-cards` (123 cards OK) e `ScopeChecker` nos 4 arquivos alterados (0 violações).
