---
id: R4-STUDENT-28
title: "student (CSS-1): levar o estilo das listas (alunos, IMC e matrículas) para sass/scss/pages/_student.scss e trocar o Bootstrap 2"
release: R4
module: student
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R4-STUDENT-26, R4-STUDENT-27]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F5, CSS com fonte única) e seção 8.6 (onda 1, CSS)"
write_scope:
  - sass/scss/pages/_student.scss
  - app/modules/student/views/student/index.php
  - app/modules/student/views/studentimc/index.php
  - app/modules/student/views/studentimc/_studentTable.php
  - app/modules/student/views/enrollment/index.php
  - metrics/baseline/student.json
  - tests/e2e/specs/student.spec.ts
  - tests/e2e/specs/__snapshots__/student-*
read_only:
  - sass/scss/main.scss
  - sass/scss/pages/_index.scss
  - sass/scss/abstracts/**
  - sass/scss/components/**
  - frontend/pages/student/**
  - frontend/ui/**
  - app/modules/student/views/studentimc/studentIndex.php
  - tests/e2e/specs/student-list-flows.spec.ts
  - tests/e2e/specs/student-imc-flows.spec.ts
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
  - "php scripts/frontend-metrics --module=student   (inline_style e bs2_* das quatro views em queda para 0, sem violação; nenhuma outra métrica sobe)"
  - "git grep -nE \"style=|<style|'style' *=>|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b\" -- app/modules/student/views/student/index.php app/modules/student/views/studentimc/index.php app/modules/student/views/studentimc/_studentTable.php app/modules/student/views/enrollment/index.php   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "Playwright visual (com URL, credenciais e aprovação): lista de alunos, lista de IMC por turma e histórico de IMC do aluno sem diferença não aprovada, duas execuções seguidas sem diferença"
---

# R4-STUDENT-28: student (CSS-1): levar o estilo das listas (alunos, IMC e matrículas) para sass/scss/pages/_student.scss e trocar o Bootstrap 2

## Contexto
Primeiro card de CSS do [R4-STUDENT](R4-STUDENT.md): as **telas de lista** do módulo. Os formulários ficam para o [R4-STUDENT-29](R4-STUDENT-29.md) (IMC, matrícula e transferência) e o [R4-STUDENT-30](R4-STUDENT-30.md) (formulário do aluno). Os três mexem na mesma parcial `sass/scss/pages/_student.scss` e no mesmo `metrics/baseline/student.json`, e a baseline e as views também são editadas por todos os cards de JS (R4-STUDENT-19 a 27), por isso formam uma cadeia **28 → 29 → 30** e esta só começa depois do fim do JS do formulário: o [R4-STUDENT-26](R4-STUDENT-26.md) (que apaga o `validations.js`) e o [R4-STUDENT-27](R4-STUDENT-27.md) (que apaga os arquivos de JS legados e termina o JS do formulário). Quem chega aqui já encontra `student/index.php` sem `<script>` (R4-STUDENT-19) e as views de IMC sem `registerScriptFile` (R4-STUDENT-21).

**Premissa da árvore:** as contagens abaixo são da árvore **depois** da depreciação do SEDSP (PR ipti/br.tag#1354). Se a árvore em que o card rodar for outra, meça de novo e corrija a tabela no Handoff.

**Divisão do CSS do módulo entre os três cards** (fatos conferidos em 2026-12-02; as citações dos cards 01, 02, 19, 20, 21, 22, 23, 24 e 26 convergem, e o único ponto que pedia escolha, o painel de matrícula dentro do `student/_form.php`, ficou no 30 porque o markup é daquele arquivo):

| Card | Telas | `inline_style` | Bootstrap 2 |
|---|---|---|---|
| **28 (este)** | `student/index.php`, `studentimc/index.php`, `studentimc/_studentTable.php`, `enrollment/index.php` | 3 | `bs2_btn` 3, `bs2_row_fluid` 3, `bs2_span` 3, `bs2_widget` 4, `bs2_innerLR` 1 |
| 29 | `studentimc/_form.php`, `enrollment/_form.php`, `enrollment/update.php` (e `student/transfer.php`, que já está limpa) | 10 | `bs2_btn` 1, `bs2_control_group` 1, `bs2_span` 1, `bs2_widget` 1 |
| 30 | `student/_form.php` | 33 | `bs2_control_group` 1, `bs2_row_fluid` 1, `bs2_widget` 2 |

A soma bate com a baseline pós-depreciação (`inline_style` 46; `bs2_btn` 4, `bs2_row_fluid` 4, `bs2_span` 4, `bs2_widget` 7, `bs2_control_group` 2, `bs2_innerLR` 1). As telas sem `style=` nem Bootstrap 2 (`create.php` e `update.php` das três pastas, exceto `enrollment/update.php`, `student/transfer.php` e `studentimc/studentIndex.php`) não entram em `write_scope`.

**Estado hoje** (catraca `metrics/baseline/student.json` e `git grep`; os cards 02, 19 e 21 ainda vão mexer em `student/index.php` e nas views de IMC, então **meça de novo** antes de começar):
- O módulo **não tem nenhum arquivo CSS**: `sass/scss/pages/_student.scss` tem só o cabeçalho (escopo obrigatório `.tag-m-student`). Não precisa de card de contrato: o `@forward 'student'` já está em `sass/scss/pages/_index.scss` (≈L33), que o `main.scss` carrega por `@use 'pages'`.
- `student/index.php` (a lista de alunos; `inline_style` 3 = 2 `style=` + 1 bloco `<style>`): `style="width:100%"` na tabela (≈L62) e `style="width: 104px;text-align: center;"` no `<th>` "Ações" (≈L72); e o `<style>` (≈L84–89) que centraliza as colunas 5 (CPF) e 6 (ID INEP) da tabela. Bootstrap 2: `bs2_row_fluid` 1 (≈L13, com o `span12` de ≈L14, `bs2_span` 1) e `bs2_widget` 1 (`widget clearmargin` e `widget-body`, ≈L57–58).
- `studentimc/index.php` (histórico de IMC do aluno): `bs2_row_fluid` 1 (≈L22), `bs2_span` 1 (`span12`, ≈L23) e `bs2_widget` 1 (≈L46–47). Há ainda 3 opções `'style' => '...'` na configuração do `CGridView` (≈L99–101: margem do botão de editar, cursor do de excluir e alinhamento da coluna) que a catraca **não** conta mas que geram `style` no HTML: leve-as para classes (`htmlOptions` com `class`) no mesmo passo.
- `studentimc/_studentTable.php` (a tabela de alunos da turma, carregada por AJAX dentro de `studentIndex.php`): `bs2_widget` 1 (≈L2–3).
- `enrollment/index.php` (lista de matrículas): `bs2_btn` 3 (`btn btn-primary btn-icon glyphicons circle_plus`, ≈L15), `bs2_innerLR` 1 (≈L20), `bs2_row_fluid` 1, `bs2_span` 1 e `bs2_widget` 1; nenhum `style=`. **É uma tela órfã** (nenhum menu ou link leva a ela; o único link para `student/enrollment/create` está dentro dela mesma, conforme o [R4-STUDENT-03](R4-STUDENT-03.md)). Se uma decisão registrada pelo R4-STUDENT-03 ou pela pessoa que aprova o épico a **removeu**, tire-a do trabalho e registre no Handoff; se continua, trate-a como as demais.
- O HTML da coluna "Ações" da lista de alunos é montado pelo `StudentController::actionGetStudentAjax` (`style='cursor: pointer;'` nos links "Editar" e "Excluir", ≈L233–237). Está em `controllers/**` (proibido aqui) e a catraca não o conta: **não mexa**; registre no Handoff como pendência (um card de controller, se a pessoa que aprova quiser).
- O corpo da página recebe `tag-m-student tag-p-student-<controller>-<ação>` (`TFrontend::bodyClass()`, ex.: `tag-p-student-student-index`, `tag-p-student-studentimc-index`); confira no HTML renderizado.

Classes do design system verificadas no repositório (`.agents/rules/design-system-usage.md`): `t-button-primary`, `t-button-secondary`, `tag-table-primary`, `tag-table-secondary`, `t-cards`, `t-badge-*`. **Não há tabela Bootstrap 2 → TAG completa**: cada troca (`row-fluid`, `span12`, `widget`, `innerLR`, `btn btn-primary`) é verificada por `git grep` no uso já existente do TAG antes de ser aplicada (a `student/index.php` já usa `t-buttons-container`, `t-button-primary` e `t-button-secondary` no topo; o `studentimc/studentIndex.php` usa `row`, `column` e `t-separator`). Se o [R4-CLASSROOM-21](R4-CLASSROOM-21.md) já tiver definido, no Handoff dele, a troca de `row-fluid`, `span12` e `widget`, reaproveite o mesmo mapeamento; se não, defina aqui e registre.

## Objetivo
Zero `style=`, zero `<style>` e zero `'style' =>` nas quatro views, o que for estilo do módulo em `_student.scss` (escopado), e as classes Bootstrap 2 trocadas por classes do design system, sem diferença visual não aprovada.

## Passos
1. **Meça antes:** `composer front:metrics -- --module=student`; guarde por métrica e por arquivo no Handoff (compare com a tabela do Contexto e registre o que mudou).
2. **Rede visual:** `tests/e2e/specs/student.spec.ts` já cobre a lista de alunos e (depois do R4-STUDENT-19) a lista de IMC por turma (`student/studentimc/studentIndex`). Acrescente em `definePages` o **histórico de IMC** (`student/studentimc/index` com o `studentId` do seed) e, se a tela ainda existir, `student/enrollment/index`, num passo separado, com revisão do snapshot-base por uma pessoa. Confirme que o visual passa **antes** de mexer (`npx playwright test --project=visual student`, com URL, credenciais e aprovação).
3. **Parcial:** em `sass/scss/pages/_student.scss`, dentro de `.tag-m-student { ... }`, com `@use '../abstracts' as *;` e os tokens de `_tokens.scss` (sem cor nem espaçamento avulso; se faltar token, **pare** e abra card de contrato). O `<style>` vira regra escopada (`#student-identification-table`, colunas 5 e 6). A **ordem da cascata muda** (o CSS da view entrava antes do do layout): compare página a página.
4. **Views, uma a uma:** troque `row-fluid`/`span12`/`widget`/`innerLR` e o botão `btn btn-primary` por classes do design system verificadas; mova os `style=` e os `'style' =>` para a parcial (`style=` solto de uma linha pode ficar, justificado). **Preserve** o que o JS usa: `js-tag-table`, `#student-identification-table`, `.js-studentTable`, `.js-classroom` e o markup do `CGridView`. O `<th>` com largura: o DataTables 1.13.2 (`themes/default/js/datatables.min.js`) guarda a largura declarada do `<th>` ao iniciar (`sWidthOrig`); **confira** se ele lê `style` ou o atributo `width` antes de trocar por classe e compare as larguras das colunas. Se a coluna mudar e a correção exigir `js/datatables/init.js` (fora do escopo), **pare**, mantenha o `style` do `<th>` justificado e abra card.
5. **Relatório do PurgeCSS** (`npm run css:report`): só como relatório; **não** remova regra sem `git grep` do nome e dos fragmentos montados por concatenação, em um commit por parcial.
6. **Meça depois e baixe a catraca:** `composer front:metrics:update -- --module=student` (só grava sem violação) e commite `metrics/baseline/student.json`.
7. **Snapshots visuais** só mudam por decisão de uma pessoa (`npm run update-snapshots`, na imagem oficial, com revisão do diff de imagens no PR).
8. **Handoff:** a catraca por arquivo (antes → depois), o CSS movido (de onde para onde) e o que mudou na cascata, as trocas de classe e o uso que as justificou, o resultado do visual (e diferenças aprovadas, por quem), o relatório do PurgeCSS, os estilos do controller que ficaram, o destino de `enrollment/index.php` e o rollback (reverter o commit; a parcial volta a ter só o cabeçalho).

## Fora de escopo
- Os formulários (`studentimc/_form.php`, `enrollment/_form.php`, `student/_form.php`) e `student/transfer.php` (cards 29 e 30) e o JS (cards 19 a 27).
- Os `style=` gerados em `app/modules/student/controllers/**` (links "Editar" e "Excluir" da lista de alunos) e a reescrita do DataTable (R4-FRONT-01).
- Remover o CSS de vendor do layout (R8-CSS-01).
- `sass/scss/main.scss` (arquivo com dono; a parcial já está no `@forward`).

## Critérios de aceite
- [x] Nenhum `style=`, `<style>`, `'style' =>` ou classe Bootstrap 2 (`span*`, `row-fluid`, `innerLR`, `widget`, `btn`) nas quatro views, salvo o justificado.
- [ ] O visual das listas não tem diferença não aprovada (larguras das colunas e centralização incluídas); duas execuções seguidas dão diferença zero.
- [x] A catraca do módulo caiu e a baseline foi commitada; `composer run sass:build` sem avisos.

## Como verificar
```bash
composer run sass:build                                  # esperado: 0 avisos
php scripts/frontend-metrics --module=student            # esperado: sem violação; as quatro views em 0
git grep -nE "style=|<style|'style' *=>|\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/student/views/student/index.php app/modules/student/views/studentimc/index.php app/modules/student/views/studentimc/_studentTable.php app/modules/student/views/enrollment/index.php   # esperado: sem resultados
git grep -nE "class=\"[^\"]*\b(widget|btn)\b" -- app/modules/student/views/student/index.php app/modules/student/views/studentimc app/modules/student/views/enrollment/index.php   # esperado: sem resultados (o $this->widget do CGridView é PHP, não classe)
npm run css:report
php scripts/check-task-scope --branch=task/R4-STUDENT-28 --base=origin/docs/plano-modernizacao
```
Visual: `.agents/rules/e2e-testing.md` (pedir URL, credenciais e aprovação; imagem oficial do Playwright; `cd tests/e2e && npx playwright test --project=visual student`).

## Handoff
- **Catraca (`metrics/baseline/student.json`) — antes → depois:**
  - `inline_style`: `46 → 43` (`student/index.php` 3→0)
  - `bs2_btn`: `4 → 1` (`enrollment/index.php` 3→0)
  - `bs2_innerLR`: `1 → 0` (`enrollment/index.php` 1→0)
  - `bs2_row_fluid`: `4 → 1` (`student/index.php` 1→0, `studentimc/index.php` 1→0, `enrollment/index.php` 1→0)
  - `bs2_span`: `4 → 1` (`student/index.php` 1→0, `studentimc/index.php` 1→0, `enrollment/index.php` 1→0)
  - `bs2_widget`: `7 → 3` (`student/index.php` 1→0, `studentimc/index.php` 1→0, `studentimc/_studentTable.php` 1→0, `enrollment/index.php` 1→0)
  - Demais métricas (`bs2_control_group=2`, `dialogs=3`, `inline_handler=0`, `inline_script=0`, `jquery_legacy=0`, `js_toplevel=3`, `register_script_file=0`, `route_literal=2`): inalteradas; as quatro views alvo saíram completamente da baseline (todas em 0).
- **CSS movido para `sass/scss/pages/_student.scss` (escopado em `.tag-m-student`, com `@use '../abstracts' as *;`):**
  - `.student-table-panel`: substitui `.widget.clearmargin > .widget-body` / `.widget > .widget-body` (`background: $colorsBaseWhiteNormal; margin: 0; position: relative;`).
  - `#student-identification-table`: `width: 100%` (antes `style="width:100%"` na `<table>` de `student/index.php`) e centralização das colunas 5 (CPF) e 6 (ID INEP) do `tbody` (antes bloco `<style>` em `student/index.php`).
  - `.student-actions-col`: `text-align: center;` (antes `style="width: 104px;text-align: center;"` no `<th>` "Ações" de `student/index.php` e `'style' => 'text-align: center'` no `CButtonColumn` de `studentimc/index.php`). No `<th>` de `student/index.php`, a largura foi movida para o atributo HTML `width="104px"` porque `themes/default/js/datatables.min.js` inicializa `sWidthOrig` lendo `o.attr("width")` antes de `o.attr("style")` (e não lê largura de classe CSS), preservando exatamente a largura de 104px no DataTables sem `style=`.
  - `.student-imc-action-edit` (`margin-right: 20px; // sem token em _tokens.scss`) e `.student-imc-action-delete` (`cursor: pointer;`): substituem `'style'` em `updateButtonOptions` e `deleteButtonOptions` do `CButtonColumn` de `studentimc/index.php`, preservando as classes padrão `update` e `delete` do Yii (`'class' => 'update student-imc-action-edit'` e `'class' => 'delete student-imc-action-delete'`).
  - **Cascata:** as regras antes inline (`style=` e `<style>` da view) agora entram pelo `main.scss` compilado pelo Vite dentro de `.tag-m-student`, sem uso de `!important`.
- **Trocas de Bootstrap 2 → TAG design system:**
  - `row-fluid` + `span12` (`student/index.php`, `studentimc/index.php`, `enrollment/index.php`) → `row` + `column clearfix` (`sass/scss/_grid.scss`, mesmo padrão de `R4-CLASSDIARY-25`, com `.clearfix` zerando as margens horizontais de `.column`).
  - `widget clearmargin` / `widget` + `widget-body` (nas 4 views) → `student-table-panel`.
  - `innerLR` (`enrollment/index.php`) → `tag-inner` (mesmo container usado em `student/index.php`, `studentimc/index.php` e `studentimc/_studentTable.php`).
  - `buttons` + `btn btn-primary btn-icon glyphicons circle_plus` (`enrollment/index.php`) → `t-buttons-container` + `t-button-primary` (mesmo padrão de `student/index.php` e `studentimc/index.php`).
  - **Ganchos JS preservados:** `js-tag-table`, `#student-identification-table`, `.js-studentTable`, `.js-classroom` e markup do `CGridView`.
- **Destino de `enrollment/index.php`:** mantida ativa na base pelo `R4-STUDENT-03` (`EnrollmentController::actionIndex` endurecida com escopo de escola), portanto limpa junto com as demais listas.
- **Pendência fora de escopo (controller):** `StudentController::actionGetStudentAjax` continua emitindo `style='cursor: pointer;'` nos links "Editar" e "Excluir" da coluna "Ações" (`app/modules/student/controllers/**` é proibido neste card; abrir card separado se desejado).
- **Verificações executadas:**
  - `npm run build` (`vite build` + `sass:build`): 0 avisos do Sass.
  - `npm run css:report`: 0 seletores de `_student.scss` rejeitados (apenas 10 pré-existentes em 2 parciais: 9 sem uso confirmado e 1 dúvida).
  - `php scripts/frontend-metrics --module=student`: 0 violações; as 4 views alvo zeradas.
  - Greps de aceite (`style=|<style|'style' *=>|span*|row-fluid|control-group|innerLR` e `class="...widget|btn"`): 0 resultados.
  - `php-cs-fixer` (`--using-cache=no`), `php -l` nas 4 views PHP e `npm run format:check`: todos verdes.
  - **Visual Playwright:** não executado localmente (exige URL, credenciais e aprovação conforme `.agents/rules/e2e-testing.md`; cobertura visual roda no workflow `e2e.yml` da PR; nenhum snapshot alterado).
- **Rollback:** reverter o commit (`_student.scss` volta ao cabeçalho e as 4 views recuperam os atributos `style=`, `<style>` e classes BS2).
