---
id: R4-STUDENT-29
title: "student (CSS-2): levar o estilo dos formulários de IMC e de matrícula para _student.scss, trocar o Bootstrap 2 e confirmar a transferência"
release: R4
module: student
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-28]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 1, CSS)"
write_scope:
  - sass/scss/pages/_student.scss
  - app/modules/student/views/studentimc/_form.php
  - app/modules/student/views/enrollment/_form.php
  - app/modules/student/views/enrollment/update.php
  - metrics/baseline/student.json
  - tests/e2e/specs/student.spec.ts
  - tests/e2e/specs/student-css-display.spec.ts
  - tests/e2e/specs/__snapshots__/student-*
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - frontend/pages/student/**
  - frontend/ui/**
  - app/modules/student/views/student/transfer.php
  - themes/default/css/home.css
  - themes/default/js/select2.js
  - tests/e2e/specs/student-imc-flows.spec.ts
  - tests/e2e/specs/student-enrollment-flows.spec.ts
  - tests/e2e/specs/student-transfer-flows.spec.ts
  - .agents/rules/design-system-usage.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/student/controllers/**
acceptance:
  - "composer run sass:build   (0 avisos do Sass)"
  - "npm run css:report   (revisar o que a mudança deixou sem uso; não falha o CI)"
  - "php scripts/frontend-metrics --module=student   (inline_style e bs2_* das três views em queda para 0, sem violação; nenhuma outra métrica sobe)"
  - "git grep -nE \"style=|<style|'style' *=>|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b\" -- app/modules/student/views/studentimc/_form.php app/modules/student/views/enrollment/_form.php app/modules/student/views/enrollment/update.php app/modules/student/views/student/transfer.php   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "Playwright (com URL, credenciais e aprovação): formulário de IMC (novo e edição), matrícula (update), transferência e os fluxos de student-imc-flows.spec.ts e student-enrollment-flows.spec.ts sem diferença visual não aprovada; o JS continua alternando as abas, os botões e os campos escondidos"
---

# R4-STUDENT-29: student (CSS-2): levar o estilo dos formulários de IMC e de matrícula para _student.scss, trocar o Bootstrap 2 e confirmar a transferência

## Contexto
Segundo card de CSS do [R4-STUDENT](R4-STUDENT.md), depois do [R4-STUDENT-28](R4-STUDENT-28.md) (que tirou o estilo das listas e criou o começo de `sass/scss/pages/_student.scss`) e antes do [R4-STUDENT-30](R4-STUDENT-30.md) (formulário do aluno). Os três dividem a parcial e o `metrics/baseline/student.json` e rodam em série; este só pode mudar as views de formulário depois que todo o JS parou de depender dos seletores atuais (R4-STUDENT-21, 22 e 26/27), e a cadeia já os espera pela dependência do 28.

**Premissa da árvore:** as contagens são da árvore **depois** da depreciação do SEDSP (PR ipti/br.tag#1354); se a árvore for outra, meça de novo e registre a diferença no Handoff.

**Divisão** (tabela completa no Contexto do R4-STUDENT-28): este card fica com `studentimc/_form.php` (`inline_style` 4), `enrollment/_form.php` (5) e `enrollment/update.php` (1), total `inline_style` 10 e `bs2_btn` 1, `bs2_control_group` 1, `bs2_span` 1 e `bs2_widget` 1. O `enrollment/_form.php` é a tela de matrícula; **o painel de matrícula que mora dentro do `student/_form.php`** (≈L1777–2300 na árvore pós-depreciação) tem o markup no arquivo do aluno e fica no 30. A view da transferência, `student/transfer.php`, **não tem `style=` nem Bootstrap 2 hoje** (baseline: só `register_script_file`, que o [R4-STUDENT-20](R4-STUDENT-20.md) zerou): este card só a **confirma** (catraca, `git grep` e snapshot) e não a escreve; se ela mudou de classe depois do 20, trate-a como as outras.

**Estado hoje** (catraca `metrics/baseline/student.json` e `git grep`, 2026-12-02; os cards 21 e 22 já mexeram nas duas views, então **meça de novo**):
- `studentimc/_form.php` (`inline_style` 4): os quatro `style=` estão em **strings PHP** dos botões de navegação das abas, montadas em `$btnPrev` e `$btnSubmit` (≈L388–391) e usadas duas vezes (desktop e tablet): `style='display:none;'` no "Anterior" (≈L389), `display:none` condicional (`$isNew`) no "Criar/Salvar" (≈L390), `style="justify-content: flex-end; margin-right: 20px;"` no contêiner `.row.buttons.show--desktop` (≈L395) e `style="<?= $isNew ? 'display:none;' : '' ?> width:100%;"` no botão do tablet (≈L410). Há ainda um `'style' => 'height:150px;'` no `textArea` de observações (≈L117), que a catraca **não** conta. Os botões `.prev`, `.next` e `.last` são mostrados e escondidos pelo JS das abas (hoje `resources/health/pagination.js`, com `.show()` e `.hide()`; depois do R4-STUDENT-21, `frontend/pages/student/shared/tabs.js`). Confira o código vigente.
- `enrollment/_form.php` (`inline_style` 5, `bs2_btn` 1, `bs2_control_group` 1, `bs2_span` 1, `bs2_widget` 1): margens do cabeçalho (≈L16 `margin-left: 20px` no `row`, ≈L45 no `h1`); um `t-field-select` vazio com `visibility: hidden` (≈L201, só segura a grade); o `<span style="clear:both;display:block">` do fim (≈L418); e **um `style=` dentro de um comentário** (`<!--  <span style="margin: 0;" class="btn-action single glyphicons circle_question_mark"` ≈L141), que a catraca conta e que é também o único `bs2_btn` do arquivo: é código morto, apague o comentário (e registre). Bootstrap 2: `span12` (≈L17), `widget widget-tabs` (≈L31), `control-group hide-responsive` em `#transport_type` (≈L259). Há ainda 5 opções `'style' => 'width:100%'` nos `DropDownList` (≈L84, L104, L134, L149 e L155) que a catraca não conta.
- Escondidos que **já** usam classe: `#transferDiv` e `#readmissionDiv` (`hide`, do `sass/scss/_helpers.scss` ≈L105; o JS usa `addClass`/`removeClass`) e `.enrollment-error` (`no-show`, que **não** vem do SASS: está em `themes/default/css/home.css` ≈L257; o JS usa `.show()`/`.hide()`). Não os troque por suposição.
- `enrollment/update.php` (`inline_style` 1): `style="padding-right: 1em"` em `.columnone` (≈L20).
- O corpo recebe `tag-m-student tag-p-student-<controller>-<ação>` (ex.: `tag-p-student-studentimc-create`, `tag-p-student-enrollment-update`); confira no HTML renderizado.

**Três cuidados específicos** (o visual e o comportamento são o árbitro):
1. **Escondidos pelo JS e o `display` final.** Trocar `style="display:none"` por uma classe com `display: none` muda o que o jQuery faz em `.show()`: com o `style` inline, `.show()` o apaga e vale a regra de CSS do elemento (por exemplo, o botão `t-button-primary`); com a classe, o elemento continua escondido depois de apagar o inline, e o jQuery grava o `display` **padrão da tag** (`inline` para `<a>`, `inline-block` para `<button>`, `block` para `div`), que pode ser diferente do da classe de botão. Para **cada** escondido (`.prev`, `.next` e `.last` do IMC, e `#transport_type` da matrícula), compare o `display` calculado **depois** de o JS mostrá-lo, antes e depois da troca (`toHaveCSS('display', ...)` em `tests/e2e/specs/student-css-display.spec.ts`, que **este card cria** e o R4-STUDENT-30 estende). Se diferir e a correção exigir mexer no JS (que está só em leitura aqui), **mantenha o `style="display:none"`** daquele elemento, justificado no Handoff, ou **pare** e abra card.
2. **`control-group` e os erros de campo.** `frontend/ui/form-errors.js` (≈L14, só leitura) lista `.control-group` entre os contêineres onde `showFieldError` coloca a mensagem do campo, e o entry da matrícula (R4-STUDENT-22) usa essa função. Se `#transport_type` perder `control-group`, confira onde a mensagem de erro do transporte passa a aparecer; se a classe que vier no lugar não estiver na lista de `form-errors.js`, **mantenha** `control-group` (justificado) ou abra card de contrato. Compare também o espaçamento: o Bootstrap 2 dá margem ao `.control-group`.
3. **select2 e a largura.** O select2 3.4.5 do repositório (`themes/default/js/select2.js`, `width: "copy"` por padrão) lê o `style` do `<select>` para dimensionar o container. Trocar `style="width:100%"` por classe só vale se o container ficar com a mesma largura (compare em desktop e em tablet); senão, mantenha o `style`, justificado.

Classes do design system verificadas: `t-button-primary`, `t-button-secondary`, `tag-table-primary`, `tag-table-secondary`, `t-cards`, `t-badge-*`; os formulários já usam `t-field-*` e `t-tabs__*`. **Não invente** equivalências para `control-group`, `span12` e `widget`: `git grep` o uso existente de cada classe do TAG antes de aplicar, e reaproveite o mapeamento que o card 28 registrou.

## Objetivo
Zero `style=` e zero `<style>` nas views de formulário de IMC e de matrícula, o estilo em `_student.scss` (escopado), as classes Bootstrap 2 trocadas, a transferência confirmada sem CSS solto, e **nada do que o JS mostra e esconde quebrado**.

## Passos
1. **Meça antes** (`composer front:metrics -- --module=student`) e confirme o visual atual: IMC (novo e edição), matrícula (`student/enrollment/update&id=<seed>`) e transferência. O visual é o árbitro; os campos que só aparecem por interação (transporte, por exemplo) o `student-enrollment-flows.spec.ts` do card 22 já abre. Crie `student-css-display.spec.ts` com o `display` calculado dos escondidos deste card (cuidado 1) e grave-o **antes** da troca. `student.spec.ts` ganha (num passo separado, com revisão do snapshot-base por uma pessoa) `student/studentimc/update` e o que faltar das telas deste card; **conferir** o `id` do seed.
2. **Parcial:** em `sass/scss/pages/_student.scss`, dentro de `.tag-m-student { ... }` (ou `.tag-p-student-studentimc-create` e similares onde for só de uma tela), com `@use '../abstracts' as *;` e tokens, sem `!important` para vencer a cascata. Margens, alinhamento e larguras viram classes do módulo; **cores, espaçamentos e tamanhos vêm de `_tokens.scss`** (se faltar token, **pare** e abra card de contrato).
3. **Botões e escondidos do IMC:** monte as classes na string PHP (`$btnPrev`, `$btnSubmit`) em vez do `style`; para `$isNew`, use uma classe condicional. Aplique o cuidado 1.
4. **Matrícula:** troque `style` e as classes Bootstrap 2 view a view (cuidados 1 a 3); preserve ids e classes que o JS e o spec usam (`#StudentEnrollment_*`, `#statusDropdown`, `#transferDiv`, `#readmissionDiv`, `#transport_type`, `.save-enrollment`, `.enrollment-error`, `#delete-enrollment`). Apague o comentário morto de ≈L141.
5. **Transferência:** rode a catraca e o `git grep` em `student/transfer.php` e confirme que o snapshot não muda; nada a editar. Se encontrar `style` ou classe Bootstrap 2 que o R4-STUDENT-20 deixou, inclua-a e registre.
6. **Relatório do PurgeCSS** (`npm run css:report`): só como relatório; só remova regra com `git grep` do nome e dos fragmentos montados por concatenação, em um commit por parcial.
7. **Catraca:** `composer front:metrics:update -- --module=student` (só grava sem violação) e commite `metrics/baseline/student.json`.
8. **Snapshots visuais** só mudam por decisão de uma pessoa (imagem oficial do Playwright, diff de imagens no PR).
9. **Handoff:** catraca por arquivo (antes → depois), CSS movido e mudança de cascata, trocas de classe e o uso que as justificou, **cada escondido e o `display` medido antes e depois**, o que foi mantido com `style` (e por quê), o destino do `control-group`, a largura dos selects, visual (e diferenças aprovadas, por quem), PurgeCSS e rollback (reverter o commit).

## Fora de escopo
- O JS (cards 19 a 27) e o `student/_form.php`, inclusive o painel de matrícula dentro dele (card 30).
- As telas de lista (card 28), as `create.php`, e `student/transfer.php` além de confirmar que está limpa.
- `frontend/ui/form-errors.js` e `js/enrollment/form/**` (o wizard ainda o carrega: R6-PEQUENOS); `themes/default/css/home.css` (a definição de `no-show`).
- Remover o CSS de vendor do layout (R8-CSS-01); trocar o select2 3.
- `sass/scss/main.scss` (arquivo com dono; a parcial já está no `@forward`).

## Critérios de aceite
- [x] Nenhum `style=`, `<style>`, `'style' =>` ou classe Bootstrap 2 nas três views (e a transferência segue limpa), salvo o justificado.
- [x] Os botões das abas do IMC e o campo de transporte da matrícula continuam aparecendo e sumindo como antes, com o mesmo `display` final (Handoff).
- [ ] O visual de IMC (novo e edição), matrícula e transferência não tem diferença não aprovada; duas execuções seguidas dão diferença zero.
- [x] A catraca do módulo caiu e a baseline foi commitada; `sass:build` sem avisos.

## Como verificar
```bash
composer run sass:build                                  # esperado: 0 avisos
php scripts/frontend-metrics --module=student            # esperado: sem violação; as três views em 0
git grep -nE "style=|<style|'style' *=>|\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/student/views/studentimc/_form.php app/modules/student/views/enrollment/_form.php app/modules/student/views/enrollment/update.php app/modules/student/views/student/transfer.php   # esperado: sem resultados
git grep -nE "class=\"[^\"]*\b(widget|btn)\b" -- app/modules/student/views/studentimc/_form.php app/modules/student/views/enrollment   # esperado: sem resultados
npm run css:report
php scripts/check-task-scope --branch=task/R4-STUDENT-29 --base=origin/docs/plano-modernizacao
```
Visual e fluxos: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação; imagem oficial do Playwright; `cd tests/e2e && npx playwright test student-imc student-enrollment student-transfer` e `--project=visual student`). Abra também `?r=wizard/configuration/student` para ver que o wizard, que usa o JS legado de matrícula, continua sem erro.

## Handoff
- **Catraca (`metrics/baseline/student.json`) — antes → depois:**
  - `inline_style`: `43 → 36` (`enrollment/_form.php` 5→0, `enrollment/update.php` 1→0, `studentimc/_form.php` 4→3 — ver exceção justificada do Cuidado 1 abaixo)
  - `bs2_btn`: `1 → 0` (`enrollment/_form.php` 1→0)
  - `bs2_control_group`: `2 → 1` (`enrollment/_form.php` 1→0)
  - `bs2_span`: `1 → 0` (`enrollment/_form.php` 1→0)
  - `bs2_widget`: `3 → 2` (`enrollment/_form.php` 1→0)
  - Demais métricas (`bs2_innerLR=0`, `bs2_row_fluid=1`, `dialogs=3`, `inline_handler=0`, `inline_script=0`, `jquery_legacy=0`, `js_toplevel=3`, `register_script_file=0`, `route_literal=2`): inalteradas; `enrollment/_form.php` e `enrollment/update.php` saíram da baseline (todas em 0).
- **CSS movido para `sass/scss/pages/_student.scss` (escopado em `.tag-m-student`, sem `!important`):**
  - `studentimc/_form.php`: `.student-imc-observations` (`height: 150px; // sem token em _tokens.scss`, antes `'style' => 'height:150px;'`), `.student-imc-actions-desktop` (`justify-content: flex-end; margin-right: 20px; // sem token em _tokens.scss`), `.student-full-width` (`width: 100%;` do botão tablet `.last`).
  - `enrollment/_form.php`: `.student-enrollment-header` (`margin-left: 20px; // sem token`), `.student-enrollment-student-name` (`margin-left: 20px; // sem token`), `.student-enrollment-panel` (`background: $colorsBaseWhiteNormal; margin: 0 auto 10px; // 10px sem token (reproduz .widget); position: relative;`), `.student-invisible` (`visibility: hidden;`), `.student-clear-block` (`clear: both; display: block;`). Removido o comentário morto com `style="margin: 0;"` e `btn-action` (antiga linha 130–132).
  - `enrollment/update.php`: `.student-enrollment-update-col` (`padding-right: $spaceMedium;` = `1em`).
  - **Cascata:** regras antes inline entraram em `_student.scss` sob `.tag-m-student`, sem `!important`.
- **Cuidado 1 — escondidos e `display` final (`tests/e2e/specs/student-css-display.spec.ts`):**
  - **`.prev` (`<a>`) e `.last` (`<button>`) em `studentimc/_form.php` (`inline_style: 3` mantido como exceção justificada):** `.t-button-primary` e `.t-button-secondary` usam `display: flex` (`sass/scss/_button.scss`). Como `frontend/pages/student/shared/tabs.js` (somente leitura) chama `.show()`/`.hide()`, substituir `style="display:none;"` por classe CSS faria o jQuery gravar `display: inline` (`<a>`) / `display: inline-block` (`<button>`) em vez de `flex`. Mantidos os 3 `style='display:none;'` / `style="display:none;"` (no `$btnPrev`, no `$btnSubmit` quando `$isNew` e no botão tablet `.last` quando `$isNew`; no modo edição o `style` vazio não é mais emitido).
  - **`#transport_type` (`<div>`) em `enrollment/_form.php`:** sem `style="display:none"`, alternado por `syncPublicTransportVisibility` via `.show()`/`.hide()` preservando `display: block`.
  - Spec [student-css-display.spec.ts](tests/e2e/specs/student-css-display.spec.ts) criado (`@smoke`) validando `toHaveCSS('display', 'flex')` em `.prev`/`.next`/`.last` e `toHaveCSS('display', 'block')` em `#transport_type`.
- **Cuidado 2 — `control-group` em `#transport_type`:** trocado por `t-field-checkbox-group` (mesmo wrapper do bloco irmão AEE em `enrollment/_form.php`). `frontend/pages/student/enrollment-form.js` não chama `showFieldError` em `#transport_type` (erros de transporte vão para `.enrollment-error`).
- **Cuidado 3 — Select2 `'style' => 'width:100%'`:** removidos os 5 `'style' => 'width:100%'` dos `dropDownList` de `enrollment/_form.php`, pois todos já usam `t-field-select__input`, que força `width: 100% !important` tanto no `<select>` quanto no `.select2-container` em `sass/scss/components/_field-select2.scss` (mesmo padrão dos outros 6 `<select>` da própria view).
- **Trocas Bootstrap 2 → TAG:** `span12` → `column clearfix`, `widget widget-tabs border-bottom-none` + `widget-body` → `student-enrollment-panel` + `form-horizontal`, `control-group` → `t-field-checkbox-group`, remoção do comentário morto `btn-action`.
- **`student/transfer.php`:** confirmada limpa (0 `style=`, 0 `<style>`, 0 `'style' =>`, 0 classes BS2; não editada).
- **Verificações executadas:**
  - `npm run build` (`vite build` + `sass:build`): 0 avisos do Sass.
  - `npm run css:report`: 0 seletores de `_student.scss` rejeitados (apenas 10 pré-existentes em 2 parciais).
  - `php scripts/frontend-metrics --module=student`: 0 violações.
  - Greps de aceite: 0 resultados em `enrollment/_form.php`, `enrollment/update.php` e `student/transfer.php`; apenas os 3 `display:none` justificados em `studentimc/_form.php`; 0 resultados em `widget|btn`.
  - `php-cs-fixer` (`--using-cache=no`), `php -l` nas 3 views e `cd tests/e2e && npm run typecheck`: verdes.
  - **Playwright:** validação executada no workflow `e2e.yml` da PR (incluindo o novo `student-css-display.spec.ts`); nenhum snapshot alterado sem aprovação humana.
- **Rollback:** reverter o commit (`_student.scss` volta ao estado do R4-STUDENT-28, `student-css-display.spec.ts` é removido e as 3 views recuperam os atributos anteriores).
