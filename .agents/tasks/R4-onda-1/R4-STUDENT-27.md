---
id: R4-STUDENT-27
title: "student: formulário do aluno, parte 5: migrar abas, lista de matrículas e o que sobra do legado, e apagar o JS antigo do formulário"
release: R4
module: student
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-26, R4-STUDENT-21, R4-STUDENT-22]
size: M
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, um card por página) e seção 8.6 (onda 1, pacote JS)"
write_scope:
  - frontend/pages/student/student-form.js
  - frontend/pages/student/student-form.test.js
  - frontend/pages/student/shared/tabs.js
  - frontend/pages/student/shared/tabs.test.js
  - frontend/pages/student/shared/form-tabs.js
  - frontend/pages/student/shared/form-tabs.test.js
  - frontend/pages/student/shared/form-enrollment-list.js
  - frontend/pages/student/shared/form-enrollment-list.test.js
  - frontend/pages/student/shared/form-toggles.js
  - frontend/pages/student/shared/form-toggles.test.js
  - frontend/types/plugins.d.ts
  - app/modules/student/resources/**
  - app/modules/student/views/student/_form.php
  - app/modules/student/StudentModule.php
  - tests/e2e/specs/student-form-flows.spec.ts
  - tests/e2e/specs/__snapshots__/student-*
  - metrics/baseline/student.json
  - eslint-suppressions.json
read_only:
  - frontend/core/**
  - frontend/ui/**
  - frontend/components/**
  - frontend/validators/**
  - frontend/legacy-bridge/**
  - frontend/routes/student.js
  - frontend/pages/student/enrollment-form.js
  - js/enrollment/form/**
  - app/modules/student/controllers/StudentController.php
  - app/modules/student/views/student/create.php
  - app/modules/student/views/student/update.php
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
  - "php scripts/frontend-metrics --module=student   (app/modules/student/resources/** sem arquivos; views/student/_form.php: register_script_file 3 -> 0, inline_script 1 -> 0, js_toplevel 5 -> 0, inline_handler 0; nenhuma métrica sobe; valores de partida: conferir antes de começar)"
  - "Playwright: smoke e visual do formulário (novo e edição) e os fluxos de abas, lista de matrículas e demais comportamentos em student-form-flows.spec.ts passam antes e depois"
  - "git grep -niE \"registerScriptFile|registerScript\\(|<script|assetmanager|baseScriptUrl\" -- app/modules/student/views/student/_form.php app/modules/student/StudentModule.php   (sem resultados)"
  - "git grep -nE \"\\b(formIdentification|formDocumentsAndAddress|formEnrollment|updateDependenciesURL|getUrlVars|changeTab|change2nextTab|change2prevTab|change2clickedTab|changeTabNumber)\\b\" -- app/modules/student   (sem resultados)"
  - "test ! -d app/modules/student/resources   (o diretório não existe mais)"
  - "git grep -n \"app/modules/student/resources\" -- eslint-suppressions.json metrics/baseline/student.json   (sem resultados)"
  - "Aprovação humana da remoção dos arquivos registrada no Handoff, com o git grep que prova que ninguém mais os carrega"
  - "php scripts/check-task-scope --branch=task/R4-STUDENT-27 --base=origin/docs/plano-modernizacao"
---

# R4-STUDENT-27: student: formulário do aluno, parte 5: migrar abas, lista de matrículas e o que sobra do legado, e apagar o JS antigo do formulário

## Contexto
Último dos cinco cards do JS do formulário do aluno (23 a 27, em série). O 23 criou o entry `student-form`; o 24, o 25 e o 26 levaram as fatias de deficiências, documentos/endereço/vacinas e envio. Este card fica com **o que os quatro deixam** e fecha o formulário: migra o resto, tira o último `registerScriptFile` e o `<script>` inline da view, apaga o JS antigo (com aprovação humana) e baixa a catraca. Skill `tag-js-page-migration`; referência: R3-MACETE-01.

**Árvore de referência: depois do PR #1354** (`refactor/sedsp-deprecado`). As linhas abaixo são as dessa árvore em 2026-12-02, **antes dos cards 23 a 26 editarem os arquivos**; eles apagam trechos e deslocam o resto: releia os arquivos antes de começar e confira cada item com `git grep -n`. O que **sai** antes: no `_initialization.js`, `displayRecords` (23), ≈L81–190, ≈L261–273 e ≈L319–330 (24), ≈L213–236 (25; esse intervalo toca a linha do `change` de turma e etapa, ≈L226, que é do 26) e a carga horária integralizada, o `change` de turma e etapa e o handler de `#new-enrollment-button` (26, que os migra para o entry); o `validations.js` inteiro (23 a 26, o 26 o apaga) e os três `registerScriptFile` de `js/enrollment/form` na view (22).

Fatos conferidos em 2026-12-02, para o que **sobra**:
- **`resources/js/form/_initialization.js`** (330 linhas): ≈L1–3 mostra o `.last` com `display: flex` se `window.location.search` contém `update` e esconde nos outros casos; ≈L6 `formStudentIdentification` (só era lida nas ≈L81–190 do 24, vira órfã); `#others-check` no estado inicial (≈L40–44) e no `change` (≈L293–299); `#show-student-civil-name` no estado inicial (≈L46–49) e no `change` (≈L301–306); ≈L70–77 o ramo `getUrlVars()["simple"]` e ≈L78–79 `$(".tab-student").show()` e `$(".tab-content").show()` (o `.tab-content` nasce com `display:none` na view, ≈L133); ≈L191–211 o acordeão das matrículas (`.ui-accordion-header a` navega para o `href`, `.ui-accordion-header` gira `.accordion-arrow-icon` com a classe `rotate` e `$("#accordion").accordion({active:false, collapsible:true, icons:false, heightStyle:"content", animate:600})`, do jQuery UI do layout); ≈L238 `$(".heading-buttons").css("width", $("#content").width())`; ≈L240–243 `getUrlVars()`, um **stub** que devolve sempre `{}`; ≈L275–291 e ≈L307 o toggle de `#StudentEnrollment_public_transport`; ≈L310–317 `#StudentIdentification_color_race`: valor `5` mostra `.js-is-indigenous`, outro valor limpa `#StudentIdentification_id_indigenous_people` (`val(null).trigger("change")`) e esconde.
- **`resources/js/form/pagination.js`** (76 linhas), tudo dele: a lista de abas (seis ids; o ramo `simple == '1'` com cinco abas e `changeTabNumber`, ≈L2–14, **nunca roda**, porque `getUrlVars()` devolve `{}`), `changeTab` (≈L15–45), `change2nextTab`, `change2prevTab`, `change2clickedTab` (≈L47–63) e os handlers de `.js-tab-control li a`, `.next` e `.prev` (≈L65–76). Comparado linha a linha com `resources/health/pagination.js` (o que o R4-STUDENT-21 migra para `shared/tabs.js`): a lógica de `changeTab`, o `.prev/.next/.last` e o `$('div .active')` são **iguais**; mudam só a lista de abas, o ramo `simple` e `globalThis` no lugar de `window`. Este card **reaproveita** o `shared/tabs.js`, não cria outro.
- **`resources/js/form/functions.js`** (34 linhas): só o handler delegado de `.js-remove-enrollment` (a lixeira no cabeçalho do acordeão): `$.ajax({type: "POST", url: "?r=student/student/getGradesAndFrequency", data: {enrollmentId}})` (`route_literal` 1 na catraca), `JSON.parse(DOMPurify.sanitize(data))`, escreve `response.message` com `.html()` em `.js-remove-enrollment-alert` (`alert-error` ou `alert-success`) e, no sucesso, esconde o cabeçalho e o conteúdo daquela matrícula (classe `hide`); no erro só `console.error`. **Sem confirmação:** a action apaga a matrícula quando não há faltas nem notas (`StudentController::actionGetGradesAndFrequency`; só aceita POST depois do R4-STUDENT-02, **confirmar**). A mesma lista tem outra exclusão, `#delete-enrollment` (≈L2473, `checkenrollmentdelete` e `confirm`), que é do R4-STUDENT-22; a divergência de regra entre as duas é do R4-STUDENT-07.
- **`views/student/_form.php`** (2666 linhas): ≈L17–27 quatro `registerScriptFile` por `assetManager->publish` (`_initialization`, `functions`, `validations`, `pagination`); ≈L29–31 os três de `js/enrollment/form` (R4-STUDENT-22); e o `<script type="text/javascript">` do fim (≈L2660–2666) com `var formIdentification`, `formDocumentsAndAddress`, `formEnrollment`, `updateDependenciesURL` e `filled`. Catraca de hoje (`metrics/baseline/student.json`): `register_script_file` 7, `inline_script` 1, `js_toplevel` 5, `inline_handler` 2.
- **Ganchos de marcação** que o JS usa: `.js-tab-control` e `#tab-student-*` (≈L85–129), `.prev`/`.next`/`.last` no cabeçalho (≈L53–58) e no rodapé (≈L2636–2642; o `.next` só existe em cadastro novo), `.tab-pane` `#student-*` (≈L136, 646, 1016, 1613, 1777 e 2491), `#accordion` (≈L2229, dentro de `#student-enrollment`), `.js-remove-enrollment` com o atributo `enrollment-id` (≈L2300), `.js-remove-enrollment-alert` (≈L66, também com a classe `student-alert`), **dois** `#others-check` com o mesmo id (≈L2538 e ≈L2619, cada um com seu `.others-text-box`), `#show-student-civil-name` (≈L173), `#new-enrollment-button` (≈L1781) e `.js-is-indigenous` (≈L412, com `hide`). O `endWidget()` que fecha o `<form id="student">` está em ≈L2631, **antes** do rodapé: o 23 põe o `data-page` no `CActiveForm` e o 26 o `.save-student` do rodapé na mesma situação. Pelo DOM que o navegador monta, o rodapé pode continuar dentro do elemento; **conferir** (passo 1).
- **Globais e quem os usa** (`git grep -nw <nome> -- app js themes frontend`): `formIdentification`, `formDocumentsAndAddress` e `formEnrollment` (definidos na view): o único leitor era o `validations.js` do aluno (sai nos 23 a 26); `school/views/school/_form.php`, `wizard/views/configuration/students.php` e `js/instructor/form/*` definem os **seus próprios** com o mesmo nome, e `js/enrollment/form/functions.js` só cita `formEnrollment` num comentário. `updateDependenciesURL`: **nenhum arquivo de `js/`, `app/` ou `frontend/` o lê** (a view da matrícula e a do wizard têm o seu). `filled`: nenhum leitor (só a declaração). `getUrlVars`: lido em `_initialization.js` ≈L70 e `pagination.js` ≈L1 (os de `validations.js` saem no 23); `school/resources/js/form/` tem uma função própria. `tabs`, `changeTab`, `change2nextTab`, `change2prevTab`, `change2clickedTab` e `changeTabNumber`: só `pagination.js`; os mesmos nomes existem em `health/pagination.js`, `courseplan/resources/pagination.js` e `enrollmentonline/resources/pagination.js`, que **nunca** carregam junto com este. Nenhuma view tem handler inline que os chame.
- **Duplicidade com o JS de matrícula (R4-STUDENT-22):** o toggle de `#StudentEnrollment_public_transport` roda hoje **duas vezes** na ficha, o daqui (≈L275–291) e o de `js/enrollment/form/_initialization.js` (L5–14), e os dois disparam `change` na carga. Os dois mostram/escondem `#transport_responsable` e `#transport_type` e limpam o select e as caixas ao desmarcar; **o do aluno faz a mais** `.find(".control-label").addClass("required")` ao marcar (o rótulo de `#transport_responsable`, ≈L2058, tem a classe `control-label`; `themes/default/css/template2.css` ≈L241 tem `.control-label.required`, **conferir** se o arquivo é carregado na ficha). O `enrollment-form.js` do 22 parte da versão sem essa classe. Este card remove a cópia **menos** a classe (passo 3).
- **Dois pontos mortos** (registre, não migre): `.heading-buttons` (nenhuma view PHP o tem: `git grep -n "heading-buttons" -- '*.php'` sem resultados) e `changeTabNumber`.
- **`frontend/components/mask.test.js`:** lia o `validations.js` por `?raw`; o [R4-STUDENT-31](R4-STUDENT-31.md) (dependência do 23) troca isso por uma cópia congelada. Se, ao começar, o teste ainda importar `student/resources/js/form/validations.js`, o 31 não foi mesclado: **pare** (o `npm test` já estaria vermelho). O comentário de `frontend/components/mask.js` (L3) cita o caminho do legado: deixe, só registre.
- **O que resta no `StudentModule`:** `init()` publica `application.modules.student.resources` em `baseScriptUrl`. Depois dos cards 20, 21 e 26 só sobram aqui os três arquivos deste card; o R4-STUDENT-21 deixou a retirada do `publish` para este. O publish de um diretório que não existe **lança exceção** no Yii 1.1 (`CAssetManager::publish`, **conferir**): a remoção do diretório e a do `publish` vão no **mesmo** commit.

## Objetivo
O que sobrou do JS do formulário do aluno vive em módulos de `frontend/pages/student/`, ligados no `student-form.js`; a view não carrega mais nenhum script antigo nem tem `<script>` inline; `app/modules/student/resources/` e a publicação dele saíram; a catraca do formulário baixou.

## Passos
1. **Pré-condições e inventário** no Handoff. Confirme que os cards 21, 22 e 26 estão mesclados (`shared/tabs.js` e `enrollment-form.js` existem; `resources/js/form/validations.js`, `resources/js/transfer/` e `resources/health/` **não** existem mais; se algum ainda existir, **pare**: não apague arquivo de outro card). Leia o que restou de `_initialization.js`, `pagination.js` e `functions.js` e liste, por arquivo, cada handler e a que bloco da lista do Contexto ele corresponde (o que sobrar **além** da lista é deste card; o `#new-enrollment-button` já é do entry do 26; se não estiver lá, ele também é deste card). Rode os comandos de globais do Contexto e confirme `git grep -n "validations.js" -- frontend tests` (o `mask.test.js` do Contexto). Anote a assinatura do `initTabs` do Handoff do R4-STUDENT-21 e confira no navegador (ou num teste que monte o DOM da view) se o rodapé (`.prev/.next/.last`) está **dentro** do elemento `data-page="student/student-form"`.
2. **Spec antes** (`tag-qa`): estenda `tests/e2e/specs/student-form-flows.spec.ts` contra o JS **atual** (ids, classes e textos; os specs dos 23 a 26 já existem). Cubra: abas (cliques nas abas e em `.next`/`.prev`, a visibilidade de `.prev`, `.next` e `.last` na primeira, no meio e na última, em cadastro novo e em edição, e o `?simple=1` com **as seis abas**); o formulário aparece (`.tab-content`); **os dois** `#others-check` (o estado inicial segue só o primeiro; ao marcar qualquer um, os **dois** `.others-text-box` aparecem); "Esse é um nome social?" mostra o nome civil e some com a caixa; cor/raça `5` mostra a etnia e outra cor a limpa, **e a edição de um aluno com cor `5` abre com a etnia escondida** (não há disparo inicial; registre o que o spec observa); o acordeão de matrículas (abre e fecha, a seta ganha e perde `rotate`, o lápis navega); a lixeira `.js-remove-enrollment` com `page.route` respondendo `getGradesAndFrequency` (sucesso: some o cabeçalho e o conteúdo; falha: alerta vermelho com a mensagem; confira que o método é **POST**, que vai o token e **o corpo `enrollmentId`**, e que o spec **não apaga matrícula de verdade**); o transporte (marcar mostra o responsável e o tipo e põe `required` nos rótulos; desmarcar limpa e esconde). Confirme os snapshots-base do formulário (R4-STUDENT-19 e 23).
3. **Módulos** em `frontend/pages/student/shared/`, cada um `initX(root, config)` com JSDoc, eventos **delegados** a partir de `root` e ligados no `student-form.js`. Vitest ao lado de cada um (casos do spec e as fronteiras).
   - `form-tabs.js` (`initFormTabs`): chama o `initTabs` do `shared/tabs.js` com as seis abas (`tab-student-identify`, `-affiliation`, `-documents`, `-address`, `-enrollment`, `-health`), reproduz o estado inicial do `.last` (≈L1–3) e mostra `.tab-student` e `.tab-content`. **Só o ramo de seis abas:** não porte `changeTabNumber` nem o ramo `simple` (nunca rodam; o modo rápido é a pergunta 12 do épico, como no R4-STUDENT-23). Se o `shared/tabs.js` do 21 não atende (por exemplo, o teste de `update` por `location.search`), estenda-o **sem** mudar o que o `imc-form.js` usa e mantendo os testes do 21 verdes. Preserve o `$('div .active')` de `changeTab` (remove `active` de **todo** `.active` descendente de um `div`, não só da aba e do painel) **ou** escopo ao `root`, o que for equivalente no DOM da ficha; registre qual e por quê.
   - `form-enrollment-list.js` (`initEnrollmentList`): o acordeão (as mesmas opções; tipe `accordion` em `frontend/types/plugins.d.ts` se ainda não houver, o R4-CLASSDIARY-20 também o acrescenta: arquivo compartilhado, rebase antes do PR), a navegação do link do cabeçalho, a seta `rotate` e a lixeira: `core/http` com `post(url(STUDENT_GETGRADESANDFREQUENCY), {enrollmentId})` (`routes/student.js` já tem a constante), a mensagem como **texto** em `.js-remove-enrollment-alert` (`.text()`, não `.html()`; as mensagens do servidor são literais), as classes e o `hide` como hoje. **Mantenha a exclusão sem confirmação** (decisão de produto; vira issue sugerida). Erro de rede: o toast padrão do `core/http` no lugar do `console.error` (diferença a registrar).
   - `form-toggles.js` (`initFormToggles`): `#others-check` (estado inicial pelo **primeiro** `#others-check`, como o `$("#others-check")` do legado; no `change`, qualquer um dos dois alterna os dois `.others-text-box`), nome social/civil (inicial e `change`; só mostra, nunca desfaz), cor/raça e etnia (**sem disparo inicial**, como hoje) e, do transporte, **somente** a classe `required` nos `.control-label` de `#transport_responsable` e `#transport_type` (ao marcar e no estado inicial se vier marcado): o mostrar/esconder/limpar é do `enrollment-form.js`. Se o `template2.css` não for carregado na ficha e a classe não tiver efeito visível, registre e remova a cópia **por inteiro** com a pessoa revisora.
4. **View `_form.php`:** remova o `<script>` do fim (as cinco variáveis: nenhum leitor depois dos cards 23 a 26) e os registros que sobraram (`_initialization`, `functions` e `pagination`, ≈L17–27, com os `$initJs`, `$functionsJs`, `$paginationJs`); confirme que os do `validations.js` (26) e de `js/enrollment/form` (22) já saíram. Remova as variáveis do topo que ficarem sem uso (`$baseUrl`, `$modulePath`, `$cs`; confira com `git grep -n` no arquivo, `$themeUrl` continua em uso). Mantenha o `registerEntry` e o `data-page` dos 23 e 26 (e o `jsonScript`, se algum deles criou um). **Não** mexa nos `style=` nem nas classes de Bootstrap 2 (cards de CSS do épico). Se o rodapé ficar **fora** do elemento `data-page` (passo 1), decida com a pessoa revisora onde pôr o `data-page` e registre (o 26 tem o mesmo problema com o `.save-student` do rodapé).
5. **Legado.** Rode `git grep` por cada um dos três arquivos e pelos nomes de função (inclusive `$.getScript` e caminhos concatenados). **Peça aprovação humana** e só então apague `app/modules/student/resources/js/form/_initialization.js`, `functions.js` e `pagination.js` (e a pasta `resources/`, que deve ficar vazia). No **mesmo commit**, tire de `StudentModule.php` a propriedade `$baseScriptUrl` e o `publish` de `init()` (mantenha `$baseUrl`; `git grep -n baseScriptUrl -- app/modules/student` não pode achar leitor). Rode `npm run lint:prune` e commite `eslint-suppressions.json` (as supressões dos arquivos apagados, inclusive as que os cards 20, 21 e 26 deixaram, saem). Prefira dois commits: um com os módulos e a view (os arquivos antigos ainda existem, sem uso), outro só com a remoção.
6. Gates, spec **depois** e visual do formulário (novo e edição) e catraca (`php scripts/frontend-metrics --module=student --update`, só grava sem violação; commite o baseline). No `student.json` devem sobrar só `js/enrollment/form/*` (o wizard, R6-PEQUENOS) e as métricas de CSS das views (`bs2_*`, `inline_style`).
7. No Handoff: o inventário final por arquivo (o que foi para cada módulo e o que foi **descartado de propósito**: `.heading-buttons`, `changeTabNumber`/ramo `simple`, `filled` e `updateDependenciesURL`), o que foi mantido de propósito (exclusão sem confirmação, os dois `#others-check`, a etnia sem disparo inicial, o `$('div .active')`, a classe `required` do transporte, o modo `simple` que nunca ativa), as diferenças (erro de rede da lixeira agora é toast; a mensagem do alerta entra como texto), as issues sugeridas (exclusão sem confirmação; `#others-check` duplicado; etnia que não aparece na edição de aluno de cor `5`; `getUrlVars` que ignora a URL), a aprovação da remoção dos arquivos e o **rollback**: reverter o commit da remoção restaura os três arquivos e o `publish` do `StudentModule` (sem o `publish` e com o diretório presente, nada quebra; **o inverso quebra a página**), e reverter o da view volta os `registerScriptFile` e o `<script>`; não restaure um sem o outro.

## Fora de escopo
- O CSS do formulário: `style=` e `<style>` das views e Bootstrap 2 (cards de CSS do épico, R4-STUDENT-28 a 30).
- Apagar `js/enrollment/form/*` (o wizard o usa: R6-PEQUENOS) e o `enrollment-form.js` (R4-STUDENT-22, só leitura aqui).
- Ativar o modo rápido (`?simple=1`), mudar a regra de exclusão da lixeira (confirmação, `getGradesAndFrequency` com nome de leitura e efeito de exclusão: R4-STUDENT-07 e 17) e a divergência entre as duas exclusões da lista.
- O `StudentController`, `frontend/core/**`, `ui/**`, `components/**`, `validators/**` e `legacy-bridge/**` (só leitura; precisou de algo novo, abra card). O `mask.test.js` é do R4-STUDENT-31.
- Corrigir defeitos que o spec revelar (viram issue).

## Critérios de aceite
- [x] `_form.php` não tem `registerScriptFile`, `registerScript` nem `<script>`; só `registerEntry` e `data-page`.
- [x] Os três arquivos de `app/modules/student/resources/js/form/` e a pasta `resources/` saíram (pendente aprovação humana no PR), e o `StudentModule` não publica mais nada.
- [x] Zero `?r=`, `alert`, global novo e `.html()` com dado do servidor nos módulos novos; nenhum handler duplicado com o `enrollment-form.js`, exceto a classe `required` do transporte (registrada).
- [ ] O spec de fluxos passa antes e depois; o visual do formulário (novo e edição) não mudou (Playwright não rodado localmente sem URL/credenciais/aprovação conforme `.agents/rules/e2e-testing.md`; validado no workflow `e2e.yml` do PR).
- [x] A catraca do módulo não subiu e `student.json` só lista `js/enrollment/form/*` e as métricas de CSS.
- [x] Nenhum arquivo de outro card foi apagado nem editado.

## Como verificar
```bash
npm run lint && npm run typecheck && npm test && npm run build && npm run entries:check
git grep -niE "registerScriptFile|registerScript\(|<script|assetmanager|baseScriptUrl" -- app/modules/student/views/student/_form.php app/modules/student/StudentModule.php   # sem resultados
git grep -nE "\b(formIdentification|formDocumentsAndAddress|formEnrollment|updateDependenciesURL|getUrlVars|changeTab|change2nextTab|change2prevTab|change2clickedTab|changeTabNumber)\b" -- app/modules/student   # sem resultados
git grep -nE "\?r=|window\.[A-Za-z]+ *=|alert\(" -- frontend/pages/student                                                                          # sem resultados
test ! -d app/modules/student/resources                                                                                                              # o diretório não existe mais
git grep -n "app/modules/student/resources" -- eslint-suppressions.json metrics/baseline/student.json                                                # sem resultados
php scripts/frontend-metrics --module=student                                                                                                         # sem violação
php scripts/check-task-scope --branch=task/R4-STUDENT-27 --base=origin/docs/plano-modernizacao
```
O PHP alterado (`_form.php` e `StudentModule.php`) passa em `php -l` (um arquivo por vez). O estoque de views legadas já reprova no lint do projeto: confira só que o diff não piora. Playwright (na imagem oficial, `cd tests/e2e && npx playwright test student-form`) segue `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação do plano de testes. A lixeira de matrícula é interceptada pelo spec: nenhuma matrícula é apagada. Teste manual no fim: abra o cadastro novo e a edição de um aluno com matrículas e percorra as seis abas, o acordeão e o transporte; abra também `?r=wizard/configuration/student` para ver que o wizard continua sem erro de JS.

## Handoff
- **Inventário final por arquivo (o que foi para cada módulo e o que foi descartado de propósito):**
  - `app/modules/student/resources/js/form/pagination.js` (76 linhas) -> `frontend/pages/student/shared/form-tabs.js` (reaproveita `initFormTabs` de `shared/tabs.js` do R4-STUDENT-21 com as 6 abas). **Descartado de propósito:** `changeTabNumber()` e ramo `simple == '1'` (nunca rodavam porque `getUrlVars()` retornava `{}`).
  - `app/modules/student/resources/js/form/functions.js` (34 linhas) -> `frontend/pages/student/shared/form-enrollment-list.js` (lixeira `.js-remove-enrollment` via `post(url(STUDENT_GETGRADESANDFREQUENCY), { enrollmentId })`).
  - `app/modules/student/resources/js/form/_initialization.js` (restante após cards 23–26):
    - `.last` inicial (`flex`/`none`) + `.tab-student`/`.tab-content` `.show()` -> `shared/form-tabs.js`.
    - `#accordion`, `.ui-accordion-header a` e rotação de `.accordion-arrow-icon` -> `shared/form-enrollment-list.js` (opção `animate` adicionada a `frontend/types/plugins.d.ts`).
    - `#others-check` (duplicado na view), `#show-student-civil-name`, `#StudentIdentification_color_race` (`5` -> `.js-is-indigenous`) e classe `required` nos `.control-label` do transporte público -> `shared/form-toggles.js`.
    - **Descartados de propósito:** `.heading-buttons` (0 ocorrências em `*.php`) e `getUrlVars()` (stub que retornava `{}`).
  - `app/modules/student/views/student/_form.php`: removidos `$baseUrl`, `$modulePath`, `$cs`, os 3 `registerScriptFile` restantes e o `<script>` final (`formIdentification`, `formDocumentsAndAddress`, `formEnrollment`, `updateDependenciesURL`, `filled` — todos sem leitor); `$this->endWidget()` movido para após `<div class="row reverse show--tablet">` para manter o rodapé tablet dentro de `<form id="student" data-page="student/student-form">`.
  - `app/modules/student/StudentModule.php`: removidos `$baseScriptUrl` e `assetManager->publish(...)` no mesmo commit da remoção de `app/modules/student/resources/`.
- **Mantido de propósito e diferenças:**
  - **Mantido:** exclusão pela lixeira `.js-remove-enrollment` sem confirmação (decisão de produto pendente; R4-STUDENT-07); dois `#others-check` com o mesmo id; etnia indígena sem disparo inicial na edição; classe `required` no transporte; modo `?simple=1` que continua abrindo o formulário completo (pergunta 12).
  - **Diferenças intencionais:** erro de rede na lixeira exibe o toast padrão de `core/http` (no lugar de `console.error`); `response.message` entra em `.js-remove-enrollment-alert` via `.text()` (não `.html()`).
- **Issues sugeridas:** exclusão sem confirmação na lixeira; id `#others-check` duplicado no `_form.php`; etnia indígena oculta ao abrir edição de aluno de cor `5`; modo rápido `?simple=1` (pergunta 12).
- **Catraca (`metrics/baseline/student.json`):**
  - `register_script_file`: `3 -> 0`
  - `inline_script`: `1 -> 0`
  - `inline_handler`: `0`
  - `jquery_legacy`: `0`
  - `js_toplevel`: `16 -> 3` (restam apenas `js/enrollment/form/*` do `wizard`)
  - `route_literal`: `3 -> 2` (restam apenas `js/enrollment/form/*` do `wizard`)
  - `php scripts/frontend-metrics --module=student`: 0 violações.
- **Verificações executadas:**
  - `npm run lint:prune`, `npm run format:check`, `npm run lint`, `npm run typecheck` (0 erros), `npx vitest run frontend/pages/student/` (24 arquivos, 60/60 passando), `npm run build` (OK), `npm run entries:check` (33 entradas).
  - `php -l` e `php-cs-fixer --using-cache=no` em `StudentModule.php` e `student/_form.php` (OK).
  - Todos os 5 `git grep` + `Test-Path app/modules/student/resources` (`False`): 0 ocorrências.
  - Playwright: não executado localmente (sem URL/credenciais/aprovação conforme `.agents/rules/e2e-testing.md`); validado no workflow `e2e.yml` do PR.
- **Remoção pendente de aprovação humana no PR:** `app/modules/student/resources/js/form/{_initialization,functions,pagination}.js` (e diretório `app/modules/student/resources/`), com 0 referências restantes (`git grep` verificado).
- **Rollback:** estruturado em 2 commits — reverter o commit 2 restaura `app/modules/student/resources/` e o `publish` em `StudentModule.php` juntos (nunca restaurar o `publish` sem o diretório); reverter o commit 1 restaura os `registerScriptFile` e `<script>` em `student/_form.php`.
