---
id: R3-FRONT-03
title: "frontend/components: inicializadores de select2, mask, datepicker e DataTable com initWithin"
release: R3
module: plataforma
type: frontend
skill: tag-task-runner
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R3-FRONT-01, R2-FRONT-05]
size: M
risk: medio
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F3: components) e seção 7 (F2: bsDatepicker)"
write_scope:
  - frontend/components/**
  - frontend/types/**
read_only:
  - frontend/core/**
  - themes/default/js/datatablesptbr.js
  - themes/default/js/common.js
  - js/datatables/init.js
  - app/components/widgets/DataTableGridView.php
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - themes/default/js/**
  - js/**
  - sass/scss/main.scss
  - .github/workflows/**
acceptance:
  - "npm run lint && npm run typecheck && npm test -- components"
  - "npm run build"
  - "Vitest: o dicionário pt-BR do DataTable é idêntico ao devolvido por getLanguagePtbr() do arquivo legado"
---

# R3-FRONT-03: frontend/components: inicializadores de select2, mask, datepicker e DataTable com initWithin

## Contexto
Hoje cada página repete a configuração dos mesmos quatro plugins. Este card concentra a configuração em módulos ES, sem migrar nenhuma página e sem inicializar nada sozinho. Os plugins continuam scripts clássicos pendurados em `window.jQuery` (um jQuery só, R2-FRONT-02), que o alias `jquery` expõe aos módulos.

O que existe hoje (verificado):
- **select2 3.4.5** (`themes/default/js/select2.js` e `select2-locale-pt-BR.js`): `themes/default/js/common.js` ≈L152–L166 inicia `.select-search-off` (`minimumResultsForSearch: -1`), `.select-search-on`, `.select-schools, .select-ComplementaryAT` (`maximumSelectionSize: 6`), `.select-disciplines` (`maximumSelectionSize: 13`) e `.select-school` (`dropdownCssClass: "school-dropdown"`). Há 164 chamadas `.select2(` em 43 arquivos. O nome da opção (`maximumSelectionSize`) muda no select2 4 (`maximumSelectionLength`): o plano B da F6 deve mexer só neste módulo.
- **mask** (`themes/default/js/jquery/jquery.mask.min.js`): 47 chamadas em 21 arquivos. Padrões repetidos em `app/modules/student/resources/js/form/validations.js`: CPF `000.000.000-00` (≈L77), CEP `00000-000` (≈L846), data `00/00/0000` e `99/99/9999` com placeholder `dd/mm/aaaa` (≈L977 e `util.js` ≈L534), certidão `000000.00.00.0000.0.00000.000.0000000-XX` (≈L873) e telefone com comportamento dinâmico (`SPMaskBehavior`, ≈L51–L61: 11 dígitos → `(00) 00000-0000`, senão `(00) 0000-00009`).
- **datepicker** (bootstrap-datepicker): as chamadas repetem `{language: "pt-BR", format: "dd/mm/yyyy", autoclose: true, todayHighlight: true, allowInputToggle: true, disableTouchKeyboard: true}` (foods, `js/admin/auditory.js`, `js/reports/ElectronicDiary/index.js`). `app/modules/foods/resources/components.js` ≈L205 escreve `locate` em vez de `language` (a opção é ignorada e o calendário abre em inglês); o calendário passa `container` para uso em modal (`calendar.js` ≈L164). O R2-FRONT-05 renomeia o plugin para `$.fn.bsDatepicker` (`noConflict`): **confirmar** no Handoff dele.
- **DataTable:** `js/datatables/init.js` (270 linhas) roda `$(initDatatable)` (≈L2), define `$.fn.dataTable.pipeline` (≈L9–L116) e `clearPipeline()` (≈L120), decide as colunas olhando `window.location.search` (≈L143–L160), tem a URL `?r=student/student/getstudentajax` escrita à mão (≈L166) e carrega o `datatablesptbr.js` por `$.getScript` com caminho relativo (≈L131), embora o `fullmenu.php` já o carregue (≈L315). O `DataTableGridView` (`app/components/widgets/DataTableGridView.php`) marca a tabela com `js-tag-table` e chama o global `initDatatable()` no `afterAjaxUpdate`. O dicionário pt-BR está em `datatablesptbr.js` (247 linhas, função `getLanguagePtbr()`); `copyKeys` traz `u2318` sem a barra (≈L44).
- Os módulos de página (`init.js`, `common.js`) continuam rodando até serem migrados: um inicializador novo que dispare sozinho causaria **inicialização dupla** (select2 3 quebra ao ser iniciado duas vezes).

## Objetivo
Módulos `frontend/components/*` testados que configuram select2, máscara, datepicker e DataTable com os mesmos padrões de hoje, registrados no `initWithin` do R3-FRONT-01 e ativados só quando uma página os chama.

## Passos
1. `components/select2.js`: `initSelect2(el, preset)` com presets nomeados (`searchOff`, `searchOn`, `schools`, `disciplines`, `school`) com as opções acima e um mapa interno de nomes de opção por versão do plugin. Pule elementos que já têm `data('select2')`.
2. `components/mask.js`: presets `cpf`, `cep`, `date`, `phone` (com `SPMaskBehavior`), `civilRegister` e `applyMask(el, preset)`. Mantenha máscaras e placeholders exatos.
3. `components/datepicker.js`: `initDatepicker(el, overrides)` sobre `bsDatepicker`, com os padrões acima e `language: 'pt-BR'` (sem copiar o erro de digitação `locate`; registre no Handoff que a tela de `foods/components.js` passa a abrir em português ao migrar). Aceite `container`.
4. `components/datatable-language.js`: o dicionário de `getLanguagePtbr()` como objeto exportado; `components/datatable.js`: `initDataTable(tabela, opcoes)` (usa o dicionário, `responsive: true`, `select: {items: 'cell'}`, pula tabelas com a classe `dataTable` ou `initialized`, como o `init.js` ≈L134), o `pipeline` portado sem mudança de lógica (o `url` vem do chamador, nunca escrito à mão) e `clearPipeline()`. **Não** porte a escolha de colunas por `window.location.search` nem os placeholders por rota: ficam para a migração de cada página (R4 em diante).
5. `components/index.js`: `registerDefaultComponents()` que registra os inicializadores no `registerInitializer`/`initWithin` do R3-FRONT-01 (seletores: `.select-*`, `[data-mask]`, `.js-date`, `.js-tag-table`). Nada é registrado ao importar o módulo. Documente no JSDoc que a página deve chamar a função e remover o código legado equivalente no mesmo PR.
6. Acrescente a `frontend/types/plugins.d.ts` o que faltar para select2, mask, DataTables e bootstrap-datepicker (o `checkJs` estrito precisa passar).
7. `tag-qa`: Vitest com jsdom. O dicionário é comparado com o resultado real de `getLanguagePtbr()` (carregue `datatablesptbr.js` por `window.eval`). Mask e datepicker rodam com os plugins reais (são só DOM). Se o select2 3.4.5 não funcionar no jsdom, use um dublê do plugin, registre a limitação no Handoff e deixe a cobertura real para o smoke Playwright do R3-MACETE-01.

## Fora de escopo
- Remover ou alterar `js/datatables/init.js`, `common.js`, `datatablesptbr.js` e as páginas (R3-FRONT-04 e a F4).
- Trocar versão de select2 ou de qualquer plugin (F6).
- Migrar a lógica por rota do `init.js`, o `DataTableGridView` e o SCSS dos plugins.

## Critérios de aceite
- [x] O dicionário pt-BR do DataTable é idêntico ao do arquivo legado (teste).
- [x] Os presets de máscara e de select2 reproduzem os valores do código legado listados no Contexto.
- [x] Importar `frontend/components` não inicializa nenhum plugin; `registerDefaultComponents()` registra e `initWithin(el)` aplica só dentro de `el`.
- [x] Chamar um inicializador duas vezes no mesmo elemento não duplica o plugin.
- [x] Nenhum global novo, nenhum `?r=` e nenhum `$.getScript` em `frontend/components`.
- [x] `npm run lint`, `typecheck`, `test` e `build` passam.

## Como verificar
```bash
npm run lint && npm run typecheck
npm test -- components
npm run build
git grep -nE '\?r=|getScript|window\.[A-Za-z]+ *=' -- frontend/components   # sem resultados
```

## Handoff

### Feito
- `frontend/components/` (módulos ES com JSDoc, `checkJs` estrito, sem jQuery global, sem `window.*`, sem rota à mão e sem `$.getScript`):
  - `select2.js`: `SELECT2_PRESETS` (`searchOff`, `searchOn`, `schools`, `disciplines`, `school`, cada um com o seletor e as opções do `common.js`), `buildSelect2Options` (mapa do nome da opção de seleção máxima por versão: `maximumSelectionSize` na 3, `maximumSelectionLength` na 4) e `initSelect2`.
  - `mask.js`: presets `cpf`, `cep`, `date`, `dateOptional`, `phone` (com `phoneMaskBehavior`, o `SPMaskBehavior` do legado, e `onKeyPress`), `civilRegister` (com a `translation` do X e a remoção do `maxlength`), `applyMask` e `initMask` (atributo `data-mask`).
  - `datepicker.js`: `DATEPICKER_DEFAULTS` e `initDatepicker(el, overrides)` sobre `$.fn.bsDatepicker` (R2-FRONT-05), com `container` e demais opções por `overrides`.
  - `datatable-language.js`: o dicionário pt-BR (gerado do `getLanguagePtbr()` real); `getDatatableLanguage()` devolve uma cópia nova a cada chamada.
  - `datatable.js`: `initDataTable`, `datatableDefaults`, `pipeline` (porte do `$.fn.dataTable.pipeline`) e `registerClearPipeline` (o `clearPipeline()` da API).
  - `index.js`: `registerDefaultComponents()` registra os inicializadores no `registerInitializer` do `core/page.js` (`.select-*`, `[data-mask]`, `.js-date`, `.js-tag-table`) e devolve a função que desregistra. **Importar o módulo não registra nem inicializa nada.**
- `frontend/types/plugins.d.ts`: tipos de select2 (opções de seleção máxima, `minimumResultsForSearch`, `dropdownCssClass`), mask (função de máscara e `onKeyPress`), bootstrap-datepicker (`bsDatepicker`) e DataTables (`ajax`, `serverSide`, `responsive`, `select`, `Api.register`...).
- Nenhum arquivo legado mudou (`themes/`, `js/`, layouts, `common.js`, `datatablesptbr.js`).

### Como foi provado (os plugins são os reais)
O jsdom **roda os quatro plugins reais** (select2 3.4.5, jquery.mask, bootstrap-datepicker e DataTables 1.13.2), conferido numa sonda antes de escrever o código; por isso **não houve dublê**, e a limitação prevista no passo 7 do card não existe.
- **Dicionário:** idêntico ao que `getLanguagePtbr()` do arquivo legado devolve (`toEqual` e a serialização, na mesma ordem de chaves).
- **select2:** o teste **executa o `common.js` de verdade** (com stubs dos plugins do Bootstrap 2, que o jsdom não carrega aqui) e confere que os seletores e as opções dos 5 presets são os das 5 chamadas do legado.
- **Máscaras:** os valores são conferidos no **texto do `validations.js` do aluno** (máscara, placeholder, `translation`, `removeAttr("maxlength")`), e o `phoneMaskBehavior` é comparado com o `SPMaskBehavior` extraído do arquivo legado. O plugin real formata CPF, CEP, data, telefone de 10 e de 11 dígitos e a certidão.
- **pipeline:** teste **diferencial contra o `js/datatables/init.js` real** (avaliado no jsdom): 4 sequências de pedidos (paginação, volta para trás, mudança de ordenação e busca, tamanhos de página) e `pages: 2` dão as mesmas idas ao servidor e as mesmas respostas do legado.
- **Idempotência e `initWithin`:** chamar duas vezes não duplica nenhum plugin; `initWithin(raiz)` só toca dentro da raiz; um trecho carregado depois entra sem repetir o resto.

### Decisões e achados (confirmar na revisão)
- **Defeito meu, achado pelo teste:** o guarda de "já inicializado" usava `$(el).data('mask')`, que também lê o atributo HTML `data-mask="cpf"` e tomaria o campo por já mascarado. Os três módulos usam `$.data(el, ...)` (só lê o armazenamento do jQuery); há teste.
- **O DataTables altera o objeto de opções que recebe** (acrescenta textos ao `language`); por isso `getDatatableLanguage()` e `datatableDefaults()` devolvem cópia nova a cada chamada, e o teste captura uma cópia no momento da chamada.
- **O `datatables.min.js` é a 1.13.2**, e não a 1.10 que o plano e o `plugins.d.ts` citavam; o comentário do `plugins.d.ts` foi corrigido.
- **Tabela vazia do CGridView (`.empty`):** o legado pulava a página **inteira** se qualquer tabela tivesse a linha `.empty` (`init.js` ≈L127); aqui o pulo é **por tabela**. É uma diferença deliberada, a confirmar.
- **`app/modules/foods/resources/components.js` (≈L205) escreve `locate`** em vez de `language`: o plugin ignora e o calendário abre em inglês. `initDatepicker` usa sempre `pt-BR`, então **a tela de alimentos passa a abrir em português ao migrar**.
- **Datas:** `date` é `00/00/0000` (exige os dígitos) e `dateOptional` é `99/99/9999`, os dois com placeholder `dd/mm/aaaa`. As telas de alimentos, auditoria e diário usam `99/99/9999` **sem** placeholder; ao migrar, ou aceitam o placeholder ou chamam `$(el).mask('99/99/9999')` direto. O inicializador `.js-date` aplica só o calendário; a máscara vai por `data-mask` no mesmo campo.
- **`data-mask` desconhecido** vai para o `console.error` e não lança (um erro de digitação no template não derruba os outros componentes da página).
- **`pipeline`:** a variável `json` que o legado deixava global (atribuição sem declarar) virou local; a URL vem sempre do chamador.
- O seletor do `common.js` `.select-schools, .select-ComplementaryAT, .select-schools` repete `.select-schools`; o preset usa a lista sem a repetição (o teste normaliza).
- Um elemento com classes de dois presets recebe o primeiro registrado (a ordem do `common.js`: `searchOff`, `searchOn`, `schools`, `disciplines`, `school`).

### O que NÃO foi portado (fica para a migração de cada página, R4 em diante)
Além do que o card já lista (colunas pela URL, a URL de alunos escrita à mão, placeholders por rota e o carregamento do dicionário por script), o `init.js` faz, depois de criar as tabelas, **ajustes de aparência do filtro** que nenhum módulo novo reproduz: remove o texto da label original, põe o ícone de busca, cria o `img.loading-datatable-search` (que o `pipeline` mostra e esconde) e ajusta o `#student-identification-table_filter`. Quem migrar uma tabela com `serverSide` precisa cuidar disso (ou abrir um card "casca do filtro do DataTable").

### Gates
| Comando | Resultado |
|---|---|
| `npm run lint`, `npm run typecheck`, `prettier --check frontend` | sem erro |
| `npm test` (todo o front) | 24 arquivos, 404 testes ok, 8 pendentes (os `it.todo` do R3-FRONT-02); `npm test -- components`: 6 arquivos, 91 ok |
| `npm run build` e `npm run entries:check` | ok |
| grep do card (`?r=`, `getScript`, `window.x =`) em `frontend/components` | sem resultado (nem nos testes) |
| Cobertura de `frontend/components` (v8) | 100% das linhas e das funções, 97,4% dos ramos |
| Mutações (18) nos módulos | **todas reprovam os testes** (limite e seletor dos presets, filtro do container `s2id_`, nome da opção da 4, telefone, placeholder, guarda por `.data('mask')`, `maxlength`, língua do datepicker, guarda de duplicidade, recuo e limite do cache, `clearCache`, `.empty`, classe `initialized`, texto do dicionário e seletor do `index`) |
| `git diff --stat -- themes js` | vazio |

### Limites da verificação
- Os testes rodam no **jsdom**: o layout e o comportamento visual (dropdown do select2, calendário aberto, responsividade do DataTable) não são exercitados; a cobertura em navegador real fica para o smoke Playwright do R3-MACETE-01, como o card prevê.
- O `common.js` foi executado com **stubs** de `modal`, `tooltip`, `popover`, `collapse`, `dropdown` e `tab`, só para o script chegar ao bloco do select2.
- O `check-task-scope` não rodou localmente (sem `vendor` do PHP); o CI roda.

### Para o R3-FRONT-04 e as páginas
- **Não chame `registerDefaultComponents()` enquanto o `common.js` e o `js/datatables/init.js` continuarem carregados na página:** o select2 3 quebra ao ser iniciado duas vezes. Quem chamar remove o código legado equivalente no mesmo PR.

### Riscos
Baixo: código novo sem nenhum chamador. O risco real é da página que passar a chamá-lo (inicialização dupla com o legado).
