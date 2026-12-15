---
id: R5-INSTRUCTOR-21
title: "instructor (JS-2): migrar a página de atualizar e-mails para frontend/pages/instructor/update-emails"
release: R5
module: instructor
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-20]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, JS-n)"
write_scope:
  - frontend/pages/instructor/update-emails.js
  - frontend/pages/instructor/update-emails.test.js
  - frontend/types/plugins.d.ts
  - app/modules/instructor/views/default/updateEmails.php
  - js/instructor/form/updateEmails.js
  - metrics/baseline/instructor.json
  - eslint-suppressions.json
  - tests/Integration/Instructor/Security/InstructorAccessRulesTest.php
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/pages/instructor/frequency.js
  - frontend/pages/macete/**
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
  - "Playwright (com URL, credenciais e aprovação): o fluxo de e-mails (um válido e um inválido) passa como antes, sem pageerror nem console.error, visual sem diferença não aprovada"
  - "php scripts/frontend-metrics --module=instructor   (zero register_script_file em updateEmails.php; js_toplevel em queda)"
  - "git grep -nE \"\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile\" -- frontend/pages/instructor/update-emails.js app/modules/instructor/views/default/updateEmails.php   (sem resultados)"
---

# R5-INSTRUCTOR-21: instructor (JS-2): migrar a página de atualizar e-mails para frontend/pages/instructor/update-emails

## Contexto
Segunda página do [R5-INSTRUCTOR](R5-INSTRUCTOR.md) em JS, e a mais simples: `updateEmails.php` (56 linhas) com `js/instructor/form/updateEmails.js` (**32 linhas**, nenhum `?r=`). Roda depois do [card 20](R5-INSTRUCTOR-20.md) porque os dois editam `metrics/baseline/instructor.json`, `eslint-suppressions.json` e `frontend/types/plugins.d.ts`.

**O que o arquivo faz (conferido):** no clique de `#save-emails`, percorre **todos** os `input` da página, valida cada um **não vazio** com um regex de e-mail (`validateEmail`, global) e, se algum falhar, mostra `.alert` (a mensagem "Preencha os e-mails corretamente."); senão esconde o alerta e envia `#updateEmails-form` por `submit`. No fim, um `console.log(window.innerWidth)` (**não se migra**) e a troca de qual botão aparece: com largura `<= 639`, mostra `#save-emails` (do rodapé mobile) e esconde `.saveDesktop`; com mais, o contrário (o botão do cabeçalho, `.saveDesktop`, tem o **mesmo id** `save-emails` do botão do rodapé: dois ids iguais na página). A view registra o arquivo por `registerScriptFile` (≈L12) e tem `bs2_row_fluid` 1.

**Servidor:** o `actionUpdateEmails` (SEC-4 e SVC-4) ignora o token e ids inexistentes; o JS não precisa mais cuidar disso. O `$("input").each` pega **todos** os `input`, inclusive o `YII_CSRF_TOKEN` oculto que o `CActiveForm` acrescenta (valor não vazio): ele cairia no regex de e-mail, a validação falharia e o formulário **nunca seria enviado** (hipótese lida no código, **a confirmar em ambiente**; o spec do card 19 prova). Se se confirmar, a migração seleciona só `input[type=email]`, o que **corrige** o defeito: registre como diferença aprovada no Handoff (e cite que o SEC-4 só pôde ser provado por requisição direta).

## Objetivo
A página de e-mails em `frontend/pages/instructor/update-emails.js`, sem global e sem `registerScriptFile`, com o mesmo comportamento (exceto a seleção correta dos campos, se o defeito se confirmar).

## Passos
1. **Rede:** confirme verde o fluxo de e-mails do card 19.
2. **Estrutura:** `frontend/pages/instructor/update-emails.js` com `onPage('instructor/update-emails', (root) => ...)`, `data-page` no `#mainPage`/contêiner do formulário (a view hoje abre o `CActiveForm` **antes** do `<div class="main">`: o `root` precisa conter o formulário; ajuste o aninhamento sem mudar o visual).
3. **View:** `TFrontend::registerEntry('pages/instructor/update-emails.js')` no lugar do `registerScriptFile`.
4. **Migre:** o regex por `validators/validateEmail` (já existe em `frontend/validators/educacenso.js`; **compare** o regex: se forem diferentes, preserve o comportamento do legado ou registre a diferença); o `.alert` por `ui/form-errors` ou o `hidden` de hoje (**sem mudar o marcado** sem decisão); a troca de botão por `matchMedia('(max-width: 639px)')` ou classe (comportamento idêntico, sem `console.log`).
5. **Testes (Vitest + jsdom):** e-mail vazio é aceito, inválido bloqueia e mostra o alerta, válido envia, e a troca de botão.
6. **Remova do legado:** apague `js/instructor/form/updateEmails.js` depois de `git grep` por referências, do spec verde e da **aprovação humana registrada** no Handoff.
7. **Catraca** (`composer front:metrics:update -- --module=instructor`, `lint:prune`) e **rebase antes do PR** nos arquivos compartilhados.

## Fora de escopo
- O servidor, o CSS e o Bootstrap 2 da view (card 25); a regra de e-mail em maiúsculas.
- Os outros arquivos de `js/instructor/form/` (cards 22 e 23).

## Critérios de aceite
- [ ] O fluxo de e-mails e o visual passam como antes (diferença só aprovada).
- [ ] Nenhum `window.*`, `?r=` ou `registerScriptFile` na página; `console.log` removido.
- [ ] A catraca caiu; o arquivo apagado tem aprovação registrada; a diferença de seleção dos campos (se houver) está no Handoff.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile" -- frontend/pages/instructor/update-emails.js app/modules/instructor/views/default/updateEmails.php   # esperado: sem resultados
php scripts/frontend-metrics --module=instructor
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-21 --base=origin/docs/plano-modernizacao
```

## Handoff
_Preenchido por quem executar._
