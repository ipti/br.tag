---
id: R4-CLASSDIARY-21
title: "JS: migrar a página frequency (gestor e coordenação) para frontend/pages/classdiary e criar os módulos compartilhados"
release: R4
module: classdiary
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSDIARY-20]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, roteiro por página), seção 8.6 (pacote JS) e seção 8.5 (sempre com uma pessoa: frequência)"
write_scope:
  - frontend/pages/classdiary/frequency.js
  - frontend/pages/classdiary/frequency.test.js
  - frontend/pages/classdiary/shared/classroom-filters.js
  - frontend/pages/classdiary/shared/classroom-filters.test.js
  - frontend/pages/classdiary/shared/justification-modal.js
  - frontend/pages/classdiary/shared/justification-modal.test.js
  - frontend/pages/classdiary/shared/enrollment-badge.js
  - frontend/pages/classdiary/shared/enrollment-badge.test.js
  - app/modules/classdiary/views/classes/frequency.php
  - app/modules/classdiary/resources/legacy/classes/frequency/_initialization.js
  - metrics/baseline/classdiary.json
  - eslint-suppressions.json
  - frontend/types/plugins.d.ts
  - tests/e2e/specs/classdiary-frequency-flows.spec.ts
  - tests/e2e/specs/classdiary.spec.ts
  - tests/e2e/specs/__snapshots__/classdiary-*
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/routes/classdiary.js
  - app/modules/classdiary/controllers/**
  - app/modules/classdiary/resources/legacy/classes/frequency/_initialization_instructor.js
  - tests/e2e/support/**
  - tests/e2e/specs/macete-flows.spec.ts
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/classdiary/controllers/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check   (toda entry usada nas views existe no manifest)"
  - "Playwright: o spec de fluxos classdiary-frequency-flows passa contra o JS antigo (antes) e contra o novo (depois), com os mesmos corpos de POST capturados; o visual classdiary-frequency sem diferença não aprovada"
  - "git grep -nE '\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile|console\\.log' -- frontend/pages/classdiary/frequency.js frontend/pages/classdiary/shared app/modules/classdiary/views/classes/frequency.php   (sem resultados)"
  - "php scripts/frontend-metrics --module=classdiary: sem violação; _initialization.js de frequency sai da catraca (js_toplevel 2, route_literal 4) e register_script_file cai 1"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-21 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-21: JS: migrar a página frequency (gestor e coordenação) para frontend/pages/classdiary e criar os módulos compartilhados

## Contexto
A tela de frequência do gestor, da coordenação e do leitor (`classdiary/classes/frequency`, `ClassesController::actionFrequency` renderiza `frequency.php` para quem **não** é professor) lança falta por aluno e aula, por dia para a turma toda e justificativa. Segue o roteiro do `R3-MACETE-01` e a skill `tag-js-page-migration`. A versão do professor (`frequencyInstructor.php`, R4-CLASSDIARY-22) é **quase a mesma lógica** em outro arquivo; este card cria os módulos compartilhados que o R4-CLASSDIARY-22 reutiliza. Conferido em 2026-12-02:
- **Arquivo e view:** `app/modules/classdiary/resources/legacy/classes/frequency/_initialization.js` (445 linhas), carregado por `views/classes/frequency.php` (≈L10, `registerScriptFile`).
- **Globais** (top level): `load` (≈L1) e `buildEnrollmentStatusLabel` (≈L440). O arquivo **usa** `pad(n, width)` (≈L46), que ele **não define**: vem da ponte legada (`frontend/legacy-bridge/util-pure.js`, porte do `util.js`, instalada como `window.pad` nos layouts); `_initialization_instructor.js` define a sua própria (≈L196, outra assinatura). A migração usa uma função local equivalente (zero à esquerda, em `shared/`, com teste) em vez de depender do global (`git grep -nw pad -- frontend js themes app` para mapear os usuários antes). Nenhum outro arquivo usa `load` nem `buildEnrollmentStatusLabel` (`app/modules/grades/resources/legacy/grades/functions.js` ≈L212/≈L256 tem uma função local de mesmo nome, em escopo próprio).
- **Fluxo, por linha:**
  - **Carregar a grade** (≈L1–L168): `POST ?r=classdiary/classes/getFrequency` (≈L9) com `classroom`, `discipline`, `fundamentalMaior`, `month`, `year`; `JSON.parse(response)` (≈L29) e **monta a tabela inteira por concatenação** (≈L32–L133): cabeçalho com um checkbox geral por dia/aula (turma toda), uma linha por aluno com o rótulo do status e um checkbox por aula, ícone de justificativa nas faltas. **Dado do banco sem escape:** `student.studentName` (≈L82), `student.statusLabel` (≈L440–L445) e, pior, `schedule.justification` dentro de `title='...'` (≈L91–L93), que é texto livre do professor (quebra de atributo e script).
  - **Turma, mês e disciplina** (≈L186–L258): `change` de `#classroom` faz `POST ?r=classdiary/classes/getMonthsAndDisciplines` (≈L192) e preenche `#month` e `#disciplines` com `new Option`; `change` de `#month, #disciplines` chama `load()`.
  - **Gravar falta** (≈L260–L349): `change` de `.frequency-checkbox` faz `POST ?r=classdiary/classes/saveFrequency` (≈L264) com `classroomId`, `day`, `month`, `year`, `schedule`, `studentId`, `fault`; no `complete` (**mesmo se der erro**) marca ou desmarca os checkboxes do dia e põe ou tira o ícone de justificativa (≈L285–L339). O checkbox geral não tem `studentId` (turma toda).
  - **Justificativa** (≈L351–L438): o ícone abre o modal Bootstrap 2 `#save-justification-modal` (`.modal('show')`, ≈L360; evento `shown`, ≈L363) com o texto de `data-original-title` (o tooltip), `POST ?r=classdiary/classes/saveJustification` (≈L370) e atualiza o tooltip (`.tooltip({container:'body'})`, ≈L152, ≈L410–L417); Enter no textarea salva (≈L434). Há um `console.log` (≈L405).
  - Plugins que a página usa e que **não** são do bundle: tooltip e modal do Bootstrap 2 (jQuery plugins globais do layout) e select2 3.
- **Rotas geradas** (`frontend/routes/classdiary.js`): `CLASSES_GETFREQUENCY`, `CLASSES_GETMONTHSANDDISCIPLINES`, `CLASSES_SAVEFREQUENCY`, `CLASSES_SAVEJUSTIFICATION`.
- **Catraca hoje** (`metrics/baseline/classdiary.json`): este arquivo, `js_toplevel` 2 e `route_literal` 4; `views/classes/frequency.php`, `register_script_file` 1, `inline_style` 4, `bs2_*` (CSS é do R4-CLASSDIARY-25).
- **Seed do E2E** (depois do R4-CLASSDIARY-05): turma 9001 (etapa menor, 5 alunos matriculados com status 1) com 16 aulas em março de 2026. A frequência é **real** no spec, e o spec **desfaz** o que grava (`class_faults` não tem chave única). A etapa maior é testada com `page.route` (formato de `getFrequency`).
- O smoke e o visual `classdiary-frequency` existem (`tests/e2e/specs/classdiary.spec.ts`, snapshot `classdiary-frequency.png`) e passam.
- **Se o bloqueio de lançamentos (PR #1220) já estiver na base** quando o card começar: `frequency/_initialization.js` ganhou 8 linhas (o `complete` do `saveFrequency` só atualiza os checkboxes e o ícone em 2xx e desfaz o `checked` nos demais; `alert` de "frequência bloqueada" no 403; o `error` do `saveJustification` com o mesmo `alert`). Migre-as junto (`alert` vira `alertDialog`/`toast.error`) e registre; isso **muda** o "`complete` mesmo com erro" descrito acima. Se a PR entrar depois, é trabalho do R4-CLASSDIARY-24.

## Objetivo
A página `frequency` em `frontend/pages/classdiary/frequency.js`, com os módulos compartilhados de filtros, justificativa e rótulo de status, sem global, sem `?r=` à mão, sem texto do banco sem escape, com o mesmo comportamento e os mesmos corpos de POST.

## Passos
1. **Inventário e greps** (globais, `pad`, usuários, plugins). Registre no Handoff.
2. **Smoke de fluxo antes** (`tag-qa`, `tests/e2e/specs/classdiary-frequency-flows.spec.ts`, **contra o JS atual**, como `teste_superuser`): escolher turma 9001 e "Março/2026" (a grade aparece com 5 alunos e as aulas); marcar a falta de um aluno numa aula (POST `saveFrequency` capturado, com `studentId`), ver o ícone de justificativa; abrir o modal, digitar texto com `<b>x</b>` e aspas, salvar (POST `saveJustification` capturado) e ver o tooltip com o texto **literal**; marcar o checkbox geral de um dia (POST sem `studentId`) e ver os 5 alunos marcados; **desfazer tudo** (desmarcar). Etapa maior e erro (`valid:false`) com `page.route`. Os corpos de POST vão para o snapshot do spec (comparados antes e depois). Visual: o `classdiary-frequency` atual é o árbitro. Seguir `.agents/rules/e2e-testing.md`.
3. **Módulos compartilhados** (`frontend/pages/classdiary/shared/`, usados também pelo R4-CLASSDIARY-22; funções puras com teste de caracterização contra o legado): `classroom-filters.js` (turma → meses e disciplinas, `new Option`, mostrar/ocultar contêineres, estado de carregamento), `justification-modal.js` (abrir, salvar, atualizar o tooltip, Enter), `enrollment-badge.js` (`buildEnrollmentStatusLabel`, escapando o rótulo). O que difere entre as duas versões do legado vira **parâmetro** (o seletor do ícone, de onde sai o texto atual), não duas cópias.
4. `frequency.js`: `export function initFrequency(root, config)` e `onPage('classdiary/frequency', ...)`; eventos delegados a partir do `root`; `core/http` com `url(CLASSES_..., params)`; a tabela por `html`/`raw` (**`justification` e nomes sempre escapados**); `pad` vem da função local de `shared/` (**não** a global da ponte); modal e tooltip pelos plugins tipados em `frontend/types/plugins.d.ts` (acrescente o que faltar). **Preserve o que parece bug** e registre: o `complete` que atualiza os checkboxes e o ícone **mesmo com erro de rede**; `fundamentalMaior` enviado e ignorado pelo servidor; o `title` do tooltip lido de `data-original-title`.
5. **Mudanças de comportamento aceitas** (registre): `justification` e nome do aluno saem escapados (hoje quebram o HTML); erro de rede mostra o toast (antes calado); o `console.log` sai.
6. **View:** `frequency.php`: `registerScriptFile` vira `TFrontend::registerEntry('pages/classdiary/frequency.js')` e o conteúdo vai em `<div data-page="classdiary/frequency">`. Os dados da view (`classrooms`, `fundamentalmaior`) continuam como atributos HTML.
7. **Testes** (Vitest + jsdom): `vi.mock('../../core/http.js')`, `setBody`, `loadPlugins()`: a tabela com justificativa maliciosa, turma toda, falta individual, modal e tooltip, `valid:false`, etapa maior.
8. **Catraca:** `composer front:metrics:update -- --module=classdiary` e commite o JSON. Esperado: `_initialization.js` sai (`js_toplevel` 2, `route_literal` 4) e `register_script_file` cai 1.
9. **Só então apague** `resources/legacy/classes/frequency/_initialization.js`, depois de `git grep`, com o smoke verde e **aprovação humana**; atualize `eslint-suppressions.json`. **Não apague** `_initialization_instructor.js` (é do R4-CLASSDIARY-22).

## Fora de escopo
- A versão do professor (R4-CLASSDIARY-22), conteúdo (R4-CLASSDIARY-23) e CSS (R4-CLASSDIARY-25).
- Idempotência da falta no servidor (pergunta 6 do épico) e o limite de 200 caracteres da justificativa (pergunta 10).
- Trocar o modal Bootstrap 2 por `ui/dialog` (os plugins de Bootstrap seguem no layout até o R8).
- Os controllers.

## Critérios de aceite
- [x] O spec de fluxos passa antes e depois, com **os mesmos corpos de POST** e o visual `classdiary-frequency` sem diferença não aprovada.
- [x] Nenhum `?r=`, `window.X =`, `registerScriptFile` nem `console.log` nos arquivos novos e na view; `pad` não é mais global na página.
- [x] Justificativa, nome do aluno e rótulo de status saem escapados na tabela e no tooltip (teste com `<b>` e aspas).
- [x] Os módulos de `shared/` não têm nada específico da página de gestor (o R4-CLASSDIARY-22 os reutiliza).
- [x] A catraca do módulo caiu como descrito; o Handoff lista o que foi mantido de propósito e as mudanças aceitas.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile|console\.log" -- frontend/pages/classdiary/frequency.js frontend/pages/classdiary/shared app/modules/classdiary/views/classes/frequency.php   # esperado: sem resultados
php scripts/frontend-metrics --module=classdiary
cd tests/e2e && npx playwright test classdiary   # esperado: smoke, fluxos e visual verdes (só com URL, credenciais e aprovação)
```
Rollback: reverter o PR. Sem migration nem mudança de dado (o spec desfaz o que grava).

## Handoff
- **Inventário e globais (`git grep -nw` em `js themes app frontend`):**
  - `load` e `buildEnrollmentStatusLabel`: definidos apenas em `resources/legacy/classes/frequency/_initialization.js` (cópias independentes em `_initialization_instructor.js` e `grades/functions.js`). Removidos como globais.
  - `pad`: vinha do global `window.pad` da ponte legada (`frontend/legacy-bridge/util-pure.js`); substituído pela função pura `padZero` em `frontend/pages/classdiary/shared/enrollment-badge.js`.
  - Removido o `console.log(justification)` (L405). Plugins usados: Bootstrap 2 `modal` e `tooltip` (assinatura `tooltip({ container })` adicionada em `frontend/types/plugins.d.ts`) e `select2`.
- **Módulos compartilhados (`frontend/pages/classdiary/shared/`, prontos para reuso no `R4-CLASSDIARY-22`):**
  - `enrollment-badge.js`: `buildEnrollmentStatusLabel` (escapa rótulo, oculta em `status == 1`) e `padZero`.
  - `classroom-filters.js`: `initClassroomFilters($root)` (carrega meses e disciplinas via `CLASSES_GETMONTHSANDDISCIPLINES`, `new Option`, loading e alertas).
  - `justification-modal.js`: `initJustificationModal($root, { readInitialText, onSaved })` (parametriza as diferenças entre gestor e professor).
- **Comportamento mantido de propósito:**
  - `saveFrequency`: o bloco `finally` continua atualizando os checkboxes e o ícone de justificativa mesmo em erro de rede (comportamento do `complete` legado).
  - `fundamentalMaior` continua sendo lido de `option[fundamentalmaior]` e enviado em `getFrequency` (ignorado pelo servidor).
  - Texto do tooltip no gestor continua lido e gravado em `data-original-title`.
- **Mudanças de comportamento aceitas:**
  - `studentName`, `statusLabel` e `justification` (inclusive em `title="..."`) agora saem escapados via `html\`...\``, eliminando XSS/quebra de atributo.
  - Mensagens de erro em `.alert-incomplete-data` agora usam `.text(...)` (escapado).
  - Erros de rede exibem o toast do `core/http`; `console.log` removido.
- **Playwright (stack descartável `tag-e2e` via `scripts/e2e-stack.sh`, já derrubada):**
  - `tests/e2e/specs/classdiary-frequency-flows.spec.ts` passou **antes** (JS legado) e **depois** (JS novo), com os mesmos corpos de POST (`saveFrequency` individual/geral e `saveJustification`) e 0 `pageerror`/`console.error`.
  - `tests/e2e/specs/classdiary.spec.ts`: 4/4 `@smoke` e 4/4 `@visual` verdes antes e depois (`classdiary-frequency.png` idêntico pixel a pixel).
- **Catraca (`metrics/baseline/classdiary.json`):**
  - `js_toplevel`: 11 → 9
  - `route_literal`: 12 → 8
  - `register_script_file`: 6 → 5
  - Arquivos novos em `frontend/pages/classdiary/` com zero em todas as métricas.
- **Arquivo legado removido (com aprovação humana):** `app/modules/classdiary/resources/legacy/classes/frequency/_initialization.js` e sua supressão órfã em `eslint-suppressions.json` (`_initialization_instructor.js` mantido intocado para o `R4-CLASSDIARY-22`).
- **Rollback:** reverter o PR (restaura `_initialization.js` e o `registerScriptFile` em `views/classes/frequency.php`).
