---
id: R5-GRADES-24
title: "grades (JS-2): migrar o JS do conceito e o inline do índice de estruturas para frontend/pages/grades e corrigir o functions.js inexistente"
release: R5
module: grades
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-23]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, pacote JS)"
write_scope:
  - frontend/pages/grades/concept.js
  - frontend/pages/grades/concept.test.js
  - frontend/pages/grades/structure-list.js
  - frontend/pages/grades/structure-list.test.js
  - app/modules/grades/views/concept/_form.php
  - app/modules/grades/views/structure/index.php
  - app/modules/grades/resources/_initialization.js
  - tests/Integration/Grades/Security/GradesConceptAccessRulesTest.php
  - tests/Integration/Grades/Security/GradesStructureAccessRulesTest.php
  - tests/e2e/specs/grades-concept-flows.spec.ts
  - tests/e2e/specs/grades-structure-flows.spec.ts
  - tests/e2e/specs/__snapshots__/grades-concept-*
  - tests/e2e/specs/__snapshots__/grades-structure-index*
  - tests/e2e/support/noise-allowlist.ts
  - metrics/baseline/grades.json
  - eslint-suppressions.json
  - frontend/types/plugins.d.ts
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/grades.js
  - frontend/pages/macete/**
  - app/components/utils/TFrontend.php
  - tests/e2e/specs/grades-screen-flows.spec.ts
  - tests/e2e/specs/grades-batch-close-flows.spec.ts
  - app/modules/grades/controllers/ConceptController.php
  - app/modules/grades/views/concept/index.php
  - app/modules/gradeconcept/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/grades/controllers/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "Playwright (com URL, credenciais e aprovação): os fluxos do card de E2E correspondente passam como antes, sem pageerror nem console.error, visual sem diferença não aprovada"
  - "php scripts/frontend-metrics --module=grades   (route_literal, register_script_file e inline_script nos arquivos do card zerados; js_toplevel em queda)"
  - "git grep -nE '\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile' -- frontend/pages/grades/concept.js frontend/pages/grades/structure-list.js app/modules/grades/views/concept/_form.php app/modules/grades/views/structure/index.php   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-24 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-24: grades (JS-2): migrar o JS do conceito e o inline do índice de estruturas para frontend/pages/grades e corrigir o functions.js inexistente

## Contexto
Dois JS pequenos do [R5-GRADES](R5-GRADES.md) num card só, porque nenhum justifica um card sozinho e os dois editam views que o card 23 e o SEC deixaram prontas:
- **Conceito:** `app/modules/grades/resources/_initialization.js` (34 linhas): `$(document).on('click', '#saveConcept', ...)` faz POST por `$.ajax` em `?r=grades/concept/create` (4 `?r=` literais, 3 `url`) e redireciona com `window.location.href = '?r=grades/concept'`; lê `conceptId` do `URL` no topo do arquivo (**global de topo**). `views/concept/_form.php` o registra por `$this->module->baseScriptUrl . '/_initialization.js'` e registra também `.../functions.js`, **arquivo que não existe** (404; ver o card 22).
- **Índice de estruturas:** `views/structure/index.php` (≈L106–127): `<script>` inline com o clique de `.js-open-copy-modal` que preenche `#copy-structure-id` e `#copy-structure-name` e abre o modal (`inline_script` 1 na catraca). O SEC-3 já trocou o formulário de cópia para POST com token.
O módulo `gradeconcept` tem outro `_initialization.js` de 37 linhas que **não** é registrado por nada (R6-PEQUENOS decide); não o toque.

## Objetivo
Conceito e o modal de cópia da estrutura rodam por entries de `frontend/pages/grades/`, sem `?r=`, sem global de topo e sem o registro do `functions.js` que não existe.

## Passos
1. Confirme que o spec do card 22 passa antes (conceito e índice de estruturas). Meça a catraca.
2. **`concept.js`:** `onPage('grades/concept')`; `data-page` no formulário; rotas `CONCEPT_CREATE`, `CONCEPT_UPDATE` e `CONCEPT_INDEX` pelo `core/http` (token de CSRF no header); o redirecionamento pela rota gerada (`url()`), mantendo o destino. Mesmos corpo (`name`, `acronym`, `conceptId` no update) e comportamento (nada de mensagem nova; o erro de validação do servidor continua sem tratamento: registre no Handoff).
3. **`structure-list.js`:** `onPage('grades/structure-list')` com o clique do modal (`data-id`, `data-name`), sem `<script>` inline.
4. **Views:** troque os `registerScriptFile` por `TFrontend::registerEntry`, tire a linha do `functions.js` inexistente, ponha `data-page`. Os testes de segurança que leem as views acompanham (estão no `write_scope`).
5. **Apagar `app/modules/grades/resources/_initialization.js`: passo explícito com aprovação humana.** Registre quem aprovou. `GradesModule` continua publicando `resources/` (ainda há `legacy/grades`; o card 26 trata do fim).
6. **Ruído conhecido:** remova do `noise-allowlist` o 404 de `functions.js` que o card 22 marcou.
7. **Catraca:** `php scripts/frontend-metrics --module=grades` antes e depois; `composer front:metrics:update -- --module=grades` só sem violação; `npx eslint --prune-suppressions` para as supressões dos arquivos apagados. **Rebase antes do PR:** `metrics/baseline/grades.json`, `eslint-suppressions.json` e `frontend/types/plugins.d.ts` são compartilhados com os outros cards de JS de `grades`.
8. **Handoff:** os globais que o arquivo definia e quem os usava (tabela), a catraca por arquivo (antes → depois), as diferenças de comportamento, o que ficou de propósito e o rollback (reverter o commit; os arquivos apagados voltam do histórico).

## Fora de escopo
- Mudar o comportamento do CRUD de conceito.
- Remover o módulo `gradeconcept` (R6-PEQUENOS).
- O CSS e o Bootstrap 2 das views (card 28).

## Critérios de aceite
- [ ] Os dois entries existem; o `_initialization.js` do módulo foi apagado com aprovação registrada.
- [ ] Zero `?r=` e zero global de topo nos dois arquivos; nenhuma requisição 404 na tela de conceito.
- [ ] Criar, editar e excluir conceito e copiar estrutura (modal) funcionam como antes, com o fluxo do card 22 verde.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run entries:check
php scripts/frontend-metrics --module=grades
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile" -- frontend/pages/grades/concept.js frontend/pages/grades/structure-list.js app/modules/grades/views/concept/_form.php app/modules/grades/views/structure/index.php      # esperado: sem resultados
cd tests/e2e && npx playwright test grades          # esperado: verde (com URL, credenciais e aprovação)
```
O `entries:check` confere que cada `TFrontend::registerEntry('pages/grades/<página>.js')` aponta para um entry que existe. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
