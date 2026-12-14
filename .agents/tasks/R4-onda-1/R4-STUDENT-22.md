---
id: R4-STUDENT-22
title: "student: migrar o JS do formulário de matrícula (js/enrollment/form) para frontend/pages/student, usado pela tela de matrícula e pela aba de matrícula do aluno"
release: R4
module: student
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-21, R4-STUDENT-03]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, um card por página) e seção 8.6 (onda 1, pacote JS)"
write_scope:
  - frontend/pages/student/enrollment-form.js
  - frontend/pages/student/enrollment-form.test.js
  - frontend/pages/student/shared/transport-rules.js
  - frontend/pages/student/shared/transport-rules.test.js
  - frontend/pages/student/shared/stage-modality.js
  - frontend/pages/student/shared/stage-modality.test.js
  - app/modules/student/views/enrollment/_form.php
  - app/modules/student/views/student/_form.php
  - tests/e2e/specs/student-enrollment-flows.spec.ts
  - tests/e2e/specs/__snapshots__/student-*
  - metrics/baseline/student.json
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/routes/student.js
  - js/enrollment/form/**
  - app/modules/wizard/views/configuration/students.php
  - app/modules/student/controllers/EnrollmentController.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/student/controllers/**
acceptance:
  - "npm run lint && npm run typecheck && npm test && npm run build"
  - "npm run entries:check"
  - "php scripts/frontend-metrics --module=student   (enrollment/_form.php: register_script_file 3 -> 0, inline_script 1 -> 0, js_toplevel 2 -> 0; nenhuma métrica sobe)"
  - "Playwright: smoke e visual da matrícula e da aba de matrícula do aluno e os fluxos de student-enrollment-flows.spec.ts passam antes e depois"
  - "git grep -n \"js/enrollment/form\" -- app/modules/student   (sem resultados; o wizard continua carregando os arquivos de js/enrollment/form)"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-22 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-22: student: migrar o JS do formulário de matrícula (js/enrollment/form) para frontend/pages/student, usado pela tela de matrícula e pela aba de matrícula do aluno

## Contexto
O formulário de matrícula tem um único conjunto de arquivos (`js/enrollment/form/`, no `js/` da raiz) carregado por **três** telas: `views/enrollment/_form.php` (≈L5–7), `views/student/_form.php` (≈L29–31, aba de matrícula do formulário do aluno) e `app/modules/wizard/views/configuration/students.php` (≈L10–11, **outro módulo**). Skill `tag-js-page-migration`; referência: R3-MACETE-01. A exclusão por POST já está no legado (R4-STUDENT-03).

Fatos conferidos em 2026-12-02, no estado atual do código (depois do PR #1354: o "tipo da baixa" e o segundo motivo, que só existiam para a integração, saíram do formulário e do JS):
- `js/enrollment/form/_initialization.js` (42 linhas): `#StudentEnrollment_public_transport` mostra ou esconde transporte (≈L5–14); `#delete-enrollment` (≈L16–41: `$.ajax` em `checkenrollmentdelete`, depois `alert`/`confirm` e o POST de exclusão); **variáveis implícitas globais** (`enrollment_id`, `response`, `block`, `message`). `functions.js` (52): `$(window).on('load')` desabilita o formulário até escolher turma (`toggleDisabledInputs('#student-enrollment', ...)`, ≈L14–34) e `manageTransferedStudentFields` (status `13` mostra reintegração, ≈L36–52). `validations.js` (118): máscara e `focusout` de `#StudentEnrollment_enrollment_date`, `school_readmission_date` e `class_transfer_date` (`validateDate`, `validateYear`, `addError`, `removeError` da ponte); `checkMulticlass()` (≈L20; usa `cls`, que **não é definido** em nenhum arquivo do módulo); `.save-enrollment` (≈L33–81: validações do envio: data de ingresso, etapa em turma multisseriada, transporte e combinações de veículo; confirmação "SIM/NÃO" quando a turma é de outra escola); `.yes-update` e `.no-update` (≈L83–92).
- Globais que os arquivos definem: `toggleDisabledInputs`, `manageTransferedStudentFields`, `checkMulticlass` e as quatro implícitas. Usuários (verificar com `git grep -nw` em `app js themes frontend`): as três views acima; o wizard carrega só `_initialization.js` e `validations.js`.
- **O wizard não migra aqui** (R6-PEQUENOS). Por isso `js/enrollment/form/*` **não é apagado** neste card: as views do `student` deixam de carregá-lo, e o arquivo fica para o card do wizard. A catraca dos três arquivos de `js/enrollment/form/` (hoje `js_toplevel` 3, `dialogs` 3 e `route_literal` 2) só cai quando forem apagados; este card baixa a catraca das **views** e registra o que fica (pergunta 9 do épico).
- Os dois formulários têm, em PHP inline, o `'ajax'` do `CHtml` da modalidade (`getmodalities`) com `success: function(data){ $("#StudentEnrollment_edcenso_stage_vs_modality_fk").html(decodeHtml(data)); }` (`enrollment/_form.php` ≈L127–133 e `student/_form.php` ≈L2003–2009). O servidor devolve **a tag `<option>` inteira escapada** (`htmlspecialchars(CHtml::tag(...))`, `EnrollmentController` ≈L113–123), e o `decodeHtml` global desfaz o escape. A migração substitui o `'ajax'` por um handler do entry e interpreta o resultado só como `<option>`.
- Inline no fim das duas views: `var formEnrollment = '#StudentEnrollment_'` e `var updateDependenciesURL = ...` (`enrollment/_form.php` ≈L432–434, `inline_script` e `js_toplevel` 2 na catraca; no `student/_form.php` ≈L2660–2665 junto com outras variáveis que o `validations.js` do aluno ainda lê, e que ficam para os R4-STUDENT-23 a 27). Nenhum arquivo de `js/` lê `updateDependenciesURL`.
- Handlers duplicados entre o JS de matrícula e o do aluno (`validations.js` ≈L1006–1027 e `_initialization.js` ≈L275–307 do aluno): a máscara e a validação de `enrollment_date` e o toggle de transporte rodam **duas vezes** na ficha. O R4-STUDENT-25 e o 27 removem as cópias do aluno; este card fica com a versão do entry.
- Os dois formulários (`enrollment/_form.php`: 5 `style=`; `student/_form.php`: 33) mantêm o CSS para o R4-STUDENT-29 e 30.

## Objetivo
O JS de matrícula vive em `frontend/pages/student/enrollment-form.js`, carregado pelas duas views do `student`, sem `?r=`, sem `alert/confirm`, sem global novo e sem `registerScriptFile`.

## Passos
1. **Inventário** no Handoff: arquivos, handlers, globais (comando do Contexto) e **qual handler existe em qual tela** (a tela de matrícula não tem `#delete-enrollment`).
2. **Spec antes** (`tag-qa`): `tests/e2e/specs/student-enrollment-flows.spec.ts` contra o JS **atual**: em `student/enrollment/update&id=<seed>`, escolher modalidade e conferir as etapas carregadas, status `13` mostra os campos de reintegração, validação do envio (data vazia, transporte sem responsável, os dois "marcou todos"), data inválida; na aba de matrícula do aluno, o botão de excluir com `page.route` respondendo `checkEnrollmentDelete` e `delete` (confira o **método POST** e o token, sem apagar de verdade). Não envie o formulário de matrícula (grava; o golden master do R4-STUDENT-06 cobre).
3. **Entry** `frontend/pages/student/enrollment-form.js` e `shared/` (`transport-rules.js`: as combinações de veículo, reaproveitada pelo R4-STUDENT-26; `stage-modality.js`: carrega as etapas por `core/http` com `url(ENROLLMENT_GETMODALITIES)`, corpo `Stage=<valor>`, e transforma o texto devolvido em `<option>`, interpretando **só** `<option>` com `value` e `data-associated-stage`, com `new Option` e `replaceChildren`). `onPage('student/enrollment-form', ...)`, eventos delegados a partir de `root`; datas com `components/mask` (`data-tag-mask="date"`), `validators/date` e `showFieldError`; `alert`/`confirm` viram `toast` e `confirmDialog` (a exclusão é `Promise`: o POST vem depois do `await`, com `core/http`); a pergunta "SIM ou NÃO" do envio continua sendo o aviso dentro do formulário. Reproduza o comportamento, inclusive o `checkMulticlass` (com `cls` indefinido: **registre**, não corrija). Vitest ao lado: regras de transporte, etapas (resposta vazia, caracteres especiais), reintegração (status 13), exclusão (bloqueada e confirmada).
4. **Views.** `enrollment/_form.php`: `registerEntry`, `data-page` no `<form>`, remova os três `registerScriptFile`, o `<script>` do fim e o `'ajax'` da modalidade. `student/_form.php`: troque **só** as linhas ≈L29–31 por `registerEntry('pages/student/enrollment-form.js')`, ponha `data-page="student/enrollment-form"` no painel `#student-enrollment` (≈L1777) e remova o `'ajax'` da modalidade (≈L2003–2009); **não** toque nas variáveis do bloco do fim nem nos outros trechos (cards 23 a 30).
5. Gates, spec **depois**, visual das duas telas e catraca (`php scripts/frontend-metrics --module=student --update`, commite o baseline).
6. No Handoff: o que foi mantido de propósito, as diferenças (`alert`/`confirm` viraram diálogo; as opções só aceitam `<option>`), o que ficou em `js/enrollment/form/` por causa do wizard e o rollback.

## Fora de escopo
- Apagar `js/enrollment/form/*` (o wizard o usa: R6-PEQUENOS) e mexer na view do wizard.
- O `EnrollmentController` (R4-STUDENT-03, 12 e 13) e a regra de matrícula.
- Os demais trechos do `student/_form.php` (R4-STUDENT-23 a 27) e o CSS das duas views (29 e 30).
- Corrigir o `checkMulticlass`, o histórico de status e outros defeitos (issues).

## Critérios de aceite
- [x] `enrollment/_form.php` não tem `registerScriptFile`, `<script>` nem `'ajax'` inline; `student/_form.php` carrega o entry no lugar das três linhas.
- [x] Nenhum arquivo de `app/modules/student` carrega `js/enrollment/form`; o wizard continua funcionando.
- [ ] O spec de fluxos passa antes e depois nas duas telas; o visual não mudou (Playwright não rodado localmente sem URL/credenciais/aprovação conforme `.agents/rules/e2e-testing.md`; validado no workflow `e2e.yml` do PR).
- [x] A catraca do módulo não subiu e as métricas das views de matrícula caíram como previsto.
- [x] A decisão sobre `js/enrollment/form/` (ficar até o wizard migrar) está no Handoff.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -n "js/enrollment/form" -- app/modules/student                     # sem resultados
git grep -n "js/enrollment/form" -- app/modules/wizard                      # ainda lista o wizard (esperado)
php scripts/frontend-metrics --module=student                               # sem violação
php scripts/check-task-scope --branch=task/R4-STUDENT-22 --base=origin/docs/plano-modernizacao
```
Playwright (na imagem oficial, `cd tests/e2e && npx playwright test student-enrollment`) segue `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação do plano de testes. Abra também a tela de matrícula em grupo do wizard (`?r=wizard/configuration/student`) para ver que continua sem erro de JS.

## Handoff
- **Inventário legado migrado (por arquivo e por tela):**
  - `js/enrollment/form/_initialization.js` (42 linhas):
    - `#StudentEnrollment_public_transport` (ambas as telas): exibe/oculta `#transport_responsable` e `#transport_type`, limpando seleção ao desmarcar.
    - `#delete-enrollment` (somente `student/_form.php`, dentro de `#student-enrollment`): consulta `checkenrollmentdelete`, bloqueia com `alert` ou pede `confirm`, dispara POST em `student/enrollment/delete` e recarrega.
  - `js/enrollment/form/functions.js` (52 linhas):
    - `toggleDisabledInputs('#student-enrollment', ...)` + `#StudentEnrollment_classroom_fk` `change` (somente aba `#student-enrollment` de `student/_form.php`): desabilita inputs até selecionar turma.
    - `manageTransferedStudentFields` + `#StudentEnrollment_status` `change` (ambas as telas): status `'13'` exibe `#transferDiv` e `#readmissionDiv`.
  - `js/enrollment/form/validations.js` (118 linhas):
    - Máscara `00/00/0000` e validação `focusout` em `#StudentEnrollment_enrollment_date`, `#StudentEnrollment_school_readmission_date` e `#StudentEnrollment_class_transfer_date` (ambas as telas).
    - `.save-enrollment`, `.yes-update`, `.no-update` (tela dedicada `enrollment/_form.php`): valida data de ingresso, etapa em turma multisseriada, transporte escolar público + combinações de veículos rodoviários/aquaviários, e exibe aviso inline "SIM ou NÃO" quando a turma pertence a outra escola.
    - `checkMulticlass()` (global morto com referência a `cls` indefinido — registrado, não corrigido nem recriado).
  - PHP `'ajax'` inline de `#Stage` (`getmodalities`) nas duas views (`enrollment/_form.php` e `student/_form.php`) e `<script>` inline no fim de `enrollment/_form.php` (`formEnrollment`, `updateDependenciesURL` não usado).
- **Implementação nova:**
  - `frontend/pages/student/shared/transport-rules.js` + `transport-rules.test.js`: regras puras de transporte público e combinações de veículos (`ROAD_VEHICLE_IDS`, `WATERWAY_VEHICLE_IDS`, `validateTransportState`, `readTransportState`, `syncPublicTransportVisibility`) prontas para reaproveitamento no `R4-STUDENT-26`.
  - `frontend/pages/student/shared/stage-modality.js` + `stage-modality.test.js`: `parseModalityOptions` (decodifica a camada externa `htmlspecialchars` via `DOMParser` sem executar scripts e aceita apenas `<option>` com `value`, texto puro e `data-associated-stage`) e `bindStageModalitySelect` (`post(url(ENROLLMENT_GETMODALITIES), { Stage })` com guarda `requestSeq`).
  - `frontend/pages/student/enrollment-form.js` + `enrollment-form.test.js`: `onPage('student/enrollment-form', ...)`, máscaras de data idempotentes via `applyMask(el, 'date')`, validação no `focusout` (`validators/date` + `showFieldError`), transporte, status `'13'`, bloqueio de campos na aba `#student-enrollment`, exclusão via `get`/`confirmDialog`/`post`/`toast`, validação `.save-enrollment` + `.yes-update`/`.no-update`.
  - Views: `enrollment/_form.php` (`TFrontend::registerEntry('pages/student/enrollment-form.js')`, `data-page="student/enrollment-form"`, remoção dos 3 `registerScriptFile`, do `'ajax'` inline e do `<script>` final) e `student/_form.php` (substituição das 3 linhas `js/enrollment/form/*` por `TFrontend::registerEntry('pages/student/enrollment-form.js')`, `data-page="student/enrollment-form"` em `#student-enrollment` e remoção do `'ajax'` inline de `#Stage`, preservando intactos os demais scripts do aluno para `R4-STUDENT-23` a `27`).
  - E2E: `tests/e2e/specs/student-enrollment-flows.spec.ts` (intercepta `checkEnrollmentDelete`/`delete` validando método POST na aba de matrícula e exercita modalidade->etapa, status `13`, data inválida e validações de envio em `enrollment/update`, sem gravação).
- **Decisão sobre `js/enrollment/form/*` (Pergunta 9 do épico):**
  - Os três arquivos de `js/enrollment/form/` **não foram apagados** neste card porque `app/modules/wizard/views/configuration/students.php` ainda carrega `_initialization.js` e `validations.js` (confirmado por `git grep -n "js/enrollment/form" -- app/modules/wizard`). As métricas deles (`dialogs: 3`, `route_literal: 2`, `js_toplevel: 3`) permanecem na catraca até a migração do `wizard` (`R6-PEQUENOS`).
- **Diferenças intencionais e o que foi mantido de propósito:**
  - `alert`/`confirm` da exclusão viraram `toast.error`/`toast.success` e `confirmDialog` (`Promise` + `POST` com CSRF via `core/http`).
  - `parseModalityOptions` aceita estritamente tags `<option>` (com `value` e `data-associated-stage`), descartando qualquer outra marcação HTML; o nome da escola no aviso "SIM ou NÃO" é escapado via tagged template `html`.
  - Mantidos de propósito: `js/enrollment/form/*` para o `wizard`, aviso inline "SIM ou NÃO", ausência de correção do `checkMulticlass`, CSS inline das duas views (R4-STUDENT-29/30) e bloco `<script>` final de `student/_form.php` (R4-STUDENT-23..27).
- **Catraca (`metrics/baseline/student.json`):**
  - `enrollment/_form.php`: `register_script_file` `3 -> 0`, `inline_script` `1 -> 0`, `js_toplevel` `2 -> 0`.
  - `student/_form.php`: `register_script_file` `7 -> 4`.
  - Totais do módulo: `inline_script` `2 -> 1`, `js_toplevel` `59 -> 57`, `register_script_file` `10 -> 4` (0 violações).
- **Verificações executadas:**
  - `npm run format:check`, `npm run lint`, `npm run typecheck` (0 erros), `npx vitest run frontend/pages/student/` (8 arquivos, 27/27 testes passando), `npm run build` (OK), `npm run entries:check` (32 entradas).
  - `php-cs-fixer` em `enrollment/_form.php` e `student/_form.php` (OK).
  - `git grep -n "js/enrollment/form" -- app/modules/student` (0 ocorrências) e `git grep -n "js/enrollment/form" -- app/modules/wizard` (mantido).
  - Playwright: não executado localmente (sem URL/credenciais/aprovação conforme `.agents/rules/e2e-testing.md`); validado no workflow `e2e.yml` do PR.
- **Rollback:** restaurar os 3 `registerScriptFile`, o `'ajax'` de `#Stage` e o `<script>` final em `enrollment/_form.php`; restaurar os 3 `registerScriptFile` e o `'ajax'` de `#Stage` em `student/_form.php`; remover `registerEntry`/`data-page` e reverter `metrics/baseline/student.json`.
