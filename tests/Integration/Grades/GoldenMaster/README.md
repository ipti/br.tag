# Golden Master do Cálculo de Notas (`R2-GRADES-01`)

Rede de proteção de caracterização para os fluxos legados de cálculo de notas e situação do aluno em `app/modules/grades/`, construída antes dos refactors de extração (`R2-GRADES-02` a `R2-GRADES-07`).

## Como rodar

Requer os containers `tag-app` e `mysql-test` em execução (mesmo ambiente da suite `Integration` do `R1-TEST-01`):

```bash
composer test:integration -- --filter GradesGoldenMaster
```

Para confirmar determinismo (duas execuções seguidas, sem alteração em `snapshot.json`):

```bash
composer test:integration -- --filter GradesGoldenMaster
composer test:integration -- --filter GradesGoldenMaster
git status --short tests/_data/grades-golden-master
```

Os testes do comportamento esperado dos bugs conhecidos ficam separados em `GradesKnownBugsTest.php` (marcados com `markTestIncomplete('Bug: R2-GRADES-08 ...')`):

```bash
composer test:integration -- --filter GradesKnownBugs
```

## Como regravar o snapshot

> **Regra inegociável:** nunca regrave `tests/_data/grades-golden-master/snapshot.json` para silenciar uma divergência durante refactor. Qualquer regravação exige **aprovação humana registrada no card** correspondente e deve ocorrer em commit dedicado quando um bug for corrigido por decisão de produto (`R2-GRADES-08`).

Com aprovação registrada:

```bash
docker exec -e GM_UPDATE=1 tag-app ./vendor/bin/phpunit --testsuite Integration --filter GradesGoldenMaster
```

## Harness e isolamento

- `GradesGoldenMasterTest` estende `IntegrationTestCase`, que abre uma transação em `mysql-test` no `setUp()` e faz `rollback()` no `tearDown()`. Nenhuma escrita persiste no banco.
- `GetGradeUnitiesByDisciplineUsecase` (`app/modules/grades/usecases/GetGradeUnitiesByDisciplineUsecase.php:38`) usa `GROUP BY gu.id` sem `ORDER BY`. No MySQL 8.0 com tabelas temporárias em memória (`TempTable`/`MEMORY`), o índice hash faz a ordem das unidades variar entre execuções. Para manter o golden master 100% determinístico sem alterar `app/**`, o `setUp()` define `SET SESSION big_tables = ON` (forçando tabela temporária InnoDB com índice B-Tree ordenado por `gu.id ASC`) e restaura `OFF` no `tearDown()`. O bug de produção está documentado em `GradesKnownBugsTest` e no Handoff.
- `TLog` (`app/components/utils/TLog.php:8-10`) lê `Yii::app()->controller->module->id` e `->action->id`, que são nulos na `CConsoleApplication` padrão da suite `Integration`. O teste monta uma `CWebApplication` mínima compartilhando a mesma instância `CDbConnection` (com a transação aberta), um `controller` falso (`grades/default/goldenMaster`) e um componente `user` com `isGuest = true` (evitando bloqueio em `TagModel::save()`), restaurando a `CConsoleApplication` no `tearDown()`.
- `LegacyGradesRunner` é uma cópia literal e comentada da orquestração de `DefaultController::actionCalculateFinalMedia` (L764–825) + `saveGradeResults` (L827–845), `actionClassClosure` (L684–746) e `actionSaveGradesRelease` (L307–415).
- Warnings/deprecations legados pré-existentes (`$this->$stage` em `ChageStudentStatusByGradeUsecase:28`, `$this->gradeResult->status` em `ChangeEnrollmentStatusUsecase:39` e acessos a `null` quando falta unidade `RF`) são suprimidos de forma escopada no runner para não quebrar `failOnWarning`/`failOnDeprecation` do PHPUnit, enquanto exceções/erros lançados (como `DivisionByZeroError`) são capturados e gravados no snapshot como `{"exception": "...", "message": "..."}`.

## Dataset e cenários cobertos

Todos os dados são sintéticos e gerados por `Tag\Tests\Support\Builders\GradesGoldenMasterDatasetBuilder` com Faker `pt_BR` e semente fixa (`20260401`) + `CustomProvider` (nenhum dado real). O snapshot (`tests/_data/grades-golden-master/snapshot.json`) é ordenado por cenário, aluno e disciplina, sem IDs auto-incremento nem timestamps.

