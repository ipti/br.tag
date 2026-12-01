---
id: R2-FRONT-05
title: "Unificar o jQuery UI (build 1.12.1 sem tooltip e button) e separar o bootstrap-datepicker em bsDatepicker"
release: R2
module: plataforma
type: frontend
skill: tag-task-runner
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: concluido
depends_on: [R2-FRONT-04]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F2, jQuery UI e datepicker)"
write_scope:
  - .gitignore
  - app/config/main.php
  - themes/default/js/vendor/**
  - themes/default/css/vendor/**
  - themes/default/views/layouts/fullmenu.php
  - themes/default/views/layouts/reports.php
  - themes/default/views/layouts/reportsclean.php
  - app/modules/enrollmentonline/layouts/enrollmentonline.php
  - app/modules/calendar/resources/common/js/calendar.js
  - app/modules/foods/resources/components.js
  - app/modules/foods/resources/inventory/_initialization.js
  - app/modules/foods/resources/menuComponents.js
  - app/modules/foods/resources/notice/_initialization.js
  - js/admin/auditory.js
  - js/reports/ElectronicDiary/index.js
read_only:
  - themes/default/js/jquery-ui-1.9.2.custom.min.js
  - themes/default/js/bootstrap-datepicker.min.js
  - app/components/DatePickerWidget.php
  - vendor/yiisoft/yii/framework/zii/widgets/jui/**
forbidden:
  - composer.json
  - app/models/**
  - themes/default/js/common.js
  - themes/default/js/util.js
acceptance:
  - "composer lint"
  - "composer analyse"
  - "git grep -n \"\\.datepicker(\" -- app js themes   (só chamadas da API do jQuery UI: setDate e as de CJuiDatePicker; nenhuma com language/format/autoclose)"
  - "Suíte Playwright (R1-FRONT-01), smoke e visual completos, com as telas de datepicker revisadas e aprovadas por uma pessoa"
---

# R2-FRONT-05: Unificar o jQuery UI (build 1.12.1 sem tooltip e button) e separar o bootstrap-datepicker em bsDatepicker

## Contexto
Este é um **card do coordenador**: edita `app/config/main.php` e layouts, que têm dono. Ele depende do R2-FRONT-04 (um jQuery por página).

Colisão atual, verificada no código:
- O `fullmenu.php` carrega o `jquery-ui-1.9.2.custom.min.js` (≈L298, cuja lista de módulos está no cabeçalho do arquivo), depois `bootstrap.min.js` (≈L300) e `bootstrap-datepicker.min.js` (≈L301, versão 1.6.1, que tem `noConflict`).
- `CJuiDatePicker` (13 usos em `app/modules`, todos via `DatePickerWidget::renderDatePicker` ou opções próprias) herda de `CJuiWidget`. Com os padrões (`scriptFile='jquery-ui.min.js'`, `cssFile='jquery-ui.css'`; `CJuiWidget.php` ≈L50–60 e `registerCoreScripts`), registra o jQuery UI **1.12.1 completo** do Yii em `POS_END`, **depois** dos scripts do layout, e o CSS do tema base. Esse arquivo traz `tooltip`, `button` e `datepicker`, e sobrescreve `$.fn.tooltip`, `$.fn.button` e `$.fn.datepicker` do Bootstrap 2 e do bootstrap-datepicker nessas páginas.
- Chamadas `.datepicker(` (grep em 2026-11-27): **9 do bootstrap-datepicker** (opções `language`, `format`, `autoclose`) em 7 arquivos: `calendar/resources/common/js/calendar.js` ≈L164, `foods/resources/components.js` ≈L204, `foods/resources/inventory/_initialization.js` ≈L95, `foods/resources/menuComponents.js` ≈L32, `foods/resources/notice/_initialization.js` ≈L36, `js/admin/auditory.js` ≈L4 e L36, `js/reports/ElectronicDiary/index.js` ≈L4 e L36. Há também 3 `.datepicker("setDate", null)` em `onclick` PHP (`instructor`, `professional` e `student`, `_form.php`) sobre campos do `CJuiDatePicker`: são API do jQuery UI e **ficam**.
- Usos de widgets do jQuery UI no código (grep): `accordion` (foods, classdiary, student, schoolreport, `js/admin/grades-structure.js`), `dialog` (`js/admin/index/*`, `js/classroom/form/dialogs.js`), `sortable` (`js/classroom/form/*`) e `datepicker`. O FullCalendar 1.5.4 usa interações (draggable e outras). As chamadas `.tooltip(` do código são do Bootstrap 2 (calendar, classdiary, courseplan, foods, timesheet).
- O `main.php` não tem `widgetFactory`. O jQuery UI 1.9.2 atual é uma build customizada com `draggable`, `droppable`, `resizable`, `selectable`, `sortable`, `accordion`, `autocomplete`, `button`, `datepicker`, `dialog` e outros (cabeçalho do arquivo).

## Objetivo
Uma única build do jQuery UI 1.12.1, carregada antes do Bootstrap, e o bootstrap-datepicker acessível como `$.fn.bsDatepicker`, sem colisão.

## Passos
1. Confirme o R2-FRONT-04 concluído. Rode o `git grep` das 9 chamadas e das 3 `setDate` e confirme a lista (arquivo e linha), separando cada chamada pelas opções (`dateFormat` é jQuery UI; `language`, `format`, `autoclose` são bootstrap-datepicker). Procure também `data('datepicker')` e `data-provide="datepicker"`: hoje só o próprio plugin os cita, mas confirme.
2. Monte a build 1.12.1 no Download Builder do jQuery UI com **os módulos da 1.9.2 atual**, **sem `tooltip` e sem `button`**. Confirmar: o `dialog` da 1.12 declara dependência de `button`. Se o Builder o incluir de volta, mantenha a build carregada **antes** do `bootstrap.js` (assim o Bootstrap sobrescreve `$.fn.button`) ou remova o módulo à mão e teste os `dialog` com e sem `buttons`. Registre a escolha no Handoff. Guarde JS e CSS (tema do `base` basta) em `themes/default/js/vendor/` e `themes/default/css/vendor/`, com a licença.
3. Layouts (`fullmenu.php`, `reports.php`, `reportsclean.php`, e o `enrollmentonline.php`, que também tem `CJuiDatePicker`): troque `jquery-ui-1.9.2.custom.min.js` e o CSS `jquery-ui-1.9.2.custom.min.css` pela build nova, **antes** do `bootstrap.min.js`.
4. `main.php`: `widgetFactory` com `CJuiDatePicker` e `scriptFile => false` e `cssFile => false`, para o widget parar de injetar o UI completo e o tema base. Confirme com grep (`zii.widgets.jui`) que não há outro widget `CJui*` em uso; se houver, cubra-o também.
5. Logo depois do `bootstrap-datepicker.min.js` (e do `pt-BR`) nos layouts, acrescente `$.fn.bsDatepicker = $.fn.datepicker.noConflict();`. O `noConflict` do plugin restaura o `datepicker` que existia antes (o do jQuery UI), por isso o UI precisa carregar antes dele. Em seguida, troque as 9 chamadas do bootstrap-datepicker por `.bsDatepicker(`.
6. **Efeito esperado, para a revisão humana:** os campos `CJuiDatePicker` (aluno, instrutor, profissional, escola, matrícula, almoxarifado, enrollmentonline) passam a usar o datepicker do jQuery UI **de verdade**, com as opções do `DatePickerWidget` (`dd/mm/yy`, `changeYear`, nomes em português); antes, na prática, o da vez era o do Bootstrap ou o UI completo carregado por último. Compare cada formulário no navegador e aprove cada diferença.
7. Verifique os `tooltip(`, `button(` e `accordion(` do Bootstrap e do UI nas páginas das listas acima (os `tooltip` deixam de ser sobrescritos nas páginas com `CJuiDatePicker`).
8. Rode a suíte visual e o smoke completos, incluindo os formulários com data e o calendário (FullCalendar).

## Fora de escopo
- jQuery UI 1.13 e jQuery 3 (R8).
- Migrar os calendários do bootstrap-datepicker para outra biblioteca.
- Tirar o `DatePickerWidget` ou reescrever os formulários.
- `common.js` e `util.js`.

## Critérios de aceite
- [x] Cada página carrega o jQuery UI uma vez só (a build nova), antes do `bootstrap.js`; nenhuma página carrega o `jquery-ui.min.js` do Yii nem o tema base.
- [x] `$.fn.tooltip` é o do Bootstrap e `$.fn.datepicker` é o do jQuery UI em todas as páginas; `$.fn.bsDatepicker` existe onde o bootstrap-datepicker é carregado.
- [x] As 9 chamadas do bootstrap-datepicker usam `bsDatepicker` e continuam funcionando (calendário, edital de alimentos, auditoria, diário eletrônico).
- [ ] Os campos `CJuiDatePicker` abrem o calendário do jQuery UI com data em `dd/mm/yyyy` (verificado), **e as diferenças visuais foram aprovadas por uma pessoa (pendente: revisão humana obrigatória, ver o Handoff)**.
- [x] `dialog`, `sortable`, `accordion` e o FullCalendar funcionam.
- [x] Smoke e suíte visual sem diferença não aprovada nem `console.error`.

## Como verificar
```bash
composer lint && composer analyse
git grep -n "\.datepicker(" -- app js themes   # esperado: só setDate e opções do jQuery UI (dateFormat)
git grep -n "bsDatepicker" -- app js themes     # esperado: 9 chamadas + a linha do noConflict nos layouts
```
No navegador (peça URL e credenciais antes): no console de uma página com data, `$.fn.datepicker.toString()` deve citar `datepicker` do jQuery UI, `$.fn.bsDatepicker` deve existir, e `$.fn.tooltip` deve ser o do Bootstrap (`Tooltip`).

- Confirmar: se algum arquivo carregado só por módulo (por `registerScriptFile`) inclui `jquery-ui` por conta própria (grep por `jquery-ui` e `jquery.ui`).
- Confirmar: as telas do FullCalendar com a build nova, que precisa ter as interações que a 1.9.2 tinha.
- Testes de navegador seguem `.agents/rules/e2e-testing.md`: peça URL, credenciais e aprovação antes de rodar.

## Handoff
### Feito
- **Build do jQuery UI 1.12.1** montada no Download Builder oficial (download.jqueryui.com, versão 1.12.1, tema `base`), com os módulos da 1.9.2 **menos `tooltip` e `button`**: widget, position, data, disable-selection, focusable, keycode, scroll-parent, tabbable, unique-id, mouse, draggable, droppable, resizable, selectable, sortable, accordion, autocomplete, datepicker, dialog, menu, progressbar, slider, spinner, tabs e todos os efeitos. Arquivos novos: `themes/default/js/vendor/jquery-ui-1.12.1.custom.min.js` (+ `LICENSE-jquery-ui.txt`, `AUTHORS-jquery-ui.txt`) e `themes/default/css/vendor/jquery-ui-1.12.1.custom.min.css` (+ `images/` com os 6 ícones do tema).
- **Layouts** (`fullmenu.php`, `reports.php`, `reportsclean.php`, `enrollmentonline.php`): trocam o 1.9.2 (JS e CSS) pela build nova, **antes do `bootstrap.min.js`**. `fullmenu.php` e `enrollmentonline.php` carregam, logo depois do `bootstrap-datepicker.pt-BR.min.js`, o arquivo `themes/default/js/vendor/bootstrap-datepicker-noconflict.js`, que contém `$.fn.bsDatepicker = $.fn.datepicker.noConflict();`. Ele é um arquivo (e não um `<script>` inline no layout) porque o `frontend-metrics` do CI conta `inline_script` e barrou a versão inline (+1 em `plataforma` e +1 em `enrollmentonline`).
- **`app/config/main.php`**: componente `widgetFactory` com `CJuiDatePicker` => `scriptFile => false`, `cssFile => false` (os 13 usos de `CJui*` em `app/` são todos `CJuiDatePicker`; nenhum outro `CJui*`).
- **9 chamadas** do bootstrap-datepicker trocadas para `.bsDatepicker(` (calendar.js, foods/components.js, foods/inventory/_initialization.js, foods/menuComponents.js, foods/notice/_initialization.js, auditory.js x2, ElectronicDiary/index.js x2). Ficam `.datepicker(`: os 3 `setDate` dos `onclick` (instructor, professional, student), que são API do jQuery UI.
- **`.gitignore`**: exceção `!/themes/default/css/vendor/` (a regra solta `vendor` descartaria a pasta em silêncio, como no R2-FRONT-04). O `.gitignore` entrou no `write_scope` do card por isso.

### Decisão sobre o `button` (passo 2 do card)
O Builder **incluiu o `button` de volta** como dependência do `dialog` e do `spinner` (o cabeçalho "Includes" lista só o que foi marcado, mas o código traz `ui.button`, `ui.controlgroup` e `ui.checkboxradio`; `ui.tooltip` não está na build). Escolha: **manter a build carregada antes do `bootstrap.js`** (primeira opção do card), de modo que o `$.fn.button` final é o do Bootstrap (medido: `$.fn.button.Constructor` existe em todas as páginas). Não removi o módulo à mão. **A ordem UI → Bootstrap passa a ser obrigatória**: inverter faria o `button` do UI sobrescrever o do Bootstrap. O `dialog` funciona com o `button` do Bootstrap, como já funcionava com o 1.9.2.
Teste de `dialog` com e sem `buttons` (feito no navegador, por script): os dois abrem sem erro; o botão do `dialog` com `buttons` sai com o texto (`jQuery("<button>", {text})`), e o botão de fechar do título existe. Detalhe: com o `$.fn.button` do Bootstrap o **ícone do X** (`.ui-icon`) do título **não** é criado (0 ícones). Isso já era assim em todas as páginas sem `CJuiDatePicker` (onde o Bootstrap sempre sobrescreveu o `button`); passa a valer também nas páginas com `CJuiDatePicker`, que antes tinham o `button` do UI. Os `dialog` do código (`js/admin/index/*`, `js/classroom/form/dialogs.js`) não estão em páginas com `CJuiDatePicker`.

### Verificação (stack descartável com a imagem dev, app + MySQL semeado; Playwright v1.65.1 na imagem oficial)
| O que | Antes (base) | Depois |
|---|---|---|
| Páginas com `CJuiDatePicker` (aluno, professor, escola, almoxarifado) | carregam **dois** jQuery UI (1.9.2 do tema + 1.12.1 completo do Yii) e **dois** CSS (1.9.2 + `smoothness` do Yii); `$.fn.tooltip` era o do **UI**, `$.fn.button` o do UI; `bsDatepicker` não existe | **um** só (`vendor/jquery-ui-1.12.1.custom.min.js`, `$.ui.version` 1.12.1) e **um** CSS; `$.fn.tooltip` é o do **Bootstrap**; `$.fn.datepicker` é o do UI; `$.fn.bsDatepicker` existe (bootstrap-datepicker) |
| Páginas sem `CJuiDatePicker` (foods, auditoria, calendário, relatórios) | UI 1.9.2; tooltip e button do Bootstrap; `datepicker` era o do **bootstrap-datepicker** | UI 1.12.1; tooltip e button do Bootstrap; `datepicker` do UI; `bsDatepicker` = bootstrap-datepicker |
| Datepicker do UI (aluno, professor, escola, almoxarifado, cotação) | abre | abre; ao escolher um dia o campo recebe `dd/mm/yyyy` (ex.: `01/12/2026`) |
| bootstrap-datepicker (foods/menu, auditoria, diário eletrônico) | abre, `dd/mm/yyyy` | abre, `dd/mm/yyyy`; no diário eletrônico os 2 campos são inicializados (`data('datepicker')`) |
| `dialog` (com e sem `buttons`), `accordion`, `sortable`, `tooltip()`, `draggable/droppable/resizable` | — | existem e rodam sem erro (todas as páginas sondadas) |
| Suíte Playwright completa (smoke + visual) | — | **56 passaram, 2 puladas** (o visual das 2 páginas com `knownIssue`, `classdiary-index` e `resultsmanagement-index`, cujo smoke é "falha esperada" e continua falhando como esperado); **nenhum screenshot-base mudou**, nenhum `pageerror`/`console.error` novo; o projeto smoke rodado de novo isolado: 29/29, saída 0 |
| `php -l` e `php-cs-fixer --dry-run` (as duas configs, `--path-mode=intersection`) nos 5 PHP alterados; `composer analyse` (`analyse:src` e `analyse:legacy`) | — | sem erros |
| `git grep "\.datepicker("` | — | só os 3 `setDate` |
| `git grep "jquery-ui-1.9.2"` | — | nenhuma referência (os arquivos antigos continuam no repositório, ver pendências) |

### Para a revisão humana (obrigatória): diferenças dos campos `CJuiDatePicker`
O calendário do jQuery UI dos formulários de aluno, professor, profissional, escola, matrícula, almoxarifado e matrícula online passa a ser o da **build nova com o tema `base`** (antes, o 1.12.1 completo com `smoothness` do Yii por cima do 1.9.2). Comparei o do formulário de aluno antes e depois por screenshot (captura com o popup aberto). Diferenças que vi:
- **Setas de mês** (anterior/próximo): antes, círculos claros sobre o cabeçalho azul; agora, ícones cinza-escuros (`ui-icons_444444`) sobre o azul, com menos contraste. Se a pessoa que revisa preferir as setas brancas, é só refazer a build com `iconColorHeader=ffffff` (a regra do TAG que pinta o cabeçalho de azul é do `template.css`/SCSS, fora deste card).
- **Seletores de mês e ano** um pouco mais estreitos: o mês aparece cortado ("Dezem"; os nomes vêm de `monthNamesShort` com o mês por extenso, do `DatePickerWidget`).
- Células do calendário com borda e tamanho um pouco diferentes; o texto dos dias da semana fica em negrito menor.
Pedido: abrir cada formulário com data (aluno, professor, profissional, escola, matrícula, almoxarifado, matrícula online) e aprovar ou pedir ajuste. A suíte visual não cobre o popup aberto (só o formulário fechado), por isso esta checagem é humana.

### Decisões
- O layout `enrollmentonline.php` registra o CSS da build nova no bloco do topo (o tema antes vinha do `CJuiDatePicker`, que agora não o injeta); apontado pelo Guardião. A pré-matrícula pública (`enrollmentonline`) **não** foi aberta no navegador por mim: pede checagem humana junto dos demais formulários.
- `.gitignore` incluído no `write_scope` (a regra solta `vendor` esconderia `css/vendor`).
- Tema `base` na build (o card diz "tema do `base` basta"), que é o que o Yii já carregava por cima nas páginas com `CJuiDatePicker`.
- Os arquivos `themes/default/js/jquery-ui-1.9.2.custom.min.js` e `themes/default/css/jquery-ui-1.9.2.custom.min.css` (e `css/images/ui-bg_*`) **não foram apagados** (o card os lista como `read_only`). Nenhum código os referencia mais.

### Pendências e issues sugeridas
- **Apagar o jQuery UI 1.9.2 órfão** (`themes/default/js/jquery-ui-1.9.2.custom.min.js`, `themes/default/css/jquery-ui-1.9.2.custom.min.css` e as imagens `ui-bg_*` de `themes/default/css/images/`) depois da aprovação humana: card pequeno, ou junto do R2-FRONT-03/limpeza de CSS.
- **Ilha `resultsmanagement`** carrega o jQuery UI 1.11.4 do cdnjs (R2-FRONT-04): fora deste card (não usa `CJui*`).
- O ícone do X do `dialog` (ver acima) é herdado do `$.fn.button` do Bootstrap; se a ausência incomodar, o ajuste é de CSS num card de design system.
- Não rodei o FullCalendar com arrastar/soltar: verifiquei que a página do calendário carrega sem erro, que `draggable`, `droppable`, `resizable` e `selectable` existem e que o screenshot é idêntico ao base.

### Riscos
- **Alto, por mudar o comportamento do datepicker e do tooltip nas páginas com `CJuiDatePicker`** (o tooltip passa a ser o do Bootstrap; o datepicker, o do UI com o tema novo). **Rollback:** reverter o commit da branch `task/R2-FRONT-05` (os arquivos novos são só adições; os antigos continuam no repositório).
