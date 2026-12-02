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
  - app/components/widgets/DataTableGridView.php
  - js/datatables/**
  - tests/e2e/datatable/**
  - tests/e2e/specs/datatable.spec.ts
read_only:
  - themes/default/js/datatablesptbr.js
  - themes/default/views/layouts/fullmenu.php
  - app/modules/student/controllers/StudentController.php
  - app/modules/*/views/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - app/models/**
  - .github/workflows/**
acceptance:
  - "Vitest do componente: leitura de data-tag-table, mobile, coluna de ações e o caso serverSide de aluno"
  - "Smoke Playwright das listagens de escola, turma, aluno, professor, plano de curso e estoque, sem diferença visual"
  - "window.initDatatable continua existindo e reinicializa as tabelas depois do afterAjaxUpdate"
  - "git grep -n \"action.includes\" -- js/datatables frontend/components   (sem resultados)"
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

### Decisão de escopo (2026-12-02, aprovada pelo usuário: "Transição segura")
O card pedia apagar o `js/datatables/init.js`, mas o `fullmenu.php` (arquivo com dono) ainda o carrega, as views são só leitura e só 11 arquivos usam o `DataTableGridView` (`inventory`: 7 views; `professional`: 3 views + o próprio widget). As demais ~39 listagens são `CGridView` com a classe escrita à mão ou `<table class="js-tag-table">` e dependiam do mapa por URL. Por isso:
- o **componente** `frontend/components/datatable.js` ganhou o contrato `data-tag-table`, mas **ainda não é carregado por nenhuma página** (falta o card de contrato do layout);
- o **`init.js` ficou**, como ponte de transição: lê o `data-tag-table` primeiro e usa o mapa por URL só para as tabelas sem o atributo;
- o **`DataTableGridView`** emite o atributo, com o mapa por rota levado para o PHP.

### Feito
- **Contrato `data-tag-table`** (cabeçalho de `datatable.js`): JSON na `<table>` ou no contêiner mais próximo, com `actionColumns`, `nonOrderableColumns`, `searchPlaceholder`, `serverSide` + `ajax {url, method, pages}`, `ordering`, `filterRow` e `assets {searchIcon, loadingIcon}`. Sem atributo vale o padrão (última coluna, responsiva, pt-BR).
- **`frontend/components/datatable.js`:** `readTableSpec`, `buildTableOptions` (desktop `orderable:false`, celular `className:'none'`, coluna fora do alcance cai na última, caso de aluno com `pipeline` de 5 páginas e os parâmetros `page`, `perPage` e `search.value`, `filterRow` do inventário), `decorateSearchBox` (placeholder, ícone de busca, indicador de carregamento do modo servidor), `themeImageUrl`, `initTagTable` e `initAllTagTables`. Sem `window.location`, sem `action.includes` e sem `$.getScript` (o dicionário vem do módulo). 61 testes no arquivo, incluindo o caso de aluno.
- **`DataTableGridView.php`:** propriedade pública `tableOptions` e o atributo `data-tag-table` na `div.grid-view` (o `CGridView` só aceita `class` na `<table>`, então o componente lê do contêiner mais próximo). Os padrões saem da rota (`ACTION_COLUMN_RULES` e `SEARCH_PLACEHOLDERS`, mesma ordem e mesmos trechos do `init.js`) e das imagens do tema (URLs absolutas, não `../../../`).
- **`js/datatables/init.js`:** lê o contrato antes do mapa por URL; deixou de baixar o `datatablesptbr.js` de novo (o layout já o carrega; o `$.getScript` só roda se a função faltar); ícones por URL absoluta do tema, deduzida de onde o layout carrega o `datatablesptbr.js`; imagens inseridas por DOM, não por HTML em texto. Os helpers ficam **dentro** de `initDatatable()` para a catraca (`js_toplevel`) não subir.
- **`tests/e2e/specs/datatable.spec.ts`** (19 testes): fixa o comportamento medido antes da mudança, no desktop e no celular, e vale para os dois caminhos.
- `js/datatables/config.js` **já não existia** (o card pedia para confirmar): nada a apagar.

### Decisões
- **Atributo no contêiner, não na tabela:** limite do `CGridView` (ver acima). O componente aceita nos dois lugares.
- **Mapa por rota no PHP, só para o widget.** Foi conferido contra o legado em 27 rotas (script de paridade descartável: o legado calculado por `action.includes` em Node e o PHP por reflexão): 27 de 27 iguais.
- **Spec em `tests/e2e/specs/`, não em `tests/e2e/datatable/`:** o Playwright só lê `testDir: ./specs`. O `write_scope` do card ganhou `tests/e2e/specs/datatable.spec.ts`.
- **`frontend/components/index.js` não foi tocado** (fora do `write_scope`): `registerDefaultComponents` ainda chama `initDataTable`, que ignora o contrato (ver pendências).

### Gates
| Comando | Resultado |
|---|---|
| `npm test` (Vitest) | 852 passaram, 0 falhas (`datatable.test.js`: 61) |
| `npm run lint`, `npm run typecheck`, `prettier --check frontend` | limpos (o `?r=` já suprimido do `init.js` continua sendo 1) |
| `npm run build`, `npm run entries:check` | verdes (15 chamadas conferidas) |
| `php scripts/frontend-metrics` | sem violação; `plataforma js_toplevel` fica em 9 (os helpers dentro de `initDatatable()` evitam 9 → 15) |
| `php-cs-fixer --dry-run` (`.php-cs-fixer.dist.php`) no widget | sem diferenças |
| `check-task-scope --validate-cards` | 133 cards válidos |
| `check-task-scope --branch=task/R4-FRONT-01 --base=origin/docs/plano-modernizacao` | 6 arquivos alterados, todos dentro do `write_scope` (rodado com o `vendor` do checkout principal, porque o worktree não instala o Composer) |
| Playwright, stack local descartável, **antes** (código original) | `datatable.spec.ts` com 16 de 18 passando: o do dicionário falhava (2 pedidos de `datatablesptbr.js`) e o do estoque (404 já existente, abaixo) |
| Playwright, **depois** | `datatable.spec.ts`: 19 de 19; **suíte inteira (smoke e visual): 125 passaram, 2 ignorados, 0 falhas** (sem diferença visual nos snapshots) |

Critérios de aceite do card:
- Vitest (leitura do atributo, celular, coluna de ações, caso serverSide de aluno): **atendido**.
- Smoke das listagens: **atendido** para escola, turma, aluno, professor, matriz curricular, inventário e estoque. **Plano de curso, movimentação do inventário e profissional estão vazios no seed:** o legado pula a página inteira quando alguma tabela tem a linha `.empty`, e o spec fixa isso. Não deu para medir a tabela de profissional com dados (o PHP foi conferido pela paridade de rotas).
- `window.initDatatable` existe e reinicializa depois do `afterAjaxUpdate`: **atendido** (E2E: filtro do `CGridView` do inventário atualiza por AJAX, a tabela volta inicializada, o contrato veio de novo na resposta e há um só ícone).
- `git grep -n "action.includes" -- js/datatables frontend/components`: **NÃO atendido.** O componente tem 0; o `init.js` tem **10**, do mapa por URL que continua sendo o fallback das ~39 views sem atributo. Some quando o `init.js` for apagado (card de contrato abaixo).
- Idioma pt-BR sem segunda requisição: **atendido** (1 pedido, o do layout; eram 2).

### Pendências e cards sugeridos
1. **Card de contrato do coordenador (arquivos com dono):**
   - `themes/default/views/layouts/fullmenu.php`: trocar `<script src=".../js/datatables/init.js">` pelo entry do Vite que chame `initAllTagTables()` (e remover o `datatablesptbr.js` se nada mais o usar: `foods/resources/notice/*.js` ainda chama `getLanguagePtbr()`);
   - `frontend/legacy-bridge/install.js`: expor `initDatatable: initAllTagTables` (os chamadores legados e o `afterAjaxUpdate` usam o global; só a ponte pode atribuir a `window`). Hoje o global vem do `init.js`;
   - `frontend/components/index.js`: `registerDefaultComponents` deve chamar `initTagTable` em vez de `initDataTable`;
   - então apagar `js/datatables/init.js`. Antes de apagar, remover a restrição de `eslint-suppressions.json` do `init.js`.
2. **Views sem atributo (~39):** cada card de módulo (R4 a R7) emite o `data-tag-table` na sua listagem. Contratos prontos no código atual: aluno `{"actionColumns":[4],"nonOrderableColumns":[6],"serverSide":true,"ajax":{"url":"<createUrl getstudentajax>","method":"POST","pages":5}}` (a `<table>` é crua em `student/views/student/index.php`); estoque `{"ordering":false}` por tabela com `searchPlaceholder` `  Pesquisar Itens` e `  Pesquisar Movimentações`; escola `[2]`, professor, plano e gerenciar usuários `[3]`, turma e matriz `[4]`. A URL do `ajax` deve vir do PHP (`createUrl`), não de `?r=` escrito à mão.
3. **Issues sugeridas (não corrigidas aqui, por estarem fora do escopo):**
   - `lunch/stock` pede `/img/chevron-left.svg` e `/img/chevron-right.svg` na raiz do site e recebe 404 (nenhum smoke cobria a tela; o spec novo ignora os erros de console só nesse teste);
   - chamar `initDatatable()` de novo numa página com várias tabelas **duplica o ícone de busca** (medido no estoque: 2 → 4). Já era assim no legado e o componente novo não tem o defeito (decora só a tabela que inicializou);
   - `inventory/movement/index`, `courseplan/courseplan/index` e `professional/default/index` não ganham DataTables quando a lista está vazia por causa da regra "uma tabela vazia pula a página inteira" (o componente novo pula só a tabela vazia).
   - **Mapa duplicado até o `init.js` sair:** o mapa por rota existe no PHP (`DataTableGridView::ACTION_COLUMN_RULES` e `SEARCH_PLACEHOLDERS`) e em JS (`init.js`, fallback). Ajustar um lado sem o outro diverge sem aviso; o card de contrato apaga o do JS. A paridade (27 rotas) foi conferida por um script descartável, que não está no repositório (não há teste PHP do widget, e `tests/Unit/**` está fora do `write_scope`).
   - **Decisão humana pendente:** o critério `git grep "action.includes"` segue não atendido com o card em `concluido`. Ficou assim por escolha de escopo aprovada ("Transição segura"); quem revisa decide se aceita `concluido` ou reabre o card até o card de contrato do layout.
4. **Escopo do card:** o `write_scope` ganhou `tests/e2e/specs/datatable.spec.ts` (o caminho original `tests/e2e/datatable/**` não é lido pelo Playwright); o coordenador deve confirmar essa mudança no PR.

### Riscos
- **Médio, e coberto pelo E2E:** o `init.js` agora executa de forma síncrona no `ready` (antes esperava o `$.getScript`). Se alguma tela chamar `initDatatable()` antes de o `getLanguagePtbr` existir, cai no `$.getScript` como antes.
- O atributo `data-tag-table` vai no HTML de toda tela com `DataTableGridView` (10 views). Se o JSON vier inválido, o `init.js` o ignora e usa o mapa por URL; o componente novo lança erro com mensagem clara.
- Não mexi no layout nem em nenhum arquivo com dono.

### Rollback
Reverter o PR: o `init.js` volta ao mapa por URL, o widget deixa de emitir o atributo e o componente volta ao estado anterior. Nenhuma migration, rota ou arquivo de configuração foi alterado.
