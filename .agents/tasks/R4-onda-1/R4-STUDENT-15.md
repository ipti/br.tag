---
id: R4-STUDENT-15
title: "student: extrair o UpdateStudentService do StudentController::actionUpdate (atualização atômica)"
release: R4
module: student
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-05, R4-STUDENT-14]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, extração de services) e seção 8.6 (onda 1, pacote SVC)"
write_scope:
  - app/src/Student/Domain/Registration/**
  - app/src/Student/Application/Registration/UpdateStudent*.php
  - app/src/Student/Infrastructure/Yii/Registration/**
  - tests/Unit/Student/Update/**
  - tests/Integration/Student/Update/**
  - app/modules/student/controllers/StudentController.php
  - phpstan/baseline/student.neon
  - tests/_data/student-golden-master/update/snapshot.json
read_only:
  - app/models/StudentIdentification.php
  - app/models/StudentEnrollment.php
  - app/src/Student/Application/Registration/RegisterStudent*.php
  - app/src/Student/Infrastructure/Yii/Enrollment/**
  - app/src/Shared/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/Student/GoldenMaster/**
acceptance:
  - "composer lint"
  - "composer analyse   (app/src/Student no nível máximo, sem baseline; legado sem erro novo)"
  - "composer test:unit -- --filter Student"
  - "composer test:integration -- --filter 'StudentUpdateGoldenMaster|UpdateStudent'   (só os casos parciais do snapshot mudam, num commit dedicado que cita a aprovação da pergunta 6)"
  - "git grep -nE \"Yii::app\\(\\)|::model\\(\\)|\\$_(GET|POST|REQUEST)\" -- app/src/Student/Domain app/src/Student/Application   (sem resultados)"
  - "cobertura do código novo >= 80%"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-15 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-15: student: extrair o UpdateStudentService do StudentController::actionUpdate (atualização atômica)

## Contexto
Segundo service do cadastro. Reaproveita o repositório e a política de data do R4-STUDENT-14; só começa com o golden master do R4-STUDENT-05 verde no código atual.

Fatos conferidos em 2026-12-02, no estado atual do código (depois do PR #1354: detalhe no Contexto do R4-STUDENT-05):
- `StudentController::actionUpdate` (≈L501–634, 134 linhas) repete o padrão do create com diferenças que **o service preserva**: a checagem de CPF compara com o CPF antigo e **não há checagem de certidão duplicada** (≈L539–551); `student_fk` dos documentos recebe o **id** (≈L535); a data da matrícula inline é convertida com `createFromFormat` e `->format()` (≈L565–567), então data inválida ou ausente lança `Error` **depois** de a ficha estar gravada; a duplicidade de matrícula (`alreadyExists()`, ≈L575) tem o aviso sobrescrito pela mensagem final (≈L614–620); o `deleteAll` de vacinas só roda se já havia vacinas e **desmarcar todas não remove nenhuma** (≈L588–599).
- Gravação sem transação (≈L553–557 e ≈L577). A action não chama mais nenhum serviço externo depois de gravar.
- Final: flash `success`, `Log` `U`, `redirect(['index', 'id' => id])` (≈L601–613); falha da matrícula: flash `error` e redirect para `index` (≈L614–620).
- Os models e a validação são os mesmos do R4-STUDENT-14 (`app/models/`, arquivos com dono, por `use` no repositório).

## Objetivo
`actionUpdate` fica magra e delega a `UpdateStudentService`, atômico, sem mudar o golden master da atualização (exceto os casos parciais aprovados).

## Passos
1. Confirme o golden master do R4-STUDENT-05 verde no código atual e o R4-STUDENT-14 integrado.
2. **Domain e Infrastructure:** reaproveite `EnrollmentDatePolicy` e o repositório de registro (acrescente os métodos de carga por id, comparação do CPF antigo, e a troca de vacinas **como hoje**: só apaga se havia vacina). A conversão da data da matrícula fica no repositório com o **mesmo comportamento** (data inválida ou ausente lança exceção): registre no Handoff a classe da exceção, para a pergunta de produto (R4-STUDENT-05 lista o defeito).
3. **Application** (`Tag\Student\Application\Registration`): `UpdateStudentInput`, `UpdateStudentResult` (desfecho: atualizado, validação, CPF duplicado, matrícula duplicada, falha de matrícula; erros por model) e `UpdateStudentService::handle(Input, UserContext): Result`. Ordem: checagem de CPF; transação com ficha, documentos, restrições, transtornos, matrícula inline e vacinas; `Log` `U` depois do commit.
4. **Action magra:** monta o Input, chama o service e traduz em flash, redirect ou render; mantém os textos de flash, inclusive a sobrescrita da mensagem de matrícula duplicada (preservação registrada no Handoff).
5. Testes unitários (`tests/Unit/Student/Update/`): service com repositório dublê e `FakeTransactionManager` (commit, rollback, `Log` só depois do commit), CPF igual, novo e duplicado, vacinas (trocar, nova, nenhuma marcada). Integração do repositório em `tests/Integration/Student/Update/`.
6. **Atomicidade (passo condicional)**, como no R4-STUDENT-14: primeiro preserve todo o golden master; depois, com a pergunta 6 do épico respondida no Handoff, ligue a transação e regrave **só** os casos parciais de `tests/_data/student-golden-master/update/snapshot.json` (data inválida ou ausente com a ficha já gravada e falhas no meio da gravação), em **commit dedicado que cita a aprovação**.
7. Rode o golden master. Atualize `phpstan/baseline/student.neon`.

## Fora de escopo
- O cadastro (R4-STUDENT-14), a transferência e a exclusão (16 e 17).
- Corrigir a ausência da checagem de certidão, o `student_fk` divergente, a mensagem sobrescrita e as vacinas que não se desmarcam (issues do R4-STUDENT-05; decisão de produto).
- Alterar `app/models/**`, os testes do golden master e os outros snapshots.

## Critérios de aceite
- [x] `actionUpdate` não tem regra, SQL nem `Log` próprios.
- [x] O golden master da atualização passa; só os casos parciais aprovados mudaram, em commit dedicado.
- [x] A atualização grava numa transação (testado com `FakeTransactionManager`) e o `Log` só sai depois do commit.
- [x] `Domain` e `Application` sem Yii, ActiveRecord e superglobais; PHPStan max sem baseline.
- [x] Cobertura do código novo >= 80%.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Student
composer test:integration -- --filter "StudentUpdateGoldenMaster|UpdateStudent"
git grep -nE "Yii::app\(\)|::model\(\)|\\\$_(GET|POST|REQUEST)" -- app/src/Student/Domain app/src/Student/Application   # sem resultados
git diff --stat origin/docs/plano-modernizacao...HEAD -- tests/Integration/Student/GoldenMaster   # vazio (o teste não muda)
php scripts/check-task-scope --branch=task/R4-STUDENT-15 --base=origin/docs/plano-modernizacao
```
Teste de navegador (editar aluno, trocar CPF, adicionar matrícula) segue `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação.

## Handoff
- **Decisão da Pergunta 6 do épico (aprovada pela revisão humana em 2026-12-14 no `R4-STUDENT-14`):**
  - Commit 1 (`d4372b88f`): extração completa do `UpdateStudentService` preservando 100% dos 16 subcasos do golden master `R4-STUDENT-05` (`snapshot.json` intocado).
  - Commit 2 (dedicado): ativação da atomicidade transacional (`$rollbackOnFailure = true`) e atualização **exclusiva** dos 3 casos parciais em `tests/_data/student-golden-master/update/snapshot.json` (`g1` data inválida, `g2` data ausente e `h` matrícula duplicada — todas as gravações parciais de ficha/documentos agora são desfeitas integralmente; os outros 13 subcasos permaneceram idênticos).
- **O que foi feito:**
  - **Domain (`app/src/Student/Domain/Registration/`):**
    - `UpdateStudentOutcome` (enum: `Updated`, `ValidationFailed`, `DuplicateCpf`, `DuplicateEnrollment`, `EnrollmentFailed`) e `StudentUpdatePersistenceResult` (`final readonly`).
  - **Infrastructure (`app/src/Student/Infrastructure/Yii/Registration/StudentRegistrationRepository.php`):**
    - Métodos `findStudentCurrentCpf()` e `updateStudent()` com verificação de escopo por escola (incluindo herança RBAC de `admin`/`superuser`) e `SAVEPOINT r4_student_update` quando há transação ativa em testes de integração.
  - **Application (`app/src/Student/Application/Registration/`):**
    - `UpdateStudentInput`, `UpdateStudentResult`, `UpdateStudentAbortedException` e `UpdateStudentService` (`handle(Input, UserContext): Result`, autowirado pelo PHP-DI).
    - Ordem: checagem de CPF (compara com CPF anterior, sem checagem de certidão) → `TransactionManager::transactional(...)` (com rollback via `UpdateStudentAbortedException` ou exceção de data) → `StudentAuditLog::record('student', id, 'U', name)` **somente após o commit**.
  - **Controller (`app/modules/student/controllers/StudentController.php`):**
    - `actionUpdate` reduzida a fachada magra delegando a `UpdateStudentService`, preservando flashes, redirects (`/student/student/update` em CPF duplicado e `index` nos demais), `addErrors` e render `'update'`.
- **Comportamentos legados preservados (fora de escopo, issues do `R4-STUDENT-05`):**
  - **Exceção em data de matrícula inválida ou ausente (`#1477`):** `StudentRegistrationRepository::executeUpdate()` lança `Error` (`Call to a member function format() on false`) quando `enrollment_date !== ''` falha em `DateTime::createFromFormat('d/m/Y', ...)`, agora desfazendo as alterações da ficha/documentos via rollback.
  - **Ausência de checagem de certidão duplicada (`#1476`), `student_fk = id` nos documentos, sobrescrita do flash de matrícula duplicada pela mensagem genérica (`#1478`) e vacinas que não se desmarcam quando nenhuma vem selecionada (`#1479`):** todos preservados integralmente.
- **Verificações executadas:**
  - `php-cs-fixer` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php`): 0 violações.
  - `phpstan -c phpstan.src.neon app/src/Student`: `[OK] No errors` (nível max, sem baseline).
  - `phpstan -c phpstan.legacy.neon app/modules/student/controllers/StudentController.php`: `[OK] No errors`.
  - `phpunit --testsuite Unit --filter Student`: 74 testes, 290 asserções (**100.00%** de métodos e linhas em todas as classes novas de `UpdateStudent*` e `StudentUpdatePersistenceResult`, com `FakeTransactionManager`).
  - `phpunit --testsuite Integration --filter "StudentUpdateGoldenMaster|UpdateStudent|ContainerServicesTest"`: OK (4 testes, 28 asserções).
  - `git grep -nE 'Yii::app\(\)|::model\(\)|\$_(GET|POST|REQUEST)' -- app/src/Student/Domain app/src/Student/Application`: 0 ocorrências.
  - `git diff --stat origin/docs/plano-modernizacao...HEAD -- tests/Integration/Student/GoldenMaster`: vazio.
