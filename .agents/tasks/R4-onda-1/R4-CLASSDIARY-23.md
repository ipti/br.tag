---
id: R4-CLASSDIARY-23
title: "JS: migrar as páginas class-contents e validate-class-contents (aulas ministradas) para frontend/pages/classdiary"
release: R4
module: classdiary
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSDIARY-22]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, roteiro por página), seção 8.6 (pacote JS) e seção 8.5 (sempre com uma pessoa: frequência e conteúdo)"
write_scope:
  - frontend/pages/classdiary/class-contents.js
  - frontend/pages/classdiary/class-contents.test.js
  - frontend/pages/classdiary/validate-class-contents.js
  - frontend/pages/classdiary/validate-class-contents.test.js
  - frontend/pages/classdiary/shared/class-contents-page.js
  - frontend/pages/classdiary/shared/class-contents-page.test.js
  - frontend/pages/classdiary/shared/course-class-select.js
  - frontend/pages/classdiary/shared/course-class-select.test.js
  - app/modules/classdiary/views/classes/classContents.php
  - app/modules/classdiary/views/classes/validateClassContents.php
  - app/modules/classdiary/resources/legacy/**
  - app/modules/classdiary/ClassdiaryModule.php
  - metrics/baseline/classdiary.json
  - eslint-suppressions.json
  - frontend/types/plugins.d.ts
  - tests/e2e/specs/classdiary-class-contents-flows.spec.ts
  - tests/e2e/specs/classdiary.spec.ts
  - tests/e2e/specs/__snapshots__/classdiary-*
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/routes/classdiary.js
  - frontend/routes/schoolreport.js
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
  - "Playwright: o spec de fluxos classdiary-class-contents-flows passa contra o JS antigo (antes) e contra o novo (depois), com os mesmos corpos de POST capturados"
  - "git grep -nE '\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile|window\\.location\\.href' -- frontend/pages/classdiary/class-contents.js frontend/pages/classdiary/validate-class-contents.js frontend/pages/classdiary/shared app/modules/classdiary/views/classes/classContents.php app/modules/classdiary/views/classes/validateClassContents.php   (sem resultados)"
  - "php scripts/frontend-metrics --module=classdiary: sem violação; os três arquivos de class-contents saem da catraca e register_script_file do módulo cai para 1 ou 0"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-23 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-23: JS: migrar as páginas class-contents e validate-class-contents (aulas ministradas) para frontend/pages/classdiary

## Contexto
As telas "Aulas Ministradas" do gestor, do professor e do leitor (`classdiary/classes/classContents`) e a de validação da coordenação (`classdiary/classes/validateClassContents`) usam **o mesmo arquivo de inicialização** e **dois arquivos de tabela quase iguais**, e distinguem as duas pelo texto da URL. Segue o roteiro do `R3-MACETE-01` e a skill `tag-js-page-migration`. Conferido em 2026-12-02:
- **Arquivos** (`app/modules/classdiary/resources/legacy/classes/class-contents/`): `_initialization.js` (299 linhas, nas **duas** views), `functions.js` (111, só em `classContents.php`, ≈L11–L12) e `validateFunctions.js` (99, só em `validateClassContents.php`, ≈L11–L12), todos por `registerScriptFile`.
- **Globais** (top level, `js_toplevel` 1 em cada): `loadClassContents` (`_initialization.js` ≈L1), `createTable` (`functions.js` ≈L1) e `createValidateTable` (`validateFunctions.js` ≈L1). Nenhum usado fora do módulo (`git grep -nw` em `js themes app frontend`; o `legacy:who-uses` do plano ainda não existe, **PLANEJADO**). `createTable` e `createValidateTable` são **duas cópias que divergiram** (como as de notas do `R4-GRADES-01`): `createValidateTable` monta um acordeão a mais por dia e os campos `readonly`/`disabled`; confirme com `diff` e registre as diferenças.
- **Modo pela URL:** `window.location.href.toLowerCase().includes("validateclasscontents")` (`_initialization.js` ≈L25) e `window.location.href.includes("validateClassContents")` (`functions.js` ≈L2 e `validateFunctions.js` ≈L2) decidem `readonly` e qual tabela montar. A migração troca isso por um **parâmetro** (`config.mode = 'edit' | 'validate'`, vindo de `TFrontend::jsonScript`).
- **Fluxo** (`_initialization.js`): `change` de `#classroom` faz `POST ?r=classdiary/classes/getMonthsAndDisciplines` (≈L76); `change` de `#month, #disciplines` chama `loadClassContents()` (≈L1–L68: `POST ?r=classdiary/classes/getClassContents`, ≈L5, `jQuery.parseJSON`, ≈L23, jQuery depreciado), que escolhe `createTable` ou `createValidateTable`; **imprimir** abre `window.open('?r=schoolreport/reports/ClassContentsReport&classroomId=..&month=..&year=..&disciplineId=..')` (≈L162–L164, rota de **outro módulo**: `REPORTS_CLASSCONTENTSREPORT` em `frontend/routes/schoolreport.js` ≈L60); **salvar** (`#save`, `#save-button-mobile`) monta `classContents` por dia (`day`, `diary`, `contents`, `students`) e faz `POST ?r=classdiary/classes/saveClassContents` (≈L189); o modal "Diário de Aula" copia o diário do dia e dos alunos entre a tabela e o modal (≈L224–L271). A tela de validação **também** tem `#save-button-mobile` (`validateClassContents.php` ≈L160) e o mesmo handler: não é só leitura no celular (pergunta 2 do épico).
- **Dado do banco sem escape** (`functions.js`; `validateFunctions.js` tem o equivalente): `this.cpname`, `this.content`, `this.edname` nas `<option>` e nos atributos `disciplinename` (≈L22) e em `formatSelection`/`formatResult` do select2 (≈L85–L96); `student.name` (≈L38) e **`this.diary` em `value='...'`** (≈L32, o diário do aluno é texto livre do professor: quebra de atributo e script); `classContent.diary` em `value="..."` (≈L59). Há `style=` e `<div class="t-badge-info ...">` dentro de strings de JS (a catraca de CSS os considera: R3-CSS-03).
- **Rotas geradas**: `CLASSES_GETMONTHSANDDISCIPLINES`, `CLASSES_GETCLASSCONTENTS`, `CLASSES_SAVECLASSCONTENTS` (`frontend/routes/classdiary.js`) e `REPORTS_CLASSCONTENTSREPORT` (`frontend/routes/schoolreport.js`).
- **Catraca hoje** (`metrics/baseline/classdiary.json`): os três arquivos somam `js_toplevel` 3 e `route_literal` 4 (só o `_initialization.js`); `views/classes/classContents.php` e `validateClassContents.php`: `register_script_file` 2 cada, `inline_style` 4 cada (inclui o `<style>` de `@media print` do fim de cada view; CSS é do R4-CLASSDIARY-25), `bs2_widget` 1 cada.
- **`ClassdiaryModule`** (`app/modules/classdiary/ClassdiaryModule.php` ≈L13) ainda publica `resources` no `assetManager` e expõe `baseScriptUrl`. Depois deste card, se `resources/` ficar sem nenhum arquivo, **remova a publicação** e o `$baseScriptUrl` (mantendo `baseUrl` e o `setImport`); se o bloqueio de lançamentos já tiver entrado e restar `resources/entry-lock-notice.js`, a publicação fica para o R4-CLASSDIARY-24.
- **Seed do E2E** (depois do R4-CLASSDIARY-05): turma 9001 (etapa menor) com 16 aulas em março de 2026 e **sem plano de curso**: a lista de aulas do plano fica vazia no real, então o conteúdo é testado com `page.route` (formato de `getClassContents`); o **diário do dia e do aluno** é gravado de verdade e **desfeito** (salvar de novo com texto vazio).
- **Se o bloqueio de lançamentos (PR #1220) já estiver na base** quando o card começar: `class-contents/_initialization.js` ganhou 3 linhas (`error` do salvar com `alert` de "aulas bloqueadas" no 403). Migre-as junto (`alert` vira `alertDialog`/`toast.error`) e registre. Se a PR entrar depois, é trabalho do R4-CLASSDIARY-24.

## Objetivo
As duas páginas em `frontend/pages/classdiary/`, com um núcleo compartilhado e a diferença entre editar e validar vinda de `config.mode`, sem global, sem `?r=` à mão, sem HTML do banco sem escape, com o mesmo comportamento e os mesmos corpos de POST.

## Passos
1. **Inventário e greps** (globais, `diff` das duas tabelas, usuários, plugins). Registre as diferenças entre `createTable` e `createValidateTable` no Handoff.
2. **Smoke de fluxo antes** (`tag-qa`, `tests/e2e/specs/classdiary-class-contents-flows.spec.ts`, **contra o JS atual**): como `teste_superuser`, turma 9001 e "Março/2026" (a tabela mostra os 8 dias); abrir o modal "Diário de Aula" de um dia, escrever o diário geral e o de um aluno (texto com `<b>x</b>` e aspas), **salvar** (POST `saveClassContents` capturado) e recarregar para ver o texto **literal**; **desfazer** (esvaziar e salvar). Aulas do plano e `valid:false` com `page.route`. **Imprimir:** capturar a URL do `window.open`. Como `teste_coordinator`, a tela de validação: campos `readonly`/`disabled`. Corpos de POST no snapshot do spec. Seguir `.agents/rules/e2e-testing.md`.
3. **Núcleo** `shared/class-contents-page.js` (filtros de turma, mês e disciplina via `classroom-filters.js` do R4-CLASSDIARY-21, carregar, salvar, imprimir, modal do diário) com `config.mode`, e as **duas tabelas** como funções que recebem os dados e devolvem HTML por `html`/`raw` (uma por modo; **não as unifique**, preserve cada diferença e registre). `shared/course-class-select.js` (criado no R4-CLASSDIARY-20) é reutilizado para o texto das aulas do plano.
4. `class-contents.js` e `validate-class-contents.js`: `onPage('classdiary/class-contents', ...)` e `onPage('classdiary/validate-class-contents', ...)`, eventos delegados a partir do `root`, `core/http` com `url(ROTA, params)`, a impressão por `url(REPORTS_CLASSCONTENTSREPORT, {...})`. **Preserve o que parece bug** e registre: o `split("|")` do texto das aulas quebra com `|` no conteúdo; o nome de rota do relatório com a caixa gerada (`classContentsReport`; o Yii não diferencia caixa); o `#save-button-mobile` funcionando na validação; o `disciplineId` vazio ou `"null"` na impressão, como hoje.
5. **Mudanças de comportamento aceitas** (registre): plano, conteúdo, disciplina, aluno e diários saem escapados e entre aspas; `parseJSON` vira o parse do `core/http`; erro de rede mostra o toast (antes calado).
6. **Views:** `classContents.php` e `validateClassContents.php`: troque os `registerScriptFile` por `TFrontend::registerEntry('pages/classdiary/class-contents.js')` e `('pages/classdiary/validate-class-contents.js')`, envolva em `<div data-page="classdiary/...">` e entregue o modo por `TFrontend::jsonScript('classdiary-class-contents', ['mode' => 'edit'|'validate'])`. O `<style>` do fim de cada view **fica** (CSS é do R4-CLASSDIARY-25).
7. **`ClassdiaryModule`:** se `resources/` ficou sem arquivos, remova a publicação e o `$baseScriptUrl`; senão deixe e registre o motivo.
8. **Testes** (Vitest + jsdom): as duas tabelas com dados maliciosos, `mode` edit e validate, salvar (corpo), imprimir (URL), modal.
9. **Catraca:** `composer front:metrics:update -- --module=classdiary` e commite o JSON. Esperado: os três arquivos saem; `register_script_file` do módulo cai para 1 (só a view do bloqueio, se existir) ou 0.
10. **Só então apague** `resources/legacy/**`, depois de `git grep` por qualquer referência, com o smoke verde e **aprovação humana**; atualize `eslint-suppressions.json`.

## Fora de escopo
- O CSS e os `<style>` das views (R4-CLASSDIARY-25), o aviso de bloqueio (R4-CLASSDIARY-24) e as outras páginas (19 a 22).
- Unificar as duas tabelas, corrigir o `"false"` do servidor ou a regra de duplicata do conteúdo (perguntas 2 e 10 do épico).
- Os controllers.

## Critérios de aceite
- [x] O spec de fluxos passa antes e depois, com **os mesmos corpos de POST** capturados; a validação continua `readonly`.
- [x] Nenhum `?r=`, `window.X =`, `window.location.href` para decidir o modo, `registerScriptFile` nem `parseJSON` nos arquivos novos e nas views.
- [x] Plano, conteúdo, disciplina, nome do aluno e diários saem escapados (teste com `<b>` e aspas), inclusive em `value='...'`.
- [x] As duas tabelas continuam duas funções, com as diferenças registradas no Handoff.
- [x] A catraca do módulo caiu como descrito; o `ClassdiaryModule` não publica mais `resources` se a pasta ficou vazia.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile|window\.location\.href|parseJSON" -- frontend/pages/classdiary/class-contents.js frontend/pages/classdiary/validate-class-contents.js frontend/pages/classdiary/shared app/modules/classdiary/views/classes/classContents.php app/modules/classdiary/views/classes/validateClassContents.php   # esperado: sem resultados
php scripts/frontend-metrics --module=classdiary
cd tests/e2e && npx playwright test classdiary   # esperado: smoke, fluxos e visual verdes (só com URL, credenciais e aprovação)
```
Rollback: reverter o PR (restaura os três JS, as views e o `ClassdiaryModule`). Sem migration nem mudança de dado (o spec desfaz o que grava).

## Handoff
- **Arquivos migrados:**
  - `frontend/pages/classdiary/shared/class-contents-page.js` (núcleo compartilhado com `initClassContentsPage`, `buildEditTableHtml`, `buildValidateTableHtml` e `buildStudentsAccordionHtml`; reutiliza `formatSelection` e `formatResult` de `shared/course-class-select.js`).
  - `frontend/pages/classdiary/class-contents.js` e `frontend/pages/classdiary/validate-class-contents.js` (entries `onPage` lendo `config.mode` injetado via `TFrontend::jsonScript('classdiary-class-contents', ['mode' => 'edit'|'validate'])`).
  - `app/modules/classdiary/views/classes/classContents.php` e `validateClassContents.php` (`TFrontend::registerEntry`, `<div class="main" data-page="...">`, `TFrontend::jsonScript`; `<style>` de `@media print` mantido para `R4-CLASSDIARY-25`).
  - `app/modules/classdiary/ClassdiaryModule.php`: removida a publicação de `resources/` (`Yii::app()->getAssetManager()->publish(...)`), pois a pasta ficou vazia. Mantida temporariamente `public $baseScriptUrl = '';` porque `app/modules/classdiary/views/default/studentClassDiary.php` (fora do `write_scope`) ainda lê `$this->module->baseScriptUrl` sem uso (issue `#1434`).
  - `frontend/types/plugins.d.ts`: adicionado `heightStyle?: string` em `JQuery.accordion`.
  - Removidos `app/modules/classdiary/resources/legacy/classes/class-contents/{_initialization.js,functions.js,validateFunctions.js}`, podado `eslint-suppressions.json` e atualizado `metrics/baseline/classdiary.json`.
- **Diferenças preservadas entre `buildEditTableHtml` (`createTable`) e `buildValidateTableHtml` (`createValidateTable`):**
  - `buildEditTableHtml` (`classContents`): renderiza `<select multiple class="course-classes-select">` agrupado por `<optgroup value="edid" label="edname|Multidisciplinar">`, contador 1-based reiniciado por `cpid`, inicializa `select2` (`width: 'calc(100% - 40px)'`, `formatSelection`, `formatResult`) e inclui `<input type="hidden" class="classroom-diary-of-the-day">`.
  - `buildValidateTableHtml` (`validateClassContents`): não renderiza `<select>`, `select2` nem `.classroom-diary-of-the-day`; renderiza badges somente leitura `.t-badge-info` usando `courseClass.order`, ou `"Nenhuma aula ministrada neste dia"` quando `contents` está vazio; aplica `row align-items--center` no `<td>` e `t-margin-large--left` no ícone de diário.
- **Comportamentos legados preservados e mudanças aceitas:**
  - Preservados: separador `|` no texto das `<option>`, `#save-button-mobile` com o mesmo handler, `disciplineId` vazio na impressão, `#print` sem handler em `validateClassContents` e ausência de `.classroom-diary-of-the-day` em `validateClassContents` (issue `#1435`).
  - Aceitas: escape HTML em plano, conteúdo, disciplina, aluno, diários (incluindo `value="..."`) e `data.error`; parse JSON via `core/http` (sem `jQuery.parseJSON`); toast de erro de rede via `core/http`; estilos inline de JS movidos para `.css()`/classes do design system.
- **Verificações executadas:**
  - Playwright em stack descartável (`scripts/e2e-stack.sh`): `tests/e2e/specs/classdiary-class-contents-flows.spec.ts` 3/3 antes (JS legado) e 3/3 depois (JS novo) com os mesmos corpos de POST capturados + `tests/e2e/specs/classdiary.spec.ts` 8/8 (`@smoke` e `@visual`).
  - `npm run format:check`, `npm run lint`, `npm run typecheck`, `npx vitest run frontend/pages/classdiary` (12 arquivos / 45 testes), `npm run build`, `npm run entries:check` (26/26).
  - `php scripts/frontend-metrics --module=classdiary`: `js_toplevel=0`, `register_script_file=0`, `route_literal=0`, `inline_handler=0`, `inline_script=0`, `jquery_legacy=0`.
  - Issues abertas: `#1434` e `#1435`.
