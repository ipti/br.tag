---
id: R5-ENROLLMENTONLINE-11
title: "enrollmentonline (SVC-2): extrair ConfirmEnrollmentService (aluno novo ou existente, turma e solicitação) para app/src/EnrollmentOnline"
release: R5
module: enrollmentonline
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-10, R5-ENROLLMENTONLINE-08]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3, services), seção 8.5 (matrícula, sempre com uma pessoa) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/EnrollmentOnline/Domain/ClassroomEligibilityPolicy.php
  - app/src/EnrollmentOnline/Domain/ExistingStudentMatch.php
  - app/src/EnrollmentOnline/Domain/ConfirmationOutcome.php
  - app/src/EnrollmentOnline/Application/ConfirmEnrollmentInput.php
  - app/src/EnrollmentOnline/Application/ConfirmEnrollmentResult.php
  - app/src/EnrollmentOnline/Application/ConfirmEnrollmentService.php
  - app/src/EnrollmentOnline/Infrastructure/Yii/ConfirmEnrollmentRepository.php
  - app/src/EnrollmentOnline/Infrastructure/Yii/AvailableClassroomsRepository.php
  - app/modules/enrollmentonline/controllers/EnrollmentonlinestudentidentificationController.php
  - app/modules/enrollmentonline/repository/EnrollmentonlinestudentidentificationRepository.php
  - phpstan/baseline/enrollmentonline.neon
  - tests/Unit/EnrollmentOnline/Domain/ClassroomEligibilityPolicyTest.php
  - tests/Unit/EnrollmentOnline/Domain/ExistingStudentMatchTest.php
  - tests/Unit/EnrollmentOnline/Application/ConfirmEnrollmentInputTest.php
  - tests/Unit/EnrollmentOnline/Application/ConfirmEnrollmentServiceTest.php
  - tests/Integration/EnrollmentOnline/ServiceParity/ConfirmEnrollmentParityTest.php
  - tests/Integration/EnrollmentOnline/Security/StudentIdentificationAccessRulesTest.php
