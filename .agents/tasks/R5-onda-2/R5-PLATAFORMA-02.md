---
id: R5-PLATAFORMA-02
title: "plataforma (contrato): troca obrigatória de senha no primeiro acesso (coluna em users, migration e fluxo de login)"
release: R5
module: plataforma
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-security-auditor, tag-plan-guardian]
status: pronto
depends_on: [R5-REFINE-01]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (autenticação), seção 8.5 (segurança e autenticação sempre com uma pessoa) e seção 9 (arquivos com dono)"
write_scope:
  - app/migrations/3.15.6/v3.15.6_users_add_must_change_password.sql
  - app/models/Users.php
  - app/models/LoginForm.php
  - app/controllers/SiteController.php
  - themes/default/views/site/changePassword.php
  - tests/Integration/Plataforma/Security/ForcePasswordChangeTest.php
  - tests/e2e/specs/force-password-change.spec.ts
read_only:
  - app/components/PasswordHasher.php
  - app/modules/schoolreport/models/LoginForm.php
  - app/modules/instructor/controllers/DefaultController.php
forbidden:
  - composer.json
  - app/config/main.php
  - sass/scss/main.scss
  - .github/workflows/**
acceptance:
  - "Migration idempotente: composer run migrate:dry <sql> -- --dry-run antes de aplicar; coluna must_change_password TINYINT(1) NOT NULL DEFAULT 0 em users, sem tocar nas linhas existentes"
  - "composer test:integration -- --filter ForcePasswordChange"
  - "composer analyse && composer lint"
  - "Playwright (com URL, credenciais e aprovação): usuário com must_change_password=1 entra, é levado à tela de troca e só acessa o sistema depois de trocar; usuário com 0 não vê mudança"
  - "php scripts/check-task-scope --branch=task/R5-PLATAFORMA-02 --base=origin/docs/plano-modernizacao"
---

# R5-PLATAFORMA-02: troca obrigatória de senha no primeiro acesso

## Contexto
Card de **contrato** aberto pela decisão do R5-REFINE-01 (2026-12-15), pergunta 3 do épico do instructor: **manter a senha padrão atual do professor (data de nascimento sem barras) e obrigar a troca no primeiro acesso** (opção A). A opção A exige coluna nova em `users`, migration e mudança no login: `app/models/**` e o fluxo de login são arquivos com dono e estão `forbidden` nos cards de módulo. Quem espera este card: [R5-INSTRUCTOR-07](R5-INSTRUCTOR-07.md). Outros módulos que criam usuário com senha previsível poderão usar a mesma coluna, em card próprio.

## Objetivo
Um usuário marcado com `must_change_password = 1` só consegue usar o sistema depois de definir uma nova senha. O login de quem não está marcado não muda.

## Passos
1. **Meça antes:** confirme que não existe campo parecido (`git grep -niE "must_change|first_login|force_password|change_password" -- app themes`). Leia `SiteController::actionLogin`, `LoginForm` e o `Users` (bcrypt via `PasswordHasher`). Registre no Handoff.
2. **Migration** (`tag-database-migration`): `ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0`, idempotente (confira `information_schema` antes). Dry-run primeiro. Não marca ninguém: os usuários existentes ficam com 0.
3. **Login:** depois de autenticar, se a coluna for 1, redirecione para a tela de troca; qualquer outra rota é barrada até a troca (cuidado com o `accessRules` e com o logout, que continuam livres). A troca exige a senha atual, valida a nova (mínimo e diferente da atual e da data de nascimento não é verificável aqui: só mínimo e diferente da atual), grava com `PasswordHasher::bcriptHash`, zera a coluna e renova a sessão.
4. **CSRF e segurança:** a ação de troca é POST com token; não registre a senha em log; mensagem de erro igual para senha atual errada e para o resto.
5. **Teste:** integração (marcado é barrado, troca zera, não marcado não muda, senha atual errada não troca) e um spec E2E enxuto.
6. **Handoff:** o que mudou no login, a política de senha nova adotada (decisão da pessoa) e o rollback.

## Fora de escopo
- Marcar usuários existentes (card à parte, com migration de dados).
- Recuperação de senha, política geral de complexidade, login do `schoolreport`.
- Aplicar a marca ao professor (isso é o R5-INSTRUCTOR-07).

## Critérios de aceite
- [ ] Coluna e migration idempotentes, com dry-run registrado.
- [ ] Usuário marcado é barrado até trocar a senha; não marcado, sem mudança.
- [ ] Testes de integração e E2E verdes; Auditor sem achado Crítico ou Alto.

## Como verificar
```bash
composer test:integration -- --filter ForcePasswordChange
composer analyse && composer lint
php scripts/check-task-scope --branch=task/R5-PLATAFORMA-02 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
