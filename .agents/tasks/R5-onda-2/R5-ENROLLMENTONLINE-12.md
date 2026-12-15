---
id: R5-ENROLLMENTONLINE-12
title: "enrollmentonline (SVC-3): extrair RejectEnrollmentService e as listagens por escola e do responsável; apagar o repositório legado do módulo"
release: R5
module: enrollmentonline
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-11, R5-ENROLLMENTONLINE-09]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3, services) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/EnrollmentOnline/Domain/SolicitationStatus.php
  - app/src/EnrollmentOnline/Domain/GuardianPreEnrollmentStatus.php
  - app/src/EnrollmentOnline/Application/RejectEnrollmentInput.php
  - app/src/EnrollmentOnline/Application/RejectEnrollmentResult.php
  - app/src/EnrollmentOnline/Application/RejectEnrollmentService.php
  - app/src/EnrollmentOnline/Application/ListSchoolPreEnrollmentsInput.php
  - app/src/EnrollmentOnline/Application/ListSchoolPreEnrollmentsService.php
  - app/src/EnrollmentOnline/Application/ListGuardianPreEnrollmentsService.php
  - app/src/EnrollmentOnline/Infrastructure/Yii/SolicitationRepository.php
  - app/src/EnrollmentOnline/Infrastructure/Yii/SchoolPreEnrollmentQuery.php
  - app/src/EnrollmentOnline/Infrastructure/Yii/GuardianPreEnrollmentQuery.php
  - app/modules/enrollmentonline/controllers/EnrollmentonlinestudentidentificationController.php
  - app/modules/enrollmentonline/repository/EnrollmentonlinestudentidentificationRepository.php
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/studentlist.php
  - phpstan/baseline/enrollmentonline.neon
  - tests/Unit/EnrollmentOnline/Domain/GuardianPreEnrollmentStatusTest.php
  - tests/Unit/EnrollmentOnline/Application/RejectEnrollmentServiceTest.php
  - tests/Unit/EnrollmentOnline/Application/ListGuardianPreEnrollmentsServiceTest.php
  - tests/Integration/EnrollmentOnline/ServiceParity/RejectAndListParityTest.php
  - tests/Integration/EnrollmentOnline/Security/StudentIdentificationAccessRulesTest.php
