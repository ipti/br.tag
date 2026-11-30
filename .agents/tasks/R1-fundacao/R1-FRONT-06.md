---
id: R1-FRONT-06
title: "Fixar o layout do portal schoolreport e de resultsmanagement e, depois, trocar o padrão para fullmenu e remover o Blueprint"
release: R1
module: plataforma
type: css
skill: tag-ui-refactor
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: rascunho
depends_on: [R1-FRONT-03]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F0) e seção 8.5; resto do R1-FRONT-03"
write_scope:
  - app/modules/schoolreport/controllers/DefaultController.php
  - app/modules/resultsmanagement/controllers/DefaultController.php
  - app/modules/schoolreport/SchoolreportModule.php
  - app/modules/resultsmanagement/ResultsmanagementModule.php
  - app/components/Controller.php
  - css/screen.css
  - css/ie.css
  - css/print.css
  - css/main.css
  - css/bg.gif
  - themes/default/views/layouts/main.php
  - themes/default/views/layouts/column1.php
  - tests/e2e/**
read_only:
  - themes/default/views/layouts/fullmenu.php
  - app/modules/schoolreport/controllers/FormsController.php
  - app/modules/schoolreport/controllers/ReportsController.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/fullmenu.php
acceptance:
  - "git grep -nE \"layouts[./]+(main|column1)\\b\" -- app themes   (só docblocks do Gii e app/gii)"
  - "ls css themes/default/views/layouts   (sem screen/ie/print/main.css, bg.gif, main.php e column1.php)"
  - "As telas schoolreport/default/{select,grades,frequency,index} e resultsmanagement/default/index renderizam como decidido, com o usuário certo"
  - "Playwright (smoke e visual) sem diferença nova"
---

# R1-FRONT-06: Fixar o layout do portal schoolreport e de resultsmanagement e, depois, trocar o padrão para fullmenu e remover o Blueprint

## Contexto
**Card do coordenador, com revisão humana obrigatória.** Ele é o resto do `R1-FRONT-03`, que foi reduzido (só `column2` e a propriedade nos 8 controllers) porque a auditoria achou dois controllers que **dependem do padrão** `Controller::$layout`:

| Controller | Telas | O que acontece hoje |
|---|---|---|
| `schoolreport/DefaultController` | `select`, `grades`, `frequency`, `index` (só `login` e `error` põem o layout `login`) | Estende `Controller` e não declara `$layout`. O `SchoolreportModule` tem `$this->layout = 'schoolreport'` e `layoutPath`, mas não faz `$controller->layout = ...`. No Yii 1.1 o `$layout` do controller (não nulo) vence o do módulo, então o efetivo é `//layouts/column1` → `main` |
| `resultsmanagement/DefaultController` | `index` | Idem: o `ResultsManagementModule` só define `$this->layout = '...resultsmanagement'`; o efetivo é `column1` → `main` |

Trocar o padrão para `fullmenu` os quebraria: o `fullmenu.php` usa `Yii::app()->user->school` e `TagUtils::checkAccess` e redireciona visitante ao login (≈L5–7). O portal `schoolreport` usa um `CWebUser` próprio (prefixo `_schoolreport`, `SchoolreportModule.php` ≈L24–33), para responsável e aluno; o `resultsmanagement/default/index` não tem filtro de acesso. A pasta `css/` da raiz (Blueprint) e os layouts `main` e `column1` só existem por causa desses dois (e do padrão). `schoolreport/default/*` não está no E2E; `resultsmanagement-index` está como `knownIssue` (HTTP 500, ver `R1-QA-01`), sem cobertura visual.

O restante do contexto (nomes iguais de CSS, `css/form.css` que fica, `themes/default/css/print.css` e `sass/css/main.css` que ficam) está no `R1-FRONT-03`.

## Objetivo
Cada uma das duas telas passa a ter o layout **escolhido por uma pessoa** declarado de forma explícita; só então o padrão de `Controller::$layout` vira `//layouts/fullmenu` e o Blueprint e os layouts `main` e `column1` saem, sem mudar o comportamento.

## Passos
1. **Decisão humana (bloqueia o resto):** qual layout cada tela deve usar de fato (o do módulo, `fullmenu` ou outro) e se o visitante de `resultsmanagement/default/index` deve ir ao login.
2. Fixar o layout nos dois controllers (ou, melhor, no `beforeControllerAction` dos dois módulos, com `$controller->layout = $this->layout`, como os demais módulos fazem).
3. Ajustar o E2E: o portal `schoolreport` precisa de um usuário próprio (sessão `_schoolreport`) e de dados na seed; incluir `schoolreport/default/select` e as telas do `resultsmanagement` (hoje `knownIssue`).
4. Trocar `Controller::$layout` para `//layouts/fullmenu` e corrigir o docblock.
5. `git grep` com caminho completo e apagar `css/screen.css`, `css/ie.css`, `css/print.css`, `css/main.css`, `css/bg.gif` (só o `css/main.css` o usava) e os layouts `main.php` e `column1.php`. **Não** apagar `css/form.css`, `themes/default/css/print.css` nem `sass/css/main.css`.
6. Rodar o Playwright (smoke e visual) e abrir as telas dos dois controllers no navegador, com o usuário certo.

## Fora de escopo
- Os demais `css/*.css` (`form`, `admin`, `grades`, `lunch`, `reports`, `sagres`, `sedsp`).
- Alterar `fullmenu.php` ou outro layout, e os docblocks do Gii.

## Critérios de aceite
- [ ] Layout dos dois controllers declarado e validado por uma pessoa.
- [ ] `Controller::$layout` é `//layouts/fullmenu`; os arquivos do Blueprint e os layouts `main` e `column1` não existem mais.
- [ ] O smoke e o visual não têm diferença nova e o console não mostra 404 de CSS.

## Como verificar
```bash
git grep -nE "layouts[./]+(main|column1)\b" -- app themes
git grep -nE "css/(screen|ie|print|main)\.css" -- app themes
ls css themes/default/views/layouts
# Playwright: ver tests/e2e/README.md
```

## Handoff
_Preenchido por quem executar o card._
