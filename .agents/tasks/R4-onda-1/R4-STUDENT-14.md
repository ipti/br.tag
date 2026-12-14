---
id: R4-STUDENT-14
title: "student: extrair o RegisterStudentService do StudentController::actionCreate (cadastro atômico)"
release: R4
module: student
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-04, R4-STUDENT-13]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B3, extração de services) e seção 8.6 (onda 1, pacote SVC)"
write_scope:
  - app/src/Student/Domain/Registration/**
  - app/src/Student/Application/Registration/RegisterStudent*.php
  - app/src/Student/Infrastructure/Yii/Registration/**
  - tests/Unit/Student/Registration/**
  - tests/Integration/Student/Registration/**
  - app/modules/student/controllers/StudentController.php
  - phpstan/baseline/student.neon
  - tests/_data/student-golden-master/registration/snapshot.json
read_only:
  - app/models/StudentIdentification.php
  - app/models/StudentEnrollment.php
  - app/src/Student/Infrastructure/Yii/Enrollment/**
  - app/src/Student/Application/Enrollment/**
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
  - "composer test:integration -- --filter 'StudentRegistrationGoldenMaster|RegisterStudent'   (só os casos parciais i e k do snapshot mudam, num commit dedicado que cita a aprovação da pergunta 6)"
  - "git grep -nE \"Yii::app\\(\\)|::model\\(\\)|\\$_(GET|POST|REQUEST)\" -- app/src/Student/Domain app/src/Student/Application   (sem resultados)"
  - "cobertura do código novo >= 80%"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-14 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-14: student: extrair o RegisterStudentService do StudentController::actionCreate (cadastro atômico)

## Contexto
É o card central do épico: o cadastro de aluno passa a ter regra em `app/src/Student`, atômica e testada. Só começa com o golden master do R4-STUDENT-04 verde no código atual.

Fatos conferidos em 2026-12-02, no estado atual do código (depois do PR #1354: detalhe do comportamento no Contexto do R4-STUDENT-04):
- `StudentController::actionCreate` (≈L372–491) mistura leitura do POST, duplicidade de CPF e de certidão (≈L404–417), gravação de seis grupos **sem transação** (ficha, documentos, restrições, transtornos, matrícula inline e vacinas, ≈L424–462), regra de data da matrícula por status (≈L440–445), `Log`, flash e redirect (≈L464–477). A action não chama mais nenhum serviço externo: o fim é o `$saved`.
- **Estado parcial hoje:** matrícula inválida ou falha em restrições e transtornos deixa a ficha gravada e o formulário volta sem mensagem; as vacinas são regravadas mesmo sem sucesso. São os casos (i) e (k) do golden master. O épico manda o cadastro **atômico**: este é o único ponto em que o comportamento muda de propósito (passo 6).
- A matrícula inline usa regras próprias (data por status, `daily_order`), diferentes da tela de matrícula (R4-STUDENT-12); reaproveite o repositório de matrícula do R4-STUDENT-12 para `daily_order` e duplicidade, e crie a política de data aqui.
- `app/src/Shared/Db/TransactionManager` (interface) e `YiiTransactionManager` (reaproveita a transação aberta; o Yii 1 não aninha) já existem. `Clock` não existe: a data de hoje entra **pelo Input**, que a action monta (`date('Y-m-d')`).
- Modelos (`StudentIdentification`, `StudentDocumentsAndAddress`, `StudentRestrictions`, `StudentDisorder`, `StudentEnrollment`, `StudentVaccine`, `Log`) são de `app/models/` (arquivos com dono): entram por `use` no repositório. A validação continua sendo o `validate()` deles.

## Objetivo
`actionCreate` fica magra e delega a `RegisterStudentService`, que grava tudo numa transação, com o comportamento do golden master mantido (exceto os casos parciais aprovados).

## Passos
1. Confirme o golden master do R4-STUDENT-04 verde no código atual e os R4-STUDENT-04 e 13 integrados.
2. **Domain** (`Tag\Student\Domain\Registration`): `EnrollmentDatePolicy::resolve(string $status, ?string $postedDate, string $today): string` (status `1` devolve hoje; senão lê `d/m/Y` e cai em hoje se for inválida ou vazia) e `RegistrationOutcome` (enum: `Created`, `ValidationFailed`, `DuplicateCpf`, `DuplicateCertificate`).
3. **Infrastructure** (`Tag\Student\Infrastructure\Yii\Registration\StudentRegistrationRepository`, concreto e não `final`): localizar duplicidade por CPF e por termo de certidão; montar e validar os models da ficha, dos documentos, das restrições e dos transtornos (inclusive `id_indigenous_people` vazio como nulo, `school_inep_id_fk` e `student_fk` dos documentos como hoje, `last_change`); gravar a matrícula inline (`daily_order` pelo repositório de matrícula); trocar as vacinas com `deleteAll('student_id = :id', ...)` e reinserção. Devolva DTOs `readonly` e erros por campo e por model, nunca ActiveRecord.
4. **Application** (`Tag\Student\Application\Registration`): `RegisterStudentInput` (`fromArray` com os quatro grupos, a matrícula opcional, as vacinas e a data de hoje), `RegisterStudentResult` (desfecho, id e erros por model) e `RegisterStudentService::handle(Input, UserContext): Result`. Ordem: duplicidades; transação (`TransactionManager`) com ficha, documentos, restrições, transtornos, matrícula e vacinas; `Log` `C` depois do commit.
5. **Action magra:** monta o Input, chama o service e traduz o `Result` em flash, redirect (`index` com `sid`) ou render do formulário (a action recria os models só para o render, a partir do Input e dos erros do `Result`). Mantenha o texto dos flashes. Testes unitários (`tests/Unit/Student/Registration/`): política de data (status 1, data válida, inválida, vazia), o service com repositório dublê e `FakeTransactionManager` (commit, rollback em falha, `Log` só depois do commit) e os desfechos de duplicidade. Integração do repositório em `tests/Integration/Student/Registration/`.
6. **Atomicidade (passo condicional).** Primeiro entregue o service **preservando** o golden master inteiro (sem transação nos casos parciais ou com a transação ainda desligada). Só depois, com a pergunta 6 do épico respondida no Handoff deste card, ligue a transação e, em **commit dedicado que cita a aprovação**, regrave **apenas** os casos (i) e (k) de `tests/_data/student-golden-master/registration/snapshot.json`. Qualquer outro caso que mude: pare e registre.
7. Rode o golden master. Atualize `phpstan/baseline/student.neon`.

## Fora de escopo
- A atualização de aluno (R4-STUDENT-15), a transferência (16) e a exclusão (17).
- Corrigir `student_fk` dos documentos (INEP no create, id no update), a mensagem de CPF "do responsável" e as demais issues do golden master.
- Alterar `app/models/**`, os testes do golden master e os outros snapshots.

## Critérios de aceite
- [x] `actionCreate` não tem regra, SQL nem `Log` próprios.
- [x] O golden master do cadastro passa; só os casos parciais aprovados mudaram, num commit dedicado com a decisão citada.
- [x] O cadastro grava numa transação (testado com `FakeTransactionManager`) e o `Log` só sai depois do commit.
- [x] `Domain` e `Application` sem Yii, ActiveRecord e superglobais; PHPStan max sem baseline.
- [x] Cobertura do código novo >= 80%.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Student
composer test:integration -- --filter "StudentRegistrationGoldenMaster|RegisterStudent"
git grep -nE "Yii::app\(\)|::model\(\)|\\\$_(GET|POST|REQUEST)" -- app/src/Student/Domain app/src/Student/Application   # sem resultados
git diff --stat origin/docs/plano-modernizacao...HEAD -- tests/Integration/Student/GoldenMaster   # vazio (o teste não muda)
php scripts/check-task-scope --branch=task/R4-STUDENT-14 --base=origin/docs/plano-modernizacao
```
Teste de navegador (cadastrar aluno com e sem matrícula) segue `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação.

## Handoff
- **Decisão da Pergunta 6 do épico (aprovada pela revisão humana em 2026-12-14):**
  - Aprovada a ativação da atomicidade transacional no cadastro de aluno (`RegisterStudentService` com `$rollbackOnFailure = true`).
  - Commit 1 (`589cdc2c8`): extração completa do `RegisterStudentService` preservando 100% do golden master (`snapshot.json` intocado).
  - Commit 2 (dedicado): ativação da transação/rollback atômico e atualização **exclusiva** dos casos `i_matricula_invalida_com_vacinas` e `k_falha_restricoes_estado_parcial` em `tests/_data/student-golden-master/registration/snapshot.json` (todos os demais 10 casos idênticos; linhas órfãs de ficha, documentos, restrições, transtornos e vacinas agora são desfeitas integralmente em caso de falha).
- **O que foi feito:**
  - **Domain (`app/src/Student/Domain/Registration/`):**
    - `EnrollmentDatePolicy::resolve(string $status, ?string $postedDate, string $today): string`
    - `RegistrationOutcome` (enum: `Created`, `ValidationFailed`, `DuplicateCpf`, `DuplicateCertificate`)
    - `StudentRegistrationErrors` e `StudentRegistrationPersistenceResult` (`final readonly`)
  - **Infrastructure (`app/src/Student/Infrastructure/Yii/Registration/StudentRegistrationRepository.php`):**
    - Concreto e não `final`: `cpfExists()`, `certificateTermExists()`, `saveStudent()` (com `SAVEPOINT r4_student_register` quando já existe transação ativa no `IntegrationTestCase`, garantindo rollback real tanto em produção via `YiiTransactionManager` quanto em testes de integração).
    - Preserva os comportamentos fora de escopo: `id_indigenous_people === ''` → `null`, `trim(name)`, `student_fk = inep_id` em `StudentDocumentsAndAddress` no create (`#1473`), `daily_order = getDailyOrder()`, mensagem de CPF "do responsável" (`#1474`).
  - **Application (`app/src/Student/Application/Registration/`):**
    - `RegisterStudentInput`, `RegisterStudentResult`, `RegisterStudentAbortedException` e `RegisterStudentService` (`handle(Input, UserContext): Result`), autowirado pelo PHP-DI (`ContainerServicesTest` verde).
    - Ordem: duplicidade de CPF → duplicidade de termo de certidão → `TransactionManager::transactional(...)` (com rollback via `RegisterStudentAbortedException` em falha) → `StudentAuditLog::record('student', id, 'C', name)` **somente após o commit**.
  - **Controller (`app/modules/student/controllers/StudentController.php`):**
    - `actionCreate` reduzida a fachada magra delegando a `RegisterStudentService`, preservando flashes, redirects (`['index']` e `['index', 'sid' => id]`), `addErrors` nos 5 models e render `'create'`.
- **Verificações executadas:**
  - `php-cs-fixer` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php`): 0 violações.
  - `phpstan -c phpstan.src.neon app/src/Student`: `[OK] No errors` (nível max, sem baseline).
  - `phpstan -c phpstan.legacy.neon app/modules/student/controllers/StudentController.php`: `[OK] No errors`.
  - `phpunit --testsuite Unit --filter Student`: 68 testes, 247 asserções (cobertura > 93% em `Domain/Registration` e `Application/Registration`, com `FakeTransactionManager` validando commit, rollback em falha e `Log` apenas após commit).
  - `phpunit --testsuite Integration --filter "StudentRegistrationGoldenMaster|RegisterStudent|ContainerServicesTest"`: OK (4 testes, 31 asserções).
  - `git grep -nE 'Yii::app\(\)|::model\(\)|\$_(GET|POST|REQUEST)' -- app/src/Student/Domain app/src/Student/Application`: 0 ocorrências.
  - `git diff --stat origin/docs/plano-modernizacao...HEAD -- tests/Integration/Student/GoldenMaster`: vazio.
- **Issues possivelmente resolvidas com o merge (para conferência):**
  - `#1471` (cadastro sem transação deixa ficha órfã) e `#1472` (vacinas gravadas mesmo com falha de matrícula) passam a ficar resolvidas pela atomicidade ativada neste card (os testes em `StudentRegistrationKnownBugsTest` ficam para atualização futura, pois `tests/Integration/Student/GoldenMaster/**` está em `forbidden` neste card).
