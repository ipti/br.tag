---
id: R5-ENROLLMENTONLINE-10
title: "enrollmentonline (SVC-1): extrair SubmitPreEnrollmentService para app/src/EnrollmentOnline e tirar a superglobal do repositório"
release: R5
module: enrollmentonline
type: refactor
skill: tag-extract-service
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-07, R5-ENROLLMENTONLINE-06]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 3 (anel app/src), seção 6 (B3, services) e seção 8.6 (onda 2, pacote SVC)"
write_scope:
  - app/src/EnrollmentOnline/Domain/SchoolChoices.php
  - app/src/EnrollmentOnline/Domain/PreEnrollmentPolicy.php
  - app/src/EnrollmentOnline/Domain/ResponsibleAccountPolicy.php
  - app/src/EnrollmentOnline/Application/SubmitPreEnrollmentInput.php
  - app/src/EnrollmentOnline/Application/SubmitPreEnrollmentResult.php
  - app/src/EnrollmentOnline/Application/SubmitPreEnrollmentService.php
  - app/src/EnrollmentOnline/Infrastructure/Yii/PreEnrollmentWriteRepository.php
  - app/src/EnrollmentOnline/Infrastructure/Yii/ResponsibleAccountRepository.php
  - app/modules/enrollmentonline/controllers/EnrollmentonlinestudentidentificationController.php
  - app/modules/enrollmentonline/repository/EnrollmentonlinestudentidentificationRepository.php
  - phpstan/baseline/enrollmentonline.neon
  - tests/Unit/EnrollmentOnline/Domain/SchoolChoicesTest.php
  - tests/Unit/EnrollmentOnline/Domain/PreEnrollmentPolicyTest.php
  - tests/Unit/EnrollmentOnline/Domain/ResponsibleAccountPolicyTest.php
  - tests/Unit/EnrollmentOnline/Application/SubmitPreEnrollmentInputTest.php
  - tests/Unit/EnrollmentOnline/Application/SubmitPreEnrollmentServiceTest.php
  - tests/Integration/EnrollmentOnline/ServiceParity/SubmitPreEnrollmentParityTest.php
  - tests/Integration/EnrollmentOnline/Security/StudentIdentificationInputTest.php
  - tests/Integration/EnrollmentOnline/Security/ResponsibleAccountLinkTest.php
