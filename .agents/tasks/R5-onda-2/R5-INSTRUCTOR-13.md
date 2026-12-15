---
id: R5-INSTRUCTOR-13
title: "instructor (SVC-1): InstructorUserProvisioner e a política de senha isolados em app/src/Instructor, e o destino do usecase quebrado"
release: R5
module: instructor
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-06, R5-INSTRUCTOR-08, R5-INSTRUCTOR-09]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, item 4: instructor) e seção 8.6 (onda 2, SVC-n)"
write_scope:
  - app/src/Instructor/Domain/InstructorPasswordPolicy.php
  - app/src/Instructor/Domain/BirthdayPasswordPolicy.php
  - app/src/Instructor/Domain/InstructorCredentials.php
  - app/src/Instructor/Application/InstructorUserProvisioner.php
  - app/src/Instructor/Application/ProvisionedUser.php
  - app/src/Instructor/Infrastructure/Yii/YiiInstructorUserProvisioner.php
  - app/modules/instructor/controllers/DefaultController.php
  - phpstan/baseline/instructor.neon
  - tests/Unit/Instructor/Domain/BirthdayPasswordPolicyTest.php
  - tests/Unit/Instructor/Domain/InstructorCredentialsTest.php
  - tests/Integration/Instructor/ServiceParity/InstructorUserProvisionerParityTest.php
