---
id: R5-ENROLLMENTONLINE-03
title: "enrollmentonline (SEC-3): dar accessControl e papel ao DefaultController e decidir o destino da lista de turmas"
release: R5
module: enrollmentonline
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-02]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/enrollmentonline/controllers/DefaultController.php
  - app/modules/enrollmentonline/EnrollmentonlineRoutes.php
  - frontend/routes/enrollmentonline.js
  - phpstan/baseline/enrollmentonline.neon
  - tests/_data/access-baseline.json
  - tests/Integration/EnrollmentOnline/Security/DefaultControllerAccessRulesTest.php
  - tests/acceptance/R5EnrollmentOnlineAccessSmoke.py
read_only:
  - app/components/Controller.php
  - app/components/utils/TagUtils.php
  - app/components/auth/TRole.php
  - app/modules/enrollmentonline/views/default/index.php
  - app/modules/enrollmentonline/EnrollmentonlineModule.php
  - tests/e2e/specs/body-class.spec.ts
  - tests/e2e/specs/islands.spec.ts
  - tests/e2e/specs/legacy-bridge.spec.ts
  - scripts/lib/Inventory/AccessRuleEvaluator.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter DefaultControllerAccessRules"
  - "php scripts/inventory-actions.php --module=enrollmentonline: withoutAccessControl 0"
  - "python tests/acceptance/R5EnrollmentOnlineAccessSmoke.py: visitante 302, perfil sem papel 403 em enrollmentonline/default/index, 0 falhas"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-03 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-03: enrollmentonline (SEC-3): dar accessControl e papel ao DefaultController e decidir o destino da lista de turmas

## Contexto
Terceiro card SEC do [R5-ENROLLMENTONLINE](R5-ENROLLMENTONLINE.md). O `DefaultController` (16 linhas, 1 action) é o **único controller sem `accessControl`** do módulo (README: "1 sem accessControl"; o inventário de hoje confirma `withoutAccessControl: 1`, e marca `default/index` como `access: none`, `publicRoute: true`).

**O que a action faz hoje** (`actionIndex`): monta `Classroom::model()->with('activeEnrollmentsCount')->search()` e renderiza `views/default/index.php` (153 linhas) com um `CGridView` de **turmas da escola e do ano da sessão** e a contagem de matrículas ativas. O `CDbCriteria` com `status = 'Ativo'` (≈L9–10) é **criado e nunca usado** (código morto). **Nada no menu nem nas views liga a essa rota**: o menu "Matrícula Online" leva ao `StudentList` (guardian) ou a `preenrollmenteventonline/index` (`_admin_menu.php` ≈L53–64). A rota só aparece nos specs E2E (`body-class.spec.ts`, `islands.spec.ts`, `legacy-bridge.spec.ts`, que a usam como página-amostra do layout do módulo; **os specs ficam de pé**: não remova a rota sem decisão).

**Situação de acesso:** o `AccessPolicy` (R2-SEC-02) já tira o visitante (a rota não está na lista pública e o layout `fullmenu` lê `user->loginInfos`: o visitante recebe 500 hoje, redirecionamento em `enforce`). **Qualquer logado** (inclusive o responsável da pré-matrícula) vê a lista de turmas da escola da sessão. Para o `guardian` a escola da sessão é `''`/`null` (a lista vem vazia), mas o instrutor e o nutricionista de uma escola veem as turmas dela.

## Objetivo
`enrollmentonline/default/index` exige login e papel de gestão (ou deixa de existir, se a pessoa decidir), e o módulo fica com 0 controllers sem `accessControl`.

## Passos
1. **Matriz de partida:** acrescente `enrollmentonline/default/index` ao `tests/acceptance/R5EnrollmentOnlineAccessSmoke.py` e guarde a resposta de cada perfil, antes e depois, no Handoff.
2. **Decisão (pergunta 4 do épico).** Sem decisão: **mantenha a action** e proteja-a (os specs E2E dependem da rota). Acrescente `filters()` com `accessControl` e `accessRules()` com `allow '@'` mais `TagUtils::checkAccess` para `SUPERUSER`, `ADMIN`, `MANAGER` e `READER` (mapa de leitura do card 01) e `deny` final. Se a decisão for **remover**, o card muda: apague a action, a view `views/default/index.php` e o diretório, atualize os três specs E2E (que passam para `enrollmentonline/enrollmentonlinepreenrollmenteventonline/index`, exige ampliar o `write_scope` com aprovação) e regere as rotas.
3. **Código morto:** apague o `$criteria`/`compare('status', 'Ativo')` não usado (a `search()` do model é quem filtra escola e ano). Não mude a consulta.
4. **Tenant:** este controller **herda** `Controller::init()`, então já chama `endForeignSession()` e devolve o 401 de AJAX; não sobrescreva `init()`.
5. **Teste** `DefaultControllerAccessRulesTest` (integração, sem HTTP): `filters()` contém `accessControl`; `deny` final; só os papéis do mapa; nenhuma regra `'*'`.
6. `ACCESS_BASELINE_UPDATE=1` em `tests/_data/access-baseline.json` (sai `enrollmentonline/default/index`); **rebase antes do PR** (arquivo compartilhado; este card vem depois dos 01 e 02 que também o editam). Regere as rotas (`composer run routes:generate -- enrollmentonline`) só se houver mudança; baseline do PHPStan: só diminuir.

## Fora de escopo
- A view `default/index.php` (Bootstrap 2, 3 colunas `raw`): fica para o card de CSS 17.
- Os outros dois controllers (01 e 02).
- Reaproveitar a lista de turmas em outra tela.

## Critérios de aceite
- [ ] `inventory-actions --module=enrollmentonline`: `withoutAccessControl: 0` e `publicRoutes: 4` (as 4 rotas de `app/config/public-routes/enrollmentonline.php`).
- [ ] Instrutor, responsável e nutricionista recebem 403 em `default/index`; gestão e leitor continuam vendo a lista como antes (mesmo HTML, o snapshot do E2E `enrollmentonline-index` não muda).
- [ ] Os três specs E2E que usam a rota continuam passando (smoke do `teste_superuser`).
- [ ] Matriz perfil x rota antes e depois no Handoff.

## Como verificar
```bash
composer lint && composer analyse
composer test:integration -- --filter DefaultControllerAccessRules       # esperado: verde
php scripts/inventory-actions.php --module=enrollmentonline              # esperado: withoutAccessControl 0
curl -s -o /dev/null -w "%{http_code}\n" "http://localhost/?r=enrollmentonline/default/index"                                          # visitante: 302
curl -s -o /dev/null -w "%{http_code}\n" -b "PHPSESSID=<teste_instructor>" "http://localhost/?r=enrollmentonline/default/index"       # esperado: 403
python tests/acceptance/R5EnrollmentOnlineAccessSmoke.py                 # esperado: APROVADO, 0 falhas
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-03 --base=origin/docs/plano-modernizacao
```
Testes de navegador (os três specs citados) seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar.

## Handoff
_Preenchido por quem executar._
