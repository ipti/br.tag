---
id: R5-INSTRUCTOR-15
title: "instructor (SVC-3): UpdateInstructorService e actionUpdate magra"
release: R5
module: instructor
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-14, R5-INSTRUCTOR-09]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, item 4: instructor) e seção 8.6 (onda 2, SVC-n)"
write_scope:
  - app/src/Instructor/Application/UpdateInstructorInput.php
  - app/src/Instructor/Application/UpdateInstructorResult.php
  - app/src/Instructor/Application/UpdateInstructorService.php
  - app/src/Instructor/Application/InstructorWriteRepository.php
  - app/src/Instructor/Domain/InstructorRegistrationRules.php
  - app/src/Instructor/Infrastructure/Yii/YiiInstructorWriteRepository.php
  - app/modules/instructor/controllers/DefaultController.php
  - phpstan/baseline/instructor.neon
  - tests/Unit/Instructor/Domain/InstructorRegistrationRulesTest.php
  - tests/Unit/Instructor/Application/UpdateInstructorInputTest.php
  - tests/Unit/Instructor/Application/UpdateInstructorServiceTest.php
  - tests/Integration/Instructor/ServiceParity/UpdateInstructorParityTest.php
  - tests/Integration/Instructor/ServiceParity/UpdateInstructorInfrastructureTest.php
  - tests/_data/instructor-golden-master/update.accepted-divergences.json
read_only:
  - app/src/Shared/Auth/UserContext.php
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Instructor/Application/InstructorUserProvisioner.php
  - app/models/InstructorIdentification.php
  - app/models/InstructorDocumentsAndAddress.php
  - app/models/InstructorVariableData.php
  - tests/Integration/Instructor/GoldenMaster/**
  - tests/_data/instructor-golden-master/update.snapshot.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/Instructor/GoldenMaster/**
  - tests/_data/instructor-golden-master/update.snapshot.json
acceptance:
  - "composer analyse   (app/src/Instructor no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Instructor && composer test:integration -- --filter 'UpdateInstructor|InstructorUpdateGoldenMaster'"
  - "Cobertura de pelo menos 80% no código novo"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-15 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-15: instructor (SVC-3): UpdateInstructorService e actionUpdate magra

## Contexto
Terceiro SVC do [R5-INSTRUCTOR](R5-INSTRUCTOR.md): `actionUpdate` (`app/modules/instructor/controllers/DefaultController.php` ≈L233–372, 140 linhas). Reaproveita `InstructorRegistrationRules` e o `InstructorWriteRepository` do [card 14](R5-INSTRUCTOR-14.md) (por isso os dois cards rodam em série) e o provisioner do [card 13](R5-INSTRUCTOR-13.md). O comportamento é o do golden master do [card 09](R5-INSTRUCTOR-09.md).

**Diferenças da criação que o service precisa preservar** (do golden master): a escola da ficha **não muda** (`$scholId`, ≈L242); se faltar a ficha de documentos ou de dados variáveis, é criada; **`scholarity` ausente descarta toda a gravação em silêncio** (≈L288 sem `else`, com a tela reaparecendo sem erro); o professor é salvo **antes** de `checkHasUser`, que cria o usuário só se não existe o `username` igual ao CPF e **não liga** `users_fk` quando já existe; os cursos superiores vazios viram `null` (instituição **antes** do `validate()`, curso depois do `save()`, ≈L307–337, ordem diferente da criação); e o resultado da aba "Histórico" (`teachingHistory`, ≈L347–363) é montado **para a view**, na falha, no card 17.

**Atomicidade (pergunta 4):** igual ao card 14. **Sem decisão: preserve** (sem transação); com decisão atômica, a gravação inteira (professor, usuário, fichas) vai em `TransactionManager::transactional` e as divergências dos cenários de falha vão para `update.accepted-divergences.json`.

## Objetivo
`actionUpdate` carrega o professor, chama o `UpdateInstructorService` e decide redirect ou reexibição; sem regra de cadastro no controller.

## Passos
1. **Application:** `UpdateInstructorInput` (id, as três fichas normalizadas), `UpdateInstructorResult` e `UpdateInstructorService` (carrega pelo repositório; aplica `InstructorRegistrationRules`; chama o provisioner no modo "garantir"; grava). Estenda o `InstructorWriteRepository` criado no card 14 (os dois cards editam o arquivo, por isso rodam em série).
2. **Infrastructure/Yii:** os métodos de leitura e gravação das três fichas para o update, na ordem de hoje.
3. **Controller:** `actionUpdate` mantém `loadModel` (SEC-1) e a montagem do `teachingHistory` para a view (o card 17 a tira), chama o service e preserva flash, redirect e a reexibição com `$error`.
4. **Domain:** ajuste `InstructorRegistrationRules` só se a atualização exigir (a regra da escolaridade ausente precisa ficar **explícita** e testada como "preservada", com a issue sugerida).
5. **Testes:** unitários, `UpdateInstructorInfrastructureTest` e `UpdateInstructorParityTest` (roda o `LegacyUpdateInstructorRunner` do card 09 e o service e compara com o `update.snapshot.json` **sem alterá-lo**); divergências aceitas em `update.accepted-divergences.json`.
6. **PHPStan:** nível máximo em `app/src/Instructor`, sem baseline.

## Fora de escopo
- Política de senha (card 07), JS e CSS, o histórico (card 17) e a decisão da escola do dono além do que o SEC-3 deixou.
- Mudar as regras do Educacenso ou as mensagens.

## Critérios de aceite
- [ ] `actionUpdate` não tem regra de CEP, escolaridade nem `save()`; golden master 09 verde sem alterar o snapshot.
- [ ] Paridade verde; divergências em `update.accepted-divergences.json` com issue e responsável.
- [ ] `app/src/Instructor` passa no PHPStan nível máximo sem baseline; cobertura mínima de 80%.

## Como verificar
```bash
composer analyse && composer lint
composer test:unit -- --filter Instructor
composer test:integration -- --filter 'UpdateInstructor|InstructorUpdateGoldenMaster'
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-15 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
