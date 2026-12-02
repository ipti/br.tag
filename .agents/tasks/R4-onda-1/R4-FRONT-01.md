---
id: R4-FRONT-01
title: "Criar o componente datatable em frontend/components e emitir as opções por data-tag-table no DataTableGridView"
release: R4
module: plataforma
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R3-FRONT-03]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3, components; F4, ordem sugerida, item 2)"
write_scope:
  - frontend/components/datatable.js
  - frontend/components/datatable.test.js
  - frontend/components/index.js
  - frontend/components/testing/legacy/**
  - frontend/entries/app.js
  - frontend/legacy-bridge/install.js
  - frontend/legacy-bridge/datatable-global.test.js
  - app/components/widgets/DataTableGridView.php
  - app/components/utils/TFrontend.php
  - app/src/Shared/Frontend/DataTable/**
  - tests/Unit/Shared/Frontend/DataTable/**
  - themes/default/views/layouts/fullmenu.php
    - app/modules/sagres/views/default/inconsistencys.php
  - css/lunch.css
  - js/datatables/**
  - tests/e2e/datatable/**
  - tests/e2e/specs/datatable.spec.ts
  - eslint-suppressions.json
  - metrics/baseline/plataforma.json
  - .agents/skills/tag-js-page-migration/SKILL.md
  - .claude/skills/tag-js-page-migration/SKILL.md
  - .agents/tasks/R4-onda-1/R4-GRADES-01.md
  - .agents/tasks/R6-onda-3/R6-PEQUENOS.md
read_only:
  - themes/default/js/datatablesptbr.js
  - app/modules/student/controllers/StudentController.php
forbidden:
  - composer.json
  - app/config/main.php
  - app/models/**
  - .github/workflows/**
acceptance:
  - "Vitest do componente: leitura de data-tag-table, mobile, coluna de ações e o caso serverSide de aluno"
  - "Smoke Playwright das listagens de escola, turma, aluno, professor, plano de curso e estoque, sem diferença visual"
  - "window.initDatatable continua existindo e reinicializa as tabelas depois do afterAjaxUpdate"
  - "git grep -n \"action.includes\" -- js/datatables frontend/components   (sem resultados)"
  - "git grep -n \"datatables/init\" -- themes app   (sem resultados: o layout não carrega mais o init.js)"
---

# R4-FRONT-01: Criar o componente datatable em frontend/components e emitir as opções por data-tag-table no DataTableGridView

## Contexto
`js/datatables/init.js` (270 linhas) é carregado só pelo layout `themes/default/views/layouts/fullmenu.php` (≈L313) e inicializa todas as tabelas com a classe `js-tag-table`. O comportamento é escolhido **pela URL**, o que o torna frágil:
- **Seleção por `window.location.search` (≈L1 e ≈L143–160):** `const action = window.location.search` e uma cadeia de `action.includes("school" | "instructor" | "classroom" | "student" | "inventory" | …)` decide o índice da coluna de ações (`indexActionButtons`: `[2]`, `[3]`, `[4]` ou a última coluna) e qual ramo usar.
- **Ramo de aluno (≈L160–179):** com `student` na URL (e sem `studentimc`, `enrollmentonline` ou `studentAllergies`) usa `serverSide: true` e o `$.fn.dataTable.pipeline` (≈L9–116), chamando `?r=student/student/getstudentajax` por POST (`StudentController::actionGetStudentAjax` ≈L207).
- **Recarga do idioma (≈L131):** `$.getScript('themes/default/js/datatablesptbr.js', …)` baixa de novo o arquivo que o `fullmenu.php` já carrega (≈L315).
- **Textos de busca e ícones (≈L224–266):** um mapa `searchPlaceholders` por trecho de URL e imagens com caminho relativo `../../../themes/default/img/`.
- **API global:** `initDatatable()` é chamada por outros arquivos: `app/modules/courseplan/resources/_initialization.js` (≈L628 e ≈L643), `js/courseplan/form/_initialization.js` (≈L4), `app/modules/enrollmentonline/resources/functions.js` (≈L220), `app/modules/foods/views/foodnotice/index.php` (≈L86), `app/modules/student/resources/health/functions.js` (≈L46) e pelo `afterAjaxUpdate` do `DataTableGridView` (≈L61).

`app/components/widgets/DataTableGridView.php` é o wrapper do `CGridView` (≈L21–95): só acrescenta a classe `js-tag-table` e o `afterAjaxUpdate`. O comentário do `run()` (≈L86–94) diz que o `init.js` "cuida de tudo". Há 50 ocorrências de `js-tag-table` em 44 arquivos PHP (módulos e o widget).

`js/datatables/config.js` (125 linhas) é um rascunho da mesma lógica em forma de mapa de configurações (`pageConfigs`). **Confirmar:** nenhuma view ou layout o carrega (nenhuma referência em PHP ou JS).

## Atualização depois do R3-FRONT-03 e do R3-FRONT-04 (ler antes de começar)
O que mudou no repositório e vale para este card:
- **`common.js` e `util.js` não existem mais.** Os layouts `fullmenu`, `reports` e `enrollmentonline` carregam a ponte legada (`TFrontend::legacyBridgeTag()`, fonte em `frontend/legacy-bridge/`), que mantém os mesmos nomes globais (`addError`, `validateCpf`, `template`...) e o `window.TAG`. Cópias congeladas dos dois arquivos ficam em `frontend/legacy-bridge/testing/legacy/*.txt` só como oráculo dos testes: não as use nem as edite.
- **Máscara por atributo: `data-tag-mask`, nunca `data-mask`.** O jquery.mask 1.13 aplica sozinho, ao carregar, a máscara escrita em qualquer `[data-mask]` (com o texto do atributo como máscara). Os presets são `cpf`, `cep`, `date`, `dateOptional`, `phone` e `civilRegister` (`frontend/components/mask.js`).
- **`registerDefaultComponents()` (`frontend/components/index.js`) não pode ser chamado enquanto `js/datatables/init.js` estiver na página:** os dois iniciariam as `.js-tag-table`. Quem chamar remove o código legado equivalente **no mesmo PR**. O select2 3.4.5 **não quebra** ao iniciar duas vezes (ele recria o campo, e a última chamada vence); o módulo faz o contrário (a primeira vence). O bloco de select2 do `common.js` agora é o `installSelect2Defaults` da ponte, e o que o `layouts/reports.php` repetia já foi removido (junto com a cópia do ENTER). O `reports.php` ainda tem inline o `[id2='school']` e o botão do menu (`bagaca`).
- **Dois registros de `core/page.js`.** `TAG.initWithin` e `TAG.onPage` da ponte usam a cópia que vai dentro do pacote da ponte; uma página em módulo ES importa `core/page.js` direto, com o registro do build principal. Os dois não se enxergam.
- **ENTER (decidido em 2026-12-01):** só `<input>` de formulário é cancelado; textarea, botões e links funcionam. Uma página migrada não precisa tratar ENTER.
- **Mensagens de campo:** o legado `addError`/`removeError` continua com o markup antigo (`span.error`, HTML na mensagem). Página migrada usa `TAG.ui.showFieldError` / `ui/form-errors.js` (texto, com `role="alert"`).
- **Para escrever a página:** a skill `tag-js-page-migration` (`.agents/skills/`) traz o roteiro completo; para CSS, `tag-css-cleanup`.
- **O componente de DataTable já existe** (`frontend/components/datatable.js`: `initDataTable`, `pipeline`, `clearPipeline()`, dicionário pt-BR); este card o liga ao `DataTableGridView` e emite as opções. A "casca" do filtro (ícone de busca, label e o `img.loading-datatable-search`) e as colunas por rota **não** foram portadas e ficam aqui.

## Objetivo
O comportamento de cada tabela passa a vir de um atributo `data-tag-table`, emitido pelo `DataTableGridView`, e o `init.js` vira o componente `frontend/components/datatable.js`, sem depender da URL.

## Passos
1. **Caracterize antes (tag-qa).** Smoke Playwright das listagens que hoje usam ramos diferentes: escola, turma, aluno (server-side), professor, plano de curso, matriz curricular, inventory, estoque do lunch e um `CGridView` com filtros. Registre colunas de ação, placeholder da busca e paginação.
2. **Defina o contrato `data-tag-table`:** um JSON no atributo da tabela com `actionColumns`, `searchPlaceholder`, `serverSide` e, quando houver, `ajax` (`url`, `method`, `pages`). Sem o atributo, o comportamento padrão atual (última coluna, responsivo).
3. **Emita o atributo no `DataTableGridView`:** novas propriedades públicas opcionais (`tableOptions`) mescladas em `htmlOptions` do `items`. As 44 views continuam funcionando sem alteração, usando o padrão.
4. **Escreva `frontend/components/datatable.js`:**
   - lê o atributo, monta a configuração e mantém a classe `initialized` para não inicializar duas vezes;
   - leva o `pipeline` (cache de 5 páginas) e o `clearPipeline()` para o componente;
   - usa o pt-BR do `datatablesptbr.js` sem `$.getScript` (importar o arquivo ou reproduzir o objeto);
   - expõe `window.initDatatable` como ponte para os chamadores legados listados acima e para o `afterAjaxUpdate`.
5. **Migre os ramos por URL para atributo:** aluno (server-side), `stock`, `inventory` com filtros e as colunas de ação por módulo. Cada ramo vira a configuração emitida pela view ou pelo `DataTableGridView`, e o `action.includes` desaparece.
6. **Corrija os recursos relativos:** ícones por `Yii::app()->theme->baseUrl` (ou import no bundle), não por `../../../`.
7. **Remova** `js/datatables/init.js` e `js/datatables/config.js` quando o smoke estiver verde. O layout `fullmenu.php` é arquivo com dono: a troca da tag `<script>` pelo entry do Vite fica a cargo do coordenador (abrir card de contrato; o Handoff registra o pedido).

## Fora de escopo
- Mudar a aparência das tabelas ou o `tag-table-primary` no SASS.
- Reescrever o `StudentController::actionGetStudentAjax`.
- Trocar o DataTables por outra biblioteca ou atualizar sua versão.
- Editar o layout `fullmenu.php`.

## Critérios de aceite
- [ ] Nenhum `action.includes` ou leitura de `window.location.search` no componente.
- [ ] A tabela de aluno continua server-side, com a mesma paginação e busca.
- [ ] `window.initDatatable` existe e é chamada com sucesso pelos módulos legados e pelo `afterAjaxUpdate`.
- [ ] O idioma pt-BR é aplicado sem segunda requisição de `datatablesptbr.js`.
- [ ] As listagens do smoke ficam sem diferença visual.
- [ ] As views que usam `js-tag-table` sem opções continuam com o comportamento padrão.

## Como verificar
```bash
npm run test -- datatable                        # Vitest; confirmar o script no R1-FRONT-01
npx playwright test tests/e2e/datatable          # smoke das listagens
git grep -n "action.includes" -- js/datatables frontend/components   # esperado: sem resultados
```
Abra `?r=student/student/index` e confira, no painel de rede, uma única chamada a `getstudentajax` por página. Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff

### Escopo (ampliado em 2026-12-02, a pedido do usuário)
O card começou como "transição segura" (o `init.js` ficava, porque o `fullmenu.php` é arquivo com dono e as views eram só leitura). O usuário pediu depois para **ampliar o escopo e resolver as pendências e as issues**, então este PR também troca o layout, apaga o `init.js`, leva o mapa por rota para o PHP e corrige os três defeitos que o Handoff anterior só registrava. O `write_scope` do card foi ajustado e o `fullmenu.php` saiu de `forbidden` e de `read_only`. **O usuário deu o aval a essa ampliação em 2026-12-02** ("dou o aval para aumentar o escopo"); a confirmação do coordenador, se o processo a exigir, fica com a revisão do PR.

### Feito
- **Contrato `data-tag-table`** (cabeçalho de `frontend/components/datatable.js`): JSON na `<table>` ou no contêiner mais próximo, com `actionColumns`, `nonOrderableColumns`, `searchPlaceholder`, `serverSide` + `ajax {url, method, pages}`, `ordering`, `filterRow` e `assets {searchIcon, loadingIcon}`.
- **Padrão da página** (`<script type="application/json" id="tag-table-defaults">`): o layout emite o contrato da rota atual e o componente o usa nas tabelas sem atributo; o atributo da tabela sobrepõe chave a chave (e o `assets` se soma). Assim as ~39 views `CGridView` e `<table>` cruas não precisaram ser editadas, e o componente continua sem ler a URL.
- **`Tag\Shared\Frontend\DataTable\TableDefaults`** (`app/src`, PHP puro): é a **única** fonte do que o `init.js` decidia por `action.includes` (colunas de ação, placeholder, modo servidor de alunos, estoque, filtros do inventário). 36 testes PHPUnit, com a tabela de paridade medida no legado, e PHPStan nível máximo limpo.
- **`TFrontend::tableDefaults()` e `tableDefaultsScript()`:** juntam a rota, a URL de alunos (`createUrl`, não `?r=` escrito no JS) e as imagens do tema. O `DataTableGridView` usa a mesma fonte (o mapa duplicado que a revisão apontou deixou de existir) e continua emitindo o atributo na `div.grid-view`.
- **`frontend/components/datatable.js`:** `readPageDefaults`, `readTableSpec`, `buildTableOptions`, `decorateSearchBox`, `themeImageUrl`, `initTagTable`, `initAllTagTables`. Sem `window.location`, `action.includes` nem `$.getScript`.
- **`frontend/entries/app.js`** (já carregado pelo `fullmenu`): inicializa as `.js-tag-table` no `ready`. **`frontend/legacy-bridge/install.js`:** expõe `initDatatable` (o global que o `afterAjaxUpdate` e os módulos legados chamam; sem DataTables na página não faz nada). **`frontend/components/index.js`:** `registerDefaultComponents` usa `initTagTable`.
- **`themes/default/views/layouts/fullmenu.php`:** a tag do `init.js` saiu e entrou `TFrontend::tableDefaultsScript()`. O `datatablesptbr.js` fica, porque `foods/resources/notice/*.js` ainda chama `getLanguagePtbr()`.
- **`js/datatables/init.js` apagado** (o `config.js` já não existia). Uma cópia congelada, tirada do commit da base, ficou em `frontend/components/testing/legacy/datatables-init.legacy.txt` como oráculo dos testes de paridade do `pipeline` (com README, no mesmo molde do da ponte).
- **Estoque, sem editar a view:** o padrão da rota ganhou a chave `tables` (contratos por seletor CSS, somados ao padrão nas tabelas que o seletor casa): `.stock-container .js-tag-table` e `.transactions-container .js-tag-table` recebem cada uma o seu `searchPlaceholder`, como o legado fazia por contêiner. **A view `app/modules/lunch/views/stock/index.php` não é alterada:** o `php-cs-fixer` do projeto (v3.9.5) não é idempotente nela (cada aplicação reindenta o bloco `$form = $this->beginWidget(...)` mais um tanto: 44, 80, 116 espaços), então qualquer PR que a toque reprova no check Lint.
- **`app/modules/sagres/views/default/inconsistencys.php`:** a tabela ganhou `data-tag-table='{"loadingIndicator":true}'`. O legado aplicava o `display:flex` e o indicador de carga **por id** (`#student-identification-table_filter`), e essa tela reutiliza o id numa tabela que não é de modo servidor; a chave nova `loadingIndicator` (padrão: o valor de `serverSide`) preserva isso. Apontado pela revisão do Guardião.
- **Caixas de busca de tabelas de outros scripts** (`courseplan`, `admin/auditory`): o legado decorava toda `.dataTables_filter` da página (placeholder do padrão da rota, sem o texto da label, com o ícone); o `initAllTagTables` as decora de novo, **uma vez só** (marca `data-tag-decorated`) e sem o indicador de carga. Apontado pela revisão do Guardião.
- **`initAllTagTables`:** um contrato inválido numa tabela não impede as outras; todas são tentadas e o primeiro erro é lançado no fim.
- **`css/lunch.css`:** as setas de paginação apontavam para `../img/chevron-*.svg` (404); agora `../themes/default/img/`.
- **Catraca e lint:** `plataforma` `js_toplevel` 9 → 7 e `route_literal` 1 → 0 (baseline abaixada); a supressão do `init.js` saiu de `eslint-suppressions.json`.
- **Skill e cards:** a `tag-js-page-migration` (e o espelho em `.claude/skills`), o `R4-GRADES-01` e o `R6-PEQUENOS` diziam que `registerDefaultComponents` não podia ser chamado "enquanto o `init.js` estivesse na página"; atualizados.
- **`tests/e2e/specs/datatable.spec.ts`** (22 testes): fixa o comportamento medido **antes** da mudança (com o `init.js`), no desktop e no celular, e agora prova também o fim do `init.js`, o padrão da página, a URL de alunos vinda do `createUrl`, os 404 do estoque e o ícone não duplicado.

### Decisões
- **Atributo no contêiner, não na tabela:** o `CGridView` só aceita `class` na `<table>`. O componente aceita nos dois lugares.
- **Padrão da página por rota, calculado em PHP:** é o que torna possível apagar o `init.js` sem editar ~39 views. Cada módulo pode, quando migrar, emitir o próprio `data-tag-table` (ele sobrepõe o padrão).
- **O mapa por rota é insensível a maiúsculas:** o `getRoute()` do Yii devolve a ação em minúsculas (`activedisableuser`) e o legado testava a URL como digitada (`activeDisableUser`). Descoberto pela sonda ampla (telas de usuários do `systemadmin` perdiam o placeholder) e coberto por teste.
- **Spec em `tests/e2e/specs/`**, não em `tests/e2e/datatable/` (o Playwright só lê `specs/`).
- **A ponte expõe `initDatatable` com guarda** (`typeof $.fn.DataTable === 'function'`), porque os layouts `reports` e `enrollmentonline` carregam a ponte mas não o DataTables.

### Diferenças de comportamento (deliberadas)
1. **Modo servidor de alunos só em `student/student/index`.** O legado o aplicava a **qualquer** tabela numa URL com "student" (exceto `studentimc`, `enrollmentonline` e `studentAllergies`). Só a lista de alunos usa o `getstudentajax`; `student/enrollment/index` (linhas de matrícula) cairia nesse modo se tivesse dados. Não consegui medir essa tela com dados (o seed a deixa vazia), então a regra nova é a rota exata.
2. **Tabela vazia pula só a si mesma.** O legado pulava a página inteira se qualquer tabela tivesse a linha `.empty`. As telas medidas têm uma tabela só (resultado idêntico); uma página com uma vazia e outra com dados passa a inicializar a com dados.
3. **Ícone de busca não duplica** ao chamar `initDatatable()` de novo (no legado, 2 viravam 4 no estoque).
4. **Sem 404 de `chevron-left.svg` e `chevron-right.svg`** na tela do estoque.
5. **O `init.js` rodava no `ready`; agora o `entries/app.js` roda no `ready`** (módulo ES, deferido), com o DataTables já carregado (script clássico no fim do `<body>`). A sonda ampla deu o mesmo resultado em todas as telas.
6. **`initDatatable` passa a existir nos layouts `reports` e `enrollmentonline`** (antes só o `fullmenu` o tinha, pelo `init.js`), como não-operação sem o DataTables.

### Gates
| Comando | Resultado |
|---|---|
| `npm test` (Vitest) | 871 passaram, 46 arquivos, 0 falhas (`datatable.test.js`: 76; `datatable-global.test.js`: 4) |
| `npm run lint`, `npm run typecheck`, `prettier --check frontend` | limpos |
| `npm run build`, `npm run entries:check` | verdes (15 chamadas conferidas) |
| `php scripts/frontend-metrics` | sem violação; `--update` abaixou `plataforma` (`js_toplevel` 9 → 7, `route_literal` 1 → 0) |
| `phpunit --testsuite Unit` (PHPUnit 11, no contêiner da stack) | 535 testes, 0 falhas (4 incompletos que já existiam); `TableDefaultsTest`: 36 testes, 89 asserções |
| `phpstan` nível máximo (`phpstan.src.neon`) em `TableDefaults` e legado (`phpstan.legacy.neon`) em `TFrontend` e `DataTableGridView` | sem erros |
| `php-cs-fixer --dry-run` com a versão do `composer.lock` (v3.9.5, via a imagem da stack) e as duas configs do CI (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php`), nos 6 PHP que o PR altera | sem diferenças. **O check Lint do CI roda o fixer em todo PHP alterado, inclusive views**; o `php-cs-fixer` do checkout principal tem outra versão e dava resultado diferente, por isso o primeiro push reprovou |
| `check-task-scope --validate-cards` e `--branch=task/R4-FRONT-01` | cards válidos; arquivos dentro do `write_scope` (rodado com o `vendor` do checkout principal, porque o worktree não instala o Composer) |
| Sonda ampla do Playwright, **antes** (código com `init.js`) e **depois**, 42 rotas × 2 larguras (1280 e 375 px) | **84 de 84 idênticas** (colunas sem ordenação e ocultas, modo servidor, placeholder, ícones, indicador de carga e chamadas a `getstudentajax`) |
| Playwright, `datatable.spec.ts` | 22 de 22 |
| Playwright, suíte inteira (smoke e visual), stack local descartável | **128 passaram, 2 ignorados, 0 falhas** (sem diferença visual nos snapshots) |

Critérios de aceite do card:
- Vitest (leitura do atributo, celular, coluna de ações, caso serverSide de aluno): **atendido**.
- Smoke das listagens: **atendido** para escola, turma, aluno, professor, matriz curricular, inventário e estoque; a sonda ampla cobre mais 35 rotas. Plano de curso, movimentação do inventário e profissional estão **vazios no seed** (sem DataTables, igual ao legado); a tabela de profissional com dados não pôde ser medida (o mapa dela está no teste PHP).
- `window.initDatatable` existe e reinicializa depois do `afterAjaxUpdate`: **atendido** (E2E).
- `git grep -n "action.includes" -- js/datatables frontend/components`: **atendido, sem resultados** (o `init.js` foi apagado).
- Idioma pt-BR sem segunda requisição de `datatablesptbr.js`: **atendido** (1 pedido, o do layout).
- `git grep -n "datatables/init" -- themes app`: **atendido, sem resultados**.

### Revisão do Guardião
Duas rodadas do `tag-plan-guardian` (a primeira, do trecho inicial; a segunda, da versão final com a ampliação): **aprovado com ressalvas**, sem bloqueantes. Tratados: o comentário do `TableDefaults` que fazia o `git grep "datatables/init"` falhar, o `display:flex` por id do sagres, a decoração das caixas de outros scripts e o laço que parava no primeiro contrato inválido. A ampliação de escopo (layout, `TFrontend`, ponte e `index.js`) teve o aval do usuário; fica para quem revisa aceitar o risco de o `entries/app.js` ser o ponto único de inicialização. O Guardião não rodou o Playwright, o PHPUnit nem o PHPStan (sem stack e sem `vendor` no worktree); esses resultados são os da tabela acima.

### Pendências
- **Sagres sem medição com dados:** `sagres/default/inconsistencys` respondeu 404 na sonda (a rota real exige outro caminho ou parâmetro) e a tabela está vazia no seed. O `loadingIndicator` foi coberto por teste Vitest, mas a tela não foi vista com dados.
- **Cards de módulo (R4 a R7):** cada um pode emitir o `data-tag-table` da própria listagem; não é mais obrigatório (o padrão da rota cobre). Antes de mexer numa listagem, rode `tests/e2e/specs/datatable.spec.ts`.
- **Sem seed para três listagens** (plano de curso, movimentação do inventário, profissional) e para `student/enrollment/index`: quando o seed ganhar dados, mova-as para `INITIALIZED` no spec.
- **`getLanguagePtbr`:** `foods/resources/notice/*.js` ainda o chama (por isso o `datatablesptbr.js` segue no layout). Quando o módulo `foods` migrar, o script do layout pode sair.
- **Issue sugerida:** o `php-cs-fixer` não é idempotente em `app/modules/lunch/views/stock/index.php` (bloco `$form = $this->beginWidget(...)` reindentado a mais a cada aplicação); qualquer PR que toque essa view reprova no Lint. Corrigir o arquivo à mão (por exemplo, abrindo o bloco `<?php` na coluna 0) ou tirar as views do escopo do fixer.
- **Estilo inline no JS** (`style.cssText` do indicador de carga do componente): o CSS-cleanup do módulo pode movê-lo para uma classe.

### Riscos
- **Médio, coberto pelo E2E:** todas as listagens agora passam pelo `entries/app.js`. Se esse bundle falhar ao carregar, nenhuma tabela é inicializada (antes o `init.js` era independente). O bundle é o mesmo do menu e do sino de notificações, então uma falha dele já derrubaria o menu.
- O `<script id="tag-table-defaults">` vai em todo `fullmenu` (poucos bytes). JSON inválido lança erro claro no componente.
- Mexe em arquivo com dono (`fullmenu.php`, `TFrontend.php`) e em `frontend/legacy-bridge/install.js` e `components/index.js`, que a skill trata como só leitura num card de página: por isso a ampliação foi aprovada pelo usuário (ver "Escopo").

### Rollback
Reverter o PR: o `init.js` volta, o layout volta a carregá-lo, e o widget, o componente, a ponte e o CSS do estoque voltam ao estado anterior. Nenhuma migration, rota ou configuração foi alterada.
