---
id: R2-SEC-04
title: "Tratar as pendências de sessão e identidade deixadas pelo R2-SEC-01"
release: R2
module: plataforma
type: seguranca
skill: tag-secure-controller
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: rascunho
depends_on: [R2-SEC-01]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 5 e 6) e seção 6 (B2, Sessão e identidade)"
write_scope:
  - app/components/UserIdentity.php
  - app/components/Controller.php
  - app/components/utils/TagUtils.php
  - app/src/Shared/Infrastructure/Yii/WebUser.php
  - app/src/Shared/Auth/LoginInfo.php
  - app/modules/foods/controllers/FoodrequestController.php
  - app/modules/inventory/controllers/MovementController.php
  - tests/Unit/Shared/**
  - tests/Integration/Shared/**
  - CHANGELOG.md
read_only:
  - app/controllers/SiteController.php
  - app/models/Users.php
  - app/modules/foods/views/foodrequest/_form.php
  - app/modules/notifications/views/notifications/create.php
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

# R2-SEC-04: Tratar as pendências de sessão e identidade deixadas pelo R2-SEC-01

## Contexto
O R2-SEC-01 (PR #1278) prendeu a sessão ao tenant, corrigiu o `checkAccess()` e trocou o registro `Users` da sessão pelo `LoginInfo`. O Handoff dele e a revisão do Guardião deixaram de fora, de propósito, os itens abaixo. Cada um foi verificado no código na data do card (2026-12-01); **releia as linhas antes de começar**, porque o código muda.

Este card nasce como `rascunho`: os itens 1 a 3 pedem uma decisão de produto ou de operação antes de codar (seção "Decisões prévias"), e o item 5 mexe no inventory, que o R2-SEC-01 deixou como `forbidden`.

Itens:
1. **`UserIdentity::authenticate()` usa `$record` antes de testar `null`** (`app/components/UserIdentity.php` ≈L13–15): `isMd5($record->password)` roda antes do `$record === null`, então um usuário inexistente gera erro do PHP em vez de "usuário inválido". Já existia; a skill de API do B5 prevê a correção.
2. **`TagUtils::generateCacheKey()`** (`app/components/utils/TagUtils.php` ≈L158–166) chama `authManager->getRoles(Yii::app()->user->id)`. `user->id` é o username, e `auth_assignment.userid` é numérico, então a lista vem sempre vazia e o papel cai em `default_role`. Corrigir (usar `loginInfos->id`) muda as chaves de cache: cada perfil passa a ter a sua, e as chaves antigas viram lixo até expirar.
3. **`FoodrequestController`** (`app/modules/foods/controllers/FoodrequestController.php` ≈L260) faz `Yii::app()->user->setState('loginInfos', null)` num endpoint chamado sem sessão. Com o `WebUser`, o estado fica no prefixo do tenant; confirme se a linha ainda faz sentido ou se é resto de quando o endpoint usava o login web.
4. **`usersSchools` continua guardando registros do ActiveRecord na sessão** (`UserIdentity` ≈L31–39; lido em `SiteController`, `foods/views/foodrequest/_form.php` e `notifications/views/notifications/create.php`). Os registros serializados na sessão ficam desatualizados e carregam mais do que o código usa.
5. **O filtro de escola do gerente no almoxarifado é só pré-preenchimento** (`app/modules/inventory/controllers/MovementController.php` ≈L104–115): `actionCreateExit` preenche `school_inep_fk` com a escola da sessão, mas logo em seguida faz `$model->attributes = $_POST['InventoryMovement']`, que deixa o gerente postar outra escola. Os filtros de listagem (`InventoryStock::search`, `InventoryMovement::search`, `MovementController::actionIndex`) já valem no servidor depois do R2-SEC-01; a gravação não.
6. **Regra do `Controller::init` sem teste** (`app/components/Controller.php` ≈L36–48): "sessão de outro tenant faz logout" depende do app web e não é testável no app de console dos testes. Sugestão do Guardião: mover a regra para um método do `WebUser` (por exemplo `endForeignSession(): bool`), deixando o `init()` com uma linha, e testar o método.
7. **`LoginInfo::fromRecord(Users)`** (`app/src/Shared/Auth/LoginInfo.php`) coloca o ActiveRecord no pacote `Shared/Auth`. O R2-SEC-01 pedia essa fábrica; avaliar mover para `Infrastructure` ou para o `UserIdentity`.

## Decisões prévias (humanas, antes de codar)
- **Item 2:** aceitar que as chaves de cache mudem (e, se houver cache de longa duração por perfil, esperar a expiração).
- **Item 5:** confirmar a regra de negócio com o almoxarifado: o gerente nunca grava saída em outra escola? E o administrador, que não tem o papel `manager`, continua escolhendo a escola?
- **Operação do R2-SEC-01 (fora do código):** os arquivos das sessões antigas continuam em disco, com o hash da senha, até o GC do PHP (`gc_maxlifetime` de 3600s, probabilístico). Decidir se o deploy limpa o diretório de sessões ou aceita o prazo. E confirmar com o negócio que o gerente com mais de um papel, que via todas as escolas, passa a ver só a própria.
- **Passo 6 do R2-SEC-01:** a sessão de outro tenant faz `logout()` e segue como visitante (como a sessão expirada de hoje). Decidir se o `Controller::init` deve redirecionar explicitamente ao login.

## Objetivo
Fechar as pendências de sessão e identidade do R2-SEC-01, cada uma com teste, sem mudar regra de negócio fora do item 5.

## Passos
1. Releia as linhas citadas e as decisões prévias; o que ficar sem decisão sai deste card (registre no Handoff).
2. Item 1: teste de integração de `UserIdentity::authenticate()` com usuário inexistente (esperado: `ERROR_USERNAME_INVALID`, sem erro do PHP). O app de console dos testes não tem `getAuthManager()`; o teste precisa de um app web mínimo ou de um `UserIdentity` com o RBAC injetado.
3. Item 2: usar o id numérico em `generateCacheKey()` e registrar a mudança de chaves no `CHANGELOG.md`.
4. Item 3: remover ou justificar o `setState('loginInfos', null)` no `FoodrequestController`.
5. Item 4: guardar na sessão só o que as leituras usam (ids e nomes das escolas), com a fábrica e o teste de serialização; atualizar as leituras que a mudança quebrar (as views de foods e notifications entram no `write_scope` se for o caso).
6. Item 5: impor no servidor a escola do gerente em `actionCreateExit` (a escola postada é ignorada para quem tem `manager`), com teste de integração (papel `manager`, escola diferente da sessão) e nota no `CHANGELOG.md`.
7. Itens 6 e 7: extrair o método do `WebUser` com teste; avaliar a fábrica do `LoginInfo`.

## Fora de escopo
- Negar por padrão (R2-SEC-02) e CSRF (R2-SEC-03).
- Reescrever o inventory além do item 5.
- Trocar o armazenamento de sessão (arquivos para banco ou Redis).

## Critérios de aceite
- [ ] Login com usuário inexistente devolve "usuário inválido", sem erro do PHP, com teste.
- [ ] `generateCacheKey()` usa o id numérico; a mudança de chaves está no `CHANGELOG.md`.
- [ ] O `FoodrequestController` não mexe mais em `loginInfos`, ou o motivo está registrado.
- [ ] A sessão não guarda registros do ActiveRecord em `usersSchools`.
- [ ] O gerente não grava saída em outra escola, com teste.
- [ ] A regra de tenant divergente do `Controller::init` está num método testado do `WebUser`.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Shared
composer test:integration -- --filter Shared
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar.

## Handoff
_Preenchido por quem executar._
