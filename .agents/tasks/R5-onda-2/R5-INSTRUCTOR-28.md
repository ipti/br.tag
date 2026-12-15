---
id: R5-INSTRUCTOR-28
title: "instructor (CSS-5): formulário do professor, abas de dados variáveis e turmas, para _instructor.scss, e fechamento da catraca do módulo"
release: R5
module: instructor
type: css
skill: tag-css-cleanup
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: pronto
depends_on: [R5-INSTRUCTOR-27]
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
  - "php scripts/frontend-metrics --module=instructor   (inline_style de todo o módulo em 0 e bs2_control_group, bs2_row_fluid, bs2_span e bs2_innerLR em 0 ou justificados; sem violação)"
  - "git grep -nE \"style=|<style|\\b(span[0-9]+|row-fluid|control-group|innerLR)\\b\" -- app/modules/instructor/views   (sem resultados, salvo o que ficar justificado no Handoff)"
  - "Playwright visual (com URL, credenciais e aprovação): abas Dados variáveis e Turmas do formulário sem diferença não aprovada, duas execuções seguidas sem diferença"
  - "npm run build && npm test"
---

# R5-INSTRUCTOR-28: instructor (CSS-5): formulário do professor, abas de dados variáveis e turmas, para _instructor.scss, e fechamento da catraca do módulo

## Contexto
Último card de CSS do [R5-INSTRUCTOR](R5-INSTRUCTOR.md): o resto do `_form.php` depois do [card 27](R5-INSTRUCTOR-27.md): a aba **Dados variáveis** (`#instructor-data`, ≈L951–2020: de longe a maior, ≈1070 linhas, com as três sub-abas `#tab-instructor-data1/2/3` de formação superior, que têm campos de situação, área, curso e instituição, entre outros: **confira o conteúdo de cada sub-aba antes de contar**) e as abas **Turmas** (`#instructor-classroom`, ≈L2021) e **Histórico** (o `renderPartial('_history')`, do card 26; só o contêiner). Fecha também a catraca do módulo: ao fim, `inline_style` deve estar em **0** em todo `app/modules/instructor/views` e o Bootstrap 2 de layout em queda (o maior do sistema: 83 de layout + `bs2_btn` 28 e `bs2_widget` 3 na partida do épico).

**Estado hoje:** o que o card 27 deixou no Handoff (por faixa). As três sub-abas de formação superior são **três cópias** do mesmo bloco (`1`, `2` e `3` nos `name` e ids e `tdid=1/2/3` nas rotas; as opções `ajax` já foram trocadas no card 22): ao mover o estilo, crie **uma** classe por padrão e reaproveite nos três, **sem** mudar os `id`/`name` (o JS e o `CActiveForm` os usam). Os rótulos de curso e instituição são `select2`.

Classes verificadas do design system: as do [card 27](R5-INSTRUCTOR-27.md) e a leitura do `classroom/_form.php` pós-R4-CLASSROOM-22 como referência. Confirme por `git grep` cada classe antes de usar.

## Objetivo
Zero `style=` e zero Bootstrap 2 de layout nas abas restantes, estilo em `_instructor.scss`, catraca do módulo fechada e sem diferença visual não aprovada.

## Passos
1. **Meça antes** (`composer front:metrics -- --module=instructor`) e confira com o Handoff do card 27 o que sobrou por faixa.
2. **Rede visual:** `instructor-edit-data` (e as sub-abas, se o spec do card 19 as capturar; senão, a aba abre na sub-aba 1 e as outras duas ficam sem cobertura visual: registre) e `instructor-edit-classrooms`. Confirme que passam antes de mexer. **Meça o CSS efetivo** do layout (`template.css`, `responsive.min.css`, `main.scss`), não só o Bootstrap; compare o `getComputedStyle` antes e depois.
3. **Parcial** em `_instructor.scss`, `.tag-m-instructor`, `@use '../abstracts' as *;` e tokens (faltou token: **pare** e abra card de contrato). A **ordem da cascata muda**: compare sub-aba a sub-aba.
4. **View:** troque o layout Bootstrap 2 por classes verificadas e mova os `style=`; **preserve** ids, `name`, `for`, `data-*`, as classes `js-*` e os seletores do `pagination` (`.tab-instructordata`, `.sub-active`, `#tab-instructor-data1`...). Não reintroduza `echo` sem escape (SEC-3) nem `<script>` inline (card 22).
5. **Fechamento do módulo:** com `inline_style` em 0 no módulo, rode `git grep -nE "style=|<style" -- app/modules/instructor/views` e justifique no Handoff qualquer sobra (por exemplo, `style` que o Yii gera a partir de uma opção `'style' =>`).
6. **Testes que leem a view**, **catraca** (`composer front:metrics:update -- --module=instructor`, **rebase antes do PR**), **PurgeCSS** em relatório e **snapshots** só por decisão de uma pessoa.
7. **Handoff:** catraca do módulo (partida do épico → fim, por métrica), CSS movido e cascata, trocas de classe, visual (diferenças aprovadas), PurgeCSS, rollback e a **lista do que ficou** (`bs2_btn` do dropdown da lista e do Bootstrap-JS, abas e modais: issue).

## Fora de escopo
- JS, validação, controller e o conteúdo das abas.
- Trocar select2, jQuery UI e o Bootstrap-JS das abas e dos modais.
- As telas de impressão e a lista (cards 24 e 25), `_history.php` (card 26).

## Critérios de aceite
- [ ] `git grep -nE "style=|<style" -- app/modules/instructor/views` sem resultados (ou justificado) e zero `control-group`/`row-fluid`/`span*`/`innerLR` no módulo.
- [ ] Visual das abas Dados variáveis e Turmas sem diferença não aprovada, medido sobre o CSS efetivo.
- [ ] A catraca do módulo foi fechada e commitada; o que ficou de Bootstrap 2 está no Handoff.

## Como verificar
```bash
composer run sass:build && npm run css:report
npm run build && npm test
php scripts/frontend-metrics --module=instructor                       # esperado: sem violação
git grep -nE "style=|<style|\b(span[0-9]+|row-fluid|control-group|innerLR)\b" -- app/modules/instructor/views    # esperado: sem resultados
php scripts/check-task-scope --branch=task/R5-INSTRUCTOR-28 --base=origin/docs/plano-modernizacao
```
Visual e fluxos: `npx playwright test --project=visual instructor` (duas vezes) e `--project=smoke instructor`, com URL, credenciais e aprovação (`.agents/rules/e2e-testing.md`).

## Handoff
_Preenchido por quem executar._
