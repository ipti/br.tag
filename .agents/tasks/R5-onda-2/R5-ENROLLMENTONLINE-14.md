---
id: R5-ENROLLMENTONLINE-14
title: "enrollmentonline (JS-1): migrar o JS do formulário da pré-matrícula (create e update) para frontend/pages/enrollmentonline/form.js"
release: R5
module: enrollmentonline
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-ENROLLMENTONLINE-13, R3-MACETE-01]
size: G
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F2 jQuery explícito no enrollmentonline, F4) e seção 8.6 (onda 2, pacote JS)"
write_scope:
  - frontend/pages/enrollmentonline/form.js
  - frontend/pages/enrollmentonline/form.test.js
  - frontend/pages/enrollmentonline/shared/**
  - frontend/types/plugins.d.ts
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/_form.php
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/create.php
  - app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/update.php
  - metrics/baseline/enrollmentonline.json
  - eslint-suppressions.json
  - tests/Integration/EnrollmentOnline/Security/PublicFormCsrfTest.php
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/enrollmentonline.js
  - frontend/pages/macete/**
  - frontend/pages/student/**
  - frontend/pages/classroom/**
  - app/components/utils/TFrontend.php
  - app/modules/enrollmentonline/resources/**
  - app/modules/enrollmentonline/layouts/enrollmentonline.php
  - tests/e2e/specs/enrollmentonline.spec.ts
  - tests/e2e/specs/enrollmentonline-flows.spec.ts
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/enrollmentonline/controllers/**
acceptance:
  - "npm run test (Vitest de frontend/pages/enrollmentonline/form.test.js verde)"
  - "npm run lint && npm run typecheck (sem erros; eslint-suppressions.json só diminui)"
  - "php scripts/frontend-metrics --module=enrollmentonline (route_literal e js_toplevel do form em queda, sem violação)"
  - "git grep -n \"?r=\" -- frontend/pages/enrollmentonline app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/_form.php   (sem resultados)"
  - "Playwright smoke e visual de enrollmentonline (com URL, credenciais e aprovação): sem diferença não aprovada nem pageerror"
  - "php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-14 --base=origin/docs/plano-modernizacao"
---

# R5-ENROLLMENTONLINE-14: enrollmentonline (JS-1): migrar o JS do formulário da pré-matrícula (create e update) para frontend/pages/enrollmentonline/form.js

## Contexto
A tela do formulário (`_form.php`, 651 linhas, usada por `create.php` e `update.php`) registra **três scripts clássicos** do módulo (`registerScriptFile` ≈L8–10): `resources/functions.js` (246 linhas), `validations.js` (98) e `pagination.js` (68), publicados por `EnrollmentonlineModule::init` (`baseScriptUrl`). Este card migra tudo o que **a página do formulário** usa para um entry `frontend/pages/enrollmentonline/form.js` (padrão de `frontend/pages/macete/`, `student/` e `classroom/`; skill `tag-js-page-migration`), registrado por `TFrontend::registerEntry('pages/enrollmentonline/form.js')`. O JS da **lista de pedidos** (`index.php`, filtro de situação) e a **remoção da pasta `resources/`** ficam para o [card 15](R5-ENROLLMENTONLINE-15.md); durante este card `functions.js` continua existindo, só que **só o `index.php` o registra** (os três arquivos continuam publicados).

**O que o JS faz hoje (conferido; as globais e os `?r=` vêm do código atual):**
- `functions.js`: máscaras de CPF, CEP e telefone (`.js-cpf-mask`, `.js-cep-mask`, `.js-tel-mask`, ≈L1–9, **no topo, fora do `ready`**); select2 e `hideFiliationFields` (campos de pai e mãe obrigatórios quando `js-filiation-select` = `1`); `getCitiesByState` (POST `?r=enrollmentonline/Enrollmentonlinestudentidentification/getCities`, ≈L43; no `update`, reposiciona a cidade pelo `#edcenso-city-fk-hidden`, olhando `window.location.search.includes("update")`); troca de etapa (POST `getSchools`, ≈L66, preenche os três selects de escola); impede a mesma escola em duas opções (`.js-alert`); nacionalidade (`.js-nationality-select`: país fixo 76 para brasileiro e naturalizado); troca de evento (POST `?r=enrollmentonline/EnrollmentOnlinePreEnrollmentEventOnline/getPreEnrollmentStages`, ≈L232, preenche `.js-stage`); **confirmar matrícula** (`.js-confirm-enrollment`, `confirm()`, POST `confirmEnrollment`, ≈L110, monta o link `?r=classroom/default/update&id=` com `result.data.classroomId` e `DOMPurify.sanitize`) e **rejeitar** (`.js-rejected-enrollment`, POST `rejectEnrollment`, ≈L157, mostra `#loading-popup`). **7 literais `?r=` ao todo** (6 nas rotas do módulo e 1 para `classroom/default/update`): troque todos pelo `url()` das rotas geradas (`frontend/routes/enrollmentonline.js` e `frontend/routes/classroom.js`).
- `validations.js`: o submit do `form` valida `.js-field-required` (a lista de campos vira `.js-alert` com os nomes dos rótulos), senha com mínimo de 6 e confirmação igual; botões de mostrar/ocultar senha (`#showPassword`, `#showPasswordConfirm`, trocando `t-icon-eye` e `t-icon-eye_hash`). **Defeito:** as linhas ≈L78–98 usam a variável `form` (`$(form + 'password')`, `$('#Confirm')...`) e as funções `validatePassword`, `addError` e `removeError`; **`form` não está definido** em nenhum arquivo do repositório (a ponte legada traz `addError` e afins, mas não `form`), então o script lança `ReferenceError` ao carregar nesse ponto e os dois `focusout` de senha **nunca funcionam**. O E2E (card 13) não depende deles.
- `pagination.js`: as abas do formulário (`tabs` global, `changeTab`, `change2nextTab`, `change2prevTab`, botões `.next`/`.prev`, `.last` aparecendo só na última aba ou no `update`) e um `console.log` esquecido.
- **Dependências escondidas:** `$`/`jQuery` (o layout carrega jQuery explícito desde o R2-FRONT-04), os plugins `mask`, `select2` v3 (`select2("val")`) e `DOMPurify` (global do layout, `purify.min.js`), `confirm()` nativo, `initDatatable()` da ponte (só no `index`), as classes `t-icon-eye*` e `loading-popup` do CSS. O texto do aviso de CSRF não aparece aqui; o token vem do `<meta name="csrf-token">` do layout e a ponte o envia em `$.ajax` POST (R2-SEC-03/R3-FRONT-04).
- **Respostas de erro (4xx):** os POST AJAX de confirmar e rejeitar só têm `success`; com os cards 01 e 11 o servidor responde 4xx para perfil, pedido ou turma inválidos, e a tela **fica sem aviso**. Este card acrescenta o tratamento de erro (mensagem em `.js-alert-enrollment-online`, com o texto do JSON de erro quando houver); é a única mudança de comportamento prevista e vai para o Handoff.

## Objetivo
O formulário da pré-matrícula roda de um módulo ES em `frontend/pages/enrollmentonline/`, sem global novo, sem `?r=` literal e com o mesmo comportamento na tela.

## Passos
1. **Meça antes:** `php scripts/frontend-metrics --module=enrollmentonline` (guarde por arquivo no Handoff).
2. **Rede:** confirme que os fluxos do card 13 passam **antes** de mexer (com URL, credenciais e aprovação).
3. **Entry** `frontend/pages/enrollmentonline/form.js` (e módulos em `shared/` se passar de ≈250 linhas: `masks`, `filiation`, `schools`, `password`, `tabs`, `management-actions`), com `onPage` e o padrão de `frontend/pages/student/student-form.js`: `import { url } from '../../routes/enrollmentonline.js'` (e `classroom.js`), `core/http` para os POST (o token CSRF vem do cabeçalho), `ui/form-errors` para as mensagens, `jsonScript` se a view precisar passar dado (hoje não precisa). Mantenha **ids e classes `js-*` do HTML**; não renomeie nada na view.
4. **Comportamentos a preservar**, um por um, com teste Vitest (`form.test.js`, jsdom, `core/http` simulado): as máscaras; filiação; cidades por UF (e reposicionar no `update`); etapa → escolas; escolas distintas; nacionalidade; evento → etapas; validação do submit (campos obrigatórios com `.js-field-required` e o rótulo, senha curta, confirmação diferente); mostrar/ocultar senha; abas; confirmar (com `confirm()` e o link da turma montado com `url('classroom/default/update', { id })` e o nome já sanitizado) e rejeitar (com `#loading-popup`). **Não** acrescente handler novo além do tratamento de erro 4xx descrito acima.
5. **O defeito de `validations.js` (`form`, `validatePassword`):** **não** o conserte nem o replique: **não migre** as linhas ≈L78–98 (nunca funcionaram) e registre no Handoff, com issue sugerida ("validar senha no `focusout` da pré-matrícula online"). A validação do submit (que funciona) migra.
6. **Views:** em `_form.php` troque os três `registerScriptFile` por `TFrontend::registerEntry('pages/enrollmentonline/form.js')` (jQuery explícito e plugins continuam vindo do layout); **não mexa** em marcação nem em `style=` (card 18). `create.php` e `update.php` só mudam se precisarem registrar o entry. O `index.php` **continua** registrando `functions.js` (o card 15 o migra). Os três `resources/*.js` **não são apagados aqui**.
7. **Catraca:** `composer front:metrics:update -- --module=enrollmentonline` (só grava sem violação), e `metrics/baseline/enrollmentonline.json` commitado. `eslint-suppressions.json` e `frontend/types/plugins.d.ts` (tipos dos plugins `mask` e `select2`, se faltarem) são arquivos **compartilhados**: **rebase antes do PR** e serialize com os outros cards de JS.
8. Confirme que o `PublicFormCsrfTest` (que lê o `_form.php`) continua verde e **ajuste-o só** se a leitura do arquivo depender de `registerScriptFile`. O `StudentIdentificationInputTest` **não** entra aqui (o card 10 o edita em paralelo e ele não lê o `_form.php`).
9. **Handoff:** catraca por arquivo (antes e depois), comportamentos preservados (com o teste que cobre cada um), defeitos anotados (`form` indefinido, `console.log`), diferenças aprovadas, resultados do Vitest e do Playwright e o rollback.

## Fora de escopo
- A lista de pedidos (`index.php`, filtro de situação) e apagar `resources/` (card 15).
- Mudar o HTML do formulário, as classes de CSS e o layout (cards 16 a 18).
- O captcha, o campo-isca (card 05) e as regras de servidor.
- Carregar jQuery no layout (já feito no R2-FRONT-04), reescrever o layout público e o Hotjar.

## Critérios de aceite
- [ ] `_form.php` não registra `functions.js`, `validations.js` nem `pagination.js`; registra só o entry.
- [ ] Zero `?r=` literal e zero global novo no entry; os comportamentos do passo 4 têm teste.
- [ ] O E2E do card 13 (formulário público e fluxos de gestão) segue verde e o visual do formulário não tem diferença não aprovada, duas execuções seguidas.
- [ ] Confirmar e rejeitar mostram o aviso de erro quando o servidor responde 4xx (única mudança de comportamento, no Handoff).
- [ ] A catraca do módulo caiu e a baseline foi commitada.

## Como verificar
```bash
npm run test -- frontend/pages/enrollmentonline    # esperado: verde
npm run lint && npm run typecheck                  # esperado: sem erro
php scripts/frontend-metrics --module=enrollmentonline    # esperado: sem violação
git grep -n "?r=" -- frontend/pages/enrollmentonline app/modules/enrollmentonline/views/enrollmentonlinestudentidentification/_form.php   # esperado: sem resultados
composer run front:build                           # esperado: build sem aviso
php scripts/check-task-scope --branch=task/R5-ENROLLMENTONLINE-14 --base=origin/docs/plano-modernizacao
```
Playwright (`--project=smoke` e `--project=visual`, filtro `enrollmentonline`): peça URL, credenciais e aprovação (`.agents/rules/e2e-testing.md`).

## Handoff
_Preenchido por quem executar._
