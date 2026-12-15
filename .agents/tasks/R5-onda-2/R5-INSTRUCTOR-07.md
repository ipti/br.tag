---
id: R5-INSTRUCTOR-07
title: "instructor (SEC-7): marcar o usuário do professor para trocar a senha no primeiro acesso (opção A aprovada)"
release: R5
module: instructor
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-13, R5-PLATAFORMA-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (autenticação), seção 8.5 (segurança e autenticação sempre com uma pessoa) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/src/Instructor/Domain/InstructorPasswordPolicy.php
  - app/src/Instructor/Domain/BirthdayPasswordPolicy.php
  - app/src/Instructor/Domain/RandomPasswordPolicy.php
  - app/src/Instructor/Infrastructure/Yii/YiiInstructorUserProvisioner.php
  - tests/Unit/Instructor/Domain/InstructorPasswordPolicyTest.php
  - tests/Integration/Instructor/Security/InstructorDefaultPasswordTest.php
  - tests/_data/instructor-golden-master/create-password.accepted-divergences.json
read_only:
  - app/src/Instructor/Application/InstructorUserProvisioner.php
  - app/models/Users.php
  - app/components/PasswordHasher.php
  - tests/Integration/Instructor/GoldenMaster/**
  - tests/_data/instructor-golden-master/create.snapshot.json
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/migrations/**
acceptance:
  - "A decisão da pergunta 3 do épico registrada no Handoff com o nome de quem decidiu"
  - "composer test:unit -- --filter InstructorPasswordPolicy && composer test:integration -- --filter InstructorDefaultPassword"
  - "composer analyse"
  - "php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-07 --base=origin/docs/plano-modernizacao"
---

# R5-INSTRUCTOR-07: instructor (SEC-7): marcar o usuário do professor para trocar a senha no primeiro acesso (opção A aprovada)

## Contexto
**Decisão da pergunta 3 (2026-12-15, aprovada pela pessoa responsável na aprovação do R5-REFINE-01): manter a senha padrão atual (data de nascimento sem barras) e obrigar a troca no primeiro acesso (opção A).** A coluna, a migration e o login são do contrato [R5-PLATAFORMA-02](R5-PLATAFORMA-02.md), que precisa estar `concluido` antes. Este card só marca o professor criado (`must_change_password = 1`) e fixa isso em teste. As opções B e C abaixo ficam como registro.

**O risco, conferido no código:** ao criar o professor, o `DefaultController::createUser` (≈L188–195) cria o `Users` com `username` igual ao **CPF** e `password` igual ao **bcrypt da data de nascimento sem as barras** (`hashBirthdayDate`, ≈L197–202: `str_replace('/', '', $birthdayDate)` e `PasswordHasher::bcriptHash`, custo 10). Quem conhece o CPF e a data de nascimento de um professor (dados que a secretaria e os documentos expõem) entra como ele, e **não há troca obrigatória no primeiro acesso**: uma busca por `must_change`, `first_login`, `change_password` ou `force_password` em `app/` não acha nenhum campo no `Users` (confirmar de novo no início do card). `actionUpdate` também cria usuário com a mesma senha quando não acha o CPF em `users` (`checkHasUser`, ≈L216–227). O mesmo código existe no usecase `ImportInstructorUserUseCase` (importação do Educacenso, módulo `tag`), que hoje **nem carrega** (ver card 13). O papel atribuído é `instructor` (≈L212), preso à escola da sessão.

**Para isso o card 13 isola** o hash e a regra de senha em `app/src/Instructor/Domain` (`InstructorPasswordPolicy`, com a política atual como implementação `BirthdayPasswordPolicy`). Este card troca a política.

## Objetivo
A política de senha do usuário do professor segue a decisão aprovada, sem mudar o fluxo de login do sistema.

## Passos
1. **Decisão (bloqueia o card).** Opções a apresentar à pessoa, com o impacto:
   - **A. Troca obrigatória no primeiro acesso:** precisa de **coluna nova em `users`** (migration SQL em `app/migrations/`, idempotente, dry-run primeiro) e de **mudança no fluxo de login** (arquivo com dono e fora do escopo do épico: "Mudar o fluxo de login (R4-API-01)"). É transversal: **abra o card de contrato antes** e ligue-o no `depends_on` deste; os `forbidden` deste card (`app/models/**`, `app/migrations/**`) precisam ser revistos pelo card de contrato.
   - **B. Senha aleatória por professor:** `RandomPasswordPolicy` (Domain, `random_bytes`), mostrada **uma vez** ao operador na tela de sucesso ou enviada por e-mail (precisa do canal de envio: o professor muitas vezes **não tem e-mail** no cadastro, por isso existe `updateEmails`). Muda a mensagem de sucesso (`_form`/flash).
   - **C. Manter a política atual e aceitar o risco**, registrando-o como decisão: o card vira só teste e documentação (`InstructorDefaultPasswordTest` fixa o comportamento).
   - **Escopo:** o `write_scope` acima cobre só `Domain` e `Infrastructure`. A opção B muda a tela de sucesso (controller e flash) e a A muda o login: ao decidir, **reescreva o `write_scope` deste card** (controller, views) e **serialize-o** com os cards 14 a 18 e 22 a 28 (todos editam o controller ou o `_form.php`); sem isso, este card não pode rodar em paralelo com eles.
2. **Implementar o aprovado** na `InstructorPasswordPolicy` (Domain, pura, testada sem Yii), ligada pelo `YiiInstructorUserProvisioner` do card 13. **Nunca** logue nem devolva a senha em claro fora do ponto aprovado.
3. **Divergência do golden master:** o `create.snapshot.json` do card 08 grava o hash do comportamento atual por valor mascarado; a mudança de política entra em `create-password.accepted-divergences.json` (arquivo **próprio**, para não cruzar com o `create.accepted-divergences.json` do card 14; nunca no snapshot), com a issue e quem aprovou.
4. **Teste:** unitário da política (determinístico com `random_bytes` injetado) e de integração (`InstructorDefaultPasswordTest`: professor criado, `password_verify` conforme a política; usuário existente não é sobrescrito).

## Fora de escopo
- Política geral de senhas do sistema, fluxo de login e recuperação de senha.
- Redefinir a senha dos usuários já criados (se a pessoa quiser, é card à parte, com migration).
- Mudar o papel atribuído ao usuário (`instructor`) ou a escola do `UsersSchool`.

## Critérios de aceite
- [ ] A decisão está no Handoff, com data e responsável.
- [ ] A política aprovada está em `Domain`, testada, e o `create` do professor a usa.
- [ ] Se a opção exigiu coluna ou login, o card de contrato está concluído e citado.
- [ ] O golden master do `create` continua verde, com a divergência registrada no `accepted-divergences`.

## Como verificar
```bash
composer test:unit -- --filter InstructorPasswordPolicy
composer test:integration -- --filter InstructorDefaultPassword
composer analyse && composer lint
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-07 --base=origin/docs/plano-modernizacao
```

## Handoff
Decisão: opção A (senha atual + troca obrigatória no primeiro acesso), registrada em 2026-12-15 na aprovação do R5-REFINE-01. Preenchido por quem executar.
