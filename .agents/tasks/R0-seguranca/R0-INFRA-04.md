---
id: R0-INFRA-04
title: "Fechar sobras do R0: SQL no erro AJAX, pasta do exportMaster e restos do banco master"
release: R0
module: plataforma
type: seguranca
skill: .agents/playbooks/bugfix.md
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R0-INFRA-01, R0-INFRA-02, R0-INFRA-03, R0-SYSADMIN-01]
size: P
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 9) e seção 6 (B0)"
write_scope:
  - app/modules/lunch/controllers/DefaultController.php
  - app/modules/schoolreport/controllers/DefaultController.php
  - app/modules/systemadmin/controllers/DefaultController.php
  - app/modules/systemadmin/SystemadminRoutes.php
  - app/modules/systemadmin/views/default/conflicts.php
  - app/controllers/CensoController.php
  - tests/acceptance/R0Sysadmin01AccessSecurity.php
read_only:
  - app/controllers/SiteController.php
forbidden:
  - composer.json
  - app/config/main.php
  - app/models/**
  - themes/default/views/layouts/**
acceptance:
  - "php tests/acceptance/R0Sysadmin01AccessSecurity.php, R0Sysadmin01ActionSecurity.php e R0Sysadmin01CreateCharacterization.php passam (TAG_YII_FRAMEWORK apontando para o yii.php)"
  - "git grep -nE \"exportToMaster|clearMaster|importFromMaster|'conflicts'|PHPCONFIG\" -- app   (sem resultados)"
  - "Erro AJAX em lunch e schoolreport devolve texto curto, sem SQL, caminho nem stack, fora de desenvolvimento"
  - "systemadmin/default/exportMaster responde 200 num checkout sem app/export/InfoTagJSON"
---

# R0-INFRA-04: Fechar sobras do R0: SQL no erro AJAX, pasta do exportMaster e restos do banco master

## Contexto
Itens deixados em aberto pelos Handoffs de R0-INFRA-01, R0-INFRA-02 e R0-INFRA-03:
- **SQL no erro AJAX:** `actionError` dos módulos `lunch` e `schoolreport` faziam `echo $error['message']` em requisição AJAX. A mensagem de uma `CDbException` traz o SQL. O INFRA-03 corrigiu só as páginas HTML e o `SiteController::actionError`.
- **`exportMaster` com 502:** `actionExportMaster` grava `app/export/InfoTagJSON/<banco>.json` sem criar a pasta, que não é versionada. Num checkout limpo o `file_put_contents` falha, `filesize()` devolve `false` e o nginx responde 502 (`upstream sent invalid "Content-Length" header`). Descoberto no INFRA-02.
- **Restos do banco master:** o INFRA-01 removeu as actions `exportToMaster`/`clearMaster`/`importFromMaster`, mas os nomes continuaram nas `accessRules` de `CensoController` e do `DefaultController` do systemadmin; ficaram também `'conflicts'` (sem action), a view órfã `systemadmin/views/default/conflicts.php` e a constante `SystemadminRoutes::DEFAULT_PHPCONFIG` (a action saiu no SYSADMIN-01).
- **Teste desatualizado:** `tests/acceptance/R0Sysadmin01AccessSecurity.php` exigia que `changelog` fosse negado a instrutor e leitor, o oposto da decisão do INFRA-02 (changelog para todo usuário logado). Já falhava na base.

## Objetivo
Sem vazamento de SQL no erro AJAX dos módulos, `exportMaster` funcionando em checkout limpo, e nenhum vestígio de código do master nas regras de acesso e nas rotas.

## Passos
1. `lunch` e `schoolreport`: o ramo AJAX de `actionError` usa `SiteController::safeErrorView()`, como o `SiteController::actionError`.
2. `actionExportMaster`: cria `app/export/InfoTagJSON/` (`mkdir` recursivo) antes de gravar; falha com `CHttpException(500)` se não conseguir.
3. Remover os nomes `exportToMaster`, `clearMaster`, `importFromMaster` e `conflicts` das regras de `CensoController` e do `DefaultController` do systemadmin; apagar `conflicts.php`; remover `DEFAULT_PHPCONFIG`.
4. Atualizar `R0Sysadmin01AccessSecurity.php` para a decisão do changelog.

## Fora de escopo
- Mudar a decisão de produto sobre o `exportMaster` gravar o JSON no servidor (o `importMaster` lê esse caminho).
- Demais nomes de ações inexistentes nas regras do `CensoController` (`import`, `export`, `acl`, `data`... copiados do Administrator): fica para o R7-CENSO.
- Exports de Administrator, Censo e Sagres, e `/status`/`/ping` (R0-INFRA-05).

## Critérios de aceite
- [x] Os 3 scripts `R0Sysadmin01*` passam.
- [x] `git grep` dos nomes do master em `app/` sem resultados.
- [x] AJAX 404 em `lunch` e `schoolreport` devolve texto curto, sem caminho nem stack.
- [x] `exportMaster` responde 200 sem a pasta prévia (31.100.327 B no tenant de desenvolvimento) e continua 403 para instrutor.

## Como verificar
```bash
export TAG_YII_FRAMEWORK=<caminho>/vendor/yiisoft/yii/framework/yii.php
for t in R0Sysadmin01AccessSecurity R0Sysadmin01ActionSecurity R0Sysadmin01CreateCharacterization; do php tests/acceptance/$t.php; done
git grep -nE "exportToMaster|clearMaster|importFromMaster|'conflicts'|PHPCONFIG" -- app   # sem resultados
# AJAX em módulo (logado): corpo curto
curl -s -H 'X-Requested-With: XMLHttpRequest' -b <cookie> "http://localhost/?r=lunch/default/naoExiste"
```

## Handoff
- **Feito:** os 4 passos. `CensoController`: 3 nomes removidos das regras; systemadmin: 4 nomes, view e constante.
- **Medido** (instância de desenvolvimento, `YII_DEBUG=0`): lunch e schoolreport AJAX 404 → 74 B de texto fixo; `exportMaster` sem a pasta → 200, 31.100.327 B, pasta criada; instrutor 403 no `exportMaster` e 200 no changelog raw.
- **Gates:** `php -l` aprovado nos 5 arquivos PHP; `php-cs-fixer fix --dry-run` sem diferença nas linhas alteradas (o apontamento em `CensoController` é um `eval (` que já existia); os 3 scripts R0Sysadmin01* aprovados. `composer analyse` e teste de navegador: **não rodados**. O ramo `CDbException` do AJAX não foi exercitado por HTTP (sem rota que gere erro de SQL sem injeção); a lógica é a de `safeErrorView`, já coberta no INFRA-03.
- **Decisões:** o teste do changelog passou a refletir o INFRA-02, e não o contrário.
- **Pendências:** ver R0-INFRA-05.
- **Riscos:** quem lia a mensagem crua do erro AJAX desses módulos passa a ver o texto seguro; em `YII_DEBUG=1` continua vendo a mensagem completa.
