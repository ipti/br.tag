---
id: R5-COURSEPLAN-03
title: "courseplan (SEC-3): fechar o DefaultController (12 actions abertas, sem view e com colunas que não existem) ou removê-lo"
release: R5
module: courseplan
type: seguranca
skill: tag-secure-controller
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-02]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 2 (achados 3 e 4), seção 6 (B2) e seção 8.6 (onda 2, pacote SEC)"
write_scope:
  - app/modules/courseplan/controllers/DefaultController.php
  - app/modules/courseplan/CourseplanRoutes.php
  - frontend/routes/courseplan.js
  - phpstan/baseline/courseplan.neon
  - tests/Integration/CoursePlan/Security/CoursePlanAccessRulesTest.php
  - tests/_data/access-baseline.json
  - tests/Integration/Frontend/url-fixtures.json
  - tests/acceptance/R5CoursePlanAccessSmoke.py
read_only:
  - tests/Integration/Frontend/generate-url-fixtures.php
  - scripts/generate-routes.php
  - tests/Integration/Shared/AccessPolicyCoverageTest.php
  - app/modules/courseplan/controllers/CourseplanController.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/courseplan/views/**
  - app/modules/courseplan/resources/**
acceptance:
  - "composer analyse"
  - "composer test:integration -- --filter 'CoursePlanAccessRules|AccessPolicyCoverage'"
  - "php scripts/inventory-actions.php --module=courseplan   (sem action liberada a '*'; com a remoção aprovada, 1 controller e 17 actions)"
  - "composer routes:generate -- courseplan   (CourseplanRoutes.php e frontend/routes/courseplan.js sem diff depois de regerar)"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-03 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-03: courseplan (SEC-3): fechar o DefaultController (12 actions abertas, sem view e com colunas que não existem) ou removê-lo

## Contexto
Terceiro e último card SEC do [R5-COURSEPLAN](R5-COURSEPLAN.md). O `DefaultController` (`app/modules/courseplan/controllers/DefaultController.php`, 432 linhas, 12 actions) é a versão antiga do `CourseplanController`, e hoje:
- **Está aberto a visitantes** pelo mesmo motivo do card 01: `accessRules()` (≈L27–40) libera tudo para `'users' => ['*']`. As 12 rotas `courseplan/default/*` estão em `tests/_data/access-baseline.json`.
- **Parece código morto, e cada ponto abaixo foi conferido:** não há pasta `app/modules/courseplan/views/default/` (as views são só de `views/courseplan/`), então `create`, `update`, `index` e `pendingPlans` dão erro de view; `actionGetCourseClasses` (≈L100–129) lê `$courseClass->objective` e `$courseClass->type`, colunas que `CourseClass` não tem mais (a baseline `phpstan/baseline/courseplan.neon` tem 4 entradas só disso, mais `dataConverter()` chamado com 1 argumento e `date_create_from_format` com 1); nenhuma view, JS ou menu chama `courseplan/default/...` (`git grep` por `courseplan/default` só acha o arquivo gerado `CourseplanRoutes.php`, `frontend/routes/courseplan.js`, a baseline de acesso e fixtures de URL). O JS chama `courseplan/courseplan/*` (14 `?r=` literais em `resources/`).
- **Ainda executa, apesar de morto:** `actionSave` (≈L206–279), `actionDelete` (≈L342–362, com `postOnly`), `actionAddResources` (≈L281), `actionGetResources` (≈L320), `actionGetDisciplines` (≈L131) e `actionGetAbilitiesInitialStructure` e `...NextStructure` (≈L159 e ≈L187) não dependem de view. Um POST direto a `courseplan/default/save` ou `courseplan/default/delete` age em qualquer plano de qualquer escola, sem papel e sem dono (os cards 01 e 02 corrigem o `CourseplanController`, não este).
- **Confirmar nos logs de acesso** (pedir à operação, a pergunta 3 do épico) que ninguém chama `courseplan/default/*`. Sem essa confirmação o card **fecha** o controller; com ela, **remove**.

**Regeneração de rotas:** `CourseplanRoutes.php` e `frontend/routes/courseplan.js` são gerados por `composer routes:generate -- courseplan` (cabeçalho "NÃO EDITE"); `tests/Integration/Frontend/url-fixtures.json` vem de `generate-url-fixtures.php`.

## Objetivo
Nenhuma rota `courseplan/default/*` responde a visitante nem a usuário sem papel: ou o controller deixa de existir (decisão aprovada), ou todas as suas actions negam.

## Passos
1. **Decisão:** sem a aprovação da pergunta 3 do épico, **feche** (passo 2). Com ela, **remova** (passo 3). Registre no Handoff qual caminho foi seguido e a evidência (log de acesso ou ausência dele).
2. **Fechar (padrão sem decisão):** `accessRules()` fica com um único `deny` para `'users' => ['*']` e `filters()` mantém `accessControl`. Regere as rotas só se o nome de alguma action mudar (não deve). O teste de texto confere o `deny` único. Atualize `access-baseline.json` com `ACCESS_BASELINE_UPDATE=1` (as rotas de `courseplan/default/*` saem, porque o controller passa a negar a visitante).
3. **Remover (com aprovação):** apague `DefaultController.php`; rode `composer routes:generate -- courseplan` (apaga os `DEFAULT_*` de `frontend/routes/courseplan.js` e as entradas de `CourseplanRoutes.php`; confirme por `git grep -nE "DEFAULT_(ADDRESOURCES|CREATE|DELETE|GET[A-Z]+|INDEX|PENDINGPLANS|SAVE|UPDATE)" -- frontend` que ninguém importa); regenere `tests/Integration/Frontend/url-fixtures.json` (`php tests/Integration/Frontend/generate-url-fixtures.php`); apague de `phpstan/baseline/courseplan.neon` as 4 entradas do `DefaultController` e, como o arquivo fica sem entradas, apague o próprio arquivo (o `phpstan/baseline/_load.php` carrega por glob e o `reportUnmatchedIgnoredErrors` avisa entrada sem uso); `ACCESS_BASELINE_UPDATE=1` tira as rotas da baseline. **O `CourseplanModule.php` não muda** (`courseplan.controllers.*` continua valendo).
4. **Teste:** `CoursePlanAccessRulesTest` passa a conferir (a) o `deny` único, ou (b) a inexistência do arquivo e de `courseplan/default` em `frontend/routes`.
5. **Matriz:** `R5CoursePlanAccessSmoke.py` (grupo `default`): visitante e cada perfil recebem 302 ou 403 (fechar) ou 404 (remover) em todas as 12 rotas, inclusive POST em `save` e `delete`.

## Fora de escopo
- O `CourseplanController` (cards 01 e 02).
- Aproveitar alguma action do `DefaultController`: nada nele é usado hoje.
- Apagar `app/modules/courseplan/views/**` (não há view de `default`).

## Critérios de aceite
- [ ] As 12 rotas de `courseplan/default/*` saíram de `tests/_data/access-baseline.json` e respondem 302 (visitante) e 403 ou 404 (logado) na matriz.
- [ ] Com a remoção: o inventário mostra 1 controller e 17 actions, `frontend/routes/courseplan.js` e `CourseplanRoutes.php` foram regerados sem `DEFAULT_*`, e a baseline do PHPStan não cita mais `DefaultController`.
- [ ] `composer analyse` verde e sem entrada nova na baseline.

## Como verificar
```bash
composer analyse && composer lint
composer test:integration -- --filter "CoursePlanAccessRules|AccessPolicyCoverage"
php scripts/inventory-actions.php --module=courseplan
composer routes:generate -- courseplan && git status --short app/modules/courseplan frontend/routes   # esperado: sem diferença além do esperado
git grep -n "courseplan/default" -- app frontend tests/e2e themes                                     # esperado: sem resultados (com a remoção)
python tests/acceptance/R5CoursePlanAccessSmoke.py
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-03 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
