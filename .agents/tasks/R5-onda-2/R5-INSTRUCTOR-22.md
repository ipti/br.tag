---
id: R5-INSTRUCTOR-22
title: "instructor (JS-3): migrar o formulário do professor (abas, endereço, instituição e curso, turmas) para frontend/pages/instructor/form"
release: R5
module: instructor
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-21]
size: G
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, JS-n)"
write_scope:
  - frontend/pages/instructor/form.js
  - frontend/pages/instructor/form.test.js
  - frontend/pages/instructor/shared/**
  - frontend/types/plugins.d.ts
  - app/modules/instructor/views/default/_form.php
  - app/modules/instructor/views/default/create.php
  - app/modules/instructor/views/default/update.php
  - app/modules/instructor/views/default/_history.php
  - js/instructor/form/_initialization.js
  - js/instructor/form/functions.js
  - js/instructor/form/pagination.js
  - metrics/baseline/instructor.json
  - eslint-suppressions.json
  - tests/Integration/Instructor/Security/InstructorAccessRulesTest.php
  - tests/Integration/Instructor/Security/InstructorWriteSecurityTest.php
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/instructor.js
  - frontend/pages/macete/**
  - frontend/pages/classroom/form.js
  - app/components/utils/TFrontend.php
  - js/instructor/form/validations.js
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
  - "Playwright (com URL, credenciais e aprovação): fluxos de criar e editar professor passam como antes (CEP, cidade, instituição, curso, turmas, abas), sem pageerror nem console.error, visual sem diferença não aprovada"
  - "php scripts/frontend-metrics --module=instructor   (zero route_literal em js/instructor/form/functions.js, zero opção 'ajax' do Yii em _form.php, inline_script e register_script_file de _form.php em queda)"
  - "git grep -nE \"\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile|'ajax' *=>\" -- frontend/pages/instructor/form.js app/modules/instructor/views/default/_form.php   (sem resultados)"
---

# R5-INSTRUCTOR-22: instructor (JS-3): migrar o formulário do professor (abas, endereço, instituição e curso, turmas) para frontend/pages/instructor/form

## Contexto
Terceiro card de JS do [R5-INSTRUCTOR](R5-INSTRUCTOR.md) e o maior em estrutura: o formulário (`create.php` e `update.php` renderizam `_form.php`, **2064 linhas**, com as abas identificação, endereço, dados variáveis, turmas e histórico). A **validação** (`validations.js`, 690 linhas) fica para o [card 23](R5-INSTRUCTOR-23.md), para dividir o risco: este card leva tudo o que **não** é validação nem envio. Os dois editam `_form.php` e rodam em série. Segue o padrão do MACETE ([R3-MACETE-01](../R3-api-m2m-e-front/R3-MACETE-01.md)) e do [R4-CLASSROOM-19](../R4-onda-1/R4-CLASSROOM-19.md) (pode ser lido como roteiro).

**Arquivos** (`js/instructor/form/`, registrados por `_form.php` ≈L10–13 com `registerScriptFile` ×4, `POS_END`):
- `_initialization.js` (88): `ready`, um `$.ajax` (≈L58) com a variável **global** `GET_INSTITUTIONS` definida pela view (≈L16, via `$this->createUrl('instructor/getInstitutions')`, rota sem `default`: ver o card 02);
- `functions.js` (124): **5 `?r=` literais** (a catraca conta 5): `instructor/default/getCity` (×2, ≈L21 e ≈L59), `getinstitution` (≈L77), `getclassrooms` (≈L100) e o link montado com `window.location.host + '?r=classroom/default/update&id=...'` (≈L111), mais `jquery_legacy` 1;
- `pagination.js` (139): a navegação anterior/próximo entre as abas (`.tab-instructor li a`, `ul.tab-instructor li.active`, `div.active`, `.prev`/`.next`); **confirme se há código vivo** (o trecho lido não é comentário, diferente do da turma);
- `validations.js` (690) e o envio: card 23.

**O `_form.php` tem**, além do HTML, quatro opções **`'ajax'` do Yii** em campos do `CActiveForm` (≈L721, CEP: `Instructor/getcitybycep` com `success => updateCep(data)`; ≈L1409, ≈L1648 e ≈L1863, curso superior: `instructor/getCourses&tdid=N`, com `success` que preenche o select de curso). O Yii os transforma em **scripts inline gerados pelo `CClientScript`** que chamam funções globais (`updateCep` e o preenchimento de curso): apagar os arquivos sem tirar essas opções **quebra** CEP e curso (a dependência escondida, a mesma do `turn` do R4-CLASSROOM-19). E o `<script>` inline do fim (≈L2049–2064) define globais (`formInstructorIdentification`, `formInstructorvariableData`, `filter`, `actualFilter`, `id`, ...).

**Rotas que omitem `default`** (`Instructor/getcitybycep`, `instructor/getCourses`, `instructor/getInstitutions`): se o card 02/19 confirmar que **não resolvem**, a migração usa `url(DEFAULT_GETCITYBYCEP)`/`DEFAULT_GETCOURSES`/`DEFAULT_GETINSTITUTIONS` de `frontend/routes/instructor.js` (que **resolvem**) e isso **corrige** CEP, curso e instituição: registre como diferença aprovada. Se já resolvem, só troca o mecanismo.

**Código a conferir antes de migrar:** `GET_INSTITUTIONS`, `getInstitutions` (busca com `q`), `getInstitution` (por UF) e `getClassrooms` (aba Turmas) estão em uso? `git grep` de cada nome em `app themes js frontend`. **Catraca** (`metrics/baseline/instructor.json`): `_form.php` com `inline_script` 2, `register_script_file` 4, `js_toplevel` 5, `inline_handler` 1, `inline_style` 7 e `bs2_*` (os de CSS são dos cards 27 e 28); `functions.js` `route_literal` 5 e `jquery_legacy` 1, `js_toplevel` 4; `_initialization.js` `js_toplevel` 1. Confira com `php scripts/frontend-metrics --module=instructor`.

## Objetivo
Todo o JS do formulário, exceto a validação e o envio, em `frontend/pages/instructor/`, no padrão `registerEntry`/`onPage`/`jsonScript`, sem global, sem `?r=` literal e sem opção `'ajax'` do Yii.

## Passos
1. **Rede:** confirme verdes os fluxos de criar e editar do card 19 (inclusive CEP e curso), e **registre o que quebra hoje** (as rotas sem `default`).
2. **Estrutura:** `frontend/pages/instructor/form.js` (`onPage('instructor/form', (root, config) => initForm(root, config))`) e módulos em `shared/` (abas, endereço, instituição e curso, turmas do professor, ponto de extensão para a validação do card 23). Eventos **delegados** a partir de `root`; `shared/` e `*.test.js` não são entradas do Vite.
3. **View:** `TFrontend::registerEntry('pages/instructor/form.js')` no lugar dos `registerScriptFile` de `_initialization`, `functions` e `pagination` (**o `validations.js` continua registrado até o card 23**: o `registerEntry` e o `registerScriptFile` convivem, sem acordo implícito de ordem; o `form.js` expõe só o que o legado ainda lê, **numa única ponte nomeada e com prazo** no card 23: `formInstructorIdentification` e `formInstructorvariableData`, os prefixos de seletor que o `validations.js` usa); `data-page="instructor/form"` no `#mainPage` de `create.php` e `update.php`; os dados num `TFrontend::jsonScript('instructor-form', [...])` (URLs por `url()`, ids dos campos); remova o `<script>` inline do fim **por inteiro** e a `var GET_INSTITUTIONS` (use `jsonScript`, nunca `CHtml::script`; `JSON_HEX_*` já vem do helper). **Troque as quatro opções `'ajax'`** por `change`/`blur` delegados no entry (CEP e os três cursos), chamando as mesmas rotas e reproduzindo o `success` de hoje.
4. **Troque, uma categoria por vez** (rode o spec a cada uma): POST de `?r=` por `core/http` com `url(ROTA)` (`DEFAULT_GETCITY`, `DEFAULT_GETCITYBYCEP`, `DEFAULT_GETINSTITUTION`, `DEFAULT_GETINSTITUTIONS`, `DEFAULT_GETCOURSES`, `DEFAULT_GETCLASSROOMS`); `$.ajax`/`.success` por `await`/`try/finally`; HTML por concatenação (`<option>`, cartões de turma `t-cards`) por `new Option`/`html` (**escape do nome da turma e da disciplina**); o link `classroom/default/update` por `url('classroom/default/update', { id })` (rota de outro módulo: `frontend/routes/classroom.js`, read-only); `DOMPurify` global por `core/html.js`; os `<option>` que o servidor devolve em HTML (`getCity`, `getCourses`) são lidos como texto e inseridos com a guarda de `core/html.js`.
5. **Preserve o que parece defeito** e registre no Handoff: as abas por `li`/`div.active` (confirme a lógica em `pagination.js`), o `updateCep(data)` (UF e cidade preenchidas por `change` em cascata) e o que o spec mostrar.
6. **jQuery UI, select2 e Bootstrap `.tab`/`.modal`:** continuam como vendor; acrescente os tipos que faltarem a `frontend/types/plugins.d.ts` (arquivo compartilhado: **rebase antes do PR**).
7. **Testes (Vitest + jsdom):** troca de aba (anterior/próximo), cidade por UF e por CEP (com `core/http` simulado), instituição por UF e curso por área, turmas do professor (com escape). Padrão de `frontend/pages/macete/*.test.js`.
8. **Remova do legado** `js/instructor/form/_initialization.js`, `functions.js` e `pagination.js` (e **não** o `validations.js`), depois de `git grep` por qualquer referência (inclusive `$.getScript` e caminhos concatenados), do spec verde e da **aprovação humana registrada no Handoff**. O `_form.php` e o `create.php`/`update.php` que os registravam estão no `write_scope`. Se uma função do `validations.js` ainda chamar `getCity`, `updateCep` ou outra do legado, mantenha uma **ponte nomeada** em `shared/legacy-bridge-form.js` (registrando-a para o card 23 remover).
9. **Catraca:** `composer front:metrics:update -- --module=instructor`, commite `metrics/baseline/instructor.json` e `npm run lint:prune`; **rebase antes do PR** (arquivos compartilhados com os outros cards de JS e CSS do módulo e dos demais).

## Fora de escopo
- A validação e o envio (`validations.js`, card 23), o servidor, o CSS, `style=` e Bootstrap 2 (cards 27 e 28).
- A lista de vínculos (`_history.php`: só o `<script>` ou `onclick` que ele tiver, se houver) e o `printHistory`.
- Trocar select2, jQuery UI ou a estrutura de abas do Bootstrap.

## Critérios de aceite
- [ ] Criar e editar professor passam como antes (CEP, cidade, instituição, curso, turmas, abas); o que estava quebrado por rota sem `default` está registrado como diferença aprovada.
- [ ] Nenhum `window.*`, `?r=`, `registerScriptFile` (menos o `validations.js`, até o card 23) nem opção `'ajax'` em `_form.php`; o `<script>` inline do fim sumiu.
- [ ] A catraca caiu; os arquivos apagados têm aprovação registrada; a ponte (se houver) está listada para o card 23.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|'ajax' *=>" -- frontend/pages/instructor app/modules/instructor/views/default/_form.php   # esperado: sem resultados
php scripts/frontend-metrics --module=instructor                       # esperado: sem violação
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-22 --base=origin/docs/plano-modernizacao
```
Testes de navegador: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação).

## Handoff
_Preenchido por quem executar._
