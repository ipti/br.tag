---
id: R4-CLASSROOM-19
title: "classroom (JS-2): migrar o formulário da turma (dados, professores, validação e envio) para frontend/pages/classroom/form"
release: R4
module: classroom
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-CLASSROOM-17, R3-MACETE-01]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3 e F4, migração página a página) e seção 8.6 (onda 1, JS-n)"
write_scope:
  - frontend/pages/classroom/form.js
  - frontend/pages/classroom/form.test.js
  - frontend/pages/classroom/shared/**
  - frontend/types/plugins.d.ts
  - app/modules/classroom/views/default/_form.php
  - app/modules/classroom/views/default/create.php
  - app/modules/classroom/views/default/update.php
  - js/classroom/form/_initialization.js
  - js/classroom/form/functions.js
  - js/classroom/form/validations.js
  - js/classroom/form/dialogs.js
  - js/classroom/form/pagination.js
  - metrics/baseline/classroom.json
  - eslint-suppressions.json
  - tests/Integration/Classroom/Security/ClassroomAccessRulesTest.php
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/classroom.js
  - frontend/pages/macete/**
  - app/components/utils/TFrontend.php
  - tests/e2e/specs/classroom.spec.ts
  - tests/e2e/specs/classroom-flows.spec.ts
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
  - "Playwright (com URL, credenciais e aprovação): fluxos de criar e editar turma e telas do formulário passam como antes, sem pageerror nem console.error, visual sem diferença não aprovada"
  - "php scripts/frontend-metrics --module=classroom   (zero route_literal, zero register_script_file e zero inline_script em _form.php; js_toplevel em queda)"
  - "git grep -nE \"\\?r=|window\\.[A-Za-z]+ *=|registerScriptFile\" -- frontend/pages/classroom app/modules/classroom/views/default/_form.php   (sem resultados)"
---

# R4-CLASSROOM-19: classroom (JS-2): migrar o formulário da turma (dados, professores, validação e envio) para frontend/pages/classroom/form

## Contexto
Primeiro card de JS do [R4-CLASSROOM](R4-CLASSROOM.md) (a numeração JS-2 foi mantida) e o maior: o formulário de criar e editar turma (`create.php` e `update.php` renderizam `_form.php`, ≈1146 linhas na árvore sem a integração com o SEDSP, depreciada no PR #1354). A lista da turma não tem mais JS de página depois da depreciação, então não há card de JS para ela e o ensaio do padrão é feito aqui. Segue o padrão do MACETE ([R3-MACETE-01](../R3-api-m2m-e-front/R3-MACETE-01.md), com a seção "Roteiro reaproveitável" e a "Atualização" sobre a ponte legada) e a rede do [R4-CLASSROOM-17](R4-CLASSROOM-17.md). **A migração da página é dividida em dois PRs** porque o JS é um estado só: este leva tudo o que não é a aba "Ordem diária" (a aba "Alunos" não tem mais JS depois da depreciação do SEDSP); o [R4-CLASSROOM-20](R4-CLASSROOM-20.md) leva a "Ordem diária".

**Arquivos** (`js/classroom/form/`, raiz do repositório; o módulo não tem `resources/` e `ClassroomModule` não publica nada). Registrados por `_form.php` ≈L13–17 (`registerScriptFile` ×5, `POS_END`):
- `_initialization.js` (116): `ready` (alternância de campos), `getGradesRulesClassroom` (≈L33–69, POST `?r=…` literal com `JSON.parse(DOMPurify.sanitize(response))` e `select2()` do `#gradeRules`), ENTER (≈L71–76); **o trecho de `#js-t-sortable` e `#js-alphabetic-order` (≈L17–20 e ≈L80–116) é do card 20**.
- `functions.js` (509): professores e componentes (`removeTeachingData`, `getTeachingData`, `removeInstructor`, `removeDiscipline`, `addTeachingData`, ≈L4–171), tipo de atendimento e mediação (≈L316–337), campos do Censo 2026 (≈L339–395), troca de etapa (POST `updateDisciplinesAndCalendars`, ≈L397–458), campo de capacidade (≈L500–509). **≈L461–498 (`sortupdate` da aba "Ordem diária") é do card 20.**
- `validations.js` (166): nome, horários com máscara e arredondamento, dias da semana, e o `.save-classroom` (mensagens agregadas em `.classroom-alert` e preenchimento de `#teachingData` e `#disciplines`).
- `dialogs.js` (47): o diálogo `#teachingdata-dialog-form` (jQuery UI, com os botões `btnCreate` e `btnCancel`) e o clique de `#newDiscipline` que o abre.
- `pagination.js` (85): **tudo comentado** (`/* … */`), nenhum código vivo. Candidato a ser apagado sem migrar.

**Globais que o formulário define** (por leitura e `git grep`; o script `legacy:who-uses` do plano ainda não existe, **PLANEJADO**):
- pelo `<script>` inline de `_form.php` ≈L1065–1113: `teachingData`, `disciplines`, `disciplinesLabels`, `teachingDataNames`, `form`, `formTeaching`, `lesson`, `lessons`, `lesson_id`, `lesson_start`, `lesson_end`, `date`, `d`, `m`, `y`, `myTeachingDataDialog`, `instructor`, `uInstructor`, `discipline`, `role`, `instructors`, `uDiscipline`, `classroomId`, `firstTime`, `baseURL`, `getAssistanceURL`, `jsonCompActv`, `updateLessonUrl`, `addLessonUrl`, `deleteLessonUrl`, `btnCreate`, `btnCancel`; o segundo `<script>` (≈L1123–1147) só tem `var` local;
- pelo `functions.js` (topo do arquivo, 20 na catraca): `count`, `RegentTeacherCount`, `removeTeachingData`, `getTeachingData`, `removeInstructor`, `removeDiscipline`, `addTeachingData`, `createNewLesson`, `updateLesson`, `atualizaListadeInstrutores`, `atualizarListadeDisciplinas`, `updateAssistanceTypeDependencies`, `updateTime`, `qualificationCourseAxisStages2026`, `professionalCourseTypes2026`, `getSelectedClassroomStageIds`, `classroomStageMatches`, `isQualificationCourseAxisRequired`, `isTotalCourseHoursRequired`, `toggleCenso2026ProfessionalCourseFields`, mais três globais **implícitas** (`regentLabel` ≈L128 e ≈L130, `lesson` ≈L177 e ≈L194, `newOrderArray` ≈L462, esta última do card 20).
- **Quem mais usa:** `git grep` de cada nome em `app themes js frontend` só acha o próprio formulário (o `js/instructor/form/functions.js` ≈L111 só **linka** para `classroom/default/update`). Confira cada nome contra `LEGACY_GLOBALS` de `frontend/legacy-bridge/install.js` (nomes genéricos como `form`, `role`, `count`, `date` não podem colidir com a ponte). `validations.js` consome `form`, `validateClassroomName`, `validateTime`, `addError` e `removeError` da **ponte** (`util.js` virou `frontend/validators/` e `ui/form-errors`).
- **Código morto** (sem elemento nem chamador, **confirmar por `git grep` antes**): `createNewLesson`, `updateLesson`, `atualizaListadeInstrutores`, `atualizarListadeDisciplinas`, `updateAssistanceTypeDependencies`, `getSelectedClassroomStageIds`, `classroomStageMatches`, `lesson*`, `date`/`d`/`m`/`y`, `instructor`, `uInstructor`, `discipline`, `uDiscipline`, os três `*LessonUrl`, `getAssistanceURL`, `jsonCompActv` (alimentado por `$complementaryActivities`, variável que o controller não passa: o card de criar passa `complementary_activities`), e o `$("#print")` (não existe `#print` na view).

