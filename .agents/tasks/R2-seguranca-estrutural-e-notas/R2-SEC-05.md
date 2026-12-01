---
id: R2-SEC-05
title: "Tirar o ActiveRecord da sessão (usersSchools), impor no servidor a escola do gerente e desacoplar o LoginInfo do Users"
release: R2
module: plataforma
type: seguranca
skill: tag-secure-controller
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: rascunho
depends_on: [R2-SEC-04]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 5 e 6) e seção 6 (B2, Sessão e identidade)"
write_scope:
  - app/components/UserIdentity.php
  - app/src/Shared/Auth/LoginInfo.php
  - app/src/Shared/Infrastructure/Yii/WebUser.php
  - app/modules/inventory/controllers/MovementController.php
  - app/modules/foods/views/foodrequest/_form.php
  - app/modules/notifications/views/notifications/create.php
  - app/controllers/SiteController.php
  - tests/Unit/Shared/**
  - tests/Integration/Shared/**
  - CHANGELOG.md
read_only:
  - app/models/Users.php
  - app/modules/inventory/models/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - app/models/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "composer test:unit -- --filter Shared"
  - "composer test:integration -- --filter Shared"
---

# R2-SEC-05: Tirar o ActiveRecord da sessão (usersSchools), impor no servidor a escola do gerente e desacoplar o LoginInfo do Users

## Contexto
Sobras do R2-SEC-01 que o R2-SEC-04 deixou de fora, porque mexem em contrato de sessão ou pedem confirmação de regra de negócio. Verifique cada linha antes de começar.

1. **`usersSchools` guarda registros do ActiveRecord na sessão** (`UserIdentity::authenticate`, estados `usersSchools`; lido em `SiteController` ≈L205–217, `foods/views/foodrequest/_form.php` e `notifications/views/notifications/create.php`). Os objetos serializados na sessão ficam desatualizados e carregam mais do que o código usa (basta `inep_id` e o nome).
2. **O filtro de escola do gerente no almoxarifado é só pré-preenchimento.** `inventory/controllers/MovementController::actionCreateExit` (≈L104–115) preenche `school_inep_fk` com a escola da sessão para quem tem o papel `manager`, mas logo depois faz `$model->attributes = $_POST['InventoryMovement']`, o que deixa o gerente postar outra escola. As listagens (`InventoryStock::search`, `InventoryMovement::search`, `MovementController::actionIndex`) já filtram no servidor desde o R2-SEC-01.
3. **`LoginInfo::fromRecord(Users)`** (`app/src/Shared/Auth/LoginInfo.php`) coloca o ActiveRecord no pacote `Shared/Auth`. O R2-SEC-01 pedia essa fábrica; avaliar mover para `Infrastructure` ou para o `UserIdentity`.

## Decisões prévias (humanas, antes de codar)
- **Item 2:** confirmar com o almoxarifado que o gerente nunca grava saída em outra escola, e o que acontece com o administrador (que não tem o papel `manager` e hoje escolhe a escola). É regra de negócio: o agente não decide sozinho.

## Objetivo
Sessão sem objetos do ActiveRecord, gerente preso à própria escola no servidor e `Shared/Auth` sem dependência do `Users`.

## Passos
1. Item 1: guardar na sessão uma lista de `SchoolRef` (`inep`, `name`) no lugar dos registros, com fábrica e teste de serialização; atualizar as leituras que a mudança quebrar (as views de foods e notifications entram no `write_scope`). Sessões antigas com os registros devem ser recusadas ou ignoradas (como foi feito com `loginInfos`).
2. Item 2: ignorar a escola postada para quem tem `manager` em `actionCreateExit`, com teste de integração (papel `manager`, escola postada diferente da sessão) e nota no `CHANGELOG.md`.
3. Item 3: mover `fromRecord` para fora de `Shared/Auth`, mantendo o teste.

## Fora de escopo
- Negar por padrão e CSRF (R2-SEC-02, R2-SEC-03).
- Reescrever o inventory além do item 2.

## Critérios de aceite
- [ ] A sessão serializada não contém objetos do ActiveRecord em `usersSchools`.
- [ ] O gerente não grava saída em outra escola, com teste.
- [ ] `Shared/Auth` não importa `Users`.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Shared
composer test:integration -- --filter Shared
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar.

## Handoff
_Preenchido por quem executar._
