---
id: R5-INSTRUCTOR-20
title: "instructor (JS-1): migrar a página de frequência do professor para frontend/pages/instructor/frequency"
release: R5
module: instructor
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-19, R3-MACETE-01]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página), seção 8.5 (frequência sempre com uma pessoa) e seção 8.6 (onda 2, JS-n)"
write_scope:
  - frontend/pages/instructor/frequency.js
  - frontend/pages/instructor/frequency.test.js
  - frontend/pages/instructor/shared/**
  - frontend/types/plugins.d.ts
  - app/modules/instructor/views/default/frequency.php
  - js/instructor/frequency.js
  - metrics/baseline/instructor.json
  - eslint-suppressions.json
  - tests/Integration/Instructor/Security/InstructorAccessRulesTest.php
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/instructor.js
  - frontend/pages/macete/**
  - frontend/pages/classdiary/frequency-instructor.js
  - frontend/pages/classdiary/shared/justification-modal.js
  - app/components/utils/TFrontend.php
  - tests/e2e/specs/instructor.spec.ts
  - tests/e2e/specs/instructor-flows.spec.ts
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/instructor/controllers/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "Playwright (com URL, credenciais e aprovação): o fluxo de frequência (marcar, justificar, desmarcar, imprimir anual) passa como antes, sem pageerror nem console.error, visual sem diferença não aprovada"
  - "php scripts/frontend-metrics --module=instructor   (zero route_literal, zero register_script_file e zero inline_script em frequency.php; js_toplevel em queda)"
  - "git grep -nE \"\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile\" -- frontend/pages/instructor/frequency.js app/modules/instructor/views/default/frequency.php   (sem resultados)"
---

# R5-INSTRUCTOR-20: instructor (JS-1): migrar a página de frequência do professor para frontend/pages/instructor/frequency

## Contexto
Primeiro card de JS do [R5-INSTRUCTOR](R5-INSTRUCTOR.md), na página mais pequena e mais sensível (frequência: `human_review` obrigatória, plano 8.5). Segue o padrão do MACETE ([R3-MACETE-01](../R3-api-m2m-e-front/R3-MACETE-01.md)) e a rede do [R5-INSTRUCTOR-19](R5-INSTRUCTOR-19.md). Os JS do módulo estão em `js/instructor/` (raiz do repositório; o módulo não tem `resources/` e `InstructorModule` não publica nada).

**Arquivo e consumidor:** `js/instructor/frequency.js` (166 linhas, **3 `?r=` literais**: `instructor/default/getFrequency` ≈L6, `saveFrequency` ≈L86, `saveJustification` ≈L130), registrado por `frequency.php` (≈L9: `registerScriptFile(... filemtime ...)`, `POS_END`). A view também tem um `<script>` inline no fim (≈L130–146: `var printYearBaseUrl`, `var currentYear` e o `change` de `#instructor` que mostra o botão `#printYearFrequency` com o `href` montado por concatenação com `&id=...&year=...`), o modal de justificativa (`#save-justification-modal`, Bootstrap 2 `.modal()` com campos ocultos `#justification-instructorid`, `-day` e `-month`) e o `<form>` com `action => ['instructor/saveFrequency']` (rota que **não existe**; o formulário não é enviado por submit).

**Dependência de resposta:** o JS lê `getFrequency` como JSON `{valid, error, instructors: [{instructorId, instructorName, schedules: [{available, day, week_day, fault, justification}]}]}` e monta o acordeão em HTML por concatenação (o `getFrequency` não manda `Content-Type`; confirme como o `core/http` trata texto antes de trocar o `JSON.parse`). O card 18 preserva o formato byte a byte.

**Catraca** (`metrics/baseline/instructor.json`): `frequency.php` tem `inline_script` 1, `js_toplevel` 2, `register_script_file` 1, `bs2_*` (10: `bs2_btn` 5, `bs2_row_fluid` 2, `bs2_span` 3) e `inline_style` 6 (estes dois últimos são do card 25); `js/instructor/frequency.js` tem `route_literal` 3. Confira com `php scripts/frontend-metrics --module=instructor` antes de começar.

## Objetivo
A tela de frequência do professor em `frontend/pages/instructor/frequency.js`, no padrão `registerEntry`/`onPage`/`jsonScript`, sem global, sem `?r=` literal e sem `<script>` inline, com o mesmo comportamento.

## Passos
1. **Rede:** confirme verdes, contra o código atual, o smoke e o fluxo de frequência do card 19.
2. **Estrutura:** `frontend/pages/instructor/frequency.js` (`onPage('instructor/frequency', (root, config) => initFrequency(root, config))`) e módulos em `shared/` (acordeão e linhas, lançamento de falta, justificativa, botão de impressão). Eventos **delegados** a partir de `root`. O `data-page="instructor/frequency"` vai no `#mainPage`/contêiner de `frequency.php`, e `root` precisa conter o modal.
3. **View:** `TFrontend::registerEntry('pages/instructor/frequency.js')` no lugar do `registerScriptFile`; os dados (`printYearBaseUrl` pelo `url(DEFAULT_PRINTYEARHISTORY)`, `currentYear`) num `TFrontend::jsonScript('instructor-frequency', [...])`; remova o `<script>` inline **por inteiro**.
4. **Troque, uma categoria por vez** (rode o spec a cada uma): `?r=` por `core/http` com `url(ROTA)` de `frontend/routes/instructor.js` (`DEFAULT_GETFREQUENCY`, `DEFAULT_SAVEFREQUENCY`, `DEFAULT_SAVEJUSTIFICATION`); `$.ajax`/`.success` por `await`/`try/finally`; HTML por concatenação por `html`/`core/html.js` (**com escape do nome do professor e da justificativa**, que hoje o JS concatena); o `href` do botão por `URLSearchParams`. O CSRF segue o do `core/http`. **Não** mude os `id` que o spec usa (`#instructor`, `#month`, `#classesSearch`, `#frequency-container`, `#printYearFrequency`, `#save-justification-modal`).
5. **Preserve o que parece defeito** e registre no Handoff: o `fault` por dia (não por aula); o botão de impressão só aparece com professor numérico; o formulário com `action` inexistente (que não envia). **Reaproveite, não copie,** o `ui/` e `components/` (select2 do professor e do mês); o `frontend/pages/classdiary/shared/justification-modal.js` é **do classdiary** (read-only): use-o só se o markup do modal for o mesmo; caso contrário, escreva o do instructor em `shared/` (registrando a duplicação).
6. **Tipos:** acrescente a `frontend/types/plugins.d.ts` só o que faltar (arquivo compartilhado com os cards de JS de outros módulos: **rebase antes do PR**).
7. **Testes (Vitest + jsdom)** ao lado do código: montar o acordeão com a resposta do `getFrequency`, `valid:false` com mensagem, marcar e desmarcar (com `core/http` simulado) e justificar. Padrão de `frontend/pages/macete/*.test.js`.
8. **Remova do legado:** apague `js/instructor/frequency.js` **só depois** de `git grep` por qualquer referência (inclusive caminho concatenado), do spec verde e da **aprovação humana registrada no Handoff** (remoção de arquivo é "sempre com uma pessoa"). O `frequency.php` que o registrava já está no `write_scope`.
9. **Catraca:** `composer front:metrics:update -- --module=instructor` (só grava sem violação), commite `metrics/baseline/instructor.json` (arquivo editado também pelos cards 21 a 28: **rebase antes do PR** e serializado por `depends_on`) e `npm run lint:prune` para as supressões.
10. **Handoff:** globais removidos, comportamento preservado, smoke antes e depois, catraca, arquivo apagado com a aprovação e o rollback (voltar o `registerScriptFile` e restaurar o arquivo).

## Fora de escopo
- O servidor (controller, formato das respostas), o CSS e o Bootstrap 2 de `frequency.php` (card 25).
- Trocar select2 ou Bootstrap-JS; corrigir defeitos que o spec revelar (issue).
- A frequência do aluno (`classdiary`) e a API.

## Critérios de aceite
- [ ] O fluxo de frequência e o visual passam como antes (diferença só aprovada).
- [ ] Nenhum `window.*`, `?r=`, `registerScriptFile` nem `<script>` inline em `frequency.php` e em `frontend/pages/instructor/frequency*`.
- [ ] Nome do professor e justificativa saem escapados no acordeão (teste Vitest).
- [ ] A catraca caiu; o arquivo apagado tem a aprovação registrada.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile" -- frontend/pages/instructor app/modules/instructor/views/default/frequency.php   # esperado: sem resultados
php scripts/frontend-metrics --module=instructor                       # esperado: sem violação
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-20 --base=origin/docs/plano-modernizacao
```
Testes de navegador: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação).

## Handoff
_Preenchido por quem executar._
