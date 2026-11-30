---
id: R0-ADMIN-02
title: "Exigir login e papel em todas as actions do AdministratorController, fechando por padrão"
release: R0
module: raiz
type: seguranca
skill: .agents/playbooks/bugfix.md
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R0-ADMIN-01]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achado 3) e seção 6 (B0, item 0.1)"
write_scope:
  - app/controllers/AdministratorController.php
  - tests/acceptance/**
read_only:
  - app/components/utils/TagUtils.php
  - app/components/Controller.php
forbidden:
  - composer.json
  - app/config/main.php
  - app/models/**
  - themes/default/views/layouts/**
acceptance:
  - "composer lint (arquivo do card)"
  - "python tests/acceptance/R0Admin02AccessSmoke.py (TAG_BASE_URL e TAG_TEST_PASSWORD definidos): APROVADO, 0 falhas"
  - "Visitante em qualquer action de ?r=administrator/* é redirecionado ao login; perfil sem o nível recebe 403"
---

# R0-ADMIN-02: Exigir login e papel em todas as actions do AdministratorController, fechando por padrão

## Contexto
O R0-ADMIN-01 protegeu `actionCreateUser` e `actionImport`, e deixou as outras 16 actions de `app/controllers/AdministratorController.php` para o R3-SEC-03. Ao revisar o R0, apareceu que isso deixa **visitante sem login** alcançando ações perigosas:
- o controller declara `accessRules()` mas **não tem `filters()`**, então as regras nunca rodam;
- o `Controller` base (`app/components/Controller.php`, `init()` ≈L48) só barra visitante em requisição AJAX;
- medido na base da integração (2026-11-30): visitante em `administrator/multiStageClassroomVerify` e `administrator/downloadExportFile` recebe **500**, e não 302 para o login, ou seja, a action executou.

Entre as actions abertas estão `actionSyncImport` (upload irrestrito em `app/import/` e `INSERT ... ON DUPLICATE KEY UPDATE` em 6 tabelas), `actionUpdateDB` (executa SQL de `updates/` e grava `updates/_version`), `actionACL` (cria operações e papéis no RBAC), `actionData` (grava `app/backup/Data/*.dat`) e `actionDownloadExportFile` (baixa o export com dados de alunos). Nenhuma tem link, menu ou chamada no repositório (o único vestígio é um diálogo em `js/admin/index/dialogs.js`, de uma tela `administrator/index` cuja view não existe).

A decisão do R0-ADMIN-01 ("manter para o R3-SEC-03") foi tomada sem este dado. Este card a revisa só para as actions deste arquivo: o R3-SEC-03 continua responsável pelo modelo geral (`AccessPolicy`, `filters()` nos demais controllers).

## Objetivo
Nenhuma action do `AdministratorController` executa sem login, e as perigosas exigem papel; action nova ou desconhecida exige superuser.

## Passos
1. `ACTION_ACCESS` (id da action em minúsculas → `login`, `admin` ou `superuser`) e `beforeAction()`, que reutiliza o `requireRole()` do R0-ADMIN-01. O que não estiver na lista exige superuser.
2. Níveis adotados (a confirmar pela pessoa que revisa; para afrouxar, mude só o mapa):
   - **login:** `index`, `multiStageClassroomVerify`, `saveMultiStage`;
   - **admin (admin ou superuser):** `createUser`, `syncExport`, `export`, `exportStudentIdentify`, `downloadExportFile`;
   - **superuser:** `import`, `syncImport`, `updateDB`, `acl`, `data`, `backup`.
3. Smoke `tests/acceptance/R0Admin02AccessSmoke.py`: visitante, instrutor, gerente, admin e superuser contra todas as actions, sem executar as que têm efeito quando o perfil tem permissão.

## Fora de escopo
- `AccessPolicy`, `filters()` e negar por padrão nos demais controllers (R3-SEC-03, R2-SEC-02).
- Mover o `app/import`, `app/export` e `app/backup` para fora do web root ou do disco do app (R0-INFRA-05).
- Reescrever `syncImport`, `updateDB` e `areThereByModalitie` (SQL cru); ficam para o R7-ADMIN-SITE.
- Decidir se essas funções ainda têm uso (remover é melhor do que proteger; R7-ADMIN-SITE).

## Critérios de aceite
- [x] Visitante em qualquer action existente de `?r=administrator/*` é redirecionado para o login.
- [x] Perfil sem o nível exigido recebe 403 (instrutor e gerente em `createUser`, `export`, `downloadExportFile`, `import`, `syncImport`, `updateDB`, `ACL`, `data`, `backup`; admin nos de superuser).
- [x] Perfis com o nível passam da guarda nas actions de leitura testadas.
- [ ] A pessoa responsável confirma os níveis do passo 2.

## Como verificar
```bash
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='<senha dos usuários teste_*>' python tests/acceptance/R0Admin02AccessSmoke.py
# esperado: APROVADO, 0 falhas
php -l app/controllers/AdministratorController.php
```
Pré-requisito: usuários `teste_*` semeados (`docs/seed_usuarios_teste.md`). Não rode `updateDB`, `syncImport`, `ACL` ou `data` como superuser em ambiente com dados que importem: o smoke não as executa de propósito.

## Handoff
- **Feito:** `ACTION_ACCESS` + `beforeAction()` em `AdministratorController` (fechado por padrão, reaproveita `requireRole()`); card; smoke `tests/acceptance/R0Admin02AccessSmoke.py`.
- **Medido antes e depois** (instâncias de desenvolvimento, base da integração × este branch, só actions de leitura no código antigo):
  - antes: visitante em `multiStageClassroomVerify&id=1` e `downloadExportFile` → **500** (a action executou);
  - depois: visitante nas 14 actions → 302 para `site/login`; instrutor e gerente → 403 em todas as de admin e superuser; admin → 403 nas 6 de superuser; os perfis com nível suficiente passam da guarda (status 500 por falta das views de `administrator`, o mesmo de antes).
- **Gates:** `php -l` aprovado; `php-cs-fixer fix --dry-run` no controller sem diferenças (com `PHP_CS_FIXER_IGNORE_ENV`); smoke **APROVADO, 0 falhas**. `composer analyse`, teste de navegador e revisão do guardião: **não rodados**.
- **Decisões:**
  - níveis do passo 2 são uma proposta conservadora; as actions não têm chamador conhecido, então o risco de quebrar fluxo existente é baixo, mas **confirmar com quem usa o painel de administração**;
  - ação inexistente continua em 404 (o Yii a resolve antes da guarda), e isso é o esperado;
  - as 4 actions de master (`loadToMaster`, `exportToMaster`, `cleanMaster`, `importFromMaster`) já foram removidas no R0-INFRA-01.
- **Pendências:** confirmar níveis; ~~avaliar remover `syncImport`/`syncExport`/`updateDB`/`data`/`ACL`~~ (feito no R0-ADMIN-03); `areThereByModalitie` é método público que executa SQL cru (não é action, não alcançável por rota).
- **Riscos:** quem usava alguma dessas actions com um perfil abaixo do nível adotado passa a receber 403; se aparecer, ajustar o mapa.
