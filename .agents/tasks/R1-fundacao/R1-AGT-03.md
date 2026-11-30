---
id: R1-AGT-03
title: "scripts/inventory-actions.php: inventário JSON por controller e action"
release: R1
module: plataforma
type: fundacao
skill: tag-task-runner
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R1-BASE-01]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.3 (cards gerados a partir de inventário) e seção 8.6 (ondas); .agents/tasks/README.md (inventário por módulo)"
write_scope:
  - scripts/inventory-actions.php
  - scripts/lib/Inventory/**
  - tests/_data/inventory-fixtures/**
  - composer.json
read_only:
  - scripts/generate-routes.php
  - app/controllers/**
  - app/modules/*/controllers/**
  - .agents/tasks/README.md
forbidden:
  - app/**
  - themes/**
  - .github/**
  - composer.lock
acceptance:
  - "docker exec tag-app php /app/scripts/inventory-actions.php --out=/tmp/inventory.json"
  - "docker exec tag-app php /app/scripts/inventory-actions.php --root=tests/_data/inventory-fixtures --out=- | diff - tests/_data/inventory-fixtures/expected.json   (sem diferença)"
  - "composer lint"
  - "composer analyse"
---

# R1-AGT-03: scripts/inventory-actions.php: inventário JSON por controller e action

## Contexto
**Card do coordenador:** só por causa do atalho em `composer.json`; o script em si é ferramenta e não toca em `app/`.

Os épicos R4 a R7 nascem como `rascunho` e o card de refinamento de cada onda os quebra em cards executáveis usando este inventário (`.agents/tasks/README.md`). Hoje o levantamento foi feito com grep e está só como tabela no README (data 2026-11-27); falta uma versão reprodutível e por action.

Fatos do código:
- Controllers: `app/controllers/*Controller.php` (3 raiz, views em `themes/default/views/<controller>/`) e `app/modules/*/controllers/*Controller.php`. Contagem por grep hoje: **67 arquivos** `*Controller.php` e **665** ocorrências de `function action[A-Z]...`, contra "66 controllers e 663 actions" no plano (seção 1). A diferença (um controller e duas actions) deve ser explicada no Handoff; pode ter sido adicionada depois do levantamento.
- Há `public function actions()` (actions externas) em pelo menos um controller (`SiteController`); essas actions não aparecem como `function actionX`.
- O README lista **24 controllers sem `accessControl`** (3 raiz mais aeerecord 1, dashboard 1, enrollmentonline 1, foods 4, gestaopresente 1, lunch 3, quiz 1, resultsmanagement 2, sagres 1, schoolreport 3, sedsp 1 e wizard 2). O inventário tem de reproduzir essa lista.
- Controle de acesso no Yii 1.1: `filters()` com `'accessControl'` e `accessRules()` com regras `allow`/`deny` que usam `actions`, `users` (`'*'`, `'@'`), `roles` e `expression`. Seis controllers definem `accessRules()` sem `filters()` (as regras nunca rodam; plano, seção 2, achado 3).
- `scripts/generate-routes.php` já varre os controllers com regex (`public function action([A-Z]...)`) e serve de ponto de partida. Aqui use o **tokenizador do PHP** (`token_get_all`), que delimita o corpo de cada método sem confundir chaves em strings.

## Objetivo
Um script PHP, sem dependências, que lê todos os controllers e escreve um JSON com os números de cada action, para alimentar os cards de refinamento.

## Passos
1. Crie `scripts/inventory-actions.php` (CLI) com as opções `--out=<arquivo>` (`-` para stdout), `--root=<pasta>` (padrão: raiz do repositório) e `--module=<id>` (filtra). A lógica fica em `scripts/lib/Inventory/`.
2. Para cada controller, registre: módulo (ou `root`), classe, caminho, LOC, `filters()` presente, se `filters()` inclui `accessControl`, `accessRules()` presente e se há `actions()`.
3. Para cada `actionX`, registre: rota `modulo/controller/acao` (id do controller em minúsculas, ação com a primeira letra minúscula), LOC do corpo, contagem de superglobais (`$_POST`, `$_GET`, `$_REQUEST`, `$_FILES`, `$_SERVER`, `$_SESSION`, `$_COOKIE`), SQL cru (`createCommand`, `->query(`, `queryAll`, `queryRow`, `->execute(`, e `CDbCriteria->condition` com string) com um indicador de **concatenação ou interpolação** no argumento (candidato a injection), saída JSON (`json_encode`, `CJSON::encode`) e chamadas a `TagUtils::`.
4. **Acesso por action (heurística, marcada como tal):** `none` (sem `accessControl`), `public` (alguma regra `allow` com `users => ['*']` cobre a action), `authenticated`, `restricted` (por `roles` ou `expression`), `unknown` (regras que o script não conseguiu interpretar, p. ex. `actions` montado por variável). Inclua um campo `publicRoute` verdadeiro para `none` e `public`, para alimentar `app/config/public-routes/<módulo>.php` na R2.
5. Escreva o cabeçalho do JSON com `generatedAt`, `gitCommit`, totais (controllers, actions, LOC, sem `accessControl`) e a lista `controllers`.
6. Crie `tests/_data/inventory-fixtures/` com 3 ou 4 controllers mínimos (um protegido, um sem filtro, um com `accessRules` sem `filters`, um com `actions()`) e o `expected.json`. O R1-TEST-01 pode converter essa checagem em teste PHPUnit depois.
7. Rode no repositório real e **compare com o README**: o total de controllers sem `accessControl` deve ser 24 e a lista deve bater. Registre no Handoff qualquer divergência e a explicação da diferença 67/665 contra 66/663.
8. Não versione o JSON gerado. Acrescente o atalho `composer inventory:actions` (`docker exec tag-app php /app/scripts/inventory-actions.php`).

## Fora de escopo
- Gerar os cards das ondas (é do card de refinamento de cada onda, feito por agente e revisado por pessoa).
- Corrigir qualquer controller, ou mexer em `app/config/public-routes/` (R2).
- Inventário de JS, CSS e views (catraca do R1-FRONT-02).

## Critérios de aceite
- [x] O script gera JSON válido com todos os controllers e actions, com os campos do passo 3.
- [x] A lista de controllers sem `accessControl` bate com a do README (24) ou a diferença está explicada.
- [x] A checagem por fixtures passa e as heurísticas de acesso estão documentadas no cabeçalho do script.
- [x] O script só lê arquivos: não altera nada em `app/`.
- [x] **O sistema não muda:** nenhum arquivo de `app/` ou `themes/` foi alterado.

## Como verificar
```bash
docker exec tag-app php /app/scripts/inventory-actions.php --out=/tmp/inventory.json
docker exec tag-app php -r '$j=json_decode(file_get_contents("/tmp/inventory.json"),true); echo $j["totals"]["controllers"], " ", $j["totals"]["actions"], " ", $j["totals"]["withoutAccessControl"], "\n";'
docker exec tag-app php /app/scripts/inventory-actions.php --root=tests/_data/inventory-fixtures --out=- | diff - tests/_data/inventory-fixtures/expected.json
composer lint && composer analyse
```

## Handoff
### Feito
- Criado `scripts/inventory-actions.php` (`#!/usr/bin/env php`, PHP 8.3 strict, sem dependências) com opções `--out=<arquivo|->`, `--root=<pasta>` e `--module=<id>`, e documentação completa das heurísticas de acesso no cabeçalho.
- Criada a biblioteca em `scripts/lib/Inventory/`:
  - `ControllerAnalyzer.php`: usa `token_get_all()` para isolar a classe `*Controller`, seus métodos `filters()`, `accessRules()`, `actions()` e cada `public function actionX`, medindo LOC, contagem de superglobais (`$_POST`, `$_GET`, `$_REQUEST`, `$_FILES`, `$_SERVER`, `$_SESSION`, `$_COOKIE`), SQL cru (`createCommand`, `query`, `queryAll`, `queryRow`, `execute`, `->condition`) com indicador `hasDynamicInterpolation`, saída JSON (`json_encode`, `CJSON::encode`) e chamadas `TagUtils::`.
  - `AccessRuleEvaluator.php`: interpreta `accessRules()` por tokens e classifica cada action em `none`, `public`, `authenticated`, `restricted` ou `unknown`, preenchendo `publicRoute` (`true` para `none` e `public`).
  - `InventoryRunner.php`: descobre controllers raiz e de módulos de forma determinística, agrega totais (`controllers`, `actions`, `loc`, `withoutAccessControl`, `publicRoutes`, `actionsWithRawSql`, `actionsWithDynamicSql`) e emite `generatedAt`/`gitCommit` (nulos quando `--root` não é repositório Git, garantindo determinismo para comparação por `diff` em fixtures).
- Criados 4 controllers de fixture em `tests/_data/inventory-fixtures/` (`ProtectedController` com `actions()`, `OpenController` com SQL dinâmico/superglobais/JSON/`TagUtils`, `BrokenRulesController` com `accessRules()` sem `filters()` e `DynamicRulesController` com `actions` por variável → `unknown`) e `tests/_data/inventory-fixtures/expected.json`.
- Adicionado o atalho `"inventory:actions"` em `composer.json` (sem versionar o JSON gerado no repo real).

### Comparação com o README e o plano (repositório real)
- **Totais obtidos:** `66` controllers, `652` actions, `27.858` LOC, **`24` controllers sem `accessControl`**, `317` `publicRoutes`, `124` actions com SQL cru (`8` com interpolação/concatenação dinâmica nos argumentos).
- **Distribuição de acesso (652 actions):** `none: 245`, `authenticated: 282`, `public: 72`, `restricted: 52`, `unknown: 1` (`EnrollmentonlinestudentidentificationController::actionRenderStudentTable`).
- **Controllers sem `accessControl` (24/24 — bate 100% com o README):** `root` (3: `AdministratorController`, `CensoController`, `SiteController`), `aeerecord` (1), `dashboard` (1), `enrollmentonline` (1), `foods` (4), `gestaopresente` (1), `lunch` (3), `quiz` (1), `resultsmanagement` (2), `sagres` (1), `schoolreport` (3), `sedsp` (1), `wizard` (2). *(Nota: `AdministratorController` foi protegido via `beforeAction()` no `R0-ADMIN-02`, sem `filters()`/`accessControl`.)*
- **Controllers com `accessRules()` sem `filters()` (6/6 — bate 100% com o plano):** `AdministratorController`, `CensoController`, `SiteController`, `foods/FoodrequestController`, `schoolreport/FormsController`, `schoolreport/ReportsController`.
- **Explicação da diferença `67/665` vs `66/652`:**
  - `67` → `66` controllers: o 67º arquivo do grep simples era o template de gerador Gii `app/gii/iptimodule/templates/francisco-template/controllers/DefaultController.php` (não é um controller ativo).
  - `665` → `652` actions: desde o levantamento de 2026-11-27 foram removidas 11 actions na R0 (incluindo `actionSyncExport`, `actionSyncImport`, `actionUpdateDB`, `actionData`, `actionACL` no `R0-ADMIN-03` e `actionPHPConfig` no `R0-SYSADMIN-01`), além de 2 ocorrências que vinham do template Gii / comentários no grep simples.

### Gates
| Comando / Verificação | Resultado |
|---|---|
| `php -l` em `scripts/inventory-actions.php` e `scripts/lib/Inventory/*.php` | **PASS** (4/4 sem erros) |
| `php-cs-fixer --dry-run --diff` nos 4 arquivos PHP novos | **PASS** (`0` diffs) |
| `docker exec tag-app php /app/scripts/inventory-actions.php --out=/tmp/inventory.json` | **PASS** (`exit 0`, JSON válido, 66 controllers / 652 actions / 24 sem `accessControl`) |
| `docker exec tag-app php /app/scripts/inventory-actions.php --root=tests/_data/inventory-fixtures --out=- \| diff -u - tests/_data/inventory-fixtures/expected.json` | **PASS** (`FIXTURE_DIFF=OK`, `exit 0`) |
| `composer run inventory:actions -- --module=grades --out=/tmp/inv-grades.json` | **PASS** (`exit 0`) |
| `composer run analyse` | **PASS** (`[OK] No errors`, `exit 0`; `phpstan.neon` atual analisa `app/components`) |
| `composer lint` (global em `app/`) | **Não re-executado globalmente** (`app/` não foi tocado; `scripts/` verificado diretamente com `php-cs-fixer`) |
| Conformidade de `write_scope` / `forbidden` (`app/`, `themes/`, `.github/`, `composer.lock` intocados) | **PASS** (recomendada revisão cruzada do Guardião em outro provedor) |

### Pendências e issues sugeridas
- No `R1-TEST-01`, converter a checagem de `tests/_data/inventory-fixtures/` em teste PHPUnit automatizado.
- Avaliar no R2/R7 as 8 actions sinalizadas com `hasDynamicInterpolation: true` (ex.: `AdministratorController::actionExportStudentIdentify/actionExport`, `farmer/DefaultController::actionGetFarmerFoods`, `instructor/DefaultController::actionSaveFrequency/actionPrintHistory`, `professional/DefaultController::actionUpdate`, `systemadmin/DefaultController::actionExportFaults`).

### Riscos
- **Revisão humana recomendada** (card do coordenador por adicionar 1 linha em `scripts` de `composer.json`).
- **Rollback:** reverter o commit da branch `task/R1-AGT-03`.
