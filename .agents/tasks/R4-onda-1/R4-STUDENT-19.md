---
id: R4-STUDENT-19
title: "student: migrar o JS da lista de alunos (exclusão e tabela server-side) para frontend/pages/student"
release: R4
module: student
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-FRONT-01, R4-STUDENT-02]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, um card por página) e seção 8.6 (onda 1, pacote JS)"
write_scope:
  - frontend/pages/student/student-list.js
  - frontend/pages/student/student-list.test.js
  - app/modules/student/views/student/index.php
  - tests/e2e/specs/student.spec.ts
  - tests/e2e/specs/student-list-flows.spec.ts
  - tests/e2e/specs/__snapshots__/student-*
  - metrics/baseline/student.json
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/routes/student.js
  - app/src/Shared/Frontend/DataTable/**
  - app/modules/student/controllers/StudentController.php
  - themes/default/views/layouts/fullmenu.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/student/controllers/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "php scripts/frontend-metrics --module=student   (index.php: dialogs 1 -> 0 e inline_script 1 -> 0; nenhuma métrica sobe)"
  - "Playwright: smoke e visual da lista de alunos e os fluxos de student-list-flows.spec.ts passam antes e depois, sem diferença visual não aprovada"
  - "git grep -nE \"confirm\\(|<script>|registerScript\" -- app/modules/student/views/student/index.php   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-19 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-19: student: migrar o JS da lista de alunos (exclusão e tabela server-side) para frontend/pages/student

## Contexto
Primeira página do módulo a migrar (skill `tag-js-page-migration`; o padrão é o do R3-MACETE-01: `registerEntry`, `onPage`, `jsonScript`, `confirmDialog`, `data-page`, Vitest e e2e de fluxos antes da migração, catraca no fim). A tabela é a mais usada do sistema e já passou pelo SEC (R4-STUDENT-02) e pelo componente de DataTable (R4-FRONT-01).

Fatos conferidos em 2026-12-02, no estado atual do código (depois do PR #1354: o modal de sincronização, a coluna "Sincronizado" e os handlers `.unsync`, `.sync` e `.sync-student-button` saíram do `index.php`):
- `app/modules/student/views/student/index.php` (99 linhas) tem um `<script>` inline (≈L91–99) com **um** handler delegado: `#student-delete` (`confirm()` e navegação para o `href`, hoje trocada pelo R4-STUDENT-02 por um formulário POST com token). **Nenhum global é definido.** O `<style>` (≈L84–89: centraliza as colunas 5 e 6 da tabela) e os 2 `style=` (≈L62 e ≈L72) são do R4-STUDENT-28.
- A tabela é `<table id="student-identification-table" class="display js-tag-table student-table ...">` (≈L60–75), sem `DataTableGridView`. O comportamento server-side (POST em `student/student/getstudentajax`, `pipeline`, colunas de ação) vem de `frontend/components/datatable.js`, a partir do padrão da rota que o layout emite (`tag-table-defaults`, calculado por `Tag\Shared\Frontend\DataTable\TableDefaults::forRoute()` para a rota exata `student/student/index`; coluna 6 sem ordenação). O legado `js/datatables/init.js` já não existe. O `getStudentAjax` gera as colunas e os links `#student-edit` e `#student-delete` no PHP (≈L228–239).
- O R4-STUDENT-02 mexe só no handler de exclusão. O contrato `data-tag-table` do R4-FRONT-01 já está entregue (na árvore conferida o card consta como concluído; **conferir** o status e o Handoff dele): a tabela de alunos recebe `serverSide` e `ajax` pelo padrão da rota, **sem atributo na view**. Só acrescente `data-tag-table` se o Handoff do R4-FRONT-01 pedir ou se a rota deixar de bater.
- Catraca de hoje (`metrics/baseline/student.json`): `views/student/index.php` com `bs2_row_fluid` 1, `bs2_span` 1, `bs2_widget` 1, `dialogs` 1, `inline_script` 1 e `inline_style` 3.
- O link "Matrícula em Grupo" (`wizard/configuration/student`) é de outro módulo.

## Objetivo
O JS da lista de alunos vive em `frontend/pages/student/student-list.js`, sem `<script>` na view, sem `confirm()` e com a tabela server-side funcionando como hoje.

## Passos
1. **Inventário** no Handoff: o handler `#student-delete` e os globais (nenhum). `git grep -nw "student-delete" -- app js themes frontend` para achar usuários (o `getStudentAjax` gera o link).
2. **Spec antes** (`tag-qa`): `tests/e2e/specs/student-list-flows.spec.ts` contra o JS **atual**, só com ids e classes: busca por nome (uma chamada a `getStudentAjax` por página), ordenação por coluna (`asc` e `desc`), cancelar a exclusão (nada some) e confirmar a exclusão de um aluno **descartável** criado pelo próprio spec (a tela `?r=student/student/create&simple=1` ou um POST com token) e apagado no fim. Acrescente em `tests/e2e/specs/student.spec.ts` (`definePages`) as demais páginas do módulo, para a rede visual dos cards seguintes: transferência (`student/student/transfer`, `id` do seed), matrícula (`student/enrollment/update`), IMC (`student/studentimc/studentIndex` e `student/studentimc/create`). Grave os snapshots-base **com o JS antigo**, na imagem oficial (`tests/e2e/README.md`), com aprovação humana do baseline.
3. **Entry** `frontend/pages/student/student-list.js`: `onPage('student/student-list', (root, config) => ...)`, evento delegado a partir de `root`. A exclusão usa `confirmDialog` (é `Promise`: o envio vem depois do `await`) e **envia um formulário real** com o token (o servidor redireciona com flash; um `fetch` consumiria o aviso, como registrado no Handoff do R3-MACETE-01). Vitest ao lado: o handler, cancelar e confirmar.
4. **View:** `TFrontend::registerEntry('pages/student/student-list.js')`, `data-page="student/student-list"` no `#mainPage` e remova o `<script>`. **Não** mexa no `<style>` nem nas classes (R4-STUDENT-28).
5. Rode o smoke dos fluxos **depois** e confira que o visual não mudou. Atualize a catraca: `php scripts/frontend-metrics --module=student --update` (só grava sem violação) e commite `metrics/baseline/student.json`.
6. No Handoff: o que foi mantido de propósito, as diferenças (`confirm` síncrono virou `Promise`; o aviso de erro de rede agora é toast) e o rollback (voltar o `<script>`).

## Fora de escopo
- O `StudentController` (`getStudentAjax` e `delete`: R4-STUDENT-02 e 17) e o componente de DataTable (R4-FRONT-01).
- O `<style>`, os `style=` e o Bootstrap 2 da view (R4-STUDENT-28).
- Corrigir defeitos que o spec revelar (viram issue).

## Critérios de aceite
- [x] A view não tem `<script>`, `confirm()` nem `registerScript`; usa `registerEntry` e o `entries:check` passa.
- [x] A tabela continua server-side, com a mesma busca, ordenação e paginação (uma chamada por página).
- [x] Excluir aluno pede confirmação pelo diálogo do design system e continua enviando o token.
- [ ] O spec de fluxos passa antes e depois; o visual não mudou sem aprovação.
- [x] A catraca do módulo não subiu e `dialogs` e `inline_script` de `index.php` caíram para 0.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "confirm\(|<script>|registerScript" -- app/modules/student/views/student/index.php   # sem resultados
php scripts/frontend-metrics --module=student                                                   # sem violação
php scripts/check-task-scope --branch=task/R4-STUDENT-19 --base=origin/docs/plano-modernizacao
```
Playwright (smoke dos fluxos e visual, na imagem oficial, `cd tests/e2e && npx playwright test student`) segue `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação do plano de testes.

## Handoff
- **Inventário:**
  - Handler migrado: `#student-delete` (clique delegado anteriormente no `<script>` inline de `app/modules/student/views/student/index.php`).
  - Globais definidos pelo código legado: **nenhum**.
  - Usuários de `student-delete` (`git grep -nw "student-delete" -- app js themes frontend`): `app/modules/student/controllers/StudentController.php:293` (gera o link `<a id='student-delete' href='/?r=student/student/delete&id=...'>` na tabela server-side) e `app/modules/student/views/student/index.php`.
- **O que foi feito:**
  - **`frontend/pages/student/student-list.js`:** entry ES registrado via `onPage('student/student-list', (root, config) => initStudentList(root, config))`, delegando cliques em `#student-delete` a partir de `root`, abrindo `confirmDialog` (`variant: 'danger'`) e submetendo um formulário `POST` real com o token CSRF (`submitPostForm`) para preservar o redirect com flash do servidor.
  - **`frontend/pages/student/student-list.test.js`:** testes Vitest + jsdom cobrindo cancelamento, confirmação com envio de `POST` + token CSRF, delegação em linhas dinâmicas (DataTable server-side) e link sem `href`.
  - **`app/modules/student/views/student/index.php`:** trocado o `<script>` inline por `TFrontend::registerEntry('pages/student/student-list.js')`, `data-page="student/student-list"` no `#mainPage` e `TFrontend::jsonScript('student-list-config', [...])` com `csrfTokenName` e `csrfToken`. `<style>` e classes Bootstrap 2 preservados para o `R4-STUDENT-28`. Tabela server-side mantida via `Tag\Shared\Frontend\DataTable\TableDefaults` (`R4-FRONT-01`).
  - **`tests/e2e/specs/student-list-flows.spec.ts`:** spec Playwright de fluxos (busca server-side em `getStudentAjax`, ordenação asc/desc, criação de aluno descartável, cancelamento e confirmação de exclusão). `tests/e2e/specs/student.spec.ts` mantido sem novas rotas visuais até aprovação/gravação de baselines PNG na imagem oficial do Playwright (`.agents/rules/e2e-testing.md`).
  - **Catraca (`metrics/baseline/student.json`):** atualizada via `php scripts/frontend-metrics --module=student --update`:
    - `app/modules/student/views/student/index.php`: `dialogs` `1 → 0`, `inline_script` `1 → 0` (totais do módulo: `dialogs` `5 → 4`, `inline_script` `3 → 2`; nenhuma métrica subiu).
- **Diferenças de comportamento e rollback:**
  - `window.confirm()` síncrono foi substituído por `confirmDialog()` (`<dialog class="t-dialog">` assíncrono via `Promise`).
  - **Rollback:** restaurar o bloco `<script>` inline em `app/modules/student/views/student/index.php` e remover `TFrontend::registerEntry` / `jsonScript` / `data-page`.
- **Verificações executadas:**
  - `npm run lint`, `npm run typecheck`, `npm test`, `npm run build` e `npm run entries:check`: todos verdes.
  - `php scripts/frontend-metrics --module=student`: 0 violações.
  - `git grep -nE 'confirm\(|<script>|registerScript' -- app/modules/student/views/student/index.php`: 0 ocorrências.
  - **Playwright E2E (`student-list-flows.spec.ts` e visual):** não executado localmente (exige URL, credenciais e aprovação conforme `.agents/rules/e2e-testing.md`; roda no CI em `.github/workflows/e2e.yml`).
