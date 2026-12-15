---
id: R5-INSTRUCTOR-27
title: "instructor (CSS-4): formulário do professor, abas de identificação e endereço, para _instructor.scss e troca do Bootstrap 2"
release: R5
module: instructor
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-26]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, CSS)"
write_scope:
  - sass/scss/pages/_instructor.scss
  - app/modules/instructor/views/default/_form.php
  - metrics/baseline/instructor.json
  - tests/e2e/specs/__snapshots__/instructor-*
  - tests/Integration/Instructor/Security/InstructorWriteSecurityTest.php
  - tests/Integration/Instructor/Security/InstructorAccessRulesTest.php
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - themes/default/css/template.css
  - frontend/pages/instructor/**
  - tests/e2e/specs/instructor.spec.ts
  - tests/e2e/specs/instructor-flows.spec.ts
  - .agents/rules/design-system-usage.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/instructor/controllers/**
acceptance:
  - "composer run sass:build   (0 avisos do Sass)"
  - "npm run css:report   (revisar o que a mudança deixou sem uso; não falha o CI)"
  - "php scripts/frontend-metrics --module=instructor   (bs2_control_group, bs2_row_fluid, bs2_span e inline_style das abas de identificação e endereço de _form.php em queda, sem violação)"
  - "Playwright visual (com URL, credenciais e aprovação): abas Identificação e Endereço do formulário novo e da edição sem diferença não aprovada, duas execuções seguidas sem diferença"
  - "npm run build && npm test   (o JS do formulário continua achando seus seletores)"
---

# R5-INSTRUCTOR-27: instructor (CSS-4): formulário do professor, abas de identificação e endereço, para _instructor.scss e troca do Bootstrap 2

## Contexto
Quarto card de CSS do [R5-INSTRUCTOR](R5-INSTRUCTOR.md) e o primeiro de dois sobre o `_form.php` (**2064 linhas**, o maior arquivo do módulo e a maior concentração de Bootstrap 2 do sistema). O arquivo é dividido **por aba**, na mesma ordem, em dois cards em série (o 27 e o [28](R5-INSTRUCTOR-28.md)), porque os dois editam `_form.php`, `_instructor.scss` e a baseline. Este leva as abas **Identificação** (`#instructor-identify`, ≈L122–699) e **Endereço** (`#instructor-address`, ≈L700–950) e o cabeçalho do formulário (≈L1–120, abas e botões). Depois do JS-3 e do JS-4 (cards 22 e 23), o `_form.php` já não tem `<script>` inline nem `registerScriptFile`; confira antes de começar.

**Estado hoje (catraca de `_form.php`, arquivo todo; conferir por faixa de linhas com `git grep -c` antes de começar):** `bs2_control_group` 53, `bs2_span` 11, `bs2_row_fluid` 8, `bs2_btn` 17, `bs2_widget` 2, `bs2_innerLR` 1 e `inline_style` 7. **Não há medida por aba** na catraca: conte as ocorrências por faixa de linha (`git grep -nE "control-group|row-fluid|span[0-9]+|style=" -- ... | awk` pelo número da linha) e registre a divisão no Handoff, para o card 28 saber o que sobrou. O padrão do formulário é `control-group` (rótulo) + `controls` (campo), com `span*`, e os `ajax` do Yii já foram trocados (card 22).

Classes do design system verificadas: `t-field-text`, `t-field-select`, `t-field-checkbox`, `t-field-tarea`, `t-field-radio`, `t-field-section`, `t-button-primary`, `t-buttons-container`, `t-tabs__list`, `t-tabs__item`, `t-badge-*`, `t-cards` (o resto do formulário de `classroom` e do `student` já usa `t-field-*`: **leia o `classroom/_form.php` pós-R4-CLASSROOM-22 como referência** e confirme por `git grep` cada classe antes de usar). **Não há mapa completo Bootstrap 2 → TAG**.

## Objetivo
Zero `style=` e zero Bootstrap 2 de layout (`control-group`, `row-fluid`, `span*`) nas abas de Identificação e Endereço, estilo em `_instructor.scss` e sem diferença visual não aprovada.

## Passos
1. **Meça antes e por faixa** (ver Contexto) e guarde no Handoff.
2. **Rede visual:** `instructor-edit-identify`, `instructor-edit-address` e `instructor-form` (novo) do card 19, com snapshot-base. Confirme que passam antes de mexer. **Meça o CSS efetivo carregado pelo layout** (`bootstrap.min.css`, `responsive.min.css`, `template.css` e `main.scss`) e compare o `getComputedStyle` de rótulos, campos e botões antes e depois: o `template.css` tem regras para `.control-group` e `.controls` que o Bootstrap sozinho não tem.
3. **Parcial** em `_instructor.scss` dentro de `.tag-m-instructor { ... }`, `@use '../abstracts' as *;` e tokens (sem valor avulso; faltou token: **pare** e abra card de contrato). Prefira **uma** classe de grade do formulário a repetir 50 `control-group`: se o `student`/`classroom` já têm a classe, reaproveite; se não, crie `.instructor-form__field` etc. **A ordem da cascata muda**: compare aba a aba.
4. **Views, trecho a trecho:** troque o layout Bootstrap 2 por classes verificadas e mova os `style=` para a parcial; **preserve** ids, `name` e `for` (o JS e o `CActiveForm` dependem deles), `data-*`, as classes `js-*` e os seletores de `pagination` (`.tab-instructor`, `.next`, `.prev`, `.tab-instructordata`, `div.active`): o JS da aba os usa por classe. Atenção ao **escape** do SEC-3 (não o reintroduza).
5. **Testes** que leem a view (`InstructorWriteSecurityTest`, `InstructorAccessRulesTest`): ajuste só o que citar classe trocada.
6. **Catraca** (`composer front:metrics:update -- --module=instructor`, **rebase antes do PR**), **PurgeCSS** em modo relatório e **snapshots** só por decisão de uma pessoa (imagem oficial, revisão do diff).
7. **Handoff:** catraca por faixa (antes → depois) e o que sobrou para o card 28, CSS movido e o que mudou na cascata, trocas de classe e o uso que as justificou, visual (diferenças aprovadas e por quem), PurgeCSS e rollback.

## Fora de escopo
- As abas de dados variáveis, turmas e histórico (card 28); `_history.php` (card 26).
- JS (cards 22 e 23), validação e controller.
- Trocar select2, jQuery UI e o Bootstrap-JS das abas.

## Critérios de aceite
- [ ] Zero `style=` e zero `control-group`/`row-fluid`/`span*` nas abas de Identificação e Endereço; ids, `name` e seletores do JS preservados (fluxos de criar e editar verdes).
- [ ] Visual das duas abas (novo e edição) sem diferença não aprovada, medido sobre o CSS efetivo.
- [ ] A catraca caiu e foi commitada; a divisão por faixa está no Handoff.

## Como verificar
```bash
composer run sass:build && npm run css:report
npm run build && npm test
php scripts/frontend-metrics --module=instructor                       # esperado: sem violação, queda
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-27 --base=origin/docs/plano-modernizacao
```
Visual e fluxos: `npx playwright test --project=visual instructor` (duas vezes) e `--project=smoke instructor`, com URL, credenciais e aprovação (`.agents/rules/e2e-testing.md`).

## Handoff
_Preenchido por quem executar._
