---
id: R4-STUDENT-09
title: "student: golden master do acompanhamento de saúde (StudentIMCController: IMC, classificação, alergias, atualização e exclusão)"
release: R4
module: student
type: testes
skill: tag-golden-master
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-01, R4-STUDENT-04]
size: P
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (golden master antes de refatorar) e seção 8.6 (onda 1, pacote GM)"
write_scope:
  - tests/Integration/Student/GoldenMaster/TestableStudentImcController.php
  - tests/Integration/Student/GoldenMaster/StudentImcGoldenMasterTest.php
  - tests/Integration/Student/GoldenMaster/StudentImcKnownBugsTest.php
  - tests/Support/Builders/StudentImcGoldenMasterDatasetBuilder.php
  - tests/_data/student-golden-master/imc/**
read_only:
  - app/modules/student/controllers/StudentimcController.php
  - app/modules/student/models/**
  - app/models/**
  - app/extensions/imc/**
  - tests/Integration/Student/GoldenMaster/StudentGoldenMasterTestCase.php
  - tests/Support/Builders/StudentGoldenMasterDatasetBuilder.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/student/controllers/**
  - app/src/**
acceptance:
  - "composer test:integration -- --filter StudentImcGoldenMaster   (verde no código atual, duas execuções seguidas, snapshot sem alteração)"
  - "composer test:integration -- --filter StudentImcKnownBugs   (só testes incompletos, com o link da issue)"
  - "composer lint"
  - "git diff --stat origin/docs/plano-modernizacao...HEAD -- app/   (vazio)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-09 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-09: student: golden master do acompanhamento de saúde (StudentIMCController: IMC, classificação, alergias, atualização e exclusão)

## Contexto
O acompanhamento de saúde não está na lista de regras críticas do plano (notas, frequência, aprovação, matrícula), mas grava dados de saúde de crianças e tem uma classificação por idade e sexo. Como o R4-STUDENT-18 vai extraí-lo, ele ganha uma rede de proteção própria, pequena, sobre a base do R4-STUDENT-04 e **depois** do R4-STUDENT-01 (acesso fechado).

O que o `app/modules/student/controllers/StudentimcController.php` faz hoje (conferido em 2026-12-02; o comportamento atual é o que se grava):
- **`actionCreate($studentId)` (≈L61–127):** 404 se o aluno não existe; só processa com `StudentImc`, `StudentDisorder` e `StudentIdentification` no POST. Classifica o IMC (`getclassification`, ≈L129–145): lê o nascimento em `d/m/Y` ou `Y-m-d`, calcula a idade com `DateTime('now')->diff(...)->y` (**depende do dia de hoje**), e para 5 a 18 anos usa `IMC::classificarIMCInfantil(imc, idade, 'masculino'|'feminino')` (`sex == 1` é masculino), senão `imcSituation(imc)` (`app/extensions/imc`). Com `StudentIdentification[deficiency_type_autism] == 1` marca `deficiency = 1` (≈L87; índice ausente é aviso de PHP). Valida os quatro models (IMC, transtornos, ficha e histórico) e grava **dentro de uma transação** com `rollback` em exceção (≈L100–117), incluindo `syncFoodAllergies`.
- **`syncFoodAllergies` (≈L240–263):** apaga todas as alergias do aluno e regrava os tipos marcados que estão na lista válida; o tipo `OUTRAS` só entra com descrição.
- **`actionUpdate($id)` (≈L152–210):** **sem transação**: `$model->save() && $history->save() && $identification->save()` em curto-circuito (falha no meio deixa a gravação parcial e renderiza sem mensagem); só atualiza `StudentDisorderHistory`, não `StudentDisorder` (o create atualiza os dois). Redireciona para `index` no sucesso.
- **`actionIndex($studentId)` (≈L284–319):** maior e menor IMC; com o aluno **sem nenhum IMC** `$highest` e `$lowest` são `null` e o `->IMC` (≈L315–316) é aviso de PHP; `variationRate` só existe com os dois.
- **`actionDelete($id)` (≈L270–279):** carrega o model duas vezes, apaga e redireciona para `index` (sem redirect em requisição com `ajax`).
- `actionStudentIndex`, `actionRenderStudentTable` e `actionStudentIMCReport` só montam listas e relatório.
- O acesso (papel e escola) é do R4-STUDENT-01; a classificação do `app/extensions/imc` não muda neste épico.

## Objetivo
Criar, atualizar, listar e excluir IMC, a classificação por idade e sexo e as alergias alimentares têm snapshot do comportamento atual e teste verde.

## Passos
1. Confirme os R4-STUDENT-01 e 04 integrados e `git diff --stat origin/docs/plano-modernizacao -- app/` vazio. Liste as regras no Handoff.
2. **Base.** `TestableStudentImcController` (subclasse de teste: registra `redirect`, `render`, flash; sem `Yii::app()->end()`) sobre o `StudentGoldenMasterTestCase`.
3. **Dataset** (`StudentImcGoldenMasterDatasetBuilder`, semente fixa): alunos com **nascimento calculado a partir de hoje** (idade e meses fixos, por exemplo "8 anos e 6 meses atrás"), para o snapshot não envelhecer; um de cada sexo; um adulto; um sem IMC; um com vários IMC.
4. **Casos:** criar (criança masculina e feminina, idade 4, 5, 18 e 19 para as fronteiras, adulto); alergias (nenhuma marcada, tipos válidos, `OUTRAS` com e sem descrição, tipo inválido); validação falha (renderiza, nada gravado); exceção no meio da gravação (o `rollback` desfaz tudo); `deficiency_type_autism` presente e ausente; atualizar (sucesso; falha parcial sem transação); `index` com zero, um e vários IMC (`variationRate`); excluir.
5. Snapshot em `tests/_data/student-golden-master/imc/snapshot.json` (formato do R4-STUDENT-04). Rode duas vezes e confira `git status --short tests/_data` sem mudança.
6. **Defeitos** (`StudentImcKnownBugsTest`, `markTestIncomplete('Bug: <issue>')`): `index` sem IMC lê propriedade de `null`; `update` sem transação; `update` não grava `StudentDisorder`; índice `deficiency_type_autism` ausente. Liste as issues sugeridas, sem corrigir.

## Fora de escopo
- Qualquer alteração em `app/**` e em `app/extensions/imc`.
- Acesso por papel e escola (R4-STUDENT-01) e o JS de saúde (R4-STUDENT-21).
- Corrigir os defeitos.

## Critérios de aceite
- [x] Golden master verde no código atual, duas vezes, sem alterar o snapshot, e sem depender do dia da execução.
- [x] As fronteiras de idade (4, 5, 18 e 19 anos) e os dois sexos estão cobertos.
- [x] Cada defeito tem teste incompleto com issue sugerida.
- [x] Nenhum arquivo de `app/` mudou.

## Como verificar
```bash
composer test:integration -- --filter StudentImcGoldenMaster   # verde; rode duas vezes (e em outro dia, se possível)
git status --short tests/_data/student-golden-master            # sem mudança entre as execuções
composer test:integration -- --filter StudentImcKnownBugs       # só incompletos
composer lint
git diff --stat origin/docs/plano-modernizacao...HEAD -- app/    # vazio
php scripts/check-task-scope --branch=task/R4-STUDENT-09 --base=origin/docs/plano-modernizacao
```
Requer `tag-app` e `mysql-test`. Sem teste de navegador.

## Handoff
### Regras do fluxo caracterizado (`StudentIMCController`, pós `R4-STUDENT-01`)
1. `actionCreate($studentId)` (`StudentIMCController::actionCreate`): valida aluno via `loadScopedStudent($studentId)`; processa `POST` com `StudentImc`, `StudentDisorder` e `StudentIdentification`; classifica via `getclassification()` (`age >= 5 && age <= 18` usa `IMC::classificarIMCInfantil` por idade/sexo, senão `IMC::imcSituation`); se `$_POST['StudentIdentification']['deficiency_type_autism'] == 1`, marca `deficiency = 1` (índice ausente gera warning); valida os 4 models e salva dentro de `beginTransaction()` com `rollback()` em exceção + `syncFoodAllergies()`; sucesso grava flash `success` e redireciona para `['index', 'studentId' => $studentId]`.
2. `syncFoodAllergies()` (`StudentIMCController::syncFoodAllergies`): apaga todas as alergias do aluno e, se `food_allergies` ativo, grava apenas os tipos na interseção com `StudentFoodAllergy::typeLabels()`; tipo `OUTRAS` só grava quando `food_allergy_other` (trimmed) não está vazio.
3. `actionUpdate($id)` (`StudentIMCController::actionUpdate`): carrega IMC + aluno no escopo; salva `$model->save() && $modelStudentDisorderHistory->save() && $modelStudentIdentification->save()` em curto-circuito **fora de transação** (falha na identificação deixa IMC e histórico já alterados no banco) e **não** atualiza `StudentDisorder`.
4. `actionIndex($studentId)` (`StudentIMCController::actionIndex`): calcula `$highest`, `$lowest` e `variationRate = (($highest - $lowest) / $lowest) * 100` (formatado com 2 casas); sem nenhum IMC cadastrado, `$highest->IMC` e `$lowest->IMC` leem propriedade de `null` (retornando `null` com warning).
5. `actionDelete($id)` (`StudentIMCController::actionDelete`): valida IMC + aluno no escopo, apaga e redireciona para `['index', 'studentId' => $studentId]` (salvo com `$_GET['ajax']`).

### Casos cobertos no snapshot (`tests/_data/student-golden-master/imc/snapshot.json`)
- 20 casos (`01`..`20`): criança masc/fem 8 anos, fronteiras de idade 4/5/18/19 e adulto 25 (nascimentos calculados relativamente a `today` menos `P{N}Y6M`, sem depender da data de execução), alergias (desmarcado, válidas + `OUTRAS` com descrição + tipo inválido, `OUTRAS` sem descrição), validação falha, exceção com `rollback` (via proxy `CDbConnection` com SAVEPOINT), `deficiency_type_autism` presente/ausente, update sucesso (comprovando `StudentDisorder` inalterado), update falha parcial sem transação, `index` com 0/1/vários IMC (`variationRate`) e `delete`.

### Como rodar
```bash
composer test:integration -- --filter StudentImcGoldenMaster
composer test:integration -- --filter StudentImcKnownBugs
```

### Issues sugeridas (defeitos caracterizados em `StudentImcKnownBugsTest`)
1. **`StudentIMCController::actionIndex` acessa `$highest->IMC` e `$lowest->IMC` sem verificar `null` quando o aluno não possui IMC**
   - Passos: abrir `student/studentimc/index` para aluno sem registros em `student_imc`.
   - Atual: acessa `null->IMC` gerando warning de PHP.
   - Esperado: tratar `$highest?->IMC` e `$lowest?->IMC` com segurança.
2. **`StudentIMCController::actionUpdate` persiste IMC, histórico e ficha fora de transação**
   - Passos: enviar `POST` em `student/studentimc/update` com `StudentImc` válido e `StudentIdentification[name] = ''`.
   - Atual: `student_imc` e `student_disorder_history` são salvos mesmo quando `StudentIdentification::save()` falha.
   - Esperado: validar tudo antes e executar dentro de transação única (`R4-STUDENT-18`).
3. **`StudentIMCController::actionUpdate` atualiza apenas `StudentDisorderHistory` e não sincroniza `StudentDisorder`**
   - Passos: alterar `tdah` ou `food_allergies` em `student/studentimc/update`.
   - Atual: `student_disorder_history` é atualizado mas `student_disorder` permanece com os valores antigos (divergindo de `actionCreate`).
   - Esperado: manter `student_disorder` e `student_disorder_history` consistentes (`R4-STUDENT-18`).
4. **`StudentIMCController::actionCreate` e `actionUpdate` leem `$_POST['StudentIdentification']['deficiency_type_autism']` sem checar existência**
   - Passos: enviar `POST` sem a chave `deficiency_type_autism` em `StudentIdentification`.
   - Atual: gera warning de índice indefinido.
   - Esperado: usar `($_POST['StudentIdentification']['deficiency_type_autism'] ?? 0) == 1` (ou DTO tipado no `R4-STUDENT-18`).

### Verificações
- `phpunit --testsuite Integration --filter StudentImcGoldenMaster` (2x seguidas): OK (1 test, 3 assertions), snapshot estável e independente da data de execução.
- `phpunit --testsuite Integration --filter StudentImcKnownBugs`: 4/4 Incomplete.
- `php-cs-fixer --config=.php-cs-fixer.src.php --dry-run`: OK (0 violações).
- `git diff --stat origin/docs/plano-modernizacao...HEAD -- app/`: vazio (0 arquivos em `app/`).
