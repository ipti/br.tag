---
id: R5-GRADES-26
title: "grades (JS-4): migrar a página Notas (legacy/grades e js/enrollment/grades, duas cópias divergentes) para um entry de frontend/pages/grades"
release: R5
module: grades
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-25, R5-GRADES-20, R5-GRADES-21, R5-GRADES-15, R5-GRADES-17]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, pacote JS)"
write_scope:
  - frontend/pages/grades/grades.js
  - frontend/pages/grades/grades.test.js
  - frontend/pages/grades/shared/**
  - app/modules/grades/views/default/grades.php
  - app/modules/grades/views/entry/grades.php
  - app/modules/grades/resources/legacy/grades/_initialization.js
  - app/modules/grades/resources/legacy/grades/functions.js
  - js/enrollment/grades/_initialization.js
  - js/enrollment/grades/functions.js
  - app/modules/grades/GradesModule.php
  - tests/Integration/Grades/Security/GradesAccessRulesTest.php
  - tests/Integration/Grades/Security/GradesEntryAccessRulesTest.php
  - tests/e2e/specs/grades.spec.ts
  - tests/e2e/specs/grades-screen-flows.spec.ts
  - tests/e2e/specs/__snapshots__/grades-screen-*
  - tests/e2e/specs/__snapshots__/grades-entry*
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
  - tests/e2e/specs/grades-structure-flows.spec.ts
  - tests/e2e/specs/grades-concept-flows.spec.ts
  - tests/e2e/specs/grades-batch-close-flows.spec.ts
  - app/modules/grades/controllers/DefaultController.php
  - app/modules/grades/controllers/EntryController.php
  - tests/_data/frontend-metrics/js/enrollment/grades/functions.js
  - frontend/pages/grades/grades-release.js
  - frontend/pages/grades/report-card.js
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
  - "git grep -nE '\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile' -- frontend/pages/grades app/modules/grades/views/default/grades.php app/modules/grades/views/entry/grades.php app/modules/grades/GradesModule.php   (sem resultados)"
  - "find app/modules/grades/resources -type f   (vazio, ou só o que a aprovação humana manteve)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-26 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-26: grades (JS-4): migrar a página Notas (legacy/grades e js/enrollment/grades, duas cópias divergentes) para um entry de frontend/pages/grades

## Contexto
Último card de JS do [R5-GRADES](R5-GRADES.md): a tela **Notas** (`grades/default/grades`, a que o menu abre). O R4-GRADES-01 migrou as outras duas telas (`gradesRelease` e `reportCard`) e **deixou esta**, com duas implementações que **divergiram**:
- **`app/modules/grades/resources/legacy/grades/`** (view `default/grades.php`): `functions.js` (451 linhas: `getDisciplines`, `getUnities`, `getGrades`, montagem da tabela por unidade com recuperação parcial) e `_initialization.js` (237: eventos, `getClassroomStages`, `saveGrades`, `calculateFinalMedia`). `?r=` literais: 3 + 4 (+ `/?r=` em `getClassroomStages`).
- **`js/enrollment/grades/`** (view `entry/grades.php`: **a rota `entry` foi removida no card 20 (decisão A, 2026-12-15)**; se ainda existir no começo deste card, o card 20 não terminou: pare): `_initialization.js` (257: `getDisciplines`, `getGrades`, `saveGrades` de `entry`) e `functions.js` (23). `?r=` literais: 4. É **outra tela** (tabela plana por modalidade, sem unidade nem recuperação), não uma cópia.
As duas views definem `var getGradesUrl` por `registerScript('variables', ...)` e registram `css/grades.css` (CSS: card 27). A catraca dessa fatia: `route_literal` 11, `js_toplevel` 13, `register_script_file` 6 (3 em `default/grades.php`, 3 em `entry/grades.php`), `inline_script` 2.

**Reaproveite o que o R4 construiu** em `frontend/pages/grades/shared/` (`grades-screen.js`: turma, disciplina, carregar, filtros de digitação, salvar e `showSaveError` da decisão A; `legacy-helpers.js`: `isNumeric`, `decodeHtml`, `dropUndefined`, filtros de digitação; `grade-markup.js`: `buildInputOrSelect`). **Estenda, não duplique**; se um helper mudar de assinatura, os testes dele e os dois entries existentes entram no `write_scope` (já estão em `shared/**`; os entries `grades-release.js` e `report-card.js` são `read_only` e **não** podem mudar de comportamento).

**Fim da pasta `resources/`:** `GradesModule::init` publica `app/modules/grades/resources` (`baseScriptUrl`). Depois dos cards 24 e deste, a pasta fica **vazia** e o `publish()` de um caminho inexistente falha; este card tira a publicação (e `baseScriptUrl`, se nenhuma view o usar mais; `git grep baseScriptUrl -- app/modules/grades`). O `tests/_data/frontend-metrics/js/enrollment/grades/functions.js` é **fixture do teste da catraca**, não o arquivo real: não o apague.


**Arquivos compartilhados (rebase antes do PR e serialize):** `tests/e2e/seed/**` (`fixtures.sql`, `generate-fixtures.mjs`, `ids.json`), `tests/e2e/jqmigrate/jqmigrate.spec.ts`, `eslint-suppressions.json`, `frontend/types/plugins.d.ts` e `metrics/baseline/grades.json` são editados por cards de outros módulos; faça merge da base antes do PR e não rode dois cards que os tocam ao mesmo tempo.

## Objetivo
A tela Notas roda a partir de `frontend/pages/grades/grades.js` (e, se a rota ficou, o equivalente plano), sem `?r=` escrito à mão, sem globais, sem `var getGradesUrl` e sem os arquivos legados.

## Passos
1. **Caracterize antes de escolher** (o épico manda): confirme que o card 21 passa e use o golden master de `getGrades` e `saveGrades` (cards 05, 06 e 08) para conferir o JSON que cada cópia envia e lê. Liste no Handoff, em tabela, as diferenças entre `legacy/grades` e `js/enrollment/grades` (rotas, campos, vazio contra `0`, vírgula, mensagens) e os globais com quem os usa.
2. **Entry `grades.js`** (`onPage('grades/grades')`) para a tela por unidade, com módulos em `shared/` reaproveitados; rotas geradas; `core/http`; HTML com `html`/`sanitize`; eventos delegados do `root`; `data-page` e `jsonScript` na view no lugar de `var getGradesUrl`.
3. **Tela plana (`entry/grades`):** se a rota ficou (card 20, opção B ou C), um segundo entry `grades-flat.js` com o mesmo cuidado; se foi removida, este passo some.
4. **Mantenha o comportamento**, inclusive o que parece defeito (nota vazia vira `0` no servidor; o `console.log(data)` do legado sai; mais nada). O corpo do POST tem de ser **idêntico** ao antigo (o spec confere); `dropUndefined` quando preciso.
5. **Views, `GradesModule` e testes de texto:** os `registerScriptFile`, o `registerScript('variables')` e o `registerCssFile` (este fica para o card 27) saem das views; `GradesModule` deixa de publicar `resources/`; o `GradesAccessRulesTest` e o `GradesEntryAccessRulesTest`, que leem o texto das views e do controller, acompanham.
6. **Apagar os quatro JS legados: passo explícito com aprovação humana** (`legacy/grades/functions.js`, `legacy/grades/_initialization.js`, `js/enrollment/grades/_initialization.js`, `js/enrollment/grades/functions.js`), só depois de `git grep` de cada nome em `app themes js frontend tests` não achar mais nada fora do fixture. Registre quem aprovou e quando.
7. **Catraca:** `php scripts/frontend-metrics --module=grades` antes e depois; `composer front:metrics:update -- --module=grades` só sem violação; `npx eslint --prune-suppressions` para as supressões dos arquivos apagados. **Rebase antes do PR:** `metrics/baseline/grades.json`, `eslint-suppressions.json` e `frontend/types/plugins.d.ts` são compartilhados com os outros cards de JS de `grades`.
8. **Handoff:** os globais que o arquivo definia e quem os usava (tabela), a catraca por arquivo (antes → depois), as diferenças de comportamento, o que ficou de propósito e o rollback (reverter o commit; os arquivos apagados voltam do histórico).

## Fora de escopo
- Mudar regra de nota, o JSON das actions ou a ordem dos cálculos.
- `grades-release.js` e `report-card.js` (R4), exceto o que o `shared/` exigir sem mudar comportamento.
- CSS (card 27) e Bootstrap 2 das views.

## Critérios de aceite
- [ ] `frontend/pages/grades/grades.js` existe e os quatro JS legados foram apagados com aprovação registrada.
- [ ] `php scripts/frontend-metrics --module=grades`: `route_literal` 0, `register_script_file` 0 e `inline_script` 0 em `default/grades.php`, `entry/grades.php` e `batchclose.php`; `js_toplevel` 0 no módulo.
- [ ] `GradesModule` não publica pasta inexistente e nenhuma view usa `baseScriptUrl` de `resources/`.
- [ ] Os fluxos do card 21 passam, o corpo dos POST é idêntico e o visual não mudou.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run entries:check
php scripts/frontend-metrics --module=grades
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile" -- frontend/pages/grades app/modules/grades/views app/modules/grades/GradesModule.php      # esperado: sem resultados
cd tests/e2e && npx playwright test grades          # esperado: verde (com URL, credenciais e aprovação)
```
O `entries:check` confere que cada `TFrontend::registerEntry('pages/grades/<página>.js')` aponta para um entry que existe. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

A catraca do módulo deve chegar a `route_literal` 0 e `js_toplevel` 0 depois deste card (os outros cards de JS já zeraram suas partes).

## Handoff
_Preenchido por quem executar._