read_only:
  - app/src/Shared/Auth/UserContext.php
  - app/src/Shared/Db/TransactionManager.php
  - app/modules/enrollmentonline/models/**
  - tests/Integration/EnrollmentOnline/GoldenMaster/**
  - tests/_data/enrollmentonline-golden-master/reject-and-lists.snapshot.json
  - tests/_data/enrollmentonline-golden-master/reject-and-lists.accepted-divergences.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/EnrollmentOnline/GoldenMaster/**
  - tests/_data/enrollmentonline-golden-master/reject-and-lists.snapshot.json
acceptance:
  - "composer analyse (app/src/EnrollmentOnline no nível máximo, sem baseline)"
  - "composer test:unit -- --filter EnrollmentOnline (regras com 80% de cobertura)"
  - "composer test:integration -- --filter \"RejectAndListGoldenMaster|RejectAndListParity\""
  - "o arquivo app/modules/enrollmentonline/repository/EnrollmentonlinestudentidentificationRepository.php não existe mais, e git grep 'enrollmentonline.repository' -- app não retorna resultados (apagar com aprovação humana registrada)"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-12 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-12: enrollmentonline (SVC-3): extrair RejectEnrollmentService e as listagens por escola e do responsável; apagar o repositório legado do módulo

## Contexto
Terceiro card SVC. Leva para `app/src/EnrollmentOnline`: a **rejeição** (`rejectedEnrollment`, ≈L331–347 do repositório), as **listas de pedidos por escola** (as consultas de `actionIndex` e `actionRenderStudentTable`, ≈L268–293 e ≈L376–398 do controller, com a regra "já aceito em outra escola") e a **lista do responsável** (`getStudentList` ≈L93–126, e o `getStatus` de `actionUpdate`). O golden master do card 09 é o árbitro. **Depois dele o repositório legado do módulo fica vazio e é apagado**: o card 10 tirou a criação, o 11 a confirmação e este as demais; o `Yii::import('application.modules.enrollmentonline.repository.*')` do controller sai junto. O arquivo **só pode ser apagado com aprovação humana registrada** no Handoff (passo explícito abaixo).

As consultas têm duas regras parecidas e **diferentes** (o `index` exclui qualquer pedido com solicitação aceita; a tabela por situação só exclui os aceitos em **outra** escola): o service **preserva** as duas (divergência já listada no card 09; **não unifique**).

## Objetivo
Rejeitar, listar pedidos por escola e listar os pedidos do responsável são services testados, as consultas saem do controller e da view, e o repositório legado do módulo some.

## Passos
1. **Domain:** `SolicitationStatus` (pendente `1`, aceita `2`, rejeitada `3`, as constantes de `EnrollmentOnlineEnrollmentSolicitation`) e `GuardianPreEnrollmentStatus` (Aprovado, Rejeitado, Em processamento, a regra do `getStudentList`, em função de "há solicitação aceita?" e "todas rejeitadas?").
2. **Rejeitar:** `RejectEnrollmentService` (solicitação **da escola da sessão**; grava `REJECTED`; sem solicitação, `Result` de erro de domínio em vez do erro fatal do legado: **mudança aceita, ver o card 09**; o controller mapeia para o mesmo JSON `{status:'error'}` que o JS lê). Controller `actionRejectEnrollment`: autorização (card 01), `Input`, service, JSON.
3. **Listas por escola:** `ListSchoolPreEnrollmentsService` com duas consultas nomeadas em `SchoolPreEnrollmentQuery` (por evento e por situação), mesmo SQL e mesmos binds do legado; devolve linhas simples (id, nome, CPF, responsável, etapa), não `ActiveRecord`. `actionIndex` e `actionRenderStudentTable` passam o resultado às views (as views `index.php` e `_studentTable.php` hoje recebem um `CActiveDataProvider`: **mantenha** o `CActiveDataProvider` na ponta da view se a mudança de view fugir do card; combine com o card de CSS 17 e registre no Handoff). Não mude as colunas nem o HTML.
4. **Lista do responsável:** `ListGuardianPreEnrollmentsService` + `GuardianPreEnrollmentQuery` com uma consulta única (resolve o N+1 do legado **sem mudar o resultado**: confirme no `RejectAndListParityTest`); `studentlist.php` passa a receber o `Result` (nome, CPF, situação, escola) já pronto; o arquivo é o mesmo que o card 04 escapou: **mantenha o escape**.
5. **Módulo:** o `setImport` do `EnrollmentonlineModule.php` não cita o diretório (só `EnrollmentonlineRoutes`, `models.*` e `components.*`); quem o importa é o `Yii::import('application.modules.enrollmentonline.repository.*')` do topo do controller (≈L8): remova-o (e confira com `git grep`). **Apague** `app/modules/enrollmentonline/repository/` **somente depois** de registrar no Handoff a **aprovação humana** (quem e quando) e de `git grep -n "enrollmentonline.repository\|EnrollmentonlinestudentidentificationRepository" -- app tests` não retornar nada.
6. **Testes:** unitários (`RejectEnrollmentServiceTest`, `ListGuardianPreEnrollmentsServiceTest`, `GuardianPreEnrollmentStatusTest`) e `RejectAndListParityTest` com os cenários do card 09 contra os services (compara com `reject-and-lists.snapshot.json`; **não regrave**; a única diferença aceita é a solicitação inexistente virando erro de domínio). Atualize `StudentIdentificationAccessRulesTest` só no que mudou de lugar.
7. **PHPStan** nível máximo em `app/src/EnrollmentOnline` sem baseline; baseline legada: só diminuir (o arquivo apagado leva suas entradas).

## Fora de escopo
- Mudar o HTML ou as colunas das telas, a regra de "aceito em outra escola" e o JS (cards 14 e 15).
- Corrigir os bugs registrados no card 09.
- Services do evento de pré-matrícula (criar, editar, excluir): o controller fica como está (decisão do card 02).

## Critérios de aceite
- [ ] O controller do aluno não tem consulta nem regra: autoriza, monta o `Input`, chama o service e renderiza.
- [ ] Golden master (09) e paridade verdes; regras com 80% de cobertura; PHPStan no máximo sem baseline.
- [ ] `app/modules/enrollmentonline/repository/` apagado, com aprovação humana no Handoff, e sem referência restante.
- [ ] A lista do responsável faz uma consulta (não N+1) e mostra o mesmo texto de situação.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter EnrollmentOnline                                   # esperado: verde
composer test:integration -- --filter "RejectAndList"                             # esperado: verde (golden master e paridade)
git grep -n "EnrollmentonlinestudentidentificationRepository\|enrollmentonline.repository" -- app tests   # esperado: sem resultados
php scripts/inventory-actions.php --module=enrollmentonline                       # esperado: actionsWithRawSql 0
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-12 --base=origin/docs/plano-modernizacao
```
Os testes de integração exigem o container `tag-app` e o banco de teste; sem eles, registre "não executado".

## Handoff
_Preenchido por quem executar._
