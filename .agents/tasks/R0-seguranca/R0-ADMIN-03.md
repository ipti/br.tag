---
id: R0-ADMIN-03
title: "Remover as actions legadas sem uso do AdministratorController (sync, updateDB, data, ACL, backup)"
release: R0
module: raiz
type: seguranca
skill: .agents/playbooks/bugfix.md
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R0-ADMIN-02]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achado 3) e seção 8.6 (alto risco)"
write_scope:
  - app/controllers/AdministratorController.php
  - app/components/utils/AppRoutes.php
  - tests/acceptance/R0Admin02AccessSmoke.py
read_only:
  - app/controllers/CensoController.php
  - app/modules/sagres/**
forbidden:
  - composer.json
  - app/config/main.php
  - app/models/**
  - app/controllers/CensoController.php
  - app/modules/sagres/**
acceptance:
  - "php tests/acceptance/R0Admin02AccessSmoke.py (TAG_BASE_URL e TAG_TEST_PASSWORD definidos): APROVADO; as 6 actions removidas respondem 404 para visitante e superuser"
  - "php-cs-fixer sem diferença em app/controllers/AdministratorController.php"
  - "phpstan sem erro novo (config do repositório e arquivo do card)"
  - "git grep -nE \"actionSyncImport|actionSyncExport|actionUpdateDB|actionACL|actionData|actionBackup\" -- app   (sem resultados)"
---

# R0-ADMIN-03: Remover as actions legadas sem uso do AdministratorController

## Contexto
O R0-ADMIN-02 passou a exigir login e papel nas actions do `AdministratorController`, mas deixou a pergunta de fundo: algumas delas executam operações perigosas e não têm chamador algum. Decisão do responsável (2026-11-30): **remover as actions legadas** em vez de só protegê-las. Censo e Sagres ficam como estão por enquanto (os exports deles seguem no R0-INFRA-05, sem pressa).

Verificado no repositório: nenhuma view, menu, JS ou rota chama `syncImport`, `syncExport`, `updateDB`, `data`, `ACL` ou `backup`. O JS `js/admin/index/dialogs.js` (carregado pelas views do systemadmin) cria um diálogo `#syncImport-file-dialog` cujo marcador HTML não existe em nenhuma view.

## Objetivo
Apagar do `AdministratorController` o que é legado e perigoso, sem tocar no que os fluxos de Censo/Educacenso usam.

## Passos
1. Remover `actionSyncExport`, `actionSyncImport` (upload irrestrito em `app/import/` e `INSERT ... ON DUPLICATE KEY UPDATE` em 6 tabelas), `actionUpdateDB` (executa SQL de `updates/` e grava `updates/_version`), `actionBackup` (no-op estático), `actionData` (grava `app/backup/Data/*.dat`) e `actionACL` (cria operações e papéis no RBAC), mais o helper `createMultipleInsertOnDuplicateKeyUpdate`, que só o `syncImport` usava.
2. Manter `index`, `multiStageClassroomVerify`, `saveMultiStage`, `createUser`, `import`, `export`, `exportStudentIdentify`, `downloadExportFile` e os helpers de download e de Educacenso (`concatContentDisposionFileName`, `concatContentLength`, `getInsertValues`, `getInsertSQL`, `areThereByModalitie`).
3. Atualizar `ACTION_ACCESS`, as `accessRules()` e as constantes de `AppRoutes`.
4. Estender o smoke: as 6 actions removidas respondem 404.

## Fora de escopo
- `CensoController` e o módulo `sagres` (inclusive os nomes copiados do Administrator nas `accessRules` do Censo).
- Remover `import`/`export`/`exportStudentIdentify`/`downloadExportFile` ou mover os arquivos de `app/export` (R0-INFRA-05, R7-CENSO).
- `js/admin/index/dialogs.js` e `global.js`, carregados por views vivas do systemadmin; o código morto de lá fica para o R7-SYSTEMADMIN.
- A pasta `updates/` e os arquivos já existentes em `app/backup`.

## Critérios de aceite
- [x] As 6 actions removidas respondem 404 para visitante e para superuser.
- [x] As demais actions mantêm o nível definido no R0-ADMIN-02 (smoke aprovado).
- [x] `git grep` das 6 actions em `app/` sem resultados.
- [x] Lint sem diferença no controller; PHPStan sem erro novo.
- [ ] A pessoa responsável confirma que ninguém usa essas funções fora do repositório (cron, script externo, cliente de sincronização).

## Como verificar
```bash
TAG_BASE_URL=http://localhost TAG_TEST_PASSWORD='<senha dos usuários teste_*>' python tests/acceptance/R0Admin02AccessSmoke.py   # APROVADO
git grep -nE "actionSyncImport|actionSyncExport|actionUpdateDB|actionACL|actionData|actionBackup" -- app                          # sem resultados
php -l app/controllers/AdministratorController.php
```

## Handoff
- **Feito:** as 6 actions e o helper removidos (−581 linhas no controller, de 1.289 para 717); `ACTION_ACCESS`, `accessRules()` e 5 constantes de `AppRoutes` ajustados; smoke estendido; cards R0-ADMIN-02 e R7-ADMIN-SITE atualizados.
- **Gates (mesma execução, imagem de desenvolvimento, worktree montado):**

| Comando | Resultado |
|---|---|
| `php-cs-fixer fix --dry-run` no repositório inteiro (base, antes da mudança) | **201 arquivos com violação** (192 são views em `**/views/**`; os 9 restantes: `main.php`, `CensoController`, `Register10`, `FoodmenuController`, `instructor/DefaultController`, módulo `sagres` (2 arquivos) e `schoolreport` (2 repositórios)). O controller deste card não está na lista, antes nem depois |
| `phpstan analyse --memory-limit=1G` (config do repositório, `level: 3`, só `app/components`, com baseline) | **[OK] No errors** |
| `phpstan analyse app/controllers/AdministratorController.php` (fora do escopo configurado) | 27 erros, todos de categorias que já existiam: 17 `CApplication::$user/$authManager` (sem stub do Yii; R1-BASE-05), 2 `fileManager` (classe de extensão não escaneada), 2 variáveis possivelmente indefinidas, docblocks com tipo inválido. **Nenhum** é método ou classe removida |
| Smoke `R0Admin02AccessSmoke.py` | **APROVADO, 0 falhas** (inclui as 6 actions em 404 para visitante e superuser) |
| `php -l` | Aprovado |

- **Decisões:** `multiStageClassroomVerify` e `saveMultiStage` **ficaram**, mas também estão sem chamador vivo: a view `systemadmin/views/default/MultiStageClassroomVerify.php` não é renderizada por nenhuma action (o `DefaultController` do systemadmin não tem `actionMultiStageClassroomVerify`), e o `createUrl("saveMultiStage")` dela resolveria para `systemadmin/default/saveMultiStage`, que não existe. Parecem restos de uma migração para o módulo que não terminou; não estavam na lista combinada, então ficam como candidatas a remoção no R7-SYSTEMADMIN; `import`, `export`, `exportStudentIdentify` e `downloadExportFile` ficaram por serem do fluxo do Censo; o `js/admin/index` não foi tocado.
- **Pendências:** confirmar que não há uso externo (passo do critério de aceite); `composer analyse` cobre só `app/components`, ou seja, **nenhum controller entra no gate hoje** (o R1-BASE-05 cria a configuração em dois níveis); os 201 arquivos do lint global seguem pendentes (ver acima). Rodar o `lint:fix` neles muda 192 views e é uma decisão separada.
- **Riscos:** quem ainda usasse alguma dessas actions por fora do repositório passa a receber 404. A remoção é reversível apenas pelo git.
