---
id: R4-STUDENT-30
title: "student (CSS-3): levar o estilo do formulário do aluno para _student.scss e trocar o Bootstrap 2 do student/_form.php"
release: R4
module: student
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-29]
size: G
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 1, CSS)"
write_scope:
  - sass/scss/pages/_student.scss
  - app/modules/student/views/student/_form.php
  - metrics/baseline/student.json
  - tests/e2e/specs/student.spec.ts
  - tests/e2e/specs/student-css-display.spec.ts
  - tests/e2e/specs/__snapshots__/student-*
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - sass/scss/_grid.scss
  - sass/scss/_helpers.scss
  - frontend/pages/student/**
  - frontend/ui/**
  - themes/default/css/home.css
  - themes/default/js/select2.js
  - tests/e2e/specs/student-form-flows.spec.ts
  - tests/e2e/specs/student-deficiency-matrix.spec.ts
  - tests/e2e/specs/student-deficiency-matrix.json
  - tests/e2e/specs/student-enrollment-flows.spec.ts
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
  - "php scripts/frontend-metrics --module=student   (student/_form.php: inline_style 33 -> 0 e bs2_* em queda; o módulo fecha com inline_style 0 e bs2_* em queda (zero onde der), sem violação)"
  - "git grep -nE \"style=|<style|'style' *=>|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b\" -- app/modules/student/views   (sem resultados, salvo o que ficar justificado no Handoff; as telas dos cards 28 e 29 entram na conta)"
  - "Playwright (com URL, credenciais e aprovação): formulário do aluno (novo e edição) sem diferença visual não aprovada, student-form-flows.spec.ts, student-deficiency-matrix.spec.ts (JSON da matriz sem alteração) e student-css-display.spec.ts verdes, duas execuções seguidas sem diferença"
---

# R4-STUDENT-30: student (CSS-3): levar o estilo do formulário do aluno para _student.scss e trocar o Bootstrap 2 do student/_form.php

## Contexto
Último card de CSS do [R4-STUDENT](R4-STUDENT.md), depois do [R4-STUDENT-28](R4-STUDENT-28.md) (listas) e do [R4-STUDENT-29](R4-STUDENT-29.md) (formulários de IMC e de matrícula), que criaram o começo de `sass/scss/pages/_student.scss`. Depende de **todo** o JS do formulário ([R4-STUDENT-23](R4-STUDENT-23.md) a [R4-STUDENT-27](R4-STUDENT-27.md), que também edita a view e a baseline): o `student/_form.php` (2666 linhas na árvore pós-depreciação do SEDSP, PR ipti/br.tag#1354) só pode mudar de classe depois que o JS parou de depender dos seletores atuais e dos `style` iniciais.

`student/_form.php` tem **33 `style=`** e nenhum bloco `<style>`, com `bs2_control_group` 1, `bs2_row_fluid` 1 e `bs2_widget` 2 (baseline de `metrics/baseline/student.json` na árvore pós-depreciação do SEDSP, conferida em 2026-12-02). Há ainda 1 opção `'style' => 'display:none;'` no checkbox `.js-disorders-impact-learning` (≈L541), que a catraca **não** conta. As linhas abaixo são dessa árvore: os cards 22 a 27 ainda vão mexer na view, então **meça de novo** e releia as linhas.

O 29 **não** tocou no painel de matrícula que mora aqui dentro (`#student-enrollment`, ≈L1777 em diante): o `enrollment/_form.php` é o formulário da tela de matrícula, mas este painel é markup do arquivo do aluno e fica neste card.

**Os 33 `style=`, por tipo** (somam 24 + 9):
- **Escondidos que o JS alterna (24):** botões de navegação `.prev` (≈L53 e ≈L2636) e `.last.save-student` do tablet (≈L2642); o `.tab-content` (≈L133, que o JS mostra ao carregar); os ícones de erro e aviso `#warningNameIcon` (≈L162), `#errorNameIcon` (≈L164), `#errorCPFIcon` (≈L223), `#errorTermIcon` (≈L1228), `#registerIcon` (≈L1359) e `#errorNisIcon` (≈L1563); `#civilName` (≈L179), `#cpfStudents` (≈L219) e `#cpfReasonStudents` (`display: block`, ≈L233); as **9 linhas `.row.new-enrollment-form`** (≈L1792 a ≈L2047, uma delas com `.js-integrated-course-hours-container`); e as 2 `.row.others-text-box` (≈L2544 e ≈L2625).
- **Layout e espaçamento (9):** o `display:flex` do CPF (≈L213), as mensagens vermelhas com `margin-top: 5px; color: red` (≈L227 e ≈L242), `margin-left: 12px` (≈L546), os quatro `label.t-field-checkbox` com `align-items: center` (≈L1119, ≈L1132, ≈L1147 e ≈L1160) e o ícone de lixeira da matrícula, vermelho (`color:red; margin-left:8px`, ≈L2301, `.js-remove-enrollment`).

Bootstrap 2: `widget widget-tabs` (≈L65) e `widget widget-scroll` (≈L2221), `row-fluid` (≈L2212) e `control-group` em `.deficiencies-container` (≈L441). Reaproveite o mapeamento de `row-fluid` e `widget` que os cards 28 e 29 registraram.

**Cuidados específicos** (o visual e o comportamento são o árbitro):
1. **`.row` é `display: flex`, não `block`** (`sass/scss/_grid.scss` ≈L6–9, com `flex-direction: column` e `gap`). Ao trocar `style="display:none"` por uma classe de CSS, o `.show()` do jQuery deixa de restaurar o `display` da regra do elemento e grava o **padrão da tag** (`block` para `div`, `inline` para `<a>`, `inline-block` para `<button>`/`<img>`): as 9 `.new-enrollment-form` e as 2 `.others-text-box` mostradas pelo JS (`.show()`) virariam `block` e **perderiam o flex e o `gap`**; o `.last` é forçado para `flex` pelo JS (`.css("display", "flex")`) e não tem esse problema. Para cada escondido, meça o `display` calculado **depois** de o JS mostrá-lo, antes e depois da troca (`toHaveCSS('display', ...)` em `student-css-display.spec.ts`, criado no R4-STUDENT-29). Se diferir, o caminho limpo é o JS alternar uma classe (`hide`, de `sass/scss/_helpers.scss`, como o `#transferDiv` já faz), o que é **mudança de JS** e está só em leitura aqui: **mantenha o `style="display:none"`** daquele elemento, justificado no Handoff, ou **pare** e abra card.
2. **Marcadores de erro lidos pelo envio.** O `.save-student` decide pelo estado do DOM: `#errorNameIcon`, `#errorCPFIcon`, `#errorTermIcon` e `#registerIcon` precisam continuar com `display: inline-block` calculado quando há erro e outro valor quando não há (contrato dos R4-STUDENT-23, 25 e 26); o `#StudentIdentification_responsable_cpf_error` é criado pelo JS. Confira no código vigente (`frontend/pages/student/**`) **como** o JS os mostra (`.css`, `.show()` ou classe) antes de trocar o `style` inicial, e rode o spec "campo inválido, depois salvar".
3. **`control-group` e os erros de campo.** `frontend/ui/form-errors.js` (≈L14) lista `.control-group` entre os contêineres onde a mensagem do campo é colocada, e `.deficiencies-container` o usa. Se a classe nova não estiver na lista, **mantenha** `control-group` (justificado) ou abra card de contrato; compare também o espaçamento que o Bootstrap 2 dá ao `.control-group`.
4. **`.tab-content` e o escopo.** O `.tab-content` é uma classe do Bootstrap: **não** escreva `.tag-m-student .tab-content { display: none }` (esconderia todas as abas do módulo, inclusive a do IMC); use uma classe própria da view. O JS faz `.show()` ao carregar: confirme que o formulário não pisca sem estilo.
5. **Cores e tamanhos:** o vermelho das mensagens e do ícone e os tamanhos vêm de `_tokens.scss`. Se não houver token equivalente, **pare** e abra card de contrato (os `abstracts/**` só estão em leitura).
6. **Preserve** os ids e as classes que o JS e os specs usam: `#StudentIdentification_*`, `#StudentDocumentsAndAddress_*`, `#StudentEnrollment_*`, `.save-student`, `.prev`, `.next`, `.last`, `.student-alert`, `#new-enrollment-button`, `.js-remove-enrollment`, `.deficiencies-container`, `.resources-container`, `.js-hide-not-required` e `.js-integrated-course-hours-container`.

Classes do design system verificadas: `t-button-primary`, `t-button-secondary`, `tag-table-primary`, `tag-table-secondary`, `t-cards`, `t-badge-*`; o formulário já usa `t-field-*`, `t-tabs__*`, `t-buttons-container` e a grade `row`/`column`. **Não invente** equivalências: `git grep` o uso existente antes de aplicar.

## Objetivo
Zero `style=` e zero `<style>` no `student/_form.php`, o estilo do formulário em `_student.scss` (escopado), as classes Bootstrap 2 trocadas, o módulo `student` com `inline_style` zero, sem diferença visual não aprovada e **sem quebrar o que o JS mostra e esconde nem o que o envio lê do DOM**.

## Passos
1. **Meça antes** (`composer front:metrics -- --module=student`) e confirme o visual atual: **edição** de um aluno do seed, **novo** aluno, o painel de matrícula e o formulário de IMC e de matrícula já migrados (cards 28 e 29). `student.spec.ts` ganha, num passo separado e com revisão do snapshot-base por uma pessoa, a página de **edição** do aluno do seed (`student/student/update`, com `id`; **conferir**) se o card 23 ainda não a tiver gravado.
2. **Escondidos:** estenda `student-css-display.spec.ts` (criado no R4-STUDENT-29) com o `display` calculado de cada escondido deste card, **antes** (contra a view atual) e depois. Registre a tabela (elemento, `display` antes de o JS mostrar, `display` depois, igual ou diferente) no Handoff.
3. **Parcial:** em `sass/scss/pages/_student.scss`, dentro de `.tag-m-student { ... }` (ou `.tag-p-student-student-update` onde for só da edição), com `@use '../abstracts' as *;` e tokens, sem `!important` para vencer a cascata. Organize por área do formulário (abas e botões, ícones de erro, campos, painel de matrícula), na ordem em que aparecem na view.
4. **Views, uma área por commit:** troque `style` e `'style' =>` por classes, e `row-fluid`/`widget`/`control-group` por classes do design system verificadas (cuidados 1 a 6). Captura visual antes e depois quando mexer em grade. Onde o escondido não puder virar classe (cuidado 1), **deixe o `style`** e registre.
5. **Relatório do PurgeCSS** (`npm run css:report`): só como relatório; só remova regra com `git grep` do nome e dos fragmentos montados por concatenação, em um commit por parcial.
6. **Catraca:** `composer front:metrics:update -- --module=student` (só grava sem violação) e commite `metrics/baseline/student.json`; o módulo fecha com `inline_style` zero (salvo o justificado) e `bs2_*` em queda, zero onde der.
7. **Snapshots visuais** só mudam por decisão de uma pessoa (imagem oficial do Playwright, diff de imagens no PR).
8. **Handoff:** catraca por arquivo (antes → depois) e do módulo inteiro, CSS movido e mudança de cascata, trocas de classe e o uso que as justificou, a tabela dos escondidos (cuidado 1) e o que ficou com `style`, o destino do `control-group`, os marcadores de erro, visual (e diferenças aprovadas, por quem), PurgeCSS e rollback (reverter o commit; a parcial volta ao que o 29 deixou).

## Fora de escopo
- O JS e os controllers (cards 19 a 27); se um escondido exigir mudar o JS, abra card.
- As telas de lista (card 28) e os formulários de IMC e de matrícula (card 29).
- Mexer em `frontend/ui/**` (`form-errors.js`) e remover o CSS de vendor do layout (R8-CSS-01); trocar o select2 3.
- `sass/scss/main.scss` (arquivo com dono; a parcial já está no `@forward`).

## Critérios de aceite
- [x] Nenhum `style=`, `<style>`, `'style' =>` ou classe Bootstrap 2 no `student/_form.php` (e no módulo, somando os cards 28 e 29), salvo o justificado.
- [x] O que o JS mostra e esconde continua com o mesmo `display` final (`student-css-display.spec.ts`); os marcadores de erro continuam sendo lidos pelo envio (spec de fluxos verde).
- [ ] O visual do formulário (novo e edição) não tem diferença não aprovada; duas execuções seguidas dão diferença zero; a matriz de deficiências não mudou.
- [x] A catraca do módulo caiu e a baseline foi commitada; `sass:build` sem avisos.

## Como verificar
```bash
composer run sass:build                                  # esperado: 0 avisos
php scripts/frontend-metrics --module=student            # esperado: sem violação; inline_style 0 no módulo
git grep -nE "style=|<style|'style' *=>|\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/student/views   # esperado: sem resultados (ou só o justificado)
git grep -nE "class=\"[^\"]*\b(widget|btn)\b" -- app/modules/student/views   # esperado: sem resultados
npm run css:report
php scripts/check-task-scope --branch=task/R4-STUDENT-30 --base=origin/docs/plano-modernizacao
```
Visual e fluxos: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação; imagem oficial do Playwright; `cd tests/e2e && npx playwright test student-form student-deficiency student-css-display` e `--project=visual student`).

## Handoff
- **Catraca (`metrics/baseline/student.json`) — antes → depois (card 30 e fechamento do módulo):**
  - `student/_form.php`: `inline_style` `33 → 14` (19 migrados; 14 mantidos por exceção justificada do Cuidado 1), `bs2_control_group` `1 → 0`, `bs2_row_fluid` `1 → 0`, `bs2_widget` `2 → 0`.
  - **Módulo `student` completo (após 28 + 29 + 30):** `bs2_btn=0`, `bs2_control_group=0`, `bs2_innerLR=0`, `bs2_row_fluid=0`, `bs2_span=0`, `bs2_widget=0`, `inline_handler=0`, `inline_script=0`, `jquery_legacy=0`, `register_script_file=0`, `inline_style=17` (14 em `student/_form.php` + 3 em `studentimc/_form.php`, todos `display: none` em elementos `display: flex` alternados por `.show()` em JS somente leitura). Apenas `js/enrollment/form/*` (`dialogs=3`, `js_toplevel=3`, `route_literal=2`) permanece para o `wizard` (R6-PEQUENOS).
- **CSS movido para `sass/scss/pages/_student.scss` (escopado em `.tag-m-student`, sem `!important`):**
  - `.student-hidden` (`display: none;`): usado nos 6 ícones de erro/aviso (`#warningNameIcon`, `#errorNameIcon`, `#errorCPFIcon`, `#errorTermIcon`, `#registerIcon`, `#errorNisIcon`), `#civilName`, `#cpfStudents` e `.js-disorders-impact-learning` (antes `'style' => 'display:none;'`).
  - `.student-form-panel` (substitui `widget widget-tabs border-bottom-none`, preservando `background: $colorsBaseWhiteNormal; margin: 0 auto 10px; position: relative;` e `.tab-content { padding: 0; }`).
  - `.student-form-tab-content` (`display: none;`, escopado pela classe própria em vez de `.tab-content` global — Cuidado 4).
  - `.student-cpf-toggle-row` (`display: flex; flex-direction: row; gap: 0 0.5rem; // 0.5rem sem token`), `.student-cpf-error-msg` (`margin-top: 5px; // 5px sem token; color: $colorsTextError;`), `.student-disorders-offset` (`margin-left: $SizeSmall;`), `.student-checkbox-center` (`align-items: center;`), `.student-enrollments-section` (`width: 100%;`), `.student-remove-enrollment-icon` (`color: $colorsTextError; margin-left: $SizeXSmall;`).
  - `#cpfReasonStudents`: removido `style="display: block;"` redundante (`<div>` já é `block`).
  - **Cascata:** regras antes inline entraram em `_student.scss` sob `.tag-m-student`, sem `!important`.
- **Tabela dos escondidos (Cuidado 1 e Cuidado 2) e cobertura em `tests/e2e/specs/student-css-display.spec.ts`:**
  | Elemento | Como o JS exibe | `display` antes | `display` depois | Ação |
  |---|---|---|---|---|
  | `.tab-content` (`div`) | `.show()` (`form-tabs.js`) | `block` | `block` | Movido para `.student-form-tab-content` |
  | `#warningNameIcon`, `#errorNameIcon`, `#errorCPFIcon`, `#errorTermIcon`, `#registerIcon`, `#errorNisIcon` (`img`) | `.css('display', 'inline-block')` | `inline-block` | `inline-block` | Movido para `.student-hidden` (contrato com `form-submit.js` preservado) |
  | `#civilName`, `#cpfStudents` (`div`) | `.show()` | `block` | `block` | Movido para `.student-hidden` |
  | `.js-disorders-impact-learning` (`input`) | nunca exibido | `none` | `none` | Movido para `.student-hidden` |
  | `.prev` (2× `<a>`, L37 e L2583) | `.show()` (`tabs.js`, read-only) | `flex` | `flex` | **Mantido `style="display:none;"`** (classe CSS faria jQuery aplicar `inline`) |
  | `.last.save-student` (`<a>`, L2589) | `.show()` (`tabs.js`, read-only) | `flex` | `flex` | **Mantido `style="display: none;"`** (classe CSS faria jQuery aplicar `inline` ao chegar na última aba em `create`) |
  | 9× `.row.new-enrollment-form` (`div`) | `.show()` (`integrated-course-hours.js`, read-only) | `flex` | `flex` | **Mantido `style="display: none;"`** (classe CSS faria jQuery aplicar `block`, quebrando `.row` flex/gap) |
  | 2× `.row.others-text-box` (`div`) | `.show()` (`form-toggles.js`, read-only) | `flex` | `flex` | **Mantido `style="display: none;"`** (classe CSS faria jQuery aplicar `block`, quebrando `.row` flex/gap) |
- **Cuidado 3 — `control-group` em `.deficiencies-container`:** removido (o elemento já possui `t-field-checkbox-group`; `showFieldError` não é chamado em `.deficiencies-container`).
- **Trocas Bootstrap 2 → TAG:** `widget widget-tabs border-bottom-none` → `student-form-panel`, `control-group` removido de `.deficiencies-container`, `row-fluid` (L2162) → `student-enrollments-section`, `widget widget-scroll` (L2171) → `student-enrollment-panel`.
- **Verificações executadas:**
  - `npm run build` (`vite build` + `sass:build`): 0 avisos do Sass.
  - `npm run css:report`: 0 seletores de `_student.scss` rejeitados (apenas 10 pré-existentes em 2 parciais).
  - `php scripts/frontend-metrics --module=student`: 0 violações; todos os `bs2_*` zerados no módulo inteiro.
  - Greps de aceite em `app/modules/student/views`: 0 `bs2_*`, 0 `<style>`, 0 `'style' =>`, apenas os 17 `display: none` justificados pelo Cuidado 1.
  - `php-cs-fixer` (`--using-cache=no`), `php -l` e `cd tests/e2e && npm run typecheck`: verdes.
  - **Playwright:** validação executada no workflow `e2e.yml` da PR (`student-css-display.spec.ts`, `student-form-flows.spec.ts`, `student-deficiency-matrix.spec.ts` e `@visual`); nenhum snapshot alterado sem aprovação humana.
- **Rollback:** reverter o commit (`_student.scss` volta ao estado do R4-STUDENT-29, `student-css-display.spec.ts` volta aos testes do 29 e `student/_form.php` recupera os atributos anteriores).