read_only:
  - app/modules/instructor/usecases/importInstructorUserUseCase.php
  - app/modules/tag/models/ImportModel.php
  - app/models/Users.php
  - app/models/UsersSchool.php
  - app/components/PasswordHasher.php
  - app/src/Shared/Db/TransactionManager.php
  - tests/Integration/Instructor/GoldenMaster/**
  - tests/_data/instructor-golden-master/create.snapshot.json
  - tests/_data/instructor-golden-master/update.snapshot.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/Instructor/GoldenMaster/**
  - tests/_data/instructor-golden-master/create.snapshot.json
  - tests/_data/instructor-golden-master/update.snapshot.json
acceptance:
  - "composer analyse   (app/src/Instructor no nível máximo, sem baseline)"
  - "composer test:unit -- --filter Instructor && composer test:integration -- --filter 'InstructorUserProvisionerParity|InstructorCreateGoldenMaster|InstructorUpdateGoldenMaster'"
  - "git grep -n \"hashBirthdayDate\\|createUserSchool\\|checkHasUser\" -- app/modules/instructor/controllers   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-13 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-13: instructor (SVC-1): InstructorUserProvisioner e a política de senha isolados em app/src/Instructor, e o destino do usecase quebrado

## Contexto
Primeiro card de SVC do [R5-INSTRUCTOR](R5-INSTRUCTOR.md), que abre o contexto `app/src/Instructor` (não existe hoje: `app/src` tem `ClassDiary`, `Classroom`, `Foods`, `Grades`, `Shared` e `Student`). Isola o que o controller faz com o **usuário de acesso do professor**: `createUser` (`app/modules/instructor/controllers/DefaultController.php` ≈L188–195), `hashBirthdayDate` (≈L197–202), `createUserSchool` (≈L204–214) e `checkHasUser` (≈L216–227). Depois deste card, `actionCreate` e `actionUpdate` (cards 14 e 15) só chamam o `InstructorUserProvisioner`.

**Ponto de partida:** `Users` e `UsersSchool` são ActiveRecord de `app/models` (com dono, só leitura aqui); `PasswordHasher::bcriptHash` usa custo 10. O padrão de camadas é o do `app/src/Classroom` (`Domain` puro e testado sem Yii; `Application` com interface e DTO; `Infrastructure/Yii` com o ActiveRecord), e o controller obtém o service por `$this->service(Classe::class)` (como `classroom/DefaultController`).

**O usecase `usecases/importInstructorUserUseCase.php` não é morto (divergência do épico):** o `ImportModel` do módulo `tag` (`app/modules/tag/models/ImportModel.php` ≈L125) o instancia na importação do Educacenso. Mas o arquivo **não carrega**: declara `private $x = new InstructorIdentification()` (inválido em PHP 8.3 como valor padrão de propriedade) e chama `hashBirthdayDate`, que só existe no controller (as entradas de `phpstan/baseline/instructor.neon` em ≈L106–115 registram isso). Portanto a importação de professor com CPF **dá erro fatal hoje**. Corrigir o usecase muda o comportamento da importação, fora deste épico (módulo `tag`, `write_scope` de outro épico). **Sem decisão (pergunta 6 do épico):** **não** edite o arquivo do usecase (não está no `write_scope`); o `InstructorUserProvisioner` fica pronto para ele delegar depois, e o Handoff registra a issue sugerida. Com decisão de corrigir, acrescente o arquivo ao `write_scope`, deixe o usecase como fachada sobre o provisioner e peça o card de contrato/aviso ao épico dono do módulo `tag`.

## Objetivo
O usuário de acesso do professor (usuário, vínculo com a escola e papel) é criado por um service em `app/src/Instructor`, com a política de senha isolada em `Domain`, sem mudar nenhum resultado dos golden masters de criar e atualizar.

## Passos
1. **Domain (puro):**
   - `InstructorPasswordPolicy` (interface: `initialPassword(string $birthdayDate): string`, devolve a senha **em claro**, antes do hash) e `BirthdayPasswordPolicy` (a política de hoje: remove `/` da data de nascimento como está no `Users`, sem reformatar).
   - `InstructorCredentials` (objeto de valor: `username` = CPF só com dígitos, `name`, data de nascimento), com a regra de que o CPF vem **sem `.` e `-`** (como o `str_replace` de ≈L102 e ≈L270).
   - O hash fica no `Infrastructure` (usa `PasswordHasher`); a política **não** conhece bcrypt.
2. **Application:** `InstructorUserProvisioner` (interface: `provision(InstructorCredentials $c, string $schoolInep): ProvisionedUser`) e `ProvisionedUser` (`userId`, `created`). Dois usos preservados: **criar** (usuário novo, vínculo com a escola da sessão e papel `instructor`) e **garantir** (o `checkHasUser` da atualização: só cria se não existe o `username`; se existe, **não** liga `users_fk`, e o resultado diz `created = false`).
3. **Infrastructure/Yii:** `YiiInstructorUserProvisioner` com a lógica atual literal (`Users`, `UsersSchool`, `authManager->assign('instructor', $id)`), **inclusive** o que parece defeito: ignorar o retorno de `$user->save()` na criação (o resultado sai em `ProvisionedUser`, para o controller decidir como hoje), o vínculo com a escola **da sessão** e a ordem (usuário antes do professor). A atomicidade é do card 14.
4. **Controller:** `createUser`, `hashBirthdayDate`, `createUserSchool` e `checkHasUser` viram chamadas ao provisioner (o controller continua ligando `users_fk` onde liga hoje). **Sem mudar** fluxo nem mensagens.
5. **Testes:** unitários da política e do `InstructorCredentials`; paridade (`InstructorUserProvisionerParityTest`) que roda a rotina antiga (cópia no teste, nomeada) e o provisioner sobre o mesmo dataset do card 08 e compara `users`, `users_school` e `auth_assignment` (senha por `password_verify`); os golden masters 08 e 09 continuam verdes **sem alteração dos snapshots**. O `InstructorAccessRulesTest` (dos cards SEC e JS/CSS, **fora** do `write_scope` deste card) lê `accessRules()`, `postOnly` e `loadModel`, que este card não move; se ele quebrar, **pare** e registre no Handoff em vez de editá-lo.
6. **PHPStan:** `app/src/Instructor` no nível máximo, **sem baseline**; apague da `instructor.neon` só as entradas que sumiram.

## Fora de escopo
- Trocar a política de senha (card 07, bloqueado pela pergunta 3) e a transação (card 14).
- Editar o usecase `importInstructorUserUseCase.php` e o `ImportModel` (módulo `tag`), salvo a decisão da pergunta 6.
- `app/models/Users.php`, `UsersSchool.php` e `PasswordHasher` (arquivos com dono ou compartilhados).

## Critérios de aceite
- [ ] O controller não tem mais `createUser`, `hashBirthdayDate`, `createUserSchool` nem `checkHasUser`.
- [ ] Paridade verde e os golden masters 08 e 09 verdes sem alterar snapshot.
- [ ] `app/src/Instructor` passa no PHPStan nível máximo sem baseline.
- [ ] O Handoff registra o destino do usecase (decisão da pergunta 6 ou a issue sugerida) e que `ImportModel` o usa.

## Como verificar
```bash
composer analyse && composer lint
composer test:unit -- --filter Instructor
composer test:integration -- --filter 'InstructorUserProvisionerParity|InstructorCreateGoldenMaster|InstructorUpdateGoldenMaster'
git grep -n "hashBirthdayDate\|createUserSchool\|checkHasUser" -- app/modules/instructor/controllers   # esperado: sem resultados
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-13 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
