---
id: R4-CLASSROOM-20
title: "classroom (JS-3): migrar a aba Ordem diária do formulário da turma e apagar o JS antigo do módulo"
release: R4
module: classroom
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSROOM-19]
size: P
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 1, JS-n)"
write_scope:
  - frontend/pages/classroom/form.js
  - frontend/pages/classroom/form.test.js
  - frontend/pages/classroom/shared/**
  - frontend/types/plugins.d.ts
  - js/classroom/form/_initialization.js
  - js/classroom/form/functions.js
  - metrics/baseline/classroom.json
  - eslint-suppressions.json
  - app/modules/classroom/views/default/_form.php
  - tests/Integration/Classroom/Security/ClassroomAccessRulesTest.php
  - tests/e2e/specs/classroom-flows.spec.ts
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/routes/classroom.js
  - frontend/pages/macete/**
  - app/components/utils/TFrontend.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/classroom/controllers/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "Playwright (com URL, credenciais e aprovação): fluxo de ordem diária passa como antes (sem erro de JS, visual sem diferença)"
  - "php scripts/frontend-metrics --module=classroom   (zero route_literal, zero js_toplevel, zero inline_script e zero register_script_file no módulo)"
  - "git grep -nE \"\\?r=|window\\.[A-Za-z]+ *=\" -- js/classroom frontend/pages/classroom app/modules/classroom/views/default/_form.php   (sem resultados)"
---

# R4-CLASSROOM-20: classroom (JS-3): migrar a aba Ordem diária do formulário da turma e apagar o JS antigo do módulo

## Contexto
Último card de JS do formulário do [R4-CLASSROOM](R4-CLASSROOM.md), depois do [R4-CLASSROOM-19](R4-CLASSROOM-19.md), que deixou no legado só o que este card migra (números da árvore sem a integração com o SEDSP, depreciada no PR #1354): em `js/classroom/form/_initialization.js` o `#js-t-sortable` (≈L17–20) e o clique de `#js-alphabetic-order` (≈L80–116); em `js/classroom/form/functions.js` o `sortupdate` da lista (≈L461–498). Depois do card 19, o `_form.php` não tem mais `<script>` inline: `classroomId` e `baseURL` só eram lidos pelo código morto de professores e pela sincronização com o SEDSP (que saiu), então este card **não** depende de nenhum global do formulário. A aba "Alunos" (`#students`) também ficou sem JS.

O que o código faz hoje (e deve continuar):
- **Ordem alfabética** (`#js-alphabetic-order`): lê `$("#js-t-sortable").sortable("toArray")` (ids das matrículas), POST `?r=classroom/default/updateDailyOrder` com `list`, destrói o `sortable` e põe `opacity` 0,5 em `#daily` (`beforeSend`), reconstrói os `<li class="ui-state-default" id="<matrícula>">` com `<span class="t-icon-slip">` e `<span>` com `daily_order + ' ' + nome` (por `textContent`), devolve a opacidade e recria o `sortable`. Usa `.success()` (jQuery depreciado) e `JSON.parse(response)`.
- **Arrastar** (`sortupdate`): mesma ideia com POST para `${window.location.host}?r=classroom/default/changeenrollments` (**a URL tem o host na frente e a rota em minúsculas**: funciona porque o Yii lê só o `r`; a rota gerada é `DEFAULT_CHANGEENROLLMENTS`, `classroom/default/changeEnrollments`) e `JSON.parse(DOMPurify.sanitize(response))`.
- A resposta JSON das duas é a lista `{id, name, daily_order}` de `updateDailyOrder`/`changeEnrollments`, **preservada** pelo [R4-CLASSROOM-15](R4-CLASSROOM-15.md).

**Globais** que o trecho define ou lê: `newOrderArray` (implícita, ≈L462). `git grep` mostra que só o formulário a usa. **Após os dois cards de JS, `js/classroom/` não tem mais nenhum arquivo vivo** (a lista da turma já não tem JS de página depois da depreciação do SEDSP).

Rede: o fluxo de ordem diária do [R4-CLASSROOM-17](R4-CLASSROOM-17.md) (alfabética e arrastar, com restauração da ordem).

## Objetivo
A aba "Ordem diária" do formulário passa para `frontend/pages/classroom/` e os arquivos antigos de `js/classroom/` são apagados.

## Passos
1. **Rede:** o spec de ordem diária verde contra o código atual.
2. **Módulo** `frontend/pages/classroom/shared/daily-order.js` (importado por `form.js`): `initDailyOrder(root)`. Eventos delegados a partir de `root` (`#mainPage`); o `sortable` continua o do jQuery UI (tipos de `sortable` em `frontend/types/plugins.d.ts`, arquivo compartilhado: rebase antes do PR). Os dois gatilhos compartilham a reconstrução da lista (hoje duplicada).
3. **Troque:** os POST por `core/http` com `url(DEFAULT_UPDATEDAILYORDER | DEFAULT_CHANGEENROLLMENTS)` (some o `window.location.host` do pedido de arrastar); `.success` e `JSON.parse(DOMPurify.sanitize(...))` por `await` (o `core/http` já entrega o JSON; confirme o tratamento de resposta sem `Content-Type`); `<li>` por `html`/DOM com `textContent`; `.css("opacity")` fica (não crie `style=` no HTML; para CSS, só no card 22).
4. **Erros de rede:** hoje uma resposta 4xx/5xx não mostra nada ou quebra o `JSON.parse`; com `core/http` aparece um toast (e os 400/403/404 do SEC-4 passam a ser visíveis). Registre como diferença de comportamento.
5. **Preserve** (Handoff): `destroy` do `sortable` antes do pedido e recriação depois; ordem das linhas pela resposta.
6. **Testes (Vitest + jsdom):** alfabética e arrastar com resposta simulada (a lista é reescrita na ordem recebida e o `sortable` volta), erro de rede (toast, lista intacta) e **nome de aluno com `<script>`** (aparece como texto).
7. **Apague** `js/classroom/form/_initialization.js` e `js/classroom/form/functions.js` (e a pasta `js/classroom/` se ficar vazia), depois de `git grep` por qualquer referência (inclusive `$.getScript` e caminhos concatenados), spec e Vitest verdes e **aprovação humana**; `npm run lint:prune` limpa as supressões.
8. **Catraca:** `composer front:metrics:update -- --module=classroom` e commite `metrics/baseline/classroom.json`: `route_literal`, `jquery_legacy`, `js_toplevel`, `inline_script` e `register_script_file` do módulo em zero.
9. **Handoff:** como acima.

## Fora de escopo
- A aba "Alunos" em si (tabela, ficha de matrícula), o CSS e os `style=` (R4-CLASSROOM-22), e o servidor (card 15).
- Corrigir ordem por bytes e nomes iguais (issue do card 08) e trocar jQuery UI.

## Critérios de aceite
- [ ] Ordem alfabética e arrastar produzem as mesmas listas de antes (spec) e o visual não muda.
- [ ] Nome com HTML na lista aparece como texto (Vitest).
- [ ] `js/classroom/` sem arquivos de código; nenhum `window.*` nem `?r=` no módulo; `_form.php` sem `<script>`.
- [ ] A catraca do módulo marca zero `route_literal`, `js_toplevel`, `inline_script` e `register_script_file`.
- [ ] A aprovação para apagar os arquivos está registrada.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=" -- js/classroom frontend/pages/classroom app/modules/classroom/views/default/_form.php   # esperado: sem resultados
php scripts/frontend-metrics --module=classroom
php scripts/check-task-scope --branch=task/R4-CLASSROOM-20 --base=origin/docs/plano-modernizacao
```
Testes de navegador: `.agents/rules/e2e-testing.md`.

## Handoff

**Feito**
- `frontend/pages/classroom/shared/daily-order.js` (`initDailyOrder(root)`): alfabética e arrastar compartilham o ciclo `reorder(rota)` (lê `toArray`, `destroy`, opacidade 0,5, `core/http` `post(url(rota), { list })`, reescreve a lista por `textContent`, devolve a opacidade e recria o `sortable`). Trava `busy` contra clique durante o pedido. Chamado por `form.js`.
- `_form.php` sem `registerScriptFile`; `js/classroom/form/_initialization.js` e `functions.js` apagados (a pasta `js/classroom/` deixou de existir). Catraca do módulo: `route_literal`, `js_toplevel`, `inline_script`, `register_script_file` e `jquery_legacy` em zero.
- Tipos de `sortable('toArray'|'destroy')` em `frontend/types/plugins.d.ts`; `lint:prune` limpou as supressões.

**Decisões e aprovações humanas (2026-12-14)**
- Aprovado apagar os dois JS antigos e ampliar o write_scope para `_form.php` (tirar as 2 linhas de `registerScriptFile`) e `ClassroomAccessRulesTest` (não precisou mudar).
- Aprovada a ampliação para `tests/e2e/specs/classroom-flows.spec.ts`: a rota gerada é `changeEnrollments` (E maiúsculo; o Yii ignora a caixa) e o spec esperava `changeenrollments`; flag `i` só nas duas regexes dessa rota (linhas 481 e 582). Snapshots intactos.

**Diferenças de comportamento**
- Erro de rede/4xx/5xx: toast do `core/http`, lista intacta, opacidade volta a 1 e o `sortable` é recriado (antes ficava mudo ou quebrava o `JSON.parse`, com a aba a 0,5 e o sortable destruído).
- Resposta que não é lista: ignorada (antes `TypeError`).
- Arrastar: a URL deixa de ter `window.location.host` na frente; sai o `DOMPurify.sanitize` (o nome entra sempre por `textContent`, nos dois caminhos).
- Global implícita `newOrderArray` removida.

**Gates**
| Comando | Resultado |
|---|---|
| lint, typecheck, prettier | OK |
| Vitest (clean copy) | frontend/pages/classroom 67 testes OK; suíte 88 arquivos OK; cobertura de `daily-order.js` 100% |
| build, entries:check | OK |
| frontend-metrics classroom | zeros acima |
| git grep do card | sem resultados |
| php-cs-fixer em `_form.php`, check-task-scope | OK |
| Playwright (stack descartável, código final) | classroom-flows 9/9 (inclui ordem diária: arrastar, alfabética e restaurar), classroom smoke 6/6 e visual 6/6 duas vezes sem diff, sem erro de JS no console. A 1ª rodada falhou só pela caixa da rota (`changeEnrollments`), corrigida no spec |

**Pendências e issues sugeridas**
- Nada novo além do que já existe (ordem por bytes e nomes iguais no card 08; trocar jQuery UI).

**Riscos**
- O `sortable` real do jQuery UI só é exercido no E2E (testes Vitest usam dublê). Rollback: restaurar os dois JS, as duas linhas no `_form.php` e remover `initDailyOrder` do `form.js`.
