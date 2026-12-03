---
id: R4-CLASSDIARY-24
title: "JS: migrar o aviso de bloqueio de lançamentos (entry-lock-notice) e a tela de administração (entry-lock)"
release: R4
module: classdiary
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: bloqueado
depends_on: [R4-CLASSDIARY-25, R4-CLASSDIARY-18]
size: P
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, roteiro por página), seção 8.6 (pacote JS) e seção 8.5 (sempre com uma pessoa: frequência)"
write_scope:
  - frontend/pages/classdiary/entry-lock-notice.js
  - frontend/pages/classdiary/entry-lock-notice.test.js
  - frontend/pages/classdiary/entry-lock.js
  - frontend/pages/classdiary/entry-lock.test.js
  - frontend/pages/classdiary/class-diary.js
  - frontend/pages/classdiary/frequency.js
  - frontend/pages/classdiary/frequency-instructor.js
  - frontend/pages/classdiary/class-contents.js
  - app/modules/classdiary/views/shared/_entryLockNotice.php
  - app/modules/classdiary/views/entryLock/index.php
  - app/modules/classdiary/views/classes/classContents.php
  - app/modules/classdiary/views/classes/frequency.php
  - app/modules/classdiary/views/classes/frequencyInstructor.php
  - app/modules/classdiary/views/default/classDiary.php
  - app/modules/classdiary/resources/entry-lock-notice.js
  - app/modules/classdiary/ClassdiaryModule.php
  - metrics/baseline/classdiary.json
  - eslint-suppressions.json
  - tests/e2e/specs/classdiary-entry-lock-flows.spec.ts
  - tests/e2e/specs/classdiary.spec.ts
  - tests/e2e/specs/__snapshots__/classdiary-*
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/routes/classdiary.js
  - app/modules/classdiary/controllers/**
  - app/modules/classdiary/services/DiaryEntryLock.php
  - tests/e2e/support/**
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
  - "Playwright: o spec de fluxos classdiary-entry-lock-flows passa contra o JS antigo (antes) e contra o novo (depois): aviso de turma bloqueada, clique na frequência barrado, tela de administração aplicando e liberando"
  - "git grep -nE '\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile|assetManager' -- frontend/pages/classdiary/entry-lock-notice.js frontend/pages/classdiary/entry-lock.js app/modules/classdiary/views/shared app/modules/classdiary/views/entryLock   (sem resultados)"
  - "php scripts/frontend-metrics --module=classdiary: sem violação; o módulo fecha com zero route_literal e zero register_script_file"
  - "php scripts/check-task-scope --branch=task/R4-CLASSDIARY-24 --base=origin/docs/plano-modernizacao"
---

# R4-CLASSDIARY-24: JS: migrar o aviso de bloqueio de lançamentos (entry-lock-notice) e a tela de administração (entry-lock)

## Contexto
**Bloqueado por impedimento externo**, o mesmo do R4-CLASSDIARY-10 e 18: o bloqueio de lançamentos (PR #1220, branch `feat/bloqueio-lancamentos-ano-letivo`, commit `e221200d8`) não está em `docs/plano-modernizacao`. **Desbloqueio:** `app/modules/classdiary/resources/entry-lock-notice.js`, `views/shared/_entryLockNotice.php` e `views/entryLock/index.php` existem na base e o R4-CLASSDIARY-18 está concluído. Pergunta 1 do épico. Os fatos são da branch; **reconfira os números de linha depois da integração**.

O que a PR traz de JS e de view (a migrar aqui):
- **`resources/entry-lock-notice.js`** (59 linhas, IIFE com `jQuery` global): para cada `.diary-lock-notice`, lê `data-entry-lock-types` (`grade`, `frequency`, `lesson`), `data-entry-lock-classroom` (turma fixa) e `data-entry-lock-url` (rota `classdiary/classes/entryLockStatus`), consulta `{grade, frequency, lesson}` por `GET` com `cache: false`, mostra o aviso de turma bloqueada (ou "Não foi possível consultar a liberação"), atualiza ao trocar `#classroom`, ao voltar o foco da janela e ao voltar a aba visível, **ignora respostas antigas** (contador `serial`) e, se a frequência está bloqueada, **intercepta o clique** nos checkboxes de falta (`.frequency-checkbox-container`, `.js-frequency-checkbox`) em fase de captura (`stopImmediatePropagation`) e rola até o aviso.
- **`views/shared/_entryLockNotice.php`** (11 linhas): **publica o arquivo único no `assetManager`** (`Yii::app()->assetManager->publish(...entry-lock-notice.js)`) e o registra com `registerScriptFile` (padrão que sai); recebe `$entryLockTypes` e `$entryLockClassroom`. Incluído em `classes/classContents.php`, `classes/frequency.php`, `classes/frequencyInstructor.php` e `default/classDiary.php` (e nas telas de notas do `grades`, que **não** são deste card).
- **`views/entryLock/index.php`** (163 linhas, tela de administração; ≈L114 em diante, um **`<script>` inline** de seleção de escolas e turmas, e `style=`/`<style>` próprios): já envia o token CSRF e o token próprio. Sem `registerScriptFile`.
- **Tratamento de 403 nas páginas de diário** (já migradas nos R4-CLASSDIARY-20 a 23 se a PR entrou antes deles; senão é **trabalho deste card**): `classDiary/functions.js` (+7 linhas: `.fail` com `alert` de "aulas bloqueadas" e "frequência bloqueada", e o checkbox volta ao estado anterior se o status não é 2xx), `frequency/_initialization.js` (+8), `_initialization_instructor.js` (+10, `complete(response)` só atualiza o ícone em 2xx) e `class-contents/_initialization.js` (+3, `error` com `alert`). Na migração, `alert` vira `alertDialog`/`toast.error` (regra `no-alert` do ESLint) e o `core/http` entrega o status no `HttpError`.
- **Teste que a PR traz:** `tests/scripts/entry_lock_notice_test.js` (55 linhas, Node) e `tests/scripts/diary_entry_lock_test.php`: **não** são Vitest nem PHPUnit; vire-os em Vitest (`entry-lock-notice.test.js`) e deixe o PHP para o golden master do R4-CLASSDIARY-10.
- **CSS:** a PR traz `sass/scss/components/_entry-lock.scss` (99 linhas) com `@use` em `sass/scss/main.scss` (arquivo com dono, e o card de CSS do módulo é o R4-CLASSDIARY-25).
- **`ClassdiaryModule`** publica `resources` (`baseScriptUrl`) para as outras páginas até o R4-CLASSDIARY-23; se sobrar `resources/entry-lock-notice.js` ele foi mantido até aqui. Este card o apaga e **remove a publicação** de `resources` do módulo (mantendo `baseUrl` e o `setImport`).

## Objetivo
O aviso de bloqueio e a tela de administração em `frontend/pages/classdiary/`, no padrão `registerEntry`/`onPage`, sem global, sem `assetManager->publish` de arquivo solto, com o mesmo comportamento; o módulo fecha com zero `?r=` e zero `registerScriptFile`.

## Passos
1. **Pré-condição:** confirme os arquivos acima na base e o R4-CLASSDIARY-18 concluído; senão o card continua `bloqueado`. Reconfirme `git grep -nw` dos globais (`jQuery` só como IIFE) e os usuários do arquivo (inclusive as views do `grades`, que **continuam** carregando o aviso: veja o passo 5).
2. **Smoke de fluxo antes** (`tag-qa`, `tests/e2e/specs/classdiary-entry-lock-flows.spec.ts`, **contra o JS atual**): como `teste_admin`, a tela de administração bloqueia a frequência de uma escola e libera uma turma (POST capturado); como `teste_instructor`, a tela de frequência mostra "Lançamento bloqueado", o clique no checkbox é barrado e nenhum POST de `saveFrequency` sai; a resposta de erro de `entryLockStatus` mostra "Não foi possível consultar a liberação". **Desfaça** as regras no fim. Seguir `.agents/rules/e2e-testing.md`.
3. `entry-lock-notice.js`: `onPage('classdiary/entry-lock-notice', (root, config) => ...)` com o que hoje vem de `data-*` passando por `TFrontend::jsonScript` (tipos, turma fixa, **a rota por `url(CLASSES_ENTRYLOCKSTATUS, ...)`**, não por atributo); `core/http` `get`; o `serial` contra respostas antigas, o listener de captura e os eventos de foco e visibilidade **preservados**, mas removidos no `destroy` se o `core/page.js` o permitir (senão registre). Textos com `textContent`/`html`.
4. `entry-lock.js`: o `<script>` inline de `entryLock/index.php` vira a página `classdiary/entry-lock` (`onPage`), sem mudar a seleção de escolas e turmas nem o envio.
5. **Views:** `_entryLockNotice.php` usa `TFrontend::registerEntry('pages/classdiary/entry-lock-notice.js')` e o contêiner com `data-page="classdiary/entry-lock-notice"` + `jsonScript`; **sem** `assetManager->publish`. As telas do `grades` que incluem o partial **não são editadas aqui**: se o partial mudar de contrato, mantenha a compatibilidade (o `grades` ainda passa `$entryLockTypes`/`$entryLockClassroom`) e abra card para o `grades` no Handoff.
6. **Tratamento de 403 nas páginas** (se a PR entrou depois dos cards 20 a 23): reaplique nos módulos `frontend/pages/classdiary/class-diary.js`, `frequency.js`, `frequency-instructor.js` e `class-contents.js` o comportamento da lista acima, com `alertDialog`/`toast.error`. Esses quatro arquivos estão no `write_scope` só para isso (os cards 20 a 23 já terminaram, pela ordem de `depends_on`).
7. **Testes** (Vitest + jsdom): o aviso (os três tipos, turma fixa e a do `#classroom`, `serial` descartando resposta antiga, falha de rede, clique barrado), a tela de administração; converta o `tests/scripts/entry_lock_notice_test.js` da PR.
8. **Catraca:** `composer front:metrics:update -- --module=classdiary`; **esperado: zero `route_literal`, zero `register_script_file`** no módulo.
9. **Só então apague** `resources/entry-lock-notice.js` (e a pasta `resources/`, se vazia) e remova a publicação do `ClassdiaryModule`, com `git grep` por qualquer referência, o smoke verde e **aprovação humana**; atualize `eslint-suppressions.json`.

## Fora de escopo
- O CSS do aviso e da tela (R4-CLASSDIARY-25) e a regra do bloqueio (R4-CLASSDIARY-18).
- As telas de notas do `grades` e a regravação da trava sobre `app/src/Grades` (cards do `grades`).
- Os controllers e a migration.

## Critérios de aceite
- [ ] O spec de fluxos passa antes e depois.
- [ ] Nenhum `?r=`, `window.X =`, `registerScriptFile` nem `assetManager->publish` de arquivo solto em `classdiary`.
- [ ] O aviso preserva o descarte de respostas antigas, o listener de captura e a rota por `url()`.
- [ ] A catraca do módulo `classdiary` fecha com zero `route_literal` e zero `register_script_file`; o `ClassdiaryModule` não publica mais `resources`.
- [ ] O Handoff lista o que foi mantido de propósito e como as telas do `grades` continuam recebendo o aviso.

## Como verificar
```bash
test -f app/modules/classdiary/resources/entry-lock-notice.js && echo presente   # esperado: presente (senão o card segue bloqueado)
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile|assetManager" -- frontend/pages/classdiary/entry-lock-notice.js frontend/pages/classdiary/entry-lock.js app/modules/classdiary/views/shared app/modules/classdiary/views/entryLock   # esperado: sem resultados
php scripts/frontend-metrics --module=classdiary
cd tests/e2e && npx playwright test classdiary   # esperado: smoke, fluxos e visual verdes (só com URL, credenciais e aprovação)
```
Rollback: reverter o PR. Sem migration nem mudança de dado.

## Handoff
_Preenchido por quem executar._

**Motivo do status `bloqueado` (R4-REFINE-01):** Bloqueado: depende da PR ipti/br.tag#1220 (trava de lançamentos: `entry-lock-notice` e a tela de administração) e do R4-CLASSDIARY-18. Destrava quando a decisão 1 do épico integrar a PR.
