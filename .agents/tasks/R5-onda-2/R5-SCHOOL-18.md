---
id: R5-SCHOOL-18
title: "school (JS-1): migrar o formulário da escola (dados, máscaras, validação e consultas) para frontend/pages/school/form e apagar o JS antigo do módulo"
release: R5
module: school
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-17, R3-MACETE-01]
size: G
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 2, pacote JS)"
write_scope:
  - frontend/pages/school/form.js
  - frontend/pages/school/form.test.js
  - frontend/pages/school/shared/**
  - frontend/types/plugins.d.ts
  - app/modules/school/views/school/_form.php
  - app/modules/school/views/school/create.php
  - app/modules/school/views/school/update.php
  - app/modules/school/SchoolModule.php
  - app/modules/school/resources/js/form/_initialization.js
  - app/modules/school/resources/js/form/functions.js
  - app/modules/school/resources/js/form/validations.js
  - app/modules/school/resources/js/form/pagination.js
  - metrics/baseline/school.json
  - eslint-suppressions.json
  - tests/Integration/School/Security/SchoolViewContractTest.php
  - tests/e2e/specs/__snapshots__/school-*
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/school.js
  - frontend/routes/student.js
  - frontend/routes/instructor.js
  - frontend/pages/macete/**
  - frontend/pages/classroom/**
  - app/components/utils/TFrontend.php
  - tests/e2e/specs/school.spec.ts
  - tests/e2e/specs/school-flows.spec.ts
  - app/modules/school/resources/js/form/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/school/controllers/SchoolController.php
  - js/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "Playwright (com URL, credenciais e aprovação): fluxos de criar e editar escola e telas do formulário passam como antes, sem pageerror nem console.error, visual sem diferença não aprovada"
  - "php scripts/frontend-metrics --module=school   (zero route_literal, zero register_script_file e zero inline_script em _form.php; js_toplevel em queda)"
  - "git grep -nE '\\?r=|registerScriptFile' -- frontend/pages/school app/modules/school/views/school/_form.php   (sem resultados)"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-18 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-18: school (JS-1): migrar o formulário da escola (dados, máscaras, validação e consultas) para frontend/pages/school/form e apagar o JS antigo do módulo

## Contexto
**Pré-condição:** o card de testes E2E (R5-SCHOOL-17) está mesclado: ele grava os snapshots-base e os fluxos que provam que a migração não mudou o comportamento. As linhas e os números são da árvore de 2026-12-15 (`php scripts/frontend-metrics --module=school`); **confira** antes de começar cada card e guarde o antes e o depois, por métrica e por arquivo, no Handoff.

Primeiro card de JS do [R5-SCHOOL](R5-SCHOOL.md) e o maior: o formulário de criar e editar escola (`create.php` e `update.php` renderizam `_form.php`, **4652 linhas** e cerca de 270 KB: o épico não citava o tamanho). Segue o padrão do MACETE ([R3-MACETE-01](../R3-api-m2m-e-front/R3-MACETE-01.md)), o piloto do classroom ([R4-CLASSROOM-19](../R4-onda-1/R4-CLASSROOM-19.md), `frontend/pages/classroom/`) e a rede do [R5-SCHOOL-17](R5-SCHOOL-17.md). As salas (JS inline do modal) ficam para o card 19.

**Arquivos** (`app/modules/school/resources/js/form/`, **publicados** por `SchoolModule::init()` em `baseScriptUrl` e registrados por `_form.php` L8–14, `registerScriptFile` ×4, `POS_END`):
- `_initialization.js` (44): mostra ou esconde `.last` conforme `window.location.search.includes("update")` (comportamento **frágil que se preserva**: URL com `update` mostra o botão Salvar), máscara de CPF do gestor, cliques do logo (`.upload-logo-button` abre o `input[type=file]`; `change` mostra o nome) e o reset das datas.
- `functions.js` (253): `?r=school/school/getmanagercities` literal (L43, o único `route_literal` da catraca), campos que aparecem e somem por checkbox e `select` (nacionalidade do gestor, filiação, dependência administrativa, escola vinculada, locais de funcionamento, internet, equipamentos, etc.).
- `validations.js` (448): validações de `focusout` (nome, CEP e INEP, DDD, telefones, e-mail, CPF e nome do gestor, contadores) e o `.save-school-button` (L247 em diante: junta as mensagens em `.school-error` e envia o formulário).
- `pagination.js` (165): navegação entre as abas (`.js-tab-school`, `.next`, `.prev`).

**Globais que o formulário define:** o `<script>` inline de `_form.php` L4598–4605 declara `formIdentification`, `formStructure`, `date`, `actual_year`, `initial_date` e `final_date`, usados por `_initialization.js` e `validations.js`; as funções dos arquivos legados vão para o escopo global (`getUrlVars`). Os arquivos chamam da **ponte** (`frontend/legacy-bridge`) `stringToDate`, `validateDate`, `validateNamePerson`, `addError` e `removeError`. A catraca registra `js_toplevel` 1 em `_initialization.js` e 6 em `_form.php`, `register_script_file` 4, `inline_script` 2 em `_form.php`, `dialogs` 1 e `route_literal` 1. **Confirme por `git grep` quem mais usa cada nome** antes de remover.

**Chamadas inline geradas pelo Yii (não são arquivos, mas são JS):** os `'ajax' => [...]` do `CHtml` em `_form.php` viram `jQuery.ajax` no cliente: CEP (L535, `instructor/default/getCityByCep`, com `success` que preenche UF e cidade), UF (L593, `school/school/updateUfDependencies`, preenche órgão regional e cidade) e cidade (L675, `updateCityDependencies`, preenche distrito) e a nacionalidade do gestor (L2758, `student/student/getnations`, `update`). **Migre os quatro para o entry** (os `'ajax'` saem do `CHtml`; a ordem e o `setTimeout(500)` do CEP **se preservam**); as rotas vêm de `frontend/routes/school.js`, `student.js` e `instructor.js` (geradas; não edite), e se uma rota não existir lá, **pare** e registre (regere as rotas do módulo dono em card próprio).

**Reaproveitar:** `frontend/validators/` já tem `cpf`, `cep`, `educacenso` (INEP), `person-name`, `date`; o `validations.js` deve passar a usá-los (como o classroom), sem mudar as mensagens.

**Apagar o legado exige duas coisas** (lição da onda 1): (a) o `_form.php` que registra os quatro arquivos entra no `write_scope` (troca `registerScriptFile` por `TFrontend::registerEntry('pages/school/form.js')` e as variáveis por `TFrontend::jsonScript('school-form-config', [...])`); (b) como o módulo publica `resources/` e a única coisa lá é esse JS, **apagar os quatro arquivos esvazia a pasta** e o `SchoolModule::init()` quebraria no `publish` (diretório inexistente): o `SchoolModule.php` entra no `write_scope` e perde o `baseScriptUrl` e o `publish` (conferir por `git grep baseScriptUrl` que nenhuma view de `school` o usa além de `_form.php`).

## Objetivo
O formulário da escola roda de `frontend/pages/school/form.js`, sem global novo, sem `?r=` literal, sem `<script>` de dados e sem o JS do módulo.

## Passos
1. **Meça antes** (`php scripts/frontend-metrics --module=school`) e guarde no Handoff por métrica e por arquivo.
2. **Rede:** os specs do card 17 passam **antes** de mexer (`npx playwright test --project=smoke school`, com URL, credenciais e aprovação).
3. **Entry** `frontend/pages/school/form.js` (`onPage`, no padrão do MACETE e do classroom) com os módulos de `frontend/pages/school/shared/` (campos que aparecem e somem, abas, validação, logo, consultas em cascata) e teste Vitest (`form.test.js`) dos módulos puros: abas, máscara, `window.location.search.includes('update')`.
4. **Dados e rotas:** `TFrontend::jsonScript('school-form-config', [...])` substitui as seis variáveis do `<script>` inline; as quatro chamadas `'ajax'` do `CHtml` e o `$.ajax` de `getmanagercities` passam a usar `core/http` e as rotas geradas.
5. **`_form.php`, `create.php` e `update.php`:** `registerEntry` no lugar dos quatro `registerScriptFile` e dos `<script>` inline de dados (**o `<script>` do modal de salas, L4607–4653, fica para o card 19**). **Preserve** classes e ids que o spec e o CSS usam: `.js-tab-school`, `.next`, `.prev`, `.last`, `.save-school-button`, `.school-error`, `.upload-logo-button`, `.uploaded-logo-name`, `#school-rooms`.
6. **Apagar o legado — aprovação humana explícita:** **antes de apagar** `_initialization.js`, `functions.js`, `validations.js` e `pagination.js` e de tirar o `publish` do `SchoolModule`, registre no Handoff o `git grep` de cada função e o spec verde, e **peça a aprovação da pessoa responsável** (obrigatória neste card). Depois: `git rm` dos quatro e a edição do `SchoolModule.php`.
7. **Catraca e supressões:** `composer front:metrics:update -- --module=school` (só grava sem violação), `metrics/baseline/school.json` e `eslint-suppressions.json` (remova as entradas dos quatro arquivos apagados). **Arquivos compartilhados:** `metrics/baseline/school.json` (editado por todos os cards de JS e CSS, em série pela `depends_on`), `eslint-suppressions.json` e `frontend/types/plugins.d.ts` (também editados por cards de outros módulos): **faça merge da base antes do PR** e não deixe a baseline divergir.
8. **Testes de texto:** `SchoolViewContractTest` confere que `_form.php` não tem `registerScriptFile` nem `<script>` de dados e que cita o entry; **os testes que leem a view ficam no `write_scope`**, e os snapshots `school-*` só mudam por decisão de uma pessoa (diferença visual = corrigir o código, não regravar).
9. **Handoff:** catraca por arquivo (antes e depois), globais removidos, o `git grep` que provou o código morto, o resultado do Playwright e o rollback (reverter o commit restaura os quatro arquivos e o `publish`).

## Fora de escopo
- O modal de salas e seu `<script>` (card 19), as telas de impressão (card 22), o CSS (cards 20, 21 e 23).
- Mudar regra de validação ou mensagem (preserva-se o texto); corrigir o `includes('update')`.
- `frontend/routes/*.js` e `app/modules/*/*Routes.php` (gerados; se faltar rota, é card do módulo dono).

## Critérios de aceite
- [ ] O formulário (criar e editar) funciona igual: abas, validação, máscaras, cascata UF/cidade/distrito e logo, conferido pelos specs do card 17.
- [ ] Zero `?r=` literal, zero `registerScriptFile` e zero `<script>` de dados em `_form.php`; `js_toplevel` e `inline_script` em queda na catraca.
- [ ] Os quatro arquivos de `app/modules/school/resources/js/form/` e o `publish` do `SchoolModule` não existem mais, com a aprovação humana registrada no Handoff.
- [ ] `npm run lint && npm run typecheck && npm test && npm run build` e `npm run entries:check` verdes; visual sem diferença não aprovada.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build
npm run entries:check
php scripts/frontend-metrics --module=school          # esperado: sem violação
git grep -nE "\?r=|registerScriptFile" -- frontend/pages/school app/modules/school/views/school/_form.php   # esperado: sem resultados
```
Playwright (smoke e visual de `school`): `.agents/rules/e2e-testing.md` (URL, credenciais e aprovação; imagem oficial).

## Handoff
_Preenchido por quem executar._