read_only:
  - app/src/Shared/Auth/UserContext.php
  - app/src/Shared/Auth/SchoolScope.php
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Student/Application/Registration/RegisterStudentService.php
  - app/src/Student/Application/Enrollment/RegisterEnrollmentService.php
  - app/models/StudentIdentification.php
  - app/models/StudentDocumentsAndAddress.php
  - app/models/StudentEnrollment.php
  - app/models/Classroom.php
  - tests/Integration/EnrollmentOnline/GoldenMaster/**
  - tests/_data/enrollmentonline-golden-master/confirm.snapshot.json
  - tests/_data/enrollmentonline-golden-master/confirm.accepted-divergences.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/EnrollmentOnline/GoldenMaster/**
  - tests/_data/enrollmentonline-golden-master/confirm.snapshot.json
acceptance:
  - "composer analyse (app/src/EnrollmentOnline no nível máximo, sem baseline)"
  - "composer test:unit -- --filter EnrollmentOnline (regras com 80% de cobertura)"
  - "composer test:integration -- --filter \"ConfirmEnrollmentGoldenMaster|ConfirmEnrollmentParity|StudentIdentificationAccessRules\""
  - "git grep -n \"Yii::app()->end\\|echo \" -- app/modules/enrollmentonline/repository   (sem resultados no que sobrou)"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-11 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-11: enrollmentonline (SVC-2): extrair ConfirmEnrollmentService (aluno novo ou existente, turma e solicitação) para app/src/EnrollmentOnline

## Contexto
Segundo card do pacote SVC. A confirmação de matrícula (`confirmEnrollment` e privados do repositório do módulo, ≈L137–329, e `actionConfirmEnrollment` do controller) cria aluno e matrícula a partir do pedido; o golden master do card 08 é o árbitro de comportamento. **Matrícula: `human_review: obrigatoria`.** Depois do card 01 o controller já valida perfil, escola do pedido e turma (as condições de `findAvailableClassroom`, ≈L217–249, copiadas no controller); este card as move para o `Domain`/`Infrastructure` e **apaga a cópia**.

**Decisão sobre `app/src/Student` (pergunta 6 do épico):** existem `RegisterStudentService` e `RegisterEnrollmentService` (R4-STUDENT, concluídos), que fazem cadastro de aluno e matrícula pelo módulo `student`. A confirmação online faz algo parecido (cria `StudentIdentification`, `StudentDocumentsAndAddress` e `StudentEnrollment`) com regras próprias (copia os atributos do pedido, zera `deficiency`, procura aluno por CPF ou por responsável e nome). **Sem decisão, este card NÃO reaproveita os services do `student`**: mantém a persistência atual atrás de `ConfirmEnrollmentRepository` e registra no Handoff, item por item, o que seria compartilhável (para a pessoa decidir um card de convergência depois). Reaproveitar mudaria validações e auditoria da matrícula.

## Objetivo
A confirmação de matrícula online é um service testado em `app/src/EnrollmentOnline`, com resultado igual ao do golden master, sem `echo`, `header` nem `Yii::app()->end()` fora do controller.

## Passos
1. **Domain:** `ClassroomEligibilityPolicy` (mesma escola da sessão, **mesma etapa** do pedido, ano do evento, vaga: `COUNT(DISTINCT se.id) < c.capacity` com os status `1,2,6,7,8,9,10` de `findAvailableClassroom`), `ExistingStudentMatch` (CPF primeiro; depois responsável + nome + nome do responsável; CPF vazio ignorado) e `ConfirmationOutcome` (aluno novo, existente, matrícula ativa, erro). Sem Yii.
2. **Application:** `ConfirmEnrollmentInput` (id do pedido, id da turma, `UserContext` com escola e perfil), `ConfirmEnrollmentResult` (`status`, `message`, `classroomName`, `classroomId`; o controller é quem monta o JSON `{status, message, data}` que o JS lê: **mesmo formato**). `ConfirmEnrollmentService::execute()` com **uma transação por chamada** (o legado já abre uma por ramo).
3. **Infrastructure/Yii:** `ConfirmEnrollmentRepository` (busca de aluno existente, criação, matrícula com `daily_order` via `StudentEnrollment::getDailyOrder()`, `updateSolicitationStatus`) e `AvailableClassroomsRepository` (a mesma consulta, usada também pela tela de `update`, que mostra as turmas disponíveis). Mantenha `deficiency = 0`, `edcenso_uf_fk`/`edcenso_city_fk` nulos e o que mais o golden master fixou; **não corrija** as divergências aceitas do card 08 (vaga, turma de outra escola no repositório etc.): o controller as barra pelo card 01 e o `ClassroomEligibilityPolicy` agora também, o que é **a única** mudança de comportamento do service em relação ao repositório e deve constar no `confirm.accepted-divergences.json` lido (o teste de paridade lista cada caso).
4. **Controller:** `actionConfirmEnrollment` fica com autorização (card 01), montagem do `Input`, chamada do service e `echo json_encode(...)`. O repositório legado perde `confirmEnrollment` e privados (`jsonSuccess` e `jsonError` saem; eram os que chamavam `Yii::app()->end()`).
5. **Testes:** unitários de `Domain` e do service (com repositório falso); `ConfirmEnrollmentParityTest` roda os cenários do card 08 contra o service e compara com `confirm.snapshot.json` (**não regrave**); a diferença só pode vir do `ClassroomEligibilityPolicy` (turma sem vaga, de outra escola ou de outra etapa), e o teste afirma isso por cenário. `StudentIdentificationAccessRulesTest` (card 01) passa a exercitar a política no lugar da cópia do controller.
6. **PHPStan** nível máximo em `app/src/EnrollmentOnline` sem baseline; baseline legada: só diminuir.

## Fora de escopo
- Rejeitar e listagens (card 12); reaproveitar os services do `student` (pergunta 6; Handoff com o levantamento); corrigir bugs fora da política de turma.
- Mudar o JSON de resposta ou o JS (card 14).
- Regras de vaga novas, limites por etapa ou idade, prazos do evento (o épico proíbe).

## Critérios de aceite
- [ ] Aluno novo, existente por CPF, existente por responsável e matrícula ativa dão o mesmo resultado do golden master (08), com a única diferença documentada na política de turma.
- [ ] Nenhuma saída direta (`echo`, `header`, `end()`) no que restou do repositório legado de confirmação.
- [ ] Regras com 80% de cobertura; PHPStan no máximo sem baseline em `app/src/EnrollmentOnline`.
- [ ] O Handoff lista o que dá para compartilhar com `app/src/Student` (e a pessoa responsável decidiu o que fazer).

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter EnrollmentOnline                                                         # esperado: verde
composer test:integration -- --filter "ConfirmEnrollment|StudentIdentificationAccessRules"             # esperado: verde
git grep -n "Yii::app()->end\|echo " -- app/modules/enrollmentonline/repository                        # esperado: sem resultados
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-11 --base=origin/docs/plano-modernizacao
```
Os testes de integração exigem o container `tag-app` e o banco de teste; sem eles, registre "não executado".

## Handoff
_Preenchido por quem executar._
