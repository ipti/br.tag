---
id: R5-COURSEPLAN-15
title: "courseplan (JS-3): migrar a tela de validação do plano e apagar o legado de resources/ (com aprovação)"
release: R5
module: courseplan
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-14]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, JS-n)"
write_scope:
  - frontend/pages/courseplan/validate.js
  - frontend/pages/courseplan/validate.test.js
  - frontend/pages/courseplan/shared/**
  - frontend/types/plugins.d.ts
  - app/modules/courseplan/views/courseplan/formValidate.php
  - app/modules/courseplan/views/courseplan/_form.php
  - app/modules/courseplan/CourseplanModule.php
  - app/modules/courseplan/resources/_initialization.js
  - app/modules/courseplan/resources/functions.js
  - app/modules/courseplan/resources/validations.js
  - app/modules/courseplan/resources/pagination.js
  - metrics/baseline/courseplan.json
  - eslint-suppressions.json
  - tests/Integration/CoursePlan/Security/CoursePlanViewsTest.php
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/courseplan.js
  - frontend/pages/macete/**
  - app/components/utils/TFrontend.php
  - tests/e2e/specs/courseplan.spec.ts
  - tests/e2e/specs/courseplan-flows.spec.ts
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/courseplan/controllers/**
  - tests/e2e/seed/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "Playwright (com URL, credenciais e aprovação): validar (aprovar e devolver) passa como antes; criar e editar (cards 12 e 14) continuam verdes sem o legado"
  - "php scripts/frontend-metrics --module=courseplan   (route_literal 0, register_script_file 0, inline_script 0, js_toplevel 0 em app/modules/courseplan)"
  - "git grep -nE \"\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile|baseScriptUrl\" -- frontend/pages/courseplan app/modules/courseplan   (sem resultados)"
  - "ls app/modules/courseplan/resources   (a pasta não existe mais, com aprovação humana registrada)"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-15 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-15: courseplan (JS-3): migrar a tela de validação do plano e apagar o legado de resources/ (com aprovação)

## Contexto
Último card de JS do [R5-COURSEPLAN](R5-COURSEPLAN.md): a tela de validação do coordenador (`formValidate.php`, 242 linhas: formulário de leitura do plano com `#approved_field`, `.validate-description` e `#save-approval`) e a **limpeza final do legado**. Depois do [R5-COURSEPLAN-14](R5-COURSEPLAN-14.md), cujo Handoff lista o que sobrou em `app/modules/courseplan/resources/`.

**O que a validação usa:** `format_validate(d)` (`functions.js` ≈L103–275: a linha expansível em modo leitura), o handler `#save-approval` (`_initialization.js` ≈L551–567: POST em `validatePlan` com `approval_field` e `observation`, depois `window.location.href = '?r=courseplan/courseplan/pendingPlans'`; o token vai pelo prefilter da ponte) e a tabela de aulas em leitura. A view tem `<script></script>` **vazio** (≈L240), um `<style>` (≈L234) e `style=`: o CSS e o `<script>` vazio são do card 18.

**Apagar arquivo:** depois deste card, `resources/_initialization.js`, `functions.js`, `validations.js` e `pagination.js` não têm mais chamador, e o `CourseplanModule::init()` deixa de precisar publicar `resources/` (`baseScriptUrl`, ≈L14–15). Apagar exige `git grep` por qualquer referência (inclusive `$.getScript` e caminhos concatenados), spec verde e **aprovação humana**.

## Objetivo
`formValidate.php` carrega só o entry novo, e `app/modules/courseplan/resources/` e a publicação do `baseScriptUrl` deixam de existir.

## Passos
1. **Rede:** confirme os specs de validação (aprovar e devolver) do card 12 e os de criar e editar do card 14 verdes.
2. **Estrutura:** `frontend/pages/courseplan/validate.js` (`onPage('courseplan/validate', ...)`) e módulos em `shared/` (reaproveite a tabela de aulas e o detalhe do card 14 em modo leitura em vez de copiar `format_validate`; se a diferença for grande, módulo próprio). O destino depois de salvar vem do `config` (`url(COURSEPLAN_PENDINGPLANS)`), não de string; o botão trava durante o POST.
3. **View:** `TFrontend::registerEntry('pages/courseplan/validate.js')`, `data-page="courseplan/validate"`, dados num `jsonScript`; remova os quatro `registerScriptFile` de `formValidate.php` e do que sobrar no `_form.php`.
4. **Troque, uma categoria por vez** (rode o spec a cada uma): `$.ajax` por `core/http`; HTML por concatenação por `html`; o `DOMPurify` global por `core/html.js`.
5. **Preserve o que parece defeito** (registre no Handoff): aprovar e devolver são o mesmo POST (`approval_field` `'true'` ou não); a página volta para os pendentes mesmo se o servidor devolver 200 vazio com a observação longa demais (falha silenciosa do card 05).
6. **Testes (Vitest + jsdom):** aprovar, devolver com observação, redirecionamento e erro de rede.
7. **Apagar o legado (aprovação humana explícita):** monte a lista (`_initialization.js`, `functions.js`, `validations.js`, `pagination.js` e a pasta `resources/`), rode `git grep -nE "courseplan/resources|baseScriptUrl|_initialization\.js|functions\.js|validations\.js|pagination\.js" -- app themes frontend js` e anexe o resultado ao Handoff; **só apague depois da aprovação escrita da pessoa revisora**. Remova a publicação de `resources/` e a propriedade `baseScriptUrl` de `CourseplanModule.php` (confirme que ninguém lê `module->baseScriptUrl`, nem `Yii::app()->controller->module->baseScriptUrl`, fora das views que já migraram).
8. **Catraca:** `composer front:metrics:update -- --module=courseplan`, commite o baseline (esperado: `route_literal`, `register_script_file`, `inline_script` e `js_toplevel` em 0) e `npm run lint:prune` (supressões dos arquivos apagados). **Compartilhados: rebase antes do PR.**
9. **Rollback** (no Handoff): voltar os `registerScriptFile` e restaurar os arquivos e o `init()` do módulo.

## Fora de escopo
- CSS, `style=`, o `<script>` vazio e o `<style>` (card 18).
- Lista, pendentes e formulário (cards 13 e 14).
- Rotas, controllers e a regra de aprovação.

## Critérios de aceite
- [ ] Aprovar e devolver o plano passam como antes; criar e editar continuam verdes sem o legado.
- [ ] `app/modules/courseplan/resources/` não existe e `CourseplanModule` não publica nada; a aprovação humana para apagar está registrada no Handoff.
- [ ] Zero `?r=` literal, zero global novo e zero `registerScriptFile` no módulo; catraca do módulo com JS zerado.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile|baseScriptUrl" -- frontend/pages/courseplan app/modules/courseplan   # esperado: sem resultados
php scripts/frontend-metrics --module=courseplan                       # esperado: sem violação, JS em 0
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-15 --base=origin/docs/plano-modernizacao
```
Testes de navegador: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação).

## Handoff
_Preenchido por quem executar._
