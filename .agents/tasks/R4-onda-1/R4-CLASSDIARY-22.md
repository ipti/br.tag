---
id: R4-CLASSDIARY-22
title: "JS: migrar a página frequency-instructor (frequência do professor) reaproveitando os módulos compartilhados"
release: R4
module: classdiary
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSDIARY-21]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, roteiro por página), seção 8.6 (pacote JS) e seção 8.5 (sempre com uma pessoa: frequência)"
write_scope:
  - frontend/pages/classdiary/frequency-instructor.js
  - frontend/pages/classdiary/frequency-instructor.test.js
  - frontend/pages/classdiary/shared/classroom-filters.js
  - frontend/pages/classdiary/shared/classroom-filters.test.js
  - frontend/pages/classdiary/shared/justification-modal.js
  - frontend/pages/classdiary/shared/justification-modal.test.js
  - frontend/pages/classdiary/shared/enrollment-badge.js
  - app/modules/classdiary/views/classes/frequencyInstructor.php
  - app/modules/classdiary/resources/legacy/classes/frequency/_initialization_instructor.js
  - metrics/baseline/classdiary.json
  - eslint-suppressions.json
  - frontend/types/plugins.d.ts
  - tests/e2e/specs/classdiary-frequency-instructor-flows.spec.ts
  - tests/e2e/specs/classdiary.spec.ts
  - tests/e2e/specs/__snapshots__/classdiary-*
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/routes/classdiary.js
  - frontend/pages/classdiary/frequency.js
  - app/modules/classdiary/controllers/**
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
  - "Playwright: o spec de fluxos classdiary-frequency-instructor-flows passa contra o JS antigo (antes) e contra o novo (depois), com os mesmos corpos de POST capturados"
  - "git grep -nE '\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile|console\\.log' -- frontend/pages/classdiary/frequency-instructor.js app/modules/classdiary/views/classes/frequencyInstructor.php   (sem resultados)"
  - "php scripts/frontend-metrics --module=classdiary: sem violação; _initialization_instructor.js sai da catraca (js_toplevel 6, route_literal 4) e register_script_file cai 1"
  - "git grep -n 'resources/legacy/classes/frequency' -- app/modules/classdiary   (sem resultados depois de apagar os dois arquivos)"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-22 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-22: JS: migrar a página frequency-instructor (frequência do professor) reaproveitando os módulos compartilhados

## Contexto
`ClassesController::actionFrequency` (`app/modules/classdiary/controllers/ClassesController.php` ≈L633–L660) renderiza `frequencyInstructor.php` para quem tem o papel de professor. A lógica é **a mesma** de `frequency` com outra apresentação: em vez de uma tabela do mês, um acordeão por dia (`generateScheduleDays`) com uma linha por aluno. O R4-CLASSDIARY-21 criou os módulos compartilhados (`classroom-filters`, `justification-modal`, `enrollment-badge`); este card os **reutiliza** e só escreve o que é específico. Conferido em 2026-12-02:
- **Arquivo e view:** `app/modules/classdiary/resources/legacy/classes/frequency/_initialization_instructor.js` (422 linhas), carregado por `views/classes/frequencyInstructor.php` (≈L10).
- **Globais** (top level, 6 na catraca): `generateCheckboxItems` (≈L1), `generateStudentLines` (≈L53), `buildEnrollmentStatusLabel` (≈L84, **cópia** da de `frequency`), `generateScheduleDays` (≈L92), `load` (≈L122) e `pad(n, width, z)` (≈L196, **sobrescreve** o `pad` da ponte nesta página, com outra assinatura). Nenhum é usado fora deste arquivo (`git grep -nw` em `js themes app frontend`; o `legacy:who-uses` do plano ainda não existe, **PLANEJADO**).
- **Diferenças em relação a `frequency`** (o que fica na página):
  - `load()` (≈L122–L194): valida `$("#classroom").val() !== "Selecione a turma"` (compara o **texto** da opção vazia), mês e disciplina; senão mostra `.alert-required-fields`; `POST ?r=classdiary/classes/getFrequency` (≈L132) **sem** `fundamentalMaior`; monta o acordeão do jQuery UI por dia, com `generateStudentLines` por concatenação. Disparado por `.js-load-frequency` (≈L277), não por `#month, #disciplines`.
  - Sem checkbox geral (não há "turma toda" nesta tela); `saveFrequency` (≈L286) manda `month` e `year` lidos de `#month`, não de atributos.
  - **Justificativa no atributo `title` do checkbox** (≈L13–L15, e L342, L398): o texto livre do professor entra em `title='...'` **sem escape** (quebra de atributo e script); o modal lê `title` do checkbox (≈L341–L343) e o salva de volta (≈L398–L401).
  - O ícone de justificativa é mostrado ou escondido por `toggleClass("hide")` no `complete` do `saveFrequency` (≈L311–L317), **inclusive quando a chamada falha**.
  - Atributos HTML sem aspas (`studentId=${student.studentId} day=${dia}`, ≈L20–L22).
- **Iguais a `frequency`** (já no `shared/` do R4-CLASSDIARY-21): `change` de `#classroom` com `getMonthsAndDisciplines` (≈L214–L275, ≈L220), o modal de justificativa com `saveJustification` (≈L332–L416, ≈L354) e o Enter no textarea (≈L418).
- **Rotas geradas**: `CLASSES_GETFREQUENCY`, `CLASSES_GETMONTHSANDDISCIPLINES`, `CLASSES_SAVEFREQUENCY`, `CLASSES_SAVEJUSTIFICATION`.
- **Catraca hoje** (`metrics/baseline/classdiary.json`): este arquivo, `js_toplevel` 6 e `route_literal` 4; `views/classes/frequencyInstructor.php`, `register_script_file` 1, `inline_style` 3, `bs2_*` (CSS é do R4-CLASSDIARY-25).
- **Seed do E2E** (depois do R4-CLASSDIARY-05): `teste_instructor` leciona na turma 9001, etapa menor; o spec cobre o fluxo **real** (grava e desfaz). Para as telas do professor no visual, o `definePages` precisa de `prepare` que entre como `teste_instructor`; se a suíte não permitir, registre a decisão e use só o spec de fluxo.
- **Se o bloqueio de lançamentos (PR #1220) já estiver na base** quando o card começar: `_initialization_instructor.js` ganhou 10 linhas (`complete(response)` só alterna o ícone em 2xx e desfaz o `checked` nos demais, com `alert` de "frequência bloqueada" no 403). Migre-as junto e registre; isso **muda** o "`toggleClass` mesmo com erro" descrito acima. Se a PR entrar depois, é trabalho do R4-CLASSDIARY-24.

## Objetivo
A página `frequency-instructor` em `frontend/pages/classdiary/frequency-instructor.js`, com o mínimo de código próprio sobre os módulos compartilhados, sem global, sem `?r=` à mão, sem justificativa sem escape, com o mesmo comportamento e os mesmos corpos de POST.

## Passos
1. **Inventário e greps** (globais, usuários, plugins) e **leitura do R4-CLASSDIARY-21** (Handoff: nomes e parâmetros dos módulos de `shared/`). Registre no Handoff.
2. **Smoke de fluxo antes** (`tag-qa`, `tests/e2e/specs/classdiary-frequency-instructor-flows.spec.ts`, **contra o JS atual**, como `teste_instructor`): turma 9001 e "Março/2026"; abrir o acordeão do dia; marcar a falta de um aluno (POST `saveFrequency` capturado, ícone aparece); salvar uma justificativa com `<b>x</b>` e aspas (POST `saveJustification` capturado, tooltip com texto **literal**); **desfazer**. Turma sem seleção (`.alert-required-fields`) e `valid:false` com `page.route`. Os corpos de POST vão para o snapshot do spec. Seguir `.agents/rules/e2e-testing.md`.
3. `frequency-instructor.js`: `initFrequencyInstructor(root, config)` e `onPage('classdiary/frequency-instructor', ...)`; reuse `classroom-filters` (com o gatilho `.js-load-frequency`), `justification-modal` (com o `title` do checkbox como fonte do texto) e `enrollment-badge`; o acordeão do dia por `html`/`raw`, com **todos os dados escapados e os atributos entre aspas**; `core/http` com `url(CLASSES_..., params)`. Se um módulo de `shared/` precisar de um parâmetro novo, **estenda-o sem mudar o comportamento da página de gestor** (o teste do R4-CLASSDIARY-21 continua verde) e registre.
4. **Preserve o que parece bug** e registre: a validação por texto `"Selecione a turma"`; o `toggleClass("hide")` do ícone no `complete`, mesmo com erro de rede; `getFrequency` sem `fundamentalMaior`; o `pad` próprio (substituído pelo helper local do `shared/`, mesmo resultado).
5. **Mudanças de comportamento aceitas** (registre): justificativa, nome e rótulo saem escapados (hoje quebram o HTML); atributos com aspas; erro de rede mostra o toast (antes calado); o `console.log` do legado não existe nesta versão.
6. **View:** `frequencyInstructor.php`: `registerScriptFile` vira `TFrontend::registerEntry('pages/classdiary/frequency-instructor.js')` e o conteúdo vai em `<div data-page="classdiary/frequency-instructor">`.
7. **Testes** (Vitest + jsdom): `vi.mock('../../core/http.js')`, `setBody`, `loadPlugins()`; acordeão com justificativa maliciosa, marcar e desmarcar, ícone, `valid:false`, `.alert-required-fields`; e os testes dos `shared/` ampliados.
8. **Catraca:** `composer front:metrics:update -- --module=classdiary` e commite o JSON. Esperado: `_initialization_instructor.js` sai (`js_toplevel` 6 e `route_literal` 4) e `register_script_file` cai 1.
9. **Só então apague** `resources/legacy/classes/frequency/_initialization_instructor.js` (e a pasta `frequency/`, que já deve estar vazia depois do R4-CLASSDIARY-21), depois de `git grep`, com o smoke verde e **aprovação humana**; atualize `eslint-suppressions.json`.

## Fora de escopo
- A versão do gestor (R4-CLASSDIARY-21), o conteúdo (R4-CLASSDIARY-23) e o CSS (R4-CLASSDIARY-25).
- Mudar o formato do acordeão, o limite de 200 caracteres da justificativa ou a idempotência da falta (perguntas 6 e 10 do épico).
- Os controllers e o `ClassdiaryModule`.

## Critérios de aceite
- [x] O spec de fluxos passa antes e depois, com **os mesmos corpos de POST** capturados.
- [x] Nenhum `?r=`, `window.X =`, `registerScriptFile` nem `console.log` nos arquivos novos e na view; `pad` não é global.
- [x] Justificativa, nome e rótulo saem escapados no acordeão, no `title` e no tooltip (teste com `<b>` e aspas), e os atributos HTML têm aspas.
- [x] A página só tem código específico dela; os módulos de `shared/` continuam passando nos testes das duas páginas.
- [x] A catraca do módulo caiu como descrito; o Handoff lista o que foi mantido de propósito e as mudanças aceitas.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile|console\.log" -- frontend/pages/classdiary/frequency-instructor.js app/modules/classdiary/views/classes/frequencyInstructor.php   # esperado: sem resultados
php scripts/frontend-metrics --module=classdiary
cd tests/e2e && npx playwright test classdiary   # esperado: smoke, fluxos e visual verdes (só com URL, credenciais e aprovação)
```
Rollback: reverter o PR. Sem migration nem mudança de dado (o spec desfaz o que grava).

## Handoff
- **Inventário e globais (`git grep -nw` em `js themes app frontend`):**
  - `generateCheckboxItems`, `generateStudentLines`, `buildEnrollmentStatusLabel`, `generateScheduleDays`, `load` e `pad`: definidos apenas em `resources/legacy/classes/frequency/_initialization_instructor.js`, sem usos externos. Removidos como globais (a função `pad` não era sequer chamada após o backend já devolver `scheduleDays.date` formatado).
  - Reaproveitamento integral dos 3 módulos `shared/` criados no `R4-CLASSDIARY-21` (`classroom-filters.js`, `justification-modal.js`, `enrollment-badge.js`) sem nenhuma alteração na página de gestor (`frequency.js`).
  - `frontend/types/plugins.d.ts`: opção `icons` de `$.fn.accordion` ampliada para aceitar `null`.
- **Comportamento mantido de propósito:**
  - Validação `classroomVal !== 'Selecione a turma'` preservada na função `load()`.
  - `getFrequency` continua enviado sem `fundamentalMaior`; `saveFrequency` continua lendo `month` e `year` de `#month`.
  - `toggleClass('hide')` do ícone de justificativa continua rodando no `finally` (ex-`complete`), inclusive em erro de rede.
  - Justificativa continua lida e gravada no atributo `title` do checkbox e do ícone.
- **Mudanças de comportamento aceitas:**
  - `studentName`, `statusLabel` e `justification` (inclusive em `title="..."`) agora saem escapados via `html\`...\`` e todos os atributos HTML têm aspas.
  - Mensagens de erro em `.alert-incomplete-data` agora usam `.text(...)` (escapado).
  - Erros de rede exibem o toast do `core/http`; estilos inline no HTML gerado pelo acordeão não são mais emitidos (zero `inline_style` no arquivo novo).
- **Playwright (stack descartável `tag-e2e` via `scripts/e2e-stack.sh`, já derrubada):**
  - `tests/e2e/specs/classdiary-frequency-instructor-flows.spec.ts` passou **antes** (JS legado) e **depois** (JS novo), com os mesmos corpos de POST (`saveFrequency` e `saveJustification`) e 0 `pageerror`/`console.error`.
  - Regressão: `classdiary-frequency-flows.spec.ts` (2/2) e `classdiary.spec.ts` (4/4 `@smoke`, 4/4 `@visual`) verdes.
- **Catraca (`metrics/baseline/classdiary.json`):**
  - `js_toplevel`: 9 → 3
  - `route_literal`: 8 → 4
  - `register_script_file`: 5 → 4
  - Arquivo novo `frontend/pages/classdiary/frequency-instructor.js` com zero em todas as métricas.
- **Arquivo legado removido (com aprovação humana):** `app/modules/classdiary/resources/legacy/classes/frequency/_initialization_instructor.js` (e a pasta vazia `resources/legacy/classes/frequency/`), além da supressão órfã em `eslint-suppressions.json`.
- **Rollback:** reverter o PR (restaura `_initialization_instructor.js` e o `registerScriptFile` em `views/classes/frequencyInstructor.php`).