read_only:
  - app/src/Shared/Auth/UserContext.php
  - app/src/Shared/Db/TransactionManager.php
  - app/src/Student/**
  - app/models/Users.php
  - app/models/AuthAssignment.php
  - app/modules/enrollmentonline/models/**
  - tests/Integration/EnrollmentOnline/GoldenMaster/**
  - tests/_data/enrollmentonline-golden-master/submit.snapshot.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - tests/Integration/EnrollmentOnline/GoldenMaster/**
  - tests/_data/enrollmentonline-golden-master/submit.snapshot.json
acceptance:
  - "composer analyse (app/src/EnrollmentOnline no nível máximo, sem baseline)"
  - "composer test:unit -- --filter EnrollmentOnline (regras do Domain e do Application com 80% de cobertura)"
  - "composer test:integration -- --filter \"SubmitPreEnrollmentGoldenMaster|SubmitPreEnrollmentParity|StudentIdentificationInput|ResponsibleAccountLink\""
  - "git grep -n \"\\$_POST\\|\\$_GET\\|\\$_REQUEST\" -- app/modules/enrollmentonline/repository app/src/EnrollmentOnline   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-10 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-10: enrollmentonline (SVC-1): extrair SubmitPreEnrollmentService para app/src/EnrollmentOnline e tirar a superglobal do repositório

## Contexto
Primeiro card do pacote SVC do [R5-ENROLLMENTONLINE](R5-ENROLLMENTONLINE.md): a criação da pré-matrícula (`actionCreate` mais `savePreEnrollment`, `saveSolicitations` e `createUser` do repositório do módulo) vira service. Pelo anel `app/src` (plano, seção 3): `Domain` sem Yii, `Application` com `Input`/`Result`/service, `Infrastructure/Yii` com o acesso ao banco. `app/src/EnrollmentOnline` **ainda não existe** (o card 05 é o primeiro a criar a árvore, com `Application/PreEnrollmentThrottle*` e `Infrastructure/Yii/YiiPreEnrollmentThrottleFactory`; não os mova). Skill: `tag-extract-service`; padrão a seguir: `app/src/Classroom` (R4-CLASSROOM-10 a 12) e `app/src/Student` (R4-STUDENT).

**O que muda de lugar (comportamento preservado, o golden master do card 07 é o árbitro):**
- O repositório lê `$_POST['school_1'..'school_3']` e `$_POST['password']` **dentro** dele (≈L32–34 e ≈L75). O service recebe tudo por `SubmitPreEnrollmentInput` (campos do pedido já normalizados, `schools` como lista, `password`, e o usuário autenticado opcional como `?UserContext`/id).
- A validação do card 04 (evento aberto, etapa do evento, escolas da etapa e distintas, senha mínima) sai do método privado do controller para o `Domain` (`PreEnrollmentPolicy`, `SchoolChoices`) e a regra do vínculo por CPF do card 06 vira `ResponsibleAccountPolicy` (decide criar, vincular ou recusar, com o papel da conta existente como dado de entrada).
- A gravação atômica (pedido, solicitações e usuário/papel) fica no `PreEnrollmentWriteRepository`/`ResponsibleAccountRepository` com `TransactionManager` (o mesmo que o `savePreEnrollment` faz com `beginTransaction`); nenhuma gravação fora da transação.
- O controller fica magro (`actionCreate`): lê o POST **uma vez**, monta o `Input`, chama o service, trata o `Result` (sucesso: flash e redirect ao login; recusa ou validação: reexibe o formulário). O limite de tentativas e o honeypot (card 05) ficam no controller, antes do service.

## Objetivo
A pré-matrícula é uma regra testada em `app/src/EnrollmentOnline`, sem superglobal no repositório, com criação atômica e o mesmo resultado do golden master.

## Passos
1. **`Input`/`Result`:** `SubmitPreEnrollmentInput` (valores, sem Yii; trim e normalização de CPF e telefone aqui, não no controller), `SubmitPreEnrollmentResult` (sucesso com login e id do pedido, ou erros por campo, ou recusa por conta existente). Nada de `$_POST`, `Yii::app()` ou `CActiveRecord` em `Domain` e `Application`.
2. **Domain:** `SchoolChoices` (1 a 3 escolas, sem repetidas, vazias ignoradas como hoje), `PreEnrollmentPolicy` (janela do evento, etapa do evento, escola oferece a etapa, senha mínima), `ResponsibleAccountPolicy` (casos (a), (b) e (c) do card 06). Teste unitário de cada um, com tabela de casos.
3. **Infrastructure/Yii:** `PreEnrollmentWriteRepository` (`save` do pedido e das solicitações; **o `AR` fica aqui**) e `ResponsibleAccountRepository` (consulta de `Users` por `username` e do papel por `AuthAssignment`, criação com `PasswordHasher`; mantenha o `str_replace('/', '', senha)` **como está**: é divergência aceita do golden master, não corrija).
4. **Service:** `SubmitPreEnrollmentService::execute(SubmitPreEnrollmentInput): SubmitPreEnrollmentResult`, uma transação, mesmo resultado do runner do golden master. O repositório legado do módulo **perde** `savePreEnrollment`, `saveSolicitations` e `createUser`; `getStudentList`, `getStatus`, `confirmEnrollment` e `rejectedEnrollment` ficam até os cards 11 e 12.
5. **Paridade:** `SubmitPreEnrollmentParityTest` roda os mesmos cenários do card 07 contra o service e compara com `submit.snapshot.json` (**não regrave** o snapshot; diferença = defeito do refactor ou divergência aceita já listada).
6. **Testes de segurança:** ajuste `StudentIdentificationInputTest` e `ResponsibleAccountLinkTest` (cards 04 e 06) para chamarem o service no lugar do método privado e do repositório (só no que mudou de lugar; não afrouxe nenhum caso).
7. **PHPStan** nível máximo em `app/src/EnrollmentOnline` sem baseline; baseline legada: só diminuir.

## Fora de escopo
- Confirmar, rejeitar e listas (11 e 12), views, JS e CSS.
- Corrigir os bugs preservados (senha com `/`, aviso de `school_2`, exceção como 500): issues sugeridas do card 07.
- Reaproveitar `app/src/Student` na criação (só na confirmação, card 11).
- Prova de posse do CPF e captcha (perguntas 3 e 5 do épico).

## Critérios de aceite
- [ ] `actionCreate` sem regra: lê o POST, chama o service, trata o resultado.
- [ ] Nenhuma superglobal no repositório legado nem em `app/src/EnrollmentOnline`.
- [ ] Criação atômica: falha em qualquer etapa não deixa pedido, solicitação nem usuário.
- [ ] Golden master (07) e paridade verdes; regras com 80% de cobertura; PHPStan no máximo sem baseline.
- [ ] Mesmo comportamento do formulário no navegador (verificação manual ou E2E do card 13).

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter EnrollmentOnline                          # esperado: verde
composer test:integration -- --filter "SubmitPreEnrollment|StudentIdentificationInput|ResponsibleAccountLink"   # esperado: verde
git grep -n "\$_POST\|\$_GET\|\$_REQUEST" -- app/modules/enrollmentonline/repository app/src/EnrollmentOnline   # esperado: sem resultados
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-10 --base=origin/docs/plano-modernizacao
```
Os testes de integração exigem o container `tag-app` e o banco de teste; sem eles, registre "não executado".

## Handoff
_Preenchido por quem executar._