### Passo 1 — Regras de cálculo
1. `01_rule_media_4_unities` — Média (`OP_MEDIA`, 4 unidades): aprovado, reprovado por nota e reprovado por frequência (50%).
2. `02_rule_soma` — Soma (`OP_SUM`, 2 unidades): aprovado e reprovado.
3. `03_rule_maior` — Maior (`OP_MAX`, 2 unidades): aprovado e reprovado.
4. `04_rule_menor` — Menor (`OP_MIN`, 2 unidades): aprovado e reprovado.
5. `05_rule_peso_null_weight` — Peso (`OP_MEDIA_BY_WEIGTH`, 3 unidades) com uma unidade de peso `null` (tratada como `1` em `CalculateFinalMediaUsecase:55`).
6. `06_rule_media_semestral_partial_recovery` — Média Semestral com recuperação parcial por semestre (sem rec, rec maior e rec menor que a média do semestre).
7. `07_rule_peso_subistituir_menor_nota` — Peso com recuperação parcial `Subistituir Menor Nota` (`CalculateFinalMediaUsecase:211-243`), incluindo substituição da menor nota, empate de notas com pesos distintos e rec parcial menor que as notas.
8. `08_rule_rec_final_media` — Recuperação final variante `Média` (aprovado direto, aprovado na RF e reprovado na RF).
9. `09_rule_rec_final_peso` — Recuperação final variante `Peso` (`weight_final_media = 3`, `weight_final_recovery = 2`).
10. `10_rule_rec_final_medias_semestres` — Recuperação final variante `Médias dos Semestres` (`CalculateFinalMediaUsecase:75`).
11. `11_rule_conceito` — Conceito (`rule_type = 'C'`, 4 unidades `UC` + `FC`, cobrindo conceitos completos, incompletos e modalidade `R` em unidade `UC`).

### Passo 2 — Casos-limite (cada caso em aluno próprio)
12. `12_edge_null_zero_max_grades` — Nota nula (sem lançamento), nota zero (`0.0`) e nota máxima (`10.0`).
13. `13_edge_zero_weights_unity` — Pesos somando zero na unidade (`CalculateNumericGradeUsecase:349` retorna `0` sem exceção).
14. `14a_edge_zero_weights_unities_coerced` — Pesos `0` nas unidades da regra `Peso` (`CalculateFinalMediaUsecase:55` usa `!= null`, convertendo `0` em `1`).
15. `14b_edge_zero_weights_rf_division_by_zero` — Pesos `0` e `0` na recuperação final `Peso` (`CalculateFinalMediaUsecase:131-136` → `ApplyFormulaOnGradesUsecase:69` lança `DivisionByZeroError`, registrado no snapshot).
16. `15_edge_rounding_truncation` — Arredondamento `round(x, 1)` na unidade vs truncamento `floor(x * 10) / 10` na média final (`6.95` → `6.9` e `5.95` → `5.9`).
17. `16_edge_frequency_database` — Frequência via `schedule`/`class_faults`: `0%` (`0.0` float → aprovado por `== null`), `50%` (reprovado) e `100%` (aprovado).
18. `17_edge_frequency_no_schedules` — Turma sem aulas cadastradas (`0.0` float → aprovado por `== null`).
19. `18_edge_frequency_explicit_types` — Tipos explícitos de `$frequency` em `ChageStudentStatusByGradeUsecase`: `null`, `int 0`, `float 0.0`, `string '0'` (único reprovado) e `int 100`.
20. `19_edge_recovery_higher_and_lower` — Recuperação maior e menor que a média em unidade `UR` e na `RF`.
21. `20_edge_enrollment_statuses_and_incomplete` — Aluno transferido (`status = 2`), inativo/cancelado (`status = 3`) e com unidades incompletas (`grade_2 = null`).
22. `21_edge_final_recovery_without_rf_unity` — Regra com `has_final_recovery = 1` e sem unidade `RF`.

### Passo 3 — Fluxos de orquestração adicionais do controller
23. `22_flow_class_closure` — `DefaultController::actionClassClosure` (Fundamental Menor usando `totalStudentEnrolmentFrequency()`, `curricular_matrix` com 2 disciplinas e fechamento `classroom.is_closed = 1`).
24. `23_flow_save_grades_release` — `DefaultController::actionSaveGradesRelease` (lookup por `grade_rules.edcenso_stage_vs_modality_fk`, bug de `$frequency` passado na posição de `$stage` ignorando 20% de frequência, notas incompletas e reprovação por nota).
