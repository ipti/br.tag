---
id: R5-COURSEPLAN-14
title: "courseplan (JS-2): migrar o formulário do plano (aulas, habilidades, recursos, validação e envio) para frontend/pages/courseplan/form"
release: R5
module: courseplan
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-COURSEPLAN-13]
size: G
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, JS-n)"
write_scope:
  - frontend/pages/courseplan/form.js
  - frontend/pages/courseplan/form.test.js
  - frontend/pages/courseplan/shared/**
  - frontend/types/plugins.d.ts
  - app/modules/courseplan/views/courseplan/_form.php
  - app/modules/courseplan/views/courseplan/create.php
  - app/modules/courseplan/views/courseplan/update.php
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
  - "Playwright (com URL, credenciais e aprovação): criar e editar plano, aulas, habilidades, recursos, abas e envio passam como antes, sem pageerror nem console.error, visual sem diferença não aprovada"
  - "php scripts/frontend-metrics --module=courseplan   (zero route_literal, zero register_script_file e zero js_toplevel nos arquivos migrados; _form.php sem registerScriptFile)"
  - "git grep -nE \"\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile\" -- frontend/pages/courseplan app/modules/courseplan/views/courseplan/_form.php   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-COURSEPLAN-14 --base=origin/docs/plano-modernizacao"
---

# R5-COURSEPLAN-14: courseplan (JS-2): migrar o formulário do plano (aulas, habilidades, recursos, validação e envio) para frontend/pages/courseplan/form

## Contexto
Segundo card de JS do [R5-COURSEPLAN](R5-COURSEPLAN.md) e o **maior**: o formulário do plano (`_form.php`, 308 linhas, usado por `create.php` e `update.php`) concentra quase todo o legado de `app/modules/courseplan/resources/`. Depois da lista ([R5-COURSEPLAN-13](R5-COURSEPLAN-13.md): mesmos arquivos do legado e a mesma baseline de métricas, então nunca rodam juntos).

**O que o formulário usa do legado:**
- `functions.js`: `initTable` (a tabela de aulas `#course-classes`, DataTables com `ajax` em `getCourseClasses` e `data: coursePlanId` do `.js-course-plan-id`), `addCoursePlanRow`/`removeCoursePlanRow`, `format(d)` (≈L277–470, a linha expansível com metodologia, habilidades e recursos), os recursos (`addNewResources`, `validateResource`, `appendNewResource`, `saveNewResources`, `updateSelectResources`, `addResource`, `removeResource`) e a árvore de habilidades (`buildAbilityStructureSelect`, `buildAbilityStructurePanel`). `format_validate(d)` (≈L103–275) é **da tela de validação** (card 15): não migre aqui.
- `_initialization.js`: o `lessonDetailCache` e a sincronização do detalhe de cada aula com o `<form>` (`extractCurrentDetailFromChild`, `initSelect2InChild`, `appendCachedDetailsToForm`), `td.details-control`, `#new-course-class`, `.js-remove-course-class`, `#CoursePlan_modality_fk` (carrega disciplinas por POST em `getDisciplines`), `#CoursePlan_discipline_fk`, `.ability-structure-select`, `.add-resource`, `.add-abilities`, o painel de habilidades (`.ability-panel-option`, `input.ability-search-select`, `.js-add-selected-abilities`, busca em `getAbilities`), os recursos novos (`.add-new-resource`, `.confirm-new-resource`, `.save-new-resources`), `#print` e `#save` (envio por `XMLHttpRequest` com `FormData` e o header `X-CSRF-Token` do `meta[name=csrf-token]`, ≈L522–549).
- `validations.js` (`validateSave`, máscara `99/99/9999` e `isStageChildishEducation`, que duplica `TagUtils::isStageChildishEducation` do PHP) e `pagination.js` (as duas abas).
- A view registra os cinco scripts (≈L12–15), tem um `<style>` (≈L304) e `style=`; **CSS é do card 17**. O `$readonly` (coordenador ou plano `APROVADO`) e o `#validate-index` vêm de PHP.

**Contrato com o servidor (não mudar):** `actionSave` lê `$_POST['CoursePlan']` e `$_POST['course-class'][n]` (`id`, `content`, `methodology`, `ability[]`, `resource[][id|value|amount]`); as linhas "lazy" mandam só o `id` (preservam o conteúdo): o JS depende disso para não perder dado de aula que o usuário não expandiu.

## Objetivo
`create.php` e `update.php` carregam um único entry (`frontend/pages/courseplan/form.js`) com o mesmo comportamento, sem `?r=` literal, global nem `registerScriptFile`.

## Passos
1. **Rede:** confirme os fluxos de criar e editar do card 12 verdes contra o código atual (inclusive o de aula não expandida, que prova as linhas "lazy").
2. **Estrutura** (convenção do MACETE): `form.js` (`onPage('courseplan/form', (root, config) => initForm(root, config))`) e módulos em `shared/`: estado (plano, aulas e cache de detalhe, sem global), tabela de aulas, detalhe da aula (habilidades e recursos), painel de habilidades, recursos (incluindo o criar novo), validação, abas e envio. Quebre por responsabilidade; nenhum módulo passa de ≈250 linhas.
3. **View:** `TFrontend::registerEntry('pages/courseplan/form.js')` no lugar dos cinco `registerScriptFile` e dos comentários mortos; `data-page="courseplan/form"` no contêiner (`root` precisa conter o formulário **e** os modais/painéis); os dados num `TFrontend::jsonScript('courseplan-form', [...])` (`readonly`, `isValidationMode`, etapa e disciplina iniciais, textos, rotas que o legado montava em string). O `isStageChildishEducation` vem do servidor (`TagUtils`) no `config`, não reimplementado.
4. **Troque, uma categoria por vez** (rode o spec a cada uma): `$.ajax`/`.success` por `core/http` com `url(ROTA)` de `frontend/routes/courseplan.js` (`COURSEPLAN_GETCOURSECLASSES`, `GETDISCIPLINES`, `GETABILITIES`, `GETABILITIESINITIALSTRUCTURE`, `GETABILITIESNEXTSTRUCTURE`, `GETCOURSECLASSDETAIL`, `CHECKRESOURCEEXISTS`, `ADDRESOURCES`, `GETRESOURCES`); o `XMLHttpRequest` do `#save` por `core/http` **mantendo o token** (R2-SEC-04/R3-FRONT-04) e `FormData`; HTML por concatenação por `new Option`/`html`; `DOMPurify` global por `core/html.js`; os `.mask` por o que `frontend/` já oferece (confira antes).
5. **Preserve o que parece defeito** (registre no Handoff): aula "lazy" só com `id`; a ordem das aulas é a posição no POST; ao trocar a etapa as disciplinas e a árvore de habilidades são recarregadas e o que estava selecionado se perde; `#print` imprime a página.
6. **Plugins:** DataTables e select2 continuam sendo os plugins do vendor (jQuery); acrescente os tipos que faltarem a `frontend/types/plugins.d.ts` (**compartilhado: rebase antes do PR**). A tabela de aulas **não** usa `.js-tag-table`/`initAllTagTables` (tem opções próprias, `details-control` e `ajax`): migre como está e registre se a `components/datatable` serviria.
7. **Testes (Vitest + jsdom)** ao lado do código: adicionar e remover aula, expansão que preenche detalhe e cache, adicionar e remover habilidade e recurso, criar recurso novo (validação por `checkResourceExists` simulada), `validateSave` (mensagens), troca de etapa (`core/http` simulado), envio com o token e as linhas "lazy". Padrão de `frontend/pages/macete/*.test.js`.
8. **Remova do legado** o que migrou de `_initialization.js`, `functions.js`, `validations.js` e `pagination.js`, **menos** o que a validação (card 15) ainda usa (`format_validate`, o handler `#save-approval`, e o que o `formValidate.php` carregar). **Não apague arquivo neste card**; deixe a lista exata do que sobrou no Handoff para o card 15.
9. **Catraca:** `composer front:metrics:update -- --module=courseplan`, commite o baseline (queda por métrica no Handoff) e `npm run lint:prune`. **Compartilhados: rebase antes do PR.**
10. **`CoursePlanViewsTest`:** atualize se ele citar o `_form.php`.

## Fora de escopo
- A tela de validação e apagar `resources/` (card 15); lista e pendentes (13).
- CSS, `style=`, `<style>` e Bootstrap 2 (card 17).
- O contrato do POST, rotas e controllers; trocar DataTables ou select2.
- Corrigir os defeitos que o spec revelar (issue).

## Critérios de aceite
- [ ] Criar e editar plano (aulas, habilidades, recursos, abas, validação de campos e envio) passam como antes; o visual não muda.
- [ ] Nenhum `window.*`, `?r=` ou `registerScriptFile` em `frontend/pages/courseplan` e no `_form.php`.
- [ ] O token de CSRF continua indo no envio (`#save`) e nos POST AJAX do formulário.
- [ ] A catraca caiu; o Handoff lista o que sobrou no legado para o card 15.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile" -- frontend/pages/courseplan app/modules/courseplan/views/courseplan/_form.php   # esperado: sem resultados
php scripts/frontend-metrics --module=courseplan                       # esperado: sem violação
php scripts/check-task-scope --branch=task/R5-COURSEPLAN-14 --base=origin/docs/plano-modernizacao
```
Testes de navegador: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação).

## Handoff
_Preenchido por quem executar._
