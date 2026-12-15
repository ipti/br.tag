---
id: R5-SCHOOL-21
title: "school (CSS-2): levar o estilo do formulário da escola e do modal de salas para _school.scss e trocar o Bootstrap 2"
release: R5
module: school
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-SCHOOL-20]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 2, pacote CSS)"
write_scope:
  - sass/scss/pages/_school.scss
  - app/modules/school/views/school/_form.php
  - app/modules/school/views/school/_roomForm.php
  - metrics/baseline/school.json
  - tests/Integration/School/Security/SchoolViewContractTest.php
  - tests/e2e/specs/__snapshots__/school-*
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - frontend/pages/school/**
  - tests/e2e/specs/school.spec.ts
  - tests/e2e/specs/school-flows.spec.ts
  - .agents/rules/design-system-usage.md
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - sass/scss/main.scss
  - .github/workflows/**
  - app/models/**
  - app/modules/school/controllers/SchoolController.php
acceptance:
  - "composer run sass:build   (0 avisos do Sass)"
  - "npm run css:report   (revisar o que a mudança deixou sem uso; não falha o CI)"
  - "php scripts/frontend-metrics --module=school   (inline_style e bs2_* de _form.php em queda, sem violação)"
  - "git grep -nE 'style=|<style|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b' -- app/modules/school/views/school/_form.php app/modules/school/views/school/_roomForm.php   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "Playwright visual (com URL, credenciais e aprovação): formulário da escola (todas as abas) e modal de salas sem diferença não aprovada, duas execuções seguidas sem diferença"
  - "php scripts/check-task-scope --branch=task/R5-SCHOOL-21 --base=origin/docs/plano-modernizacao"
---

# R5-SCHOOL-21: school (CSS-2): levar o estilo do formulário da escola e do modal de salas para _school.scss e trocar o Bootstrap 2

## Contexto
**Pré-condição:** o card de testes E2E (R5-SCHOOL-17) está mesclado: ele grava os snapshots-base e os fluxos que provam que a migração não mudou o comportamento. As linhas e os números são da árvore de 2026-12-15 (`php scripts/frontend-metrics --module=school`); **confira** antes de começar cada card e guarde o antes e o depois, por métrica e por arquivo, no Handoff.

Segundo card de CSS do [R5-SCHOOL](R5-SCHOOL.md): o formulário (`_form.php`, 4652 linhas) e o parcial do modal (`_roomForm.php`, 75 linhas). Depende do card 20 (mesma parcial e mesma baseline) e, por transitividade, dos de JS (que já tiraram os scripts do `_form.php`).

**Estado hoje** (catraca e leitura de `_form.php`): `bs2_btn` 2, `bs2_control_group` 1, `bs2_widget` 2 e `inline_style` 4:
- `style="display:none;"` em **`.prev`** (L29 e L4575) e em `.manager-filiation-container` (L2906): **são estados que o JS liga e desliga** (`pagination.js` e `functions.js`: `$('.prev').show()`/`hide()`, `.manager-filiation-container`); trocar por classe ou atributo `hidden` exige que o JS (agora em `frontend/pages/school/`) use a mesma convenção. **Não troque sem ler o entry do card 18**; se o JS usa `.show()` (que remove o `display:none` inline), a classe precisa de uma regra equivalente (`.is-hidden`) que o `.show()` do jQuery **não** desfaz: prefira `hidden`.
- Bloco `<style>` (L4495–4499): `#school-rooms .js-tag-table { width: 100% !important; }` para a grade de salas.
- `btn btn-icon glyphicons upload upload-logo-button` (L357), `widget widget-tabs border-bottom-none` (L41), `widget-body form-school form-horizontal` (L116), `control-group school-stages-container` (L4404) e `widget clearmargin`/`widget-body` na grade de salas (L4430–4431). Mais a classe `form-horizontal`, que zera margem de `select` (não conta na catraca; valores efetivos no CSS do layout).
- `_roomForm.php`: modal Bootstrap 2 (`modal fade`, `modal-dialog`, `form-horizontal`, `close`, `data-dismiss`); **o modal depende do JS do Bootstrap**, então a troca de classes de modal não é sua; só estilos próprios.
- `row-fluid` e `span*` não aparecem aqui; vêm de `index.php` (card 20).

Classes do design system verificadas: `t-button-primary`, `t-button-secondary`, `t-field-text` (já usado no formulário), `tag-table-primary`. **O visual (Playwright) é o árbitro**, medido sobre o CSS efetivo carregado pelo `fullmenu` (`template.css`, `template2.css`, `admin.css`) e não só o bootstrap. O formulário tem **dez abas**: o spec precisa percorrê-las (confira que o card 17 cobre cada aba com snapshot; se só cobre a primeira, ampliar é card de testes).

## Objetivo
Zero `style=` e `<style>` em `_form.php` e `_roomForm.php`, estilo do módulo em `_school.scss`, Bootstrap 2 trocado onde há equivalente, sem diferença visual não aprovada.

## Passos
1. **Meça antes** e **confirme a rede visual** (card 17): `npx playwright test --project=visual school` verde, com todas as abas do formulário.
2. **Parcial** `_school.scss`, dentro de `.tag-m-school { ... }`, com `@use '../abstracts' as *;` e tokens; o bloco da grade de salas vira `.tag-m-school #school-rooms .js-tag-table { width: 100% }` (**sem** `!important` se o escopo basta; senão deixe e registre o porquê).
3. **`_form.php`:** os três `display:none` viram `hidden` ou classe de estado **coerente com o JS do card 18** (ler o entry; se o JS usa `.show()`/`.hide()`, use `hidden` e confira que o jQuery o desfaz; o spec das abas prova); troque `widget`, `widget-tabs`, `control-group` e o botão do logo por classes verificadas por `git grep`; **preserve** `.js-tab-school`, `.last`, `.prev`, `.next`, `.save-school-button`, `.school-error`, `.upload-logo-button`, `.uploaded-logo-name`, `.deleteTeachingData`, `#school-rooms`, `#school-reports`.
4. **`_roomForm.php`:** só o que for estilo próprio; as classes do modal Bootstrap ficam (justificar no Handoff).
5. **PurgeCSS** (`npm run css:report`) só como relatório; **meça depois e baixe a catraca** (`composer front:metrics:update -- --module=school`). **Arquivos compartilhados:** `metrics/baseline/school.json` (editado por todos os cards de JS e CSS, em série pela `depends_on`), `eslint-suppressions.json` e `frontend/types/plugins.d.ts` (também editados por cards de outros módulos): **faça merge da base antes do PR** e não deixe a baseline divergir.
6. **Testes de texto e snapshots:** `SchoolViewContractTest` ajustado ao novo marcado (**o teste que lê `_form.php` fica no `write_scope`**); os snapshots `school-*` só mudam por decisão de uma pessoa (diferença = corrigir o CSS).
7. **Handoff:** catraca por arquivo, CSS movido, cascata, trocas de classe e o uso que as justificou, o que ficou de Bootstrap 2 (modal e `btn`) e por quê, resultado do visual e rollback.

## Fora de escopo
- A lista (card 20) e as telas de impressão (card 23).
- Trocar o modal do Bootstrap por outro componente ou reescrever o formulário.
- Remover o CSS de vendor do layout (R8-CSS-01); `sass/scss/main.scss` (arquivo com dono).

## Critérios de aceite
- [ ] Nenhum `style=` nem `<style>` em `_form.php` e `_roomForm.php`; o `display:none` que o JS controla funciona nas dez abas (spec).
- [ ] O visual do formulário (todas as abas) e do modal não tem diferença não aprovada; duas execuções dão diferença zero.
- [ ] A catraca do módulo caiu e a baseline foi commitada; `composer run sass:build` sem avisos.

## Como verificar
```bash
composer run sass:build                                  # esperado: 0 avisos
php scripts/frontend-metrics --module=school             # esperado: sem violação
git grep -nE "style=|<style" -- app/modules/school/views/school/_form.php app/modules/school/views/school/_roomForm.php   # esperado: sem resultados
npm run css:report
```
Visual: `.agents/rules/e2e-testing.md` (URL, credenciais e aprovação; imagem oficial do Playwright).

## Handoff
_Preenchido por quem executar._
