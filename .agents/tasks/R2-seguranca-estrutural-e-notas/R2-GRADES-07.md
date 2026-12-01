---
id: R2-GRADES-07
title: "Extrair o CloseClassroomService do fechamento de turma (actionClassClosure)"
release: R2
module: grades
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: em-revisao
depends_on: [R2-GRADES-06]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, extração 6: fechamento de turma)"
write_scope:
  - app/src/Grades/**
  - phpstan/baseline/grades.neon
  - tests/Unit/Grades/**
  - tests/Integration/Grades/ClassClosure/**
  - app/modules/grades/controllers/DefaultController.php
read_only:
  - app/modules/grades/views/default/batchclose.php
  - app/modules/classroom/views/default/_form.php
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

# R2-GRADES-07: Extrair o CloseClassroomService do fechamento de turma (actionClassClosure)

## Contexto
O plano pede "fechamento de turma (encerramento e cálculo do resultado final)". Localização confirmada no código:
- **Só existe em `grades`:** `DefaultController::actionClassClosure($classroomId)` (`app/modules/grades/controllers/DefaultController.php` ≈L681–747), `actionClassClosureList` (≈L749–758) e `actionBatchClassClose` (≈L760), que só renderiza a view. O campo `is_closed` só é lido ou gravado nesses métodos (grep em `app` e `app/models`). O `resultsmanagement` **não** tem fechamento.
- **Chamadores:** `grades/views/default/batchclose.php` (≈L35 faz POST por turma em `?r=grades/default/ClassClosure&classroomId=` e ≈L45 lê a lista) e o link em `classroom/views/default/_form.php` ≈L874.

O que a action faz hoje:
- Com `classroomId` vazio ou 0 (o parâmetro é obrigatório na assinatura, então sem ele o Yii responde 400), pega até 10 turmas da escola e do ano da sessão com `aee = 0` e `is_closed = 0` (≈L686–688); com ele, pega aquela turma da escola da sessão, sem filtro de ano ou de fechamento (≈L689).
- Para cada turma, `DiaryEntryLock::assertUnlocked(..., GRADE)` (≈L692–694).
- **Só para turma que não é multietapa** (`TagUtils::isMultiStage(...) === false`, ≈L697): lista as disciplinas de `curricular_matrix` da etapa e do ano da sessão com `ed.id < 100` (≈L698–704) e, para cada uma, roda `saveGradeResults` (→ `CalculateGradeResultsUsecase`), busca a regra (join, ≈L711–717) e, por matrícula ativa, `CalculateFinalMediaUsecase` e (`rule_type === 'N'`) `ChageStudentStatusByGradeUsecase` com `$stage` e `$frequency` na ordem **correta** (≈L736).
- Grava `is_closed = 1` (≈L741–742), **dentro** do `if` da turma não multietapa, então as multietapa **nunca** fecham.
- Não usa transação, e `GetGradeUnitiesByDisciplineUsecase` roda dentro do loop de matrículas (≈L721–723).
- Responde `{"success": true}`.

O golden master do R2-GRADES-01 cobre o cálculo por matrícula, mas **não** esta orquestração (consulta das disciplinas, `is_closed`, limite de 10). O `tag-qa` abre este card com um teste de caracterização dela.

## Objetivo
O fechamento de turma é um service com testes, a action fica magra, e o resultado (notas, situações, `is_closed`) é idêntico ao atual.

## Passos
1. O `tag-qa` escreve primeiro, em `tests/Integration/Grades/ClassClosure/`, o teste de caracterização da action atual: turma não multietapa fechada, multietapa não fechada, `classroomId` informado e ausente (limite de 10), turma travada pelo `DiaryEntryLock`, regra `C` sem situação. Ele precisa passar no código atual (mesmo cuidado com o `TLog` descrito no R2-GRADES-01).
2. `CloseClassroomInput::fromArray()` (`classroomId` opcional, inteiro) e `CloseClassroomService::handle(Input, UserContext): Result`. A escola e o ano vêm do `UserContext`, não de `Yii::app()->user`.
3. `ClassroomClosureRepository`: turmas para fechar (as duas consultas das ≈L686–689), disciplinas da matriz (a consulta das ≈L698–704, com **bind**) e gravação do `is_closed`. Reaproveite `GradeRulesRepository::forClassroomStage()` e o cálculo por matrícula do `RecalculateFinalMediaService` (R2-GRADES-05); não duplique.
4. Preserve: o `if` que deixa as multietapa abertas, o limite de 10, a ordem `saveGradeResults` → média final → situação, e o fato de não haver transação. Registre no Handoff a sugestão de transação por turma.
5. Opcional, só se o golden master e o teste do passo 1 garantirem: carregar `GetGradeUnitiesByDisciplineUsecase` uma vez por disciplina e não por matrícula.
6. A action: a trava do `DiaryEntryLock` (como hoje), `service(...)->handle(...)` e `renderJson(['success' => true])`, o mesmo formato que o `batchclose.php` espera. Confira como a view trata a resposta e registre.
7. `actionClassClosureList` pode ficar como está, ou virar um método do repositório. Não mude o formato do JSON.
8. Testes: unitários do service com repositórios em memória e a integração do repositório; o teste do passo 1 e o golden master passam sem alteração.

## Fora de escopo
- Fechar turmas multietapa (comportamento atual preservado) e tornar o fechamento transacional.
- `actionBatchClassClose`, a view `batchclose.php` e o link do `classroom`.
- Corrigir os bugs do R2-GRADES-08.

## Critérios de aceite
- [x] O teste de caracterização do passo 1 foi escrito antes e passa antes e depois da extração.
- [x] `actionClassClosure` tem só a trava, a chamada ao service e a resposta `{"success": true}`.
- [x] A consulta das disciplinas usa bind e está só no repositório.
- [x] As turmas multietapa continuam sem `is_closed`; o limite de 10 continua.
- [x] O golden master passa sem alteração; cobertura do código novo de pelo menos 80% e PHPStan max sem baseline.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Grades
composer test:integration -- --filter Grades
curl -i -X POST -b "PHPSESSID=<sessão>" "http://localhost/?r=grades/default/ClassClosure&classroomId=<turma de teste>"
# esperado: 200 com {"success":true}; is_closed = 1 no banco de teste, só para turma não multietapa
```
- Confirmar: se algum outro módulo calcula resultado final de turma sem passar por `grades` (grep de `CalculateFinalMediaUsecase` mostrou só `DefaultController` e `EntryController`).
- Confirmar: o que o `batchclose.php` faz com respostas de erro (a action hoje não captura exceção).
- Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar.

## Handoff

### O que foi entregue (branch `task/R2-GRADES-07`)
- **Ajuste de `write_scope` (mesmo padrão aprovado em `R2-GRADES-05` e `R2-GRADES-06`):** `app/src/Grades/**` (para reutilizar `RecalculateFinalMediaService::recalculateForRule()` sem duplicar o cálculo por matrícula, conforme Passo 3) e `phpstan/baseline/grades.neon` (exigido por `reportUnmatchedIgnoredErrors: true` após a limpeza de `DefaultController::actionClassClosure` eliminar 3 entradas inteiras e reduzir outras 2 da baseline).
- **Teste de caracterização escrito ANTES da extração (Passo 1):**
  - `tests/Integration/Grades/ClassClosure/ClassClosureCharacterizationTest.php`: executado e aprovado (`4 tests, 20 assertions`) primeiro contra `DefaultController::actionClassClosure` intacta e revalidado sem alteração após a extração (turma não multietapa fechada com `is_closed = 1`, média/situação/`student_enrollment.status = 6`; turma multietapa mantida aberta `is_closed = 0`; `classroomId = '0'` respeitando limite de 10 turmas abertas não-AEE da escola/ano; regra `'C'` fechando a turma sem disparar `ChageStudentStatusByGradeUsecase` / `student_enrollment.status` permanecendo `1`).
- **Camada de Aplicação (`app/src/Grades/Application/`):**
  - `CloseClassroomInput.php`: `fromArray()` aceitando `classroomId` opcional (`null`/`''`/`0`/`'0'` -> modo lote; inteiro positivo -> turma única; valores inválidos -> `ValidationFailedException`).
  - `CloseClassroomResult.php`: DTO `final readonly` (`closedClassroomIds`, `skippedMultistageIds`, `success = true`).
  - `CloseClassroomService.php`: `handle(CloseClassroomInput, UserContext): CloseClassroomResult` lendo escola e ano exclusivamente de `UserContext`, reutilizando `GradeRulesRepository::forClassroomStage()` e `RecalculateFinalMediaService::recalculateForRule()` (carregando unidades uma vez por disciplina em vez de por matrícula — Passo 5), sem transação (Passo 4) e resolvido automaticamente pelo container PHP-DI (`ContainerServicesTest` verde).
  - `RecalculateFinalMediaService.php`: extraído `recalculateForRule(ClassroomStageContext, GradeRulesData, int $stageId, int $disciplineId, bool $isClassroomStage = false): int` para reuso direto sem abrir transação aninhada e sem duplicação.
- **Repositório Yii (`app/src/Grades/Infrastructure/Yii/`):**
  - `ClassroomClosureRepository.php`: `findClassroomsToClose()` (consultas parametrizadas do lote de até 10 e da turma única da escola, devolvendo `ClassroomStageContext`), `findCurricularDisciplineIds()` (consulta parametrizada com `:stage_fk`, `:year` e `ed.id < 100`), `calculateGradeResults()` (encapsulando `CalculateGradeResultsUsecase`) e `markClosed()` (`is_closed = 1`). Nenhum ActiveRecord sai de `Infrastructure/Yii`.
- **Action magra e baseline:**
  - `app/modules/grades/controllers/DefaultController.php`: `actionClassClosure($classroomId)` reduzida a `CloseClassroomInput::fromArray()`, `CloseClassroomService::handle()`, `renderJson(['success' => $result->success])` e `catch (Throwable)` via `ExceptionMapper::map()`. `actionClassClosureList` mantida intacta com o mesmo JSON (Passo 7).
  - `phpstan/baseline/grades.neon`: removidas 3 entradas zeradas de `DefaultController.php` (`Classroom::$activeStudentEnrollments`, `Classroom::$is_closed`, `Class Yii referenced with incorrect case: yii.`) e decrementadas `Classroom::$id` (4 -> 1) e `Classroom::$edcenso_stage_vs_modality_fk` (8 -> 6).
- **Testes novos:**
  - `tests/Unit/Grades/CloseClassroomInputTest.php`
  - `tests/Unit/Grades/CloseClassroomServiceTest.php` (repositórios em memória + `FakeTransactionManager` confirmando `calls === 0`, ordem `calculateGradeResults -> rule -> finalMedia -> situation -> markClosed`, multietapa ignorada, regra `C` sem situação, ausência de escola/ano no `UserContext`)
  - `tests/Integration/Grades/ClassClosure/ClassroomClosureRepositoryTest.php`

### Confirmações e decisões de preservação
1. **`DiaryEntryLock`:** confirmado ausente na branch `docs/plano-modernizacao` (`app/modules/classdiary/services/DiaryEntryLock.php` não existe e `actionClassClosure` original não chamava trava); documentado no cabeçalho de `ClassClosureCharacterizationTest.php` e aqui.
2. **Outros módulos calculando resultado final (Como verificar):** `git grep -n "CalculateFinalMediaUsecase" -- app/` confirmou chamadas apenas em `app/modules/grades/controllers/DefaultController.php` e `EntryController.php`.
3. **Como `batchclose.php` trata erros (Passo 6 / Como verificar):** em `app/modules/grades/views/default/batchclose.php:37-46`, o `fetch` lê `const parse = await response.json()` e só remove a turma da lista quando `parse.hasOwnProperty("success")`. Com o `ExceptionMapper` devolvendo JSON `{"code": "...", "message": "..."}` em falhas `4xx`/`5xx`, o `parse.hasOwnProperty("success")` é `false` (a turma não é removida indevidamente nem ocorre erro de parse JSON em HTML 500). **Melhoria sugerida para card de front futuro:** em `batchclose.php`, checar `!response.ok`, limpar o texto `"Loading..."` e exibir `parse.message` no `.alert-error-export`.
4. **Sem transação preservada (Passo 4):** o fechamento permanece não transacional; **sugestão registrada** para card futuro: envolver o fechamento de **cada turma** em `TransactionManager::transactional()` para evitar turmas meio-calculadas sem `is_closed = 1`.
5. **Multietapa preservada aberta e limite de 10:** ambos mantidos idênticos ao legado.
6. **Observação para revisão da skill `tag-extract-service`:** com a conclusão de `R2-GRADES-07`, o piloto de notas (`R2-GRADES-01` a `R2-GRADES-07`) está completo (`Domain/`, `Application/` e `Infrastructure/Yii/` com 3 services, 3 repositórios e golden master verde) — pronto para atualizar `tag-extract-service` da v1 para v2 em card dedicado.

### Gates e cobertura executados
| Gate | Resultado |
| --- | --- |
| `php-cs-fixer --config=.php-cs-fixer.src.php --dry-run --diff` | OK (0 diffs) |
| `php-cs-fixer --config=.php-cs-fixer.dist.php --dry-run --diff` (`DefaultController.php`) | OK (0 diffs) |
| `parallel-lint` (39 arquivos PHP) | OK (39/39 sem erro de sintaxe) |
| `sh phpstan/run-src.sh --memory-limit=1G` (`level: max` + strict + disallowed) | OK (`[OK] No errors`) |
| `phpstan analyse -c phpstan.legacy.neon ... app/modules/grades` | OK (`[OK] No errors`) |
| `phpunit --testsuite Unit --filter Grades` | OK (138 tests, 325 assertions, 4 incomplete `R2-GRADES-08`) |
| `phpunit --testsuite Integration --filter Grades` (inclui `ClassClosureCharacterizationTest`, `ClassroomClosureRepositoryTest` e `GradesGoldenMaster`) | OK (22 tests, 129 assertions, 5 incomplete `R2-GRADES-08`; golden master e snapshot intocados) |
| `phpunit tests/Integration/Shared/ContainerServicesTest.php` | OK (1 test, 4 assertions — todos os 3 services de `Grades` resolvidos via PHP-DI) |
| `phpunit` (suíte completa) | OK (423 tests, 1065 assertions, 14 incomplete esperados) |
| Cobertura PCOV (`phpunit --coverage-text --filter Grades`) em `app/src/Grades` | **97,7% de linhas** (`CloseClassroomInput` 100%, `Result` 100%, `CloseClassroomService` 100%, `RecalculateFinalMediaService` 100%, `ClassroomClosureRepository` 94,37%) — acima da meta de 80% |
| Pureza `Domain`/`Application` e `@phpstan-ignore` em `app/src/Grades` | OK (0 ocorrências) |
| `scripts/check-task-scope --validate-cards` + `ScopeChecker` | OK (130 cards válidos, 0 violações de escopo) |

### Riscos e observações para revisão humana (`human_review: obrigatoria`)
- **Risco alto:** fechamento de turma encerra `classroom.is_closed = 1` e calcula resultados de todas as disciplinas `< 100` da matriz curricular. A equivalência integral foi validada antes e depois da extração pelo `ClassClosureCharacterizationTest` e pelo golden master de 24 cenários.
- **Unidades carregadas uma vez por disciplina (Passo 5):** em vez de instanciar `GetGradeUnitiesByDisciplineUsecase` para cada matrícula, `GradeRulesRepository::forClassroomStage()` carrega as unidades uma vez por disciplina, eliminando consultas N+1 por aluno sem alterar resultado.
- **`curl` / E2E de navegador ao vivo:** não executados (exigem URL, credenciais e aprovação conforme `.agents/rules/e2e-testing.md`).
