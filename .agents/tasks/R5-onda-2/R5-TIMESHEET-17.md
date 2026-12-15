---
id: R5-TIMESHEET-17
title: "timesheet (JS-2): migrar a tela do professor substituto (substituteInstructors.js) e apagar o JS morto do módulo"
release: R5
module: timesheet
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-TIMESHEET-16]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, JS-n)"
write_scope:
  - frontend/pages/timesheet/substitute-instructor.js
  - frontend/pages/timesheet/substitute-instructor.test.js
  - frontend/pages/timesheet/shared/**
  - frontend/types/plugins.d.ts
  - app/modules/timesheet/views/timesheet/substituteInstructor.php
  - app/modules/timesheet/resources/common/js/substituteInstructors.js
  - app/modules/timesheet/resources/common/js/instructors.js
  - app/modules/timesheet/resources/common/js/index.js
  - metrics/baseline/timesheet.json
  - eslint-suppressions.json
  - tests/Integration/Timesheet/Security/TimesheetAccessRulesTest.php
  - tests/e2e/specs/timesheet.spec.ts
  - tests/e2e/specs/timesheet-flows.spec.ts
  - tests/e2e/specs/__snapshots__/timesheet-*
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/timesheet.js
  - frontend/pages/macete/**
  - frontend/pages/classroom/**
  - app/components/utils/TFrontend.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/timesheet/controllers/**
  - app/src/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "Playwright (com URL, credenciais e aprovação): fluxo do substituto passa como antes, sem pageerror nem console.error, visual sem diferença não aprovada"
  - "php scripts/frontend-metrics --module=timesheet   (zero route_literal, zero js_toplevel e zero register_script_file nas views do módulo)"
  - "git grep -nE \"\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile\" -- frontend/pages/timesheet app/modules/timesheet/views   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-TIMESHEET-17 --base=origin/docs/plano-modernizacao"
---

# R5-TIMESHEET-17: timesheet (JS-2): migrar a tela do professor substituto (substituteInstructors.js) e apagar o JS morto do módulo

## Contexto
Segundo e último card de JS do [R5-TIMESHEET](R5-TIMESHEET.md): a tela do **professor substituto** (`substituteInstructor.php`, 129 linhas, com `substituteInstructors.js`, 315 linhas) e a limpeza dos arquivos mortos do módulo. Depende do [R5-TIMESHEET-16](R5-TIMESHEET-16.md) (mesmos `eslint-suppressions.json`, baseline e `frontend/pages/timesheet/shared/`).

**O arquivo:** `substituteInstructors.js` declara as globais `data` e `disciplines` (≈L1–2) e liga eventos de `#classrooms`, `#month`, `#instructor` e `#disciplines`; `loadFrequency` (≈L28, POST `?r=timesheet/timesheet/getFrequency`), `loadDisciplinesFromClassroom` (≈L177, `?r=.../getDisciplines`), `loadInstructorsByClassroom` (≈L227, `?r=.../getInstructors`) e o envio do dia (≈L269 e ≈L274, `?r=.../addSubstituteInstructorDay` e `.../deleteSubstituteInstructorDay`). **Cinco `?r=` literais** e cinco `js_toplevel` na catraca. As três consultas devolvem **HTML de `<option>` escapado em JSON** (escape duplo congelado nos cards 09 e 14): o JS usa `.html()` e a tela depende do formato; **não mude o servidor**, adapte o cliente (`core/html`) mantendo o resultado visual.

**View:** `substituteInstructor.php` registra o script (≈L11) e tem 3 `style=` (≈L72, L109 e L116): os `style=` são do CSS-2 (card 19).

**Arquivos mortos do módulo (confirmar por `git grep` antes):** `resources/common/js/instructors.js` (143 linhas, **não é registrado por nenhuma view**; era do cadastro de professores e disciplinas por turma, cujas actions saíram: usa `getInstructorsDisciplinesURL`, `loadUnavailability`) e `resources/common/js/index.js` (**vazio**, 0 bytes). Entram nas entradas de `eslint-suppressions.json` e na catraca (`instructors.js`: `jquery_legacy` 4). **Apagar exige aprovação humana explícita** (passo 6).

## Objetivo
O JS da tela do substituto em `frontend/pages/timesheet/`, sem `?r=` nem global, e os JS mortos do módulo apagados, com aprovação.

## Passos
1. **Rede:** o fluxo do substituto do card 15 verde contra o código atual; meça a catraca.
2. **Estrutura:** `frontend/pages/timesheet/substitute-instructor.js` (`onPage('timesheet/substitute-instructor', ...)`), reaproveitando `shared/` do card 16 só se houver código comum de verdade (formatação de data e carga); senão, `shared/substitute/*`. Eventos delegados a partir de `root`; o estado (`data`, `disciplines`) deixa de ser global.
3. **View:** `TFrontend::registerEntry('pages/timesheet/substitute-instructor.js')` no lugar do `registerScriptFile`; `data-page` no contêiner; rotas por `url(ROTA)` de `frontend/routes/timesheet.js` (`TIMESHEET_GETFREQUENCY`, `..._GETDISCIPLINES`, `..._GETINSTRUCTORS`, `..._ADDSUBSTITUTEINSTRUCTORDAY`, `..._DELETESUBSTITUTEINSTRUCTORDAY`).
4. **Troque por categoria** (spec a cada uma): `$.ajax` com `.success` por `core/http`; `JSON.parse` por guarda; a injeção das `<option>` em HTML por montagem que produza o **mesmo DOM** (decodifique o escape duplo como a tela faz hoje); `disabled` e `loading` com `try/finally`.
5. **Testes (Vitest + jsdom):** carregar turma, professor e mês e montar a tabela; marcar e desmarcar um dia (com `core/http` simulado); alternância menor e maior (campo de disciplina).
6. **Apague o legado** (aprovação humana explícita, no PR): `substituteInstructors.js`, `instructors.js` e `index.js` (vazio). Antes, `git grep` por `instructors.js`, `getScript`, `getInstructorsDisciplinesURL`, `loadUnavailability` e pelo nome dos arquivos, e o spec verde.
7. **Catraca:** `composer front:metrics:update -- --module=timesheet`; commite `metrics/baseline/timesheet.json`; limpe só as entradas dos arquivos apagados em `eslint-suppressions.json` (**compartilhado: rebase antes do PR**; idem `plugins.d.ts`).
8. **Handoff:** arquivos apagados e a aprovação, globais, defeitos preservados, smoke antes e depois, catraca e rollback.

## Fora de escopo
- Mudar as respostas do servidor (inclusive o escape duplo) ou a tela `instructors` (action sem view: pergunta 4 do épico).
- CSS, `style=` e Bootstrap 2 das views (cards 18 e 19).
- O quadro (card 16).

## Critérios de aceite
- [ ] O fluxo do substituto (turma, professor, mês, dia marcado e desmarcado) e o visual passam como antes.
- [ ] Nenhum `?r=`, `window.*` ou `registerScriptFile` em `frontend/pages/timesheet` nem nas views do módulo.
- [ ] `substituteInstructors.js`, `instructors.js` e `index.js` foram apagados, com aprovação humana registrada, sem referência restante.
- [ ] `route_literal` do módulo 5 para 0 e `register_script_file` das views em 0.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile" -- frontend/pages/timesheet app/modules/timesheet/views   # esperado: sem resultados
git ls-files app/modules/timesheet/resources/common/js    # esperado: sem arquivos
php scripts/frontend-metrics --module=timesheet           # esperado: sem violação
```
Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
_Preenchido por quem executar._