**Dependência escondida (a que quebra o formulário se for esquecida):** o `DropDownList` de `turn` (`_form.php` ≈L319–340) tem a opção `'ajax'` (≈L332–337) com `'success' => 'function(data){ updateTime(data); }'`. O Yii a transforma num **script inline gerado pelo `CClientScript`**, que chama o global `updateTime` de `functions.js`. Apagar o arquivo sem tirar essa opção quebra a troca de turno.

**Server-side que o JS depende:** os JSON de `teachingData` e `disciplines` saem de PHP dentro da view (`_form.php` ≈L695–764 monta o HTML da lista de professores como string; ≈L1069–1072 os `var`). As respostas das consultas são `echo` sem cabeçalho de tipo, lidas com `JSON.parse` (confirme em `frontend/core/http.js` como o `core/http` trata texto: se for preciso `parse` no cliente, faça-o com guarda). O JSON das consultas **não muda** (o R4-CLASSROOM-16 o preserva byte a byte).

**Catraca** (`metrics/baseline/classroom.json`, hoje): `route_literal` 2 (`_initialization.js`) + 2 (`functions.js`), `jquery_legacy` 1 + 2, `js_toplevel` 20 (`functions.js`) + 32 (`_form.php`) (confira com `php scripts/frontend-metrics --module=classroom` antes de começar; os números acima vêm de leitura da árvore pós-#1354, e a catraca do card 20 tira os `?r=` de `updateDailyOrder` e `changeenrollments`), `register_script_file` 5 e `inline_script` 2 em `_form.php`.

## Objetivo
Todo o JS do formulário, exceto a aba "Ordem diária", em `frontend/pages/classroom/`, no padrão `registerEntry`/`onPage`/`jsonScript`, sem global nem `?r=` literal, e o `_form.php` sem `registerScriptFile` nem `<script>` inline.

## Passos
1. **Rede:** confirme os fluxos de criar e editar do card 17 verdes contra o código atual (inclusive o fluxo do turno, que exercita a dependência escondida).
2. **Estrutura** (convenção do MACETE: `shared/` e `*.test.js` não são entradas do Vite): `frontend/pages/classroom/form.js` (`onPage('classroom/form', (root, config) => initForm(root, config))`) e módulos em `frontend/pages/classroom/shared/`: estado (`teachingData` e `disciplines` vindos do `config`, com acesso por função, sem global), campos (tipo de atendimento, mediação, Censo 2026, turno, capacidade), etapa (disciplinas e calendários), professores (lista, diálogo, regente) e validação e envio. Eventos **delegados** a partir de `root`.
3. **View:** `TFrontend::registerEntry('pages/classroom/form.js')` no lugar dos cinco `registerScriptFile`; `data-page="classroom/form"` no `#mainPage` de `create.php` e `update.php` (`root` precisa conter o formulário **e** os modais, que estão fora do `<form>`); os dados num `TFrontend::jsonScript('classroom-form', [...])` (`teachingData`, `disciplines`, `disciplinesLabels`, `teachingDataNames`, `multiStages`, `alternanciaRestrictedStages` e os textos `btnCreate`/`btnCancel`); **remova** o segundo `<script>` (≈L1123–1147, regra de `multiStages`) e o primeiro **por inteiro**: depois da depreciação do SEDSP, `classroomId` só é lido por `createNewLesson` (código morto, `functions.js` ≈L184) e `baseURL` não é lido por nenhum arquivo de `js/classroom/` (era o caminho da imagem da sincronização), então o card 20 não depende de nenhum dos dois (confira por `git grep` antes de remover). Troque a opção `'ajax'` de `turn` por um `change` delegado no entry. O `<script>` precisa de `JSON_HEX_*`: use só `jsonScript`, nunca `CHtml::script`.
4. **Troque, uma categoria por vez** (rode o spec a cada uma): POST de `?r=…` por `core/http` com `url(ROTA)` de `frontend/routes/classroom.js` (`DEFAULT_GETGRADESRULESCLASSROOM`, `DEFAULT_UPDATEDISCIPLINESANDCALENDARS`, `DEFAULT_UPDATETIME`); `.success`/`.complete` e `jQuery.parseJSON` por `await`/`try/finally`; HTML por concatenação (`<option>`, `<li>`) por `new Option`/`html`; `DOMPurify` global por `core/html.js`; `addError/removeError` por `showFieldError/clearFieldError` (**muda o marcado das mensagens de campo**: registre no Handoff); validadores por `frontend/validators/` (`validateClassroomName`, `isValidTime`); máscara por `data-tag-mask` ou o preset do componente, **nunca** `data-mask`.
5. **Preserve o que parece defeito** (registre no Handoff): nome em maiúsculas ao sair do campo; horário com `Math.floor(minuto / 5) * 5`; `$(".li-discipline")` removido na troca de etapa; `.save-classroom` reabilita os campos e **depois** envia; mensagem agregada com `<b>`; o `console.log(RegentTeacherCount)`, que **não** se migra.
6. **jQuery UI:** o diálogo de professor continua `.dialog()` do jQuery UI (vendor); acrescente os tipos de `dialog` a `frontend/types/plugins.d.ts` (arquivo compartilhado com os cards de outros módulos: rebase antes do PR). O Bootstrap 2 `.modal()` já está tipado.
7. **Testes (Vitest + jsdom)** ao lado do código: adicionar e remover professor e componente (regente máximo 2), a alternância de campos, as mensagens agregadas e o preenchimento de `#teachingData` e `#disciplines`, a troca de etapa (com `core/http` simulado) e o `change` do turno. Padrão de `frontend/pages/macete/*.test.js`.
8. **Remova do legado** o que migrou, **menos** ≈L17–20 e ≈L80–116 de `_initialization.js` e ≈L461–498 de `functions.js`, e apague `dialogs.js`, `validations.js` e `pagination.js` (o último é só comentário). Apagar arquivo exige `git grep` por qualquer referência (inclusive `$.getScript` e caminhos concatenados), spec verde e **aprovação humana**.
9. **Catraca:** `composer front:metrics:update -- --module=classroom` e commite `metrics/baseline/classroom.json` (queda por métrica no Handoff); `npm run lint:prune` para as supressões dos arquivos apagados.
10. **Handoff:** globais e usuários, código morto não migrado, diferenças de comportamento (mensagens de campo; `confirm`/`alert` não existem aqui), smoke antes e depois, catraca, arquivos apagados com a aprovação e rollback (voltar o `registerScriptFile` e restaurar os arquivos).

## Fora de escopo
- A aba "Ordem diária" (R4-CLASSROOM-20) e os `<li>` dos professores montados em PHP (≈L695–764: a lista continua vinda do servidor; o escape é do SEC-2).
- Corrigir os defeitos que o spec revelar (issue) e trocar jQuery UI ou select2.
- CSS, `style=` e Bootstrap 2 (R4-CLASSROOM-21 e 22); regra do formulário (`Classroom::rules`).
- Rotas e controllers; `getAssistanceType`, `updateAssistanceTypeDependencies` e `updateComplementaryActivity` (sem chamador, pergunta 4 do épico).

## Critérios de aceite
- [ ] Os fluxos de criar e editar e o visual do formulário passam como antes (diferença só nas mensagens de campo, aprovada).
- [ ] Nenhum `window.*`, `?r=` ou `registerScriptFile` em `frontend/pages/classroom` e no `_form.php`.
- [ ] O `_form.php` não tem `<script>` inline (a catraca mostra `inline_script` de 2 para 0) nem opção `'ajax'`.
- [ ] A troca de turno continua preenchendo os horários (spec).
- [ ] A catraca do módulo caiu e os arquivos apagados têm aprovação registrada.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile" -- frontend/pages/classroom app/modules/classroom/views/default/_form.php   # esperado: sem resultados
php scripts/frontend-metrics --module=classroom                       # esperado: sem violação
php scripts/check-task-scope --branch=task/R4-CLASSROOM-19 --base=origin/docs/plano-modernizacao
```
Testes de navegador: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação).

## Handoff
- **Feito:**
  - `frontend/pages/classroom/form.js` (entry `classroom/form`) e `frontend/pages/classroom/shared/`: `state.js` (professores, componentes e contador de regentes, sem global), `fields.js` (atendimento, mediação, Censo 2026, capacidade, turno, "Educação Conectada" e alternância), `stage.js` (troca de etapa e estrutura de avaliação, com `core/http`), `teaching.js` (lista, diálogo jQuery UI e regente) e `validation.js` (nome, horários, dias, `.save-classroom`). 59 testes Vitest novos (`form.test.js`, `shared/state.test.js`); a suíte inteira passa (1067).
  - `_form.php`: os cinco `registerScriptFile` viraram `TFrontend::registerEntry('pages/classroom/form.js')` mais DOIS `registerScriptFile` (só `_initialization.js` e `functions.js`, que agora têm apenas a aba "Ordem diária"); os dois `<script>` inline saíram por inteiro; a opção `'ajax'` de `turn` saiu; os dados vão em `TFrontend::jsonScript('classroom-form-config', [...])`. `create.php` e `update.php`: `data-page="classroom/form"` e `data-config-id="classroom-form-config"` no `#mainPage`.
  - Apagados (aprovação do usuário nesta sessão): `js/classroom/form/dialogs.js`, `validations.js` e `pagination.js` (o último era só comentário). Enxugados: `_initialization.js` (agora só o `sortable()` e o clique de `#js-alphabetic-order`) e `functions.js` (agora só o `sortupdate`). Antes, `git grep` por `getScript`, caminhos montados e nomes dos arquivos: a única referência era o `_form.php`.
  - `frontend/types/plugins.d.ts`: tipos de `.dialog()` do jQuery UI. `ClassroomAccessRulesTest`: o teste que lia o `var x = json_encode(...)` do `<script>` agora confere o `jsonScript` e a ausência de `<script>` inline.
  - Catraca (`metrics/baseline/classroom.json`, comando `php scripts/frontend-metrics --update --module=classroom`): `inline_script` 2 → 0; `js_toplevel` 52 → 0 (20 de `functions.js` e 32 de `_form.php`); `register_script_file` 5 → 2; `route_literal` 4 → 2 (`_initialization.js` 2 → 1, `functions.js` 2 → 1: as duas rotas da Ordem diária, do card 20); `jquery_legacy` 3 → 2. `eslint-suppressions.json`: tiradas as entradas dos três arquivos apagados e baixadas as de `_initialization.js` e `functions.js` (só as de `js/classroom/form/`; não deixei o `lint:prune` inteiro de propósito: ele também apagava entradas velhas de outros módulos).
- **Decisões:**
  - O critério "zero `registerScriptFile` em `_form.php`" só vale no card 20: ficam 2, só para a Ordem diária. O código que sobrou dela não depende de nenhuma global removida (usa só `$`, `$.ui.sortable`, `DOMPurify`, `window.location` e a implícita `newOrderArray`, que ela mesma cria), então não foi preciso manter nada além dos blocos do card 20.
  - Id do JSON: `classroom-form-config` (não `classroom-form` como o card sugeria) porque `classroom-form` já é o id do `<form>` (`CActiveForm`) e o `readJsonScript` acharia o `<form>`. O `data-config-id` aponta para ele.
  - Correção pedida pelo Guardião: `teachingDataNames` e `disciplinesLabels` saíram do `jsonScript` (nenhum código vivo os lia) e o `findAll` sem filtro de `InstructorIdentification` que só alimentava `teachingDataNames` foi removido de `_form.php`. Motivo: com `JSON_THROW_ON_ERROR`, um nome com UTF-8 inválido em qualquer professor derrubaria criar/editar turma com HTTP 500, além do peso e da exposição desnecessária da lista de professores. A variável `$disciplinesLabels` continua só para desenhar a lista no PHP. O teste de `ClassroomAccessRulesTest` agora confere as chaves `teachingData`, `disciplines`, `multiStages` e `alternanciaRestrictedStages` e que `teachingDataNames` não existe mais.
  - Eventos delegados a partir do `root`, EXCETO os do conteúdo do diálogo de professor (`#Role`, ENTER): o jQuery UI move o `#teachingdata-dialog-form` para o `<body>` na criação, fora do `root`; eles ficam ligados no próprio elemento (`ctx.$dialog`, capturado antes) e os campos do diálogo são buscados dentro dele.
  - A carga inicial da etapa chama `loadStageOptions` direto, em vez de `trigger("change")`, para não disparar também o handler de "Educação Conectada"/alternância (que no legado só passava a existir depois do `ready`).
  - Máscara de horário: `$(...).mask('99:99')` direto (não há preset de horário em `components/mask.js`, que é somente leitura aqui). `data-mask` não é usado.
  - `core/http` mostra toast se uma consulta falhar (o legado ficava calado). Não usei `silent`.
- **Mantido de propósito (parece defeito):** nome em maiúsculas ao sair do campo; `Math.floor(minuto / 5) * 5` com minuto 05 a 09 sem zero à esquerda (issue #1533, aberta, NÃO corrigido); horário inválido limpa só os campos ocultos (`attr('value', '')` não muda o texto visível, igual ao nome); `$(".li-discipline")` removido na troca de etapa (só os criados na sessão: os do servidor não têm a classe); `.save-classroom` reabilita os campos e depois envia; mensagem agregada com `<b>`, e o aviso antigo fica no HTML quando o envio passa (só é escondido); o contador de regentes só cai quando se exclui o professor inteiro (não quando o último componente tira o professor); `removeInstructor` itera a lista de componentes enquanto `removeDiscipline` a encurta, então um componente sim, outro não, não vai a `0` em `disciplines` (defeito do original, coberto em `state.test.js`; issue sugerida: "classroom: remover professor deixa componentes com valor 1 no mapa `disciplines`"); `href="#"` dos links de excluir e de `#newDiscipline` sem `preventDefault`; `console.log(RegentTeacherCount)` não migrou.
- **Diferenças de comportamento (para o E2E e a pessoa revisora):**
  - Mensagens de campo (`addError`/`removeError` → `showFieldError`/`clearFieldError`): o marcado agora é `t-field--error` no contêiner (`.t-field-*`/`.control-group`), `aria-invalid`, `aria-describedby` e `<span id="<id>_error" class="t-field__error" role="alert">` com texto (`textContent`). Vale para nome, horários, dias da semana e "Selecione um cargo" do diálogo.
  - Turno: o POST agora leva só `Classroom[turn]` (o `ajax` do Yii mandava o formulário todo; o servidor lê só esse campo). O `change` é do `root`, não mais do `body` com `return false`.
  - HTML por concatenação virou `html`/`new Option`: nomes de professor, componente e calendário entram escapados (texto), não como HTML. Os nomes das regras de avaliação vêm de `CHtml::encode` no servidor e entram por `sanitize` + `html` (como antes, com DOMPurify).
  - `JSON.parse(DOMPurify.sanitize(resposta))` virou o parse tolerante do `core/http` (resposta com formato inesperado é ignorada em silêncio). `$.ajax(...).success/.complete` virou `await` com `try/finally`.
  - `JSON_THROW_ON_ERROR` do `jsonScript`: UTF-8 inválido num nome agora dá exceção no PHP (antes quebrava só o JS da página).
- **Globais migradas** (do `<script>` inline de `_form.php` e de `functions.js`): `teachingData`, `disciplines`, `disciplinesLabels`, `teachingDataNames`, `btnCreate`, `btnCancel`, `count`/`RegentTeacherCount`, `removeTeachingData`, `getTeachingData`, `removeInstructor`, `removeDiscipline`, `addTeachingData`, `updateTime`, `toggleCenso2026ProfessionalCourseFields`, `isQualificationCourseAxisRequired`, `isTotalCourseHoursRequired`, `professionalCourseTypes2026`, `myTeachingDataDialog`, `role`, `instructors` (agora do módulo ES, sem `window.*`); as implícitas `regentLabel` e `lesson` morreram com o código. Usuários: `git grep` em `app themes js frontend` só achou o próprio formulário.
- **Código morto NÃO migrado** (sem elemento nem chamador): `createNewLesson`, `updateLesson`, `atualizaListadeInstrutores`, `atualizarListadeDisciplinas`, `updateAssistanceTypeDependencies`, `getSelectedClassroomStageIds`, `classroomStageMatches`, `qualificationCourseAxisStages2026`, `lesson*`, `date/d/m/y`, `instructor`, `uInstructor`, `discipline`, `uDiscipline`, `classroomId`, `baseURL`, `firstTime`, `getAssistanceURL`, `jsonCompActv`, os três `*LessonUrl`, `form` e `formTeaching` (viraram ids literais), o `$("#print")`, o `$("#addTeachingData")` (o elemento não existe), o `$("#discipline").change` (idem), o `$("#tab-instructor").css("pointer-events", ...)` da troca de etapa (o id real é `tab-instructors`: era um no-op), o `$('.heading-buttons').css(...)` de `_initialization.js` (classe que o formulário não tem), os blocos comentados de `_initialization.js` e o `pagination.js` inteiro; no `validations.js`, os `typeof isQualificationCourseAxisRequired === "function"` (sempre verdadeiros) e a checagem de `#SchoolIdentification_edcenso_uf_fk` (campo que não existe no formulário: a mensagem "Estado" nunca saía; mantida no código, inócua).
- **Gates:** `npm ci` ok; `npm run lint` ok; `npm run typecheck` ok; `npm run format:check` ok; `npm test` → 71 arquivos, 1067 testes passando; `npm run build` ok; `npm run entries:check` ok (33 chamadas); `php scripts/frontend-metrics --module=classroom` sem violação; `git grep -nE "\?r=|window\.[A-Za-z]+ *=|registerScriptFile"` em `frontend/pages/classroom` e `_form.php`: só os 2 `registerScriptFile` da Ordem diária (card 20). NÃO rodei: Playwright e Docker (a cargo do `tag-e2e-env`); `composer front:metrics:update` (usa Docker; rodei o script PHP direto com `--update`); `scripts/check-task-scope` (precisa de `vendor/`); a suíte PHPUnit (sem `vendor/`; o teste alterado só lê texto e as regexes novas foram conferidas com `php -r` sobre o `_form.php` real; `php -l` ok).
- **Smoke antes e depois:** pendente do `tag-e2e-env` (specs `classroom.spec.ts` e `classroom-flows.spec.ts`, do card 17, somente leitura). O E2E precisa confirmar: (1) `create` e `update` carregam sem `pageerror` nem `console.error`; (2) a troca de turno preenche `#Classroom_initial_time` e `#Classroom_final_time`; (3) a troca de etapa preenche `#Disciplines` (dentro do diálogo), `#Calendars` (com o calendário da turma na edição) e esconde `.no-curricular-matrix-error`; (4) a estrutura de avaliação (`#gradeRules`) vem com a regra da turma marcada; (5) o diálogo de professor abre (`#newDiscipline`), o select2 de `#Instructors` e `#Disciplines` funciona DENTRO dele e "Criar" adiciona o item à lista (os nomes vêm do DOM do select2: `#s2id_Instructors span` e `#s2id_Disciplines li.select2-search-choice`); (6) a ordem de carga: o entry é módulo (executa antes do `DOMContentLoaded`, o `onPage` roda em `$(fn)`), depois dos scripts clássicos do `fullmenu` (jQuery UI, select2, jquery.mask), e os dois legados da Ordem diária continuam como scripts clássicos no fim do `<body>`: confirmar que a aba "Ordem diária" (arrastar e "Ordem Alfabética") segue funcionando; (7) o envio de criar e editar grava os professores e componentes (`#teachingData` e `#disciplines`); (8) mensagens de campo: nome inválido, horário inválido e "Selecione um cargo" aparecem (marcado novo); (9) o visual do formulário sem diferença (o CSS não mudou; só mudam os `<span>` de erro de campo, quando aparecem).
- **Gates atuais (QA, tag-e2e-env e verificação final):**
  - `npm test`: 71 arquivos, 1067 testes OK em cópia limpa (`git archive HEAD` + `npm ci` fora de `.claude/worktrees`; o vitest não acha o runner no worktree aninhado). Depois da correção acima, lint, typecheck, format:check, build, entries:check e os 59 testes de `frontend/pages/classroom` passam; `php -l` ok nos PHP alterados.
  - `frontend-metrics --module=classroom` sem violação; a catraca só desceu (baseline não mudou na correção).
  - PHP: Integration 458 OK, Unit 1230 OK; `check-task-scope` OK (21 arquivos).
  - tag-e2e-env: smoke classroom 15/15; visual 6/6 duas vezes sem diferença; suíte completa só com `student-enrollment-flows:6`, issue #1537 pré-existente.
- **Aprovações do usuário (2026-12-14, nesta sessão, por pergunta explícita):** apagar `dialogs.js`, `validations.js` e `pagination.js` e enxugar `_initialization.js` e `functions.js` (menos os trechos da Ordem diária); ampliar o `write_scope` com `tests/Integration/Classroom/Security/ClassroomAccessRulesTest.php`.
- **Exceção do `acceptance`:** o `git grep` por `registerScriptFile` em `_form.php` acha 2 (`_initialization.js` e `functions.js`, só da Ordem diária) até o card 20.
- **A olho humano:** o estado de erro dos campos (marcado e CSS novos `t-field--error`; o visual do E2E não cobre) e a mensagem "Selecione um cargo" no diálogo de professor.
- **Pendências e cards sugeridos:** issue do minuto 05 a 09 sem zero (#1533, já aberta); issue "remover professor deixa componentes com valor 1 em `disciplines`"; o card 20 tira os dois `registerScriptFile` restantes e os dois arquivos legados; os cards de CSS (21 e 22) não devem depender do ancestral `#mainPage` para o diálogo de professor, que o jQuery UI move para o `<body>`.
- **Riscos:** o entry executa antes dos scripts de rodapé que não forem módulo: se algum plugin (jQuery UI, select2, mask) carregar DEPOIS do módulo, `.dialog()` e `.mask()` falham (o legado também dependia deles; o E2E cobre). `frontend/types/plugins.d.ts` é compartilhado com outros cards (rebase antes do PR).
- **Rollback:** reverter o commit. À mão: no `_form.php`, trocar `TFrontend::registerEntry(...)` pelos cinco `registerScriptFile` originais, restaurar os `<script>` inline e a opção `'ajax'` de `turn`; tirar o `data-page` e o `data-config-id` de `create.php` e `update.php`; restaurar `dialogs.js`, `validations.js`, `pagination.js`, `_initialization.js` e `functions.js` do commit anterior (`git checkout <commit-anterior> -- js/classroom/form`); restaurar `metrics/baseline/classroom.json` e `eslint-suppressions.json`.
- **Ampliação de `write_scope` (aprovada pelo usuário):** `tests/Integration/Classroom/Security/ClassroomAccessRulesTest.php` (teste que lia o texto do `_form.php`), acrescentado ao frontmatter.
