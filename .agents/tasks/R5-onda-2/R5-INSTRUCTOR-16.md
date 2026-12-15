---
id: R5-INSTRUCTOR-16
title: "instructor (SVC-4): DeleteInstructorService e UpdateInstructorEmailsService"
release: R5
module: instructor
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-15, R5-INSTRUCTOR-10]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, item 4: instructor) e seção 8.6 (onda 2, SVC-n)"
write_scope:
  - app/src/Instructor/Application/DeleteInstructorInput.php
  - app/src/Instructor/Application/DeleteInstructorResult.php
  - app/src/Instructor/Application/DeleteInstructorService.php
  - app/src/Instructor/Application/UpdateInstructorEmailsInput.php
  - app/src/Instructor/Application/UpdateInstructorEmailsService.php
  - app/src/Instructor/Application/InstructorWriteRepository.php
  - app/src/Instructor/Domain/InstructorDeletionPolicy.php
  - app/src/Instructor/Infrastructure/Yii/YiiInstructorWriteRepository.php
  - app/modules/instructor/controllers/DefaultController.php
  - phpstan/baseline/instructor.neon
  - tests/Unit/Instructor/Domain/InstructorDeletionPolicyTest.php
  - tests/Unit/Instructor/Application/DeleteInstructorServiceTest.php
  - tests/Unit/Instructor/Application/UpdateInstructorEmailsServiceTest.php
  - tests/Integration/Instructor/ServiceParity/DeleteInstructorParityTest.php
  - tests/Integration/Instructor/ServiceParity/UpdateInstructorEmailsParityTest.php
  - tests/_data/instructor-golden-master/delete.accepted-divergences.json
read_only:
  - app/src/Shared/Db/TransactionManager.php
  - app/models/InstructorIdentification.php
  - app/models/InstructorTeachingData.php
  - tests/Integration/Instructor/GoldenMaster/**
  - tests/_data/instructor-golden-master/delete.snapshot.json
  - tests/_data/instructor-golden-master/emails.snapshot.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/Instructor/GoldenMaster/**
  - tests/_data/instructor-golden-master/delete.snapshot.json
  - tests/_data/instructor-golden-master/emails.snapshot.json
acceptance:
  - "composer analyse   (app/src/Instructor no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Instructor && composer test:integration -- --filter 'DeleteInstructor|UpdateInstructorEmails|InstructorDeleteGoldenMaster|InstructorEmailsGoldenMaster'"
  - "Cobertura de pelo menos 80% no código novo"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-16 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-16: instructor (SVC-4): DeleteInstructorService e UpdateInstructorEmailsService

## Contexto
Quarto SVC do [R5-INSTRUCTOR](R5-INSTRUCTOR.md), com as duas actions pequenas do [golden master 10](R5-INSTRUCTOR-10.md): `actionDelete` (`app/modules/instructor/controllers/DefaultController.php` ≈L378–420) e `actionUpdateEmails` (≈L584–606). Roda depois do [card 15](R5-INSTRUCTOR-15.md) porque os três editam o `InstructorWriteRepository` e o controller.

**Exclusão (regra a extrair):** professor com **vínculo a turma** não sai (a lista de turmas vem de `InstructorIdentification::getClassrooms()`, do model, que fica como está e entra por um método do repositório); sem vínculo apaga documentos, dados variáveis e identificação, e a falha do `delete()` da identificação vira 404 **depois** de apagar as partes (golden master 10). O usuário e as faltas (`instructor_faults`) **não** são apagados. O aviso de bloqueio (HTML com turma, disciplina, ano e escola, escapado desde o SEC-4) **não** é regra de domínio: o service devolve **dados** (lista de turmas) e o controller monta o texto, para o texto ficar idêntico ao snapshot.
**Atualizar e-mails:** para cada id e e-mail não vazio, grava o e-mail em maiúsculas (`strtoupper`, preservado) se o professor existe e o e-mail é válido (regra do SEC-4).

**Atomicidade (pergunta 4):** a exclusão sem transação apaga as partes antes do 404. **Sem decisão: preserve.** Com decisão atômica, a exclusão vai em `TransactionManager::transactional` (a falha desfaz tudo) e a divergência vai para `delete.accepted-divergences.json`.

## Objetivo
`actionDelete` e `actionUpdateEmails` ficam magras e chamam services de `app/src/Instructor` com 80% de cobertura, sem mudar os snapshots 10.

## Passos
1. **Domain:** `InstructorDeletionPolicy` (pura: "tem vínculo a turma, então bloqueia"), com teste unitário.
2. **Application:** `DeleteInstructorService` (devolve `deleted` ou `blockedByClassrooms` com a lista) e `UpdateInstructorEmailsService` (devolve quantos e-mails gravou; o flash de sucesso só sai se gravou algum, como hoje); estenda `InstructorWriteRepository`.
3. **Infrastructure/Yii:** os métodos de exclusão e de e-mail no `YiiInstructorWriteRepository`, na ordem de hoje.
4. **Controller:** `actionDelete` e `actionUpdateEmails` chamam os services; flash, redirects, `postOnly` e o papel (cards 01 e 04) ficam como estão. A lista de professores sem e-mail da tela (`findAll ... email is null`) pode ficar no controller por ser leitura para a view.
5. **Testes:** unitários, e paridade com os runners do card 10 contra `delete.snapshot.json` e `emails.snapshot.json` **sem alterá-los**.
6. **PHPStan:** nível máximo em `app/src/Instructor`, sem baseline.

## Fora de escopo
- Apagar o usuário do professor ou as faltas ao excluir (decisão de produto; abra issue).
- Políticas de papel e CSRF (cards 01 e 04); JS do botão de exclusão e do formulário de e-mails.
- Mudar o texto do aviso e o `strtoupper`.

## Critérios de aceite
- [ ] `actionDelete` e `actionUpdateEmails` sem `delete()` nem `save()` diretos; golden master 10 verde sem alterar snapshot.
- [ ] Paridade verde; divergências (se houver) em `delete.accepted-divergences.json` com issue e responsável.
- [ ] `app/src/Instructor` no PHPStan nível máximo sem baseline; cobertura mínima de 80% no código novo.

## Como verificar
```bash
composer analyse && composer lint
composer test:unit -- --filter Instructor
composer test:integration -- --filter 'DeleteInstructor|UpdateInstructorEmails|InstructorDeleteGoldenMaster|InstructorEmailsGoldenMaster'
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-16 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
