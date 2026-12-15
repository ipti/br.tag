---
id: R5-GRADES-23
title: "grades (JS-1): migrar o formulário da estrutura de notas (js/admin/grades-structure.js, 1152 linhas) para frontend/pages/grades/structure"
release: R5
module: grades
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-GRADES-22, R5-GRADES-19]
size: G
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, pacote JS)"
write_scope:
  - frontend/pages/grades/structure.js
  - frontend/pages/grades/structure/**
  - app/modules/grades/views/structure/gradesStructure.php
  - js/admin/grades-structure.js
  - tests/Integration/Grades/Security/GradesStructureAccessRulesTest.php
  - tests/e2e/specs/grades-structure-flows.spec.ts
  - tests/e2e/specs/__snapshots__/grades-structure-*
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
  - tests/e2e/specs/grades-concept-flows.spec.ts
  - tests/e2e/specs/grades-batch-close-flows.spec.ts
  - app/modules/grades/controllers/StructureController.php
  - app/modules/grades/views/structure/index.php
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
  - "git grep -nE '\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile' -- frontend/pages/grades/structure.js frontend/pages/grades/structure app/modules/grades/views/structure/gradesStructure.php   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-GRADES-23 --base=origin/docs/plano-modernizacao"
---

# R5-GRADES-23: grades (JS-1): migrar o formulário da estrutura de notas (js/admin/grades-structure.js, 1152 linhas) para frontend/pages/grades/structure

## Contexto
Primeiro card de JS do [R5-GRADES](R5-GRADES.md) e o maior: a tela de criar e editar **estrutura de notas**. A view `app/modules/grades/views/structure/gradesStructure.php` (209 linhas) registra `js/admin/grades-structure.js` (L6, `POS_END`), **1152 linhas, na raiz `js/`, fora do que a catraca de `grades` mede** (o baseline só lista `gradesStructure.php`: `register_script_file` 1, `inline_style` 9, `bs2_btn` 4). Depende do contrato final de `getunities` e `saveunities` (cards 18 e 19), por isso vem depois deles, e da rede de segurança do card 22.

**Mapa do arquivo** (por leitura; confirme linhas antes de editar, o inventário pode estar defasado):
- ≈L1–47: `$(function(){ loadStructure(); })`, `escapeHtml`, `hasUnitiesSaved`.
- ≈L49–480: ~25 handlers delegados em `$(document).on(...)`: nome da unidade, nova unidade (≈L54), tipo e fórmula (`js-type-select`, `js-formula-select`), pesos (`.weight`), modalidade nova e removida, salvar (`.save`, `.save-and-reply`, `js-save-and-reply-button`), recuperação final e parcial (`js-has-final-recovery`, `js-new-partial-recovery`), `initRuleType`.
- ≈L487–802: `saveUnities` (POST `?r=grades/structure/saveunities`, ≈L551), `checkValidInputs`, `partialRecoveryValid`, `hasDuplicateUnities`, `getInputWeight` (a **validação** e a montagem do corpo).
- ≈L803–995: `loadStructure` (POST `?r=grades/structure/getunities`, ≈L809): monta unidades, modalidades, recuperações e pesos na tela.
- ≈L996–1152: médias, `addAccordion`, `getUnityOptions`, recuperação parcial (`deletePartialRecovery`).
`?r=` literais: **2**. Funções globais soltas: pelo menos 14 (`escapeHtml`, `hasUnitiesSaved`, `createInputWeight`, `orderModalities`, `initRuleType`, `hasDuplicateUnities`, `saveUnities`, `getInputWeight`, `checkValidInputs`, `partialRecoveryValid`, `loadStructure`, `addAccordion`, `getUnityOptions`, `deletePartialRecovery`): confira com `git grep` quem mais as usa (a expectativa é ninguém além deste arquivo e das próprias views). O `escapeHtml` já existe porque o HTML da tela é montado por string; mantenha o escape.

A view também carrega Bootstrap 2 e `style=` (CSS: card 28; **não** mexa no CSS aqui além do necessário para os hooks do JS).

## Objetivo
A tela de estrutura de notas roda a partir de um entry de `frontend/pages/grades/structure.js`, em módulos por responsabilidade, sem `?r=` escrito à mão, sem globais novos e sem `js/admin/grades-structure.js`.

## Passos
1. **Medição e mapa:** `php scripts/frontend-metrics --module=grades` (e conte a mão o que a catraca não mede em `js/admin`); liste no Handoff os handlers, as funções e os globais com as linhas, e o `git grep` de quem mais os usa.
2. **Rede:** confirme que `grades-structure-flows.spec.ts` (card 22) passa **antes** de mexer (visual e fluxos).
3. **Entry:** `frontend/pages/grades/structure.js` com `onPage('grades/structure')` (modelo: `frontend/pages/grades/grades-release.js` e `frontend/pages/macete/`); `data-page` no `div.main` da view; rotas do `frontend/routes/grades.js` (`STRUCTURE_GETUNITIES`, `STRUCTURE_SAVEUNITIES`), chamadas por `core/http` (o token de CSRF vai no header); o `?id=` de `URLSearchParams` continua sendo a fonte do id.
4. **Módulos por responsabilidade** (`frontend/pages/grades/structure/`): `load.js` (carregar e desenhar), `unities.js` e `modalities.js` (eventos de unidade e de modalidade), `recoveries.js` (parcial e final), `validation.js` (o que `checkValidInputs` e `partialRecoveryValid` conferem, **pura onde der**, com Vitest de cada mensagem de erro), `payload.js` (montar o corpo de `saveunities`), `markup.js` (HTML por string com `html`/`sanitize`, mantendo `escapeHtml`). Eventos delegados a partir do `root`, sem `window.*`.
5. **Mantenha o comportamento:** mesmas mensagens, mesma ordem de validação, mesmo `reply`, mesma troca de `history.pushState`. O corpo do POST tem de ser **idêntico** ao antigo (o spec confere o payload). Qualquer diferença (por exemplo, chaves `undefined` que o `$.ajax` descartava e o `fetch` não) vai para o Handoff.
6. **View:** troque o `registerScriptFile` por `TFrontend::registerEntry('pages/grades/structure.js')`, ponha `data-page` e entregue as rotas por `TFrontend::jsonScript`; **o texto de `GradesStructureAccessRulesTest` que lê a view precisa acompanhar** (está no `write_scope`).
7. **Apagar `js/admin/grades-structure.js`: passo explícito com aprovação humana.** Só depois de o `git grep -n "grades-structure" -- app themes js frontend tests` não achar mais nada (o comentário de `FinalMediaPolicy.php` não conta). Peça a aprovação, registre quem aprovou e quando no Handoff. Se houver dúvida, deixe o arquivo e registre.
8. **Catraca:** `php scripts/frontend-metrics --module=grades` antes e depois; `composer front:metrics:update -- --module=grades` só sem violação; `npx eslint --prune-suppressions` para as supressões dos arquivos apagados. **Rebase antes do PR:** `metrics/baseline/grades.json`, `eslint-suppressions.json` e `frontend/types/plugins.d.ts` são compartilhados com os outros cards de JS de `grades`.
9. **Handoff:** os globais que o arquivo definia e quem os usava (tabela), a catraca por arquivo (antes → depois), as diferenças de comportamento, o que ficou de propósito e o rollback (reverter o commit; os arquivos apagados voltam do histórico).

## Fora de escopo
- Mudar regra de nota, fórmula, validação do servidor ou o JSON de `getunities` e `saveunities`.
- O CSS e o Bootstrap 2 da view (card 28) e o inline `<script>` do índice (card 24).
- `app/modules/grades/controllers/**`.

## Critérios de aceite
- [ ] `frontend/pages/grades/structure.js` e seus módulos existem; `js/admin/grades-structure.js` foi apagado com aprovação registrada.
- [ ] Zero `?r=`, zero global novo e zero `registerScriptFile` nos arquivos do card; `eslint-suppressions.json` sem linha dos arquivos apagados.
- [ ] O corpo de `saveunities` é idêntico ao do JS antigo nos cenários do spec (criar, editar, replicar, recuperações).
- [ ] Os fluxos e o visual do card 22 passam sem diferença não aprovada; Vitest cobre a validação e a montagem do corpo.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run entries:check
php scripts/frontend-metrics --module=grades
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile" -- frontend/pages/grades/structure.js frontend/pages/grades/structure app/modules/grades/views/structure/gradesStructure.php      # esperado: sem resultados
cd tests/e2e && npx playwright test grades          # esperado: verde (com URL, credenciais e aprovação)
```
O `entries:check` confere que cada `TFrontend::registerEntry('pages/grades/<página>.js')` aponta para um entry que existe. Testes de navegador seguem `.agents/rules/e2e-testing.md`.

## Handoff
_Preenchido por quem executar._
