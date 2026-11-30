---
id: R1-FRONT-03
title: "Remover o layout column2 e a propriedade column2 dos 8 controllers (escopo reduzido; o resto passou para o R1-FRONT-06)"
release: R1
module: plataforma
type: css
skill: .agents/playbooks/ui-refactor.md
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R1-FRONT-01]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F0, bloco Limpeza: CSS Blueprint)"
write_scope:
  - themes/default/views/layouts/column2.php
  - app/modules/abilities/controllers/CourseclassabilitiesController.php
  - app/modules/aeerecord/controllers/DefaultController.php
  - app/modules/enrollmentonline/controllers/EnrollmentonlinepreenrollmenteventonlineController.php
  - app/modules/enrollmentonline/controllers/EnrollmentonlinestudentidentificationController.php
  - app/modules/foods/controllers/FoodinventoryController.php
  - app/modules/foods/controllers/FoodnoticeController.php
  - app/modules/professional/controllers/DefaultController.php
  - app/modules/student/controllers/StudentimcController.php
read_only:
  - app/modules/*/*Module.php
  - app/controllers/**
  - app/components/Controller.php
  - themes/default/views/layouts/fullmenu.php
  - themes/default/views/layouts/main.php
  - themes/default/views/layouts/column1.php
  - css/form.css
  - app/gii/**
forbidden:
  - css/screen.css
  - css/ie.css
  - css/print.css
  - css/main.css
  - css/bg.gif
  - css/form.css
  - css/admin.css
  - css/grades.css
  - css/lunch.css
  - css/reports.css
  - css/sagres.css
  - css/sedsp.css
  - sass/**
  - composer.json
  - .github/**
acceptance:
  - "git grep -nE \"layouts[./]+column2\\b|layout.*column2\" -- app themes   (só docblocks do Gii e app/gii; nenhum uso real)"
  - "ls themes/default/views/layouts   (sem column2.php; main.php e column1.php continuam)"
  - "cd tests/e2e && npx playwright test   (smoke e visual do R1-FRONT-01 sem diferença nova; roda no e2e.yml do PR)"
  - "composer lint"
  - "composer analyse"
---

# R1-FRONT-03: Remover o layout column2 e a propriedade column2 dos 8 controllers (escopo reduzido)

## Escopo reduzido (decisão humana, 2026-11-30)
**Este card foi reduzido.** A auditoria do passo 1 achou dois controllers que dependem do padrão `Controller::$layout` (`schoolreport/DefaultController` e `resultsmanagement/DefaultController`); pelo passo 2, o padrão **não pode mudar** agora. Por decisão do coordenador, este card entrega só a parte segura:
- apagar `themes/default/views/layouts/column2.php`;
- remover `public $layout = '//layouts/column2'` (e o docblock) dos 8 controllers.

Fica para o **R1-FRONT-06**: a troca do padrão para `fullmenu`, a remoção do Blueprint (`css/screen.css`, `ie.css`, `print.css`, `main.css`, `bg.gif`) e dos layouts `main` e `column1`. Tudo o que está abaixo, de "Contexto" a "Como verificar", é o **escopo original** e vale como contexto do R1-FRONT-06; só os passos 3 (os 8 controllers) e 6 (só `column2.php`) foram aplicados aqui.

**Critérios de aceite deste card (reduzido):**
- [ ] `themes/default/views/layouts/column2.php` não existe mais e nada o referencia fora de docblocks do Gii e de `app/gii/**`.
- [ ] Os 8 controllers não declaram mais `$layout` (o `Module::beforeControllerAction` de cada um aplica o `fullmenu`).
- [ ] `Controller::$layout` continua `//layouts/column1`; `main.php`, `column1.php` e o CSS Blueprint continuam existindo.
- [ ] O smoke e o visual do Playwright (`e2e.yml`) não têm diferença nova.

## Contexto (escopo original; passou para o R1-FRONT-06)
**Card do coordenador e com revisão humana obrigatória** (remove arquivos, mexe em layouts e em `app/components/Controller.php`). Só começa depois do Playwright do R1-FRONT-01, que é a rede visual.

Fatos conferidos:
- **Os arquivos do Blueprint** (raiz `css/`): `screen.css` (10,5 KB), `ie.css`, `print.css` e `main.css` (2,5 KB). Só o layout `themes/default/views/layouts/main.php` os carrega (≈L9–15), mais `form.css` (que **não** sai: o `fullmenu.php` ainda o registra, ≈L83).
- **Cuidado com nomes iguais:** `css/main.css` (Blueprint) **não** é o `sass/css/main.css` (design system, usado em quase todas as telas), e `css/print.css` não é o `themes/default/css/print.css` (usado em `fullmenu.php` ≈L65 e em `reports.php`). Ao procurar referências, use o caminho completo, não só o nome.
- **Os layouts:** `column1.php` e `column2.php` fazem `beginContent('//layouts/main')`; `column2.php` usa `CPortlet` e `CMenu` do `zii`. `main.php` é o modelo cru do Yii (cabeçalho "My Company").
- **Padrão atual:** `app/components/Controller.php` (≈L16–19) tem `public $layout = '//layouts/column1';`, com docblock que cita `column1`.
- **Quem troca de layout:** quase todo módulo faz `$controller->layout = 'webroot.themes.default.views.layouts.fullmenu'` em `Module::beforeControllerAction` (34 arquivos `*Module.php`; `resultsmanagement` usa o layout `resultsmanagement`; `schoolreport` usa `schoolreport` via `layoutPath`). Os controllers raiz declaram `fullmenu` (`Site`, `Administrator`, `Censo`) e `Site` usa `login` no login.
- **Exceção importante:** `app/modules/gradestructure/` tem só `controllers/` e `views/`, **sem classe `*Module.php`**, embora esteja em `main.php` (≈L121). Ele não tem o override de layout: confirmar se o módulo é alcançável e qual layout seus controllers usam de fato.
- **Referências diretas a `column2`:** oito controllers declaram `public $layout = '//layouts/column2'`: `abilities/CourseclassabilitiesController`, `aeerecord/DefaultController`, `enrollmentonline/EnrollmentonlinepreenrollmenteventonlineController` e `...studentidentificationController`, `foods/FoodinventoryController` e `FoodnoticeController`, `professional/DefaultController` e `student/StudentimcController`. Hoje o override do módulo vence, mas o texto fica pendurado. Vários outros controllers só têm o **comentário** do Gii citando `column2`.
- **O `fullmenu.php` redireciona visitante para o login** (≈L5–7). Um controller que caia no layout padrão sem override e seja aberto sem login hoje mostraria o layout Blueprint e passaria a ser redirecionado.

## Objetivo (escopo original; passou para o R1-FRONT-06)
Sem o CSS Blueprint e sem os layouts `main`, `column1` e `column2`; o padrão de `Controller::$layout` passa a ser `//layouts/fullmenu`, e o sistema se comporta como antes.

## Passos (escopo original; só os passos 3 e 6, parciais, foram aplicados aqui)
1. **Auditoria do layout efetivo.** Para cada um dos controllers (raiz e de módulos), determine o layout que ele usa de fato: layout definido na action, depois `beforeControllerAction` do módulo, depois `$layout` do controller, depois o padrão. Use `codegraph explore "beforeControllerAction layout"` e o grep de `layout`. Monte uma tabela no Handoff e destaque qualquer controller cujo layout efetivo seja `main`, `column1` ou `column2`, e o caso do `gradestructure`.
2. Se a auditoria achar algum controller que **depende** do padrão (por exemplo um acessível a visitante), **pare**: não mude o padrão; registre no Handoff e proponha um card (a troca para `fullmenu` redirecionaria o visitante).
3. Nos oito controllers, troque `public $layout = '//layouts/column2';` pelo layout que o módulo já aplica na prática (ou remova a propriedade, se o override do módulo já garante o layout) e ajuste o docblock. Os comentários do Gii em outros controllers ficam como estão (registre).
4. `Controller.php`: `public $layout = '//layouts/fullmenu';` e docblock corrigido.
5. Faça um `grep` com caminho completo e inclua `$.getScript` e caminhos concatenados antes de apagar `css/screen.css`, `css/ie.css`, `css/print.css`, `css/main.css`. Confirme também `css/bg.gif` (usado só pelo `css/main.css`? **confirmar**) antes de removê-lo.
6. Apague `main.php`, `column1.php` e `column2.php` de `themes/default/views/layouts/`.
7. Rode o Playwright do R1-FRONT-01 (smoke e visual) e compare; qualquer diferença é bloqueante. Registre os resultados.

## Fora de escopo (do escopo original)
- Remover os demais `css/*.css` (`form`, `admin`, `grades`, `lunch`, `reports`, `sagres`, `sedsp`): em uso ou fora deste card.
- Alterar `fullmenu.php` ou outro layout, os `*Module.php` e os comentários do Gii.
- Criar `Module` para o `gradestructure` (só registrar) e os templates de `app/gii/**`, que citam `column1`/`column2` mas são geradores.

## Critérios de aceite (escopo original; os do escopo reduzido estão no topo)
- [ ] `css/screen.css`, `css/ie.css`, `css/print.css`, `css/main.css` e os layouts `main`, `column1` e `column2` não existem mais.
- [ ] `Controller::$layout` é `//layouts/fullmenu`, e os oito controllers não citam mais `column2`.
- [ ] A tabela de layout efetivo está no Handoff e nenhum controller dependia do padrão (ou a exceção foi tratada por decisão humana).
- [ ] `css/form.css`, `themes/default/css/print.css` e `sass/css/main.css` continuam em uso.
- [ ] **O sistema não muda:** o smoke e o visual do Playwright não têm diferença nova, e o console não mostra 404 de CSS.

## Como verificar (escopo original)
```bash
git grep -nE "layouts[./](main|column1|column2)\b" -- app themes      # esperado: só app/gii
git grep -nE "css/(screen|ie|print|main)\.css" -- app themes          # esperado: só sass/css/main.css e themes/default/css/print.css (outros arquivos); nenhuma referência a css/screen.css, css/ie.css ou aos css/print.css e css/main.css da raiz
git grep -n "layout = '//layouts" -- app/components app/modules
ls css themes/default/views/layouts
composer lint && composer analyse
# Playwright (peça URL, credenciais e aprovação, conforme .agents/rules/e2e-testing.md)
cd tests/e2e && TAG_BASE_URL=http://localhost TAG_TEST_USER=<usuário> TAG_TEST_PASSWORD=<senha> npx playwright test
```

## Handoff
- **Feito (escopo reduzido):**
  - Apagado `themes/default/views/layouts/column2.php`.
  - Removidos a propriedade `public $layout = '//layouts/column2'` e o docblock de `abilities/CourseclassabilitiesController`, `aeerecord/DefaultController`, `enrollmentonline/...preenrollmenteventonlineController`, `enrollmentonline/...studentidentificationController`, `foods/FoodinventoryController`, `foods/FoodnoticeController`, `professional/DefaultController` e `student/StudentimcController`. Eles passam a herdar `Controller::$layout` (`column1`) e, em runtime, o `Module::beforeControllerAction` de cada módulo aplica o `fullmenu`, como já acontecia: o comportamento não muda.
- **Primeira tentativa (revertida):** a implementação completa (remover o Blueprint, `main`, `column1` e `column2` e trocar o padrão para `fullmenu`) foi feita e **reprovada pelo Guardião**. Veja "Auditoria corrigida". Os commits de reversão estão no histórico da branch.
- **Auditoria corrigida (passo 1):** dois controllers **dependem do padrão** `Controller::$layout` (`column1`, que embrulha o `main`):
  - `schoolreport/DefaultController` (`select`, `grades`, `frequency`, `index`; só `login` e `error` põem o layout `login`). O `SchoolreportModule` define `$this->layout = 'schoolreport'` e `layoutPath`, mas não faz `$controller->layout = ...`.
  - `resultsmanagement/DefaultController` (`actionIndex`). O `ResultsManagementModule` define só `$this->layout = '...resultsmanagement'`, sem aplicá-lo ao controller.
  - Ambos estendem `Controller` e não declaram `$layout`. No Yii 1.1 (`CController::getLayoutFile`) o `$layout` do controller, quando não é `null`, vence o do `CWebModule`: o layout efetivo hoje é `column1` → `main`. Minha primeira tabela classificava os módulos pelo `Module::$layout` e concluía, errado, que nenhum controller dependia do padrão.
  - Trocar o padrão para `fullmenu` os quebraria: o `fullmenu.php` usa `Yii::app()->user->school` e `TagUtils::checkAccess` e redireciona visitante ao login; o portal `schoolreport` usa um `CWebUser` próprio (prefixo `_schoolreport`), e o `resultsmanagement/default/index` não tem filtro de acesso. `schoolreport/default/*` não está no E2E; `resultsmanagement-index` está como `knownIssue` (HTTP 500, `R1-QA-01`), sem cobertura visual.
- **Cobertura dos demais (confirmada):** os 8 controllers alterados são cobertos pelo Module de `abilities`, `aeerecord`, `enrollmentonline`, `foods`, `professional` e `student`; `inventory`, `notifications` e `student` aplicam `$this->layout` (com `public $layout = '...fullmenu'` no Module); os outros módulos com controllers aplicam `fullmenu` direto; `Site`, `Administrator` e `Censo` declaram `fullmenu`; `gradestructure` não existe no repositório (só aparece em `app/config/main.php`).
- **Gates** (container descartável da imagem `brtag-tag`, já removido):

  | Comando | Resultado |
  |---|---|
  | `php -l` nos 8 PHP | sem erro |
  | `php-cs-fixer --dry-run --diff` nos 8 arquivos (config do repo, finder restrito a eles) | sem diferenças |
  | `phpstan analyse` (`phpstan.neon`) | `[OK] No errors` |
  | `git grep` por `layout.*column2` fora de docblocks e de `app/gii` | nenhum uso real (restam docblocks do Gii, a variável `$column2` do quiz e a classe CSS `.course-class-column2`) |
  | Playwright (smoke e visual) | roda no `e2e.yml` do PR (o workflow dispara em `themes/**`); resultado no PR |
  | **Não verificado:** as páginas dos 8 controllers no navegador | nenhuma está nas 25 páginas do E2E; o argumento é estático |

- **Pendências e cards sugeridos:**
  - **`R1-FRONT-06`** (criado, `rascunho`): fixar o layout dos dois controllers e, depois, trocar o padrão e remover o Blueprint, `main` e `column1`.
  - Cobrir no E2E as páginas dos 8 controllers e `schoolreport/default/select`.
  - O card `R6-PROFESSIONAL` (≈L53) cita que o `$layout` padrão da classe é `column2`; ajustar.
  - Docblocks do Gii que citam `column2` e os templates `app/gii/**`: card de limpeza.
- **Riscos:** baixo. Rollback: reverter o commit (volta o `column2.php` e a propriedade nos 8 controllers).
