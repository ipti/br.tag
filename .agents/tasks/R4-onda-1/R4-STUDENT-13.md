---
id: R4-STUDENT-13
title: "student: extrair a alteração de matrícula (status, turma e histórico) do EnrollmentController::actionUpdate"
release: R4
module: student
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-12]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, extração de services) e seção 8.6 (onda 1, pacote SVC)"
write_scope:
  - app/src/Student/Domain/Enrollment/EnrollmentStatusChange*.php
  - app/src/Student/Application/Enrollment/ChangeEnrollment*.php
  - app/src/Student/Infrastructure/Yii/Enrollment/EnrollmentRepository.php
  - tests/Unit/Student/Enrollment/ChangeEnrollment*.php
  - tests/Integration/Student/Enrollment/ChangeEnrollment*.php
  - app/modules/student/controllers/EnrollmentController.php
  - phpstan/baseline/student.neon
read_only:
  - app/models/StudentEnrollment.php
  - app/models/StudentIdentification.php
  - tests/Integration/Student/GoldenMaster/**
  - tests/_data/student-golden-master/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/Student/GoldenMaster/**
  - tests/_data/student-golden-master/**
acceptance:
  - "composer lint"
  - "composer analyse   (app/src/Student no nível máximo, sem baseline; legado sem erro novo)"
  - "composer test:unit -- --filter Student"
  - "composer test:integration -- --filter 'EnrollmentGoldenMaster|ChangeEnrollment'   (golden master da matrícula sem alteração de teste nem de snapshot)"
  - "git grep -nE \"Yii::app\\(\\)|::model\\(\\)|\\$_(GET|POST|REQUEST)\" -- app/src/Student/Domain app/src/Student/Application   (sem resultados)"
  - "cobertura do código novo >= 80%"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-13 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-13: student: extrair a alteração de matrícula (status, turma e histórico) do EnrollmentController::actionUpdate

## Contexto
`app/modules/student/controllers/EnrollmentController.php::actionUpdate` (≈L176–250, 75 linhas) carrega a matrícula, converte datas, valida, decide o histórico de status e grava. O R4-STUDENT-12 já extraiu criar, excluir e checar a exclusão; este card extrai a alteração. Golden master: R4-STUDENT-06.

Fatos conferidos em 2026-12-02, no estado atual do código (depois do PR #1354: a action perdeu o ramo que sincronizava a troca de status e de turma com o sistema estadual e as leituras de `$_POST['reason']` e `['secondReason']`; números de linha de antes do R4-STUDENT-03):
- **Carga e datas (≈L178–211):** `enrollment_date` de `Y-m-d` para `d/m/Y` para o formulário (≈L180–186); `$modelStudentIdentification` por `find('inep_id="..."')` (≈L188; o R4-STUDENT-03 troca por `findByAttributes`). Lista de turmas: admin vê todas do ano; os demais, as da escola da matrícula (≈L194–211).
- **Gravação (≈L213–238):** valida **antes** de atribuir os atributos (≈L213), atribui (≈L214), converte a data de volta (`createFromFormat('d/m/Y')->format('Y-m-d')`; inválida é `Error`, ≈L215–216) e define `school_inep_id_fk` pela turma escolhida (≈L217). O **histórico de status** (≈L219–228) compara `$model->status` com o status do POST depois da atribuição em massa e, por isso, parece **nunca ser gravado** (o golden master do R4-STUDENT-06 confirma ou desmente). **Este card preserva o que o golden master gravou**, inclusive se for "nunca grava"; o defeito vai para issue e para a pergunta 5 do épico.
- Fim (≈L230–249): `save()`, flash `success` (`Matrícula alterada com sucesso!`), `Log` `U` e **render** (não há redirect). Trocar status ou turma não dispara mais nada além da gravação local.
- `StudentEnrollment`, `StudentIdentification` e `StudentEnrollmentHistory` são models de `app/models/` (arquivos com dono): entram por `use` no repositório.

## Objetivo
`actionUpdate` fica magra e delega a `ChangeEnrollmentService`, sem mudar nenhum resultado do golden master.

## Passos
1. Confirme o golden master do R4-STUDENT-06 verde e o R4-STUDENT-12 integrado. Leia o resultado da conferência do histórico no Handoff do R4-STUDENT-06.
2. **Domain:** `EnrollmentStatusChange` (valor: status anterior e status novo) e a regra de quando o histórico deve ser gravado, **escrita como o código de hoje a decide** (comente o motivo). Sem Yii nem ActiveRecord.
3. **Infrastructure:** acrescente a `EnrollmentRepository` (R4-STUDENT-12) os métodos de carga, atribuição, conversão de data, gravação do histórico e da matrícula. DTOs `readonly`.
4. **Application:** `ChangeEnrollmentInput` (id, atributos do POST), `ChangeEnrollmentResult` (matrícula atualizada para o formulário e erros por campo) e `ChangeEnrollmentService` com `handle(Input, UserContext): Result`. Preserve o texto dos flashes e registre no Handoff qualquer diferença visível.
5. **Action magra:** monta o Input, chama o service, traduz o `Result` em flash e render (sem redirect, como hoje).
6. Testes unitários: o `EnrollmentStatusChange`, a regra do histórico (cada combinação de status) e o service com repositório dublê (matrícula válida, inválida, data inválida como hoje, turma de outra escola).
7. Rode o golden master **sem alterá-lo**. Atualize `phpstan/baseline/student.neon`.

## Fora de escopo
- Corrigir o histórico de status (decisão de produto, pergunta 5 do épico) e a data inválida que derruba a action.
- Transação nova (a gravação do histórico e da matrícula continua em dois `save()` soltos, como hoje).
- Criar, excluir e checar a exclusão (R4-STUDENT-12); a matrícula inline do aluno (R4-STUDENT-14 e 15).

## Critérios de aceite
- [x] `actionUpdate` não tem regra, SQL nem `Log` próprios.
- [x] O golden master da matrícula passa sem alteração de teste e de snapshot.
- [x] `Domain` e `Application` sem Yii, ActiveRecord e superglobais; PHPStan max sem baseline.
- [x] Cobertura do código novo >= 80%.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Student
composer test:integration -- --filter "EnrollmentGoldenMaster|ChangeEnrollment"
git grep -nE "Yii::app\(\)|::model\(\)|\\\$_(GET|POST|REQUEST)" -- app/src/Student/Domain app/src/Student/Application   # sem resultados
git diff --stat origin/docs/plano-modernizacao...HEAD -- tests/Integration/Student/GoldenMaster tests/_data/student-golden-master   # vazio
php scripts/check-task-scope --branch=task/R4-STUDENT-13 --base=origin/docs/plano-modernizacao
```
Teste de navegador (alterar status e turma da matrícula) segue `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação.

## Handoff
- **O que foi feito:**
  - **Domain (`app/src/Student/Domain/Enrollment/`):**
    - `EnrollmentStatusChange` (`final readonly`): encapsula `previousStatus`, `assignedStatus`, `postedStatus`, a regra legada `shouldRecordHistoryLegacy()` (pergunta 5 / issue `#1481`), `hasRealStatusChange()` e `formatDateForForm()`.
    - `EnrollmentStatusChangeOutcome` (`final readonly`): DTO de retorno da persistência de atualização (`saved`, `enrollment`, `displayEnrollmentDate`, `historyRecorded`, `statusChange`, `errors`).
  - **Infrastructure (`app/src/Student/Infrastructure/Yii/Enrollment/EnrollmentRepository.php`):**
    - Método `update(int $enrollmentId, array $attributes, UserContext $user): EnrollmentStatusChangeOutcome`, preservando escopo de escola/ano (incluindo herança RBAC de `admin`/`superuser`), validação pré e pós-atribuição, backfill de `student_fk`/`classroom_fk` por INEP, conversão de `enrollment_date` (`d/m/Y` ↔ `Y-m-d`) com `Error` em data inválida, regra legada de `StudentEnrollmentHistory` e dois `save()` soltos sem transação nova.
  - **Application (`app/src/Student/Application/Enrollment/`):**
    - `ChangeEnrollmentInput`, `ChangeEnrollmentResult`, `ChangeEnrollmentService` (`handle(Input, UserContext): Result`), sem Yii/ActiveRecord/superglobais, autowirado pelo PHP-DI (`ContainerServicesTest` verde).
  - **Controller (`app/modules/student/controllers/EnrollmentController.php`):**
    - `actionUpdate` reduzida a fachada magra delegando a `ChangeEnrollmentService`, preservando flash `'success'` = `'Matrícula alterada com sucesso!'`, refresh do model + data em `d/m/Y`, `addErrors` em caso de falha e render sem redirect.
    - Removido o método privado `loadScopedClassroom()`, agora sem chamadores no controller.
  - **Baseline (`phpstan/baseline/student.neon`):** removida a entrada não casada `Classroom::$school_inep_fk` de `EnrollmentController.php`.
- **Comportamentos legados preservados (fora de escopo, sem alteração de produto):**
  - **Pergunta 5 do épico (`#1481`):** `EnrollmentStatusChange::shouldRecordHistoryLegacy()` mantém a comparação entre o status já sobrescrito pela atribuição em massa e o status do POST (`history_rows_created = 0` quando `status` vem no POST).
  - **Data inválida (`07_update_data_invalida`):** `EnrollmentRepository::update()` mantém o disparo de `Error` quando `enrollment_date` não casa com `d/m/Y`.
  - **Gravação sem transação nova:** `StudentEnrollmentHistory::save()` e `StudentEnrollment::save()` continuam como dois `save()` independentes.
- **Verificações executadas:**
  - `php-cs-fixer` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php`): 0 violações.
  - `phpstan -c phpstan.src.neon app/src/Student`: `[OK] No errors` (nível max, sem baseline).
  - `phpstan -c phpstan.legacy.neon app/modules/student/controllers/EnrollmentController.php`: `[OK] No errors`.
  - `phpunit --testsuite Unit --filter Student`: 55 testes, 194 asserções (2 `Incomplete` pré-existentes de outros módulos); cobertura em `Domain/Enrollment` e `Application/Enrollment`: **100.00% de métodos e 100.00% de linhas**.
  - `phpunit --testsuite Integration --filter "EnrollmentGoldenMaster|ChangeEnrollment|StudentEnrollmentRepository|ContainerServicesTest"`: OK (7 testes, 45 asserções) — golden master verde sem alteração de teste nem snapshot.
  - Varredura de anel em `app/src/Student/Domain` e `app/src/Student/Application`: 0 ocorrências de `Yii::app()`, `::model()`, `$_GET`, `$_POST`, `$_REQUEST`.
  - `git diff --stat origin/docs/plano-modernizacao...HEAD -- tests/Integration/Student/GoldenMaster tests/_data/student-golden-master`: vazio.
