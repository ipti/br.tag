---
id: R5-INSTRUCTOR-14
title: "instructor (SVC-2): CreateInstructorService, regras de cadastro em app/src/Instructor e actionCreate magra"
release: R5
module: instructor
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-13, R5-INSTRUCTOR-08]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, item 4: instructor) e seção 8.6 (onda 2, SVC-n)"
write_scope:
  - app/src/Instructor/Domain/InstructorRegistrationRules.php
  - app/src/Instructor/Domain/InstructorSchoolPolicy.php
  - app/src/Instructor/Application/CreateInstructorInput.php
  - app/src/Instructor/Application/CreateInstructorResult.php
  - app/src/Instructor/Application/CreateInstructorService.php
  - app/src/Instructor/Application/InstructorWriteRepository.php
  - app/src/Instructor/Infrastructure/Yii/YiiInstructorWriteRepository.php
  - app/modules/instructor/controllers/DefaultController.php
  - phpstan/baseline/instructor.neon
  - tests/Unit/Instructor/Domain/InstructorRegistrationRulesTest.php
  - tests/Unit/Instructor/Domain/InstructorSchoolPolicyTest.php
  - tests/Unit/Instructor/Application/CreateInstructorInputTest.php
  - tests/Unit/Instructor/Application/CreateInstructorServiceTest.php
  - tests/Integration/Instructor/ServiceParity/CreateInstructorParityTest.php
  - tests/Integration/Instructor/ServiceParity/CreateInstructorInfrastructureTest.php
  - tests/_data/instructor-golden-master/create.accepted-divergences.json
read_only:
  - app/src/Shared/Auth/UserContext.php
  - app/src/Shared/Auth/SchoolScope.php
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Classroom/Application/CreateClassroomService.php
  - app/models/InstructorIdentification.php
  - app/models/InstructorDocumentsAndAddress.php
  - app/models/InstructorVariableData.php
  - tests/Integration/Instructor/GoldenMaster/**
  - tests/_data/instructor-golden-master/create.snapshot.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/Instructor/GoldenMaster/**
  - tests/_data/instructor-golden-master/create.snapshot.json
acceptance:
  - "composer analyse   (app/src/Instructor no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Instructor && composer test:integration -- --filter 'CreateInstructor|InstructorCreateGoldenMaster'"
  - "Cobertura de pelo menos 80% em app/src/Instructor/Domain e Application do cadastro"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-14 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-14: instructor (SVC-2): CreateInstructorService, regras de cadastro em app/src/Instructor e actionCreate magra

## Contexto
Segundo SVC do [R5-INSTRUCTOR](R5-INSTRUCTOR.md): tira de `actionCreate` (`app/modules/instructor/controllers/DefaultController.php` ≈L65–186, 122 linhas) a regra do cadastro do professor, no padrão do `CreateClassroomService` (R4-CLASSROOM-10). O comportamento **deve ficar igual** ao que o golden master do [R5-INSTRUCTOR-08](R5-INSTRUCTOR-08.md) grava; o usuário de acesso já está no `InstructorUserProvisioner` ([card 13](R5-INSTRUCTOR-13.md)). Atenção: **as regras do cadastro são as mesmas na atualização**; este card cria `InstructorRegistrationRules` para o card 15 reaproveitar, mas só a criação consome aqui.

**Regras a extrair (do controller atual):** padrões de naturalidade (nação 76, UF e cidade 0), `id_indigenous_people` vazio como `null`, `cpf` sem `.` e `-`, **CEP preenchido exige endereço, bairro, UF e cidade** (mensagem `CEP preenchido então, o Endereço, Bairro, UF e Cidade são Obrigatórios !`), **escolaridade 6 exige ao menos um trio de curso superior** (mensagem de ≈L132–135), cursos superiores vazios gravados como `null` (códigos de curso depois de salvar o professor, ≈L160–170), escola da ficha = escola da sessão (≈L142–144) e o fluxo usuário, professor e as duas fichas.

**Atomicidade (pergunta 4 do épico):** hoje **não há transação**: o usuário é criado antes do professor e pode ficar órfão se o professor não salvar; o professor pode ser salvo e as fichas falharem. O golden master grava isso. **Sem decisão: preserve** (sem `TransactionManager`); **com decisão "atômico":** envolva a gravação (usuário, vínculo, professor e as duas fichas) em `TransactionManager::transactional`, e as divergências dos cenários de falha vão para `create.accepted-divergences.json` (nunca para o snapshot), com a issue e quem aprovou.

## Objetivo
`actionCreate` valida a entrada, chama o `CreateInstructorService` e decide o redirect ou a reexibição do formulário; as regras do cadastro vivem em `app/src/Instructor` com 80% de cobertura.

## Passos
1. **Domain:** `InstructorRegistrationRules` (função pura: normaliza padrões, devolve os erros de CEP e de escolaridade 6, decide quais cursos viram `null`; testes unitários por regra) e `InstructorSchoolPolicy` (qual escola grava: a da sessão na criação; a regra de "escola do dono" do card 03, se decidida, entra aqui).
2. **Application:** `CreateInstructorInput` (valida e normaliza o POST, sem ler `$_POST`), `CreateInstructorResult` (`instructorId`, `errors`, `flash`) e `CreateInstructorService` com `InstructorWriteRepository` (interface) e `InstructorUserProvisioner` (card 13), e opcionalmente o `TransactionManager` conforme a decisão acima. **Sem** `Yii::app()` fora de `Infrastructure/Yii`.
3. **Infrastructure/Yii:** `YiiInstructorWriteRepository` com os `save()` dos três ActiveRecord e as validações do model (`validate()` das três fichas), preservando a ordem de hoje.
4. **Controller:** `actionCreate` fica `getPost` dos três arrays, `$this->service(CreateInstructorService::class)->handle(...)`, flash e `redirect(['instructor/default/index'])` em sucesso e `render('create', ...)` com os modelos e `$error` em falha. A view e a variável `$error` não mudam.
5. **Testes:** unitários de domínio e do service (com repositório e provisioner falsos), `CreateInstructorInfrastructureTest` e a **paridade** (`CreateInstructorParityTest`), que roda a cópia do `LegacyCreateInstructorRunner` (card 08) e o service sobre o mesmo dataset e compara com o `create.snapshot.json` **sem alterá-lo**. Cenários de falha divergentes (se a pergunta 4 decidir atômico) vão para `create.accepted-divergences.json`.
6. **PHPStan:** `app/src/Instructor` no nível máximo, sem baseline; apague da `instructor.neon` só o que sumiu.

## Fora de escopo
- Atualização e exclusão (cards 15 e 16), política de senha (card 07), CSRF e papel (já nos SEC).
- JS e CSS do formulário; mudar a regra do Educacenso ou as mensagens.
- Editar `InstructorIdentification` e os outros models (arquivos com dono).

## Critérios de aceite
- [ ] `actionCreate` não tem regra de CEP, escolaridade, padrão nem `save()`; golden master 08 verde sem alterar o snapshot.
- [ ] Paridade verde; as divergências aceitas (se houver) estão em `create.accepted-divergences.json` com issue e responsável.
- [ ] `app/src/Instructor` passa no PHPStan nível máximo sem baseline; cobertura mínima de 80% no código novo.

## Como verificar
```bash
composer analyse && composer lint
composer test:unit -- --filter Instructor
composer test:integration -- --filter 'CreateInstructor|InstructorCreateGoldenMaster'
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-14 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
