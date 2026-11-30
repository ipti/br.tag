---
id: R1-FRONT-04
title: "Remover CSS, JS e bibliotecas órfãs depois de provar que não têm referência"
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
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F0, bloco Limpeza: CSS órfão, bibliotecas órfãs e JS órfão)"
write_scope:
  - css/scss/main.css
  - sass/css/main.map
  - themes/default/css/template.min.css
  - themes/default/css/select2-bootstrap.css
  - themes/default/css/jquery.dataTables.min.css
  - themes/default/css/dataTables.fontAwesome.css
  - themes/default/js/jquery/jquery.dataTables.min.js
  - themes/default/js/jquery/fullcalendar/fullcalendar.js
  - themes/default/js/jquery/fullcalendar/gcal.js
  - app/modules/schoolreport/resources/common/css/style.css
  - app/modules/lunch/resources/lib/semantic/**
  - app/modules/calendar/resources/lib/jquery/**
  - app/modules/curricularmatrix/resources/lib/jquery/**
  - app/modules/lunch/resources/lib/jquery/**
  - app/modules/quiz/resources/lib/jquery/**
  - app/modules/timesheet/resources/lib/jquery/**
  - js/courseplan/form/**
  - js/datatables/config.js
  - js/reports/DisciplineAndInstructorRelationReport/_initialization.js
  - js/reports/ResultBoardReport/_initialization.js
  - js/reports/StatisticalDataReport/_initialization.js
  - js/reports/StudentsUsingSchoolTransportationRelationReport/_initialization.js
read_only:
  - themes/default/views/layouts/**
  - app/modules/courseplan/views/courseplan/_form.php
  - app/modules/resultsmanagement/resources/common/css/style.css
  - app/gii/**
  - tests/e2e/**
forbidden:
  - sass/scss/**
  - sass/css/main.css
  - themes/default/css/template.css
  - themes/default/js/datatables.min.js
  - themes/default/js/jquery/fullcalendar/fullcalendar.min.js
  - composer.json
  - .github/**
acceptance:
  - "Para cada arquivo removido: grep por nome e por caminho em app, themes, js, sass, css e index.php sem referência viva (tabela no Handoff)"
  - "git ls-files css/scss/main.css sass/css/main.map themes/default/css/template.min.css   (sem resultados)"
  - "cd tests/e2e && npx playwright test   (smoke e visual do R1-FRONT-01 sem diferença nova, contra a stack local, com URL, credenciais e aprovação pedidas ao usuário)"
  - "composer lint"
---

# R1-FRONT-04: Remover CSS, JS e bibliotecas órfãs depois de provar que não têm referência

## Contexto
**Card com revisão humana obrigatória** (remove arquivos). Só depois do Playwright do R1-FRONT-01. Cada remoção exige grep prévio por **nome e caminho**, incluindo `$.getScript`, `registerScriptFile`/`registerCssFile` e caminhos montados por concatenação (plano, seção 7).

Levantamento em 2026-11-27 (grep fora de `vendor/`, `docs/` e `.agents/`):
- **CSS compilado órfão:** `css/scss/main.css` (43,5 KB) e `sass/css/main.map` (71,9 KB; o `composer sass:build` usa `--no-source-map`): nenhuma referência.
- **CSS do tema sem referência:** `themes/default/css/template.min.css` (126,8 KB; o `fullmenu.php` registra `template.css`, ≈L79) e `select2-bootstrap.css`. `jquery.dataTables.min.css` e `dataTables.fontAwesome.css` só aparecem em **linhas comentadas** de `app/modules/courseplan/views/courseplan/_form.php` (≈L17–18); comentário não conta como referência e **não** é editado aqui.
- **Cópia do schoolreport:** `app/modules/schoolreport/resources/common/css/style.css` (165,2 KB). O layout `schoolreport.php` carrega `common/css/layout.css` e o `login.php` carrega `login.css` (não o `style.css`). O único `common/css/style.css` referenciado é o do layout `resultsmanagement.php` (≈L34), que usa o arquivo **do módulo resultsmanagement** (165,3 KB). Os dois arquivos **não são idênticos** (`cmp` acusa diferença): confirmar que a diferença não é usada antes de apagar.
- **Semantic UI do lunch:** `app/modules/lunch/resources/lib/semantic/` não é citado por nenhuma view ou JS do módulo; os outros resultados do grep estão em `app/gii/**` (templates de gerador de código, que ficam).
- **Cinco cópias do jQuery 1.11.3:** `app/modules/{calendar,curricularmatrix,lunch,quiz,timesheet}/resources/lib/jquery/jquery-1.11.3.min.js` são byte a byte iguais entre si. A única referência a `jquery-1.11.3` está em `app/gii/.../views/layouts/error.php` (template do Gii).
- **DataTables 1.10.7 do tema:** `themes/default/js/jquery/jquery.dataTables.min.js` (cabeçalho `DataTables 1.10.7`) só tem referência comentada no mesmo `_form.php` do courseplan (≈L16). O `fullmenu.php` (≈L314) carrega `themes/default/js/datatables.min.js`, outro arquivo, que **fica**.
- **FullCalendar:** só o `fullcalendar.min.js` é referenciado (`fullmenu.php` ≈L310 e `reports.php` ≈L84), junto de `fullcalendar.css` e `fullcalendar.print.css`. `fullcalendar.js` (121 KB) e `gcal.js` não têm referência.
- **JS órfão:** `js/courseplan/form/` (`_initialization.js`, `functions.js`, `pagination.js` e `validations.js`) e `js/datatables/config.js` (5,1 KB) sem referência. Em `js/reports/` há 34 arquivos `_initialization.js`; quatro não são citados por nenhuma view: `DisciplineAndInstructorRelationReport`, `ResultBoardReport`, `StatisticalDataReport` e `StudentsUsingSchoolTransportationRelationReport`. As views carregam esses arquivos com `registerScriptFile($baseUrl . '/js/reports/<Relatório>/_initialization.js')`.
- **`js/datatables/init.js`** é carregado pelo `fullmenu.php` (≈L313) e **fica**; este card só remove o `config.js`, que nenhum arquivo cita.

## Objetivo
Os arquivos acima saem do repositório, com a prova de que ninguém os usa, e nenhuma tela muda.

## Passos
1. Para cada arquivo da lista, rode o grep por nome e por caminho completo (e por trechos que o código possa montar, como `'/css/' . $nome`, `'/lib/' . $x` ou `glob`) em `app`, `themes`, `js`, `sass`, `css` e `index.php`, e registre numa tabela do Handoff: arquivo, comando, resultado. Use `codegraph explore "<nome do arquivo>"` para achar chamadores indiretos.
2. Trate à parte o que depende de decisão: a diferença entre as duas cópias de `style.css`. Em dúvida, **não remova** e registre.
3. Remova os arquivos com `git rm`, em commits separados por grupo (CSS compilado, CSS do tema, cópias de jQuery e Semantic UI, JS órfão), para facilitar o revert de um grupo só.
4. Rode o Playwright do R1-FRONT-01 e confira o console do navegador (404 de CSS ou JS): diferença nova é bloqueante.
5. Se o R1-FRONT-05 rodar em paralelo, ele não deve consolidar os `_initialization.js` removidos aqui.

## Fora de escopo
- Referências comentadas (`courseplan/_form.php`): apenas registrar.
- `sass/css/main.css` (é a saída do design system), `themes/default/css/template.css`, `themes/default/js/datatables.min.js` e `fullcalendar.min.js` (em uso).
- Duplicados de JS idênticos e `main.scss` (R1-FRONT-05); CSS Blueprint (R1-FRONT-03 e R1-FRONT-06, já mergeados).
- Atualizar bibliotecas, unificar jQuery (R2) e tocar em `app/gii/**` (templates de gerador).

## Critérios de aceite
- [x] Todos os arquivos da lista com prova de órfão foram removidos; os que ficaram têm motivo no Handoff.
- [x] A tabela de grep do Handoff cobre cada arquivo removido, incluindo caminhos montados por concatenação.
- [x] Nada em `app/gii/**`, `sass/scss/**` ou nos arquivos em uso foi alterado.
- [ ] **O sistema não muda:** o Playwright (smoke e visual) não mostra diferença nova e o console não tem 404 de recurso.

## Como verificar
```bash
git ls-files css/scss/main.css sass/css/main.map themes/default/css/template.min.css app/modules/lunch/resources/lib/semantic | head   # esperado: vazio
for n in template.min.css select2-bootstrap jquery.dataTables.min.css dataTables.fontAwesome "css/scss/main" jquery-1.11.3 "lib/semantic" "courseplan/form/" "datatables/config"; do
  echo "== $n"; git grep -n -e "$n" -- app themes js sass css index.php | grep -v "^app/gii" | head -3
done
git status --short | grep -v "^D "   # esperado: só o card (status/Handoff)
# Playwright (peça URL, credenciais e aprovação, conforme .agents/rules/e2e-testing.md)
cd tests/e2e && TAG_BASE_URL=http://localhost TAG_TEST_USER=<usuário> TAG_TEST_PASSWORD=<senha> npx playwright test
```

## Handoff
- **Feito:** 115 arquivos removidos, em 4 commits separados por grupo (para reverter um grupo só):
  1. **CSS compilado órfão:** `css/scss/main.css`, `sass/css/main.map`.
  2. **CSS sem referência:** `themes/default/css/template.min.css`, `select2-bootstrap.css`, `jquery.dataTables.min.css`, `dataTables.fontAwesome.css` e `app/modules/schoolreport/resources/common/css/style.css`.
  3. **Cópias de bibliotecas:** os 5 `lib/jquery/` (`calendar`, `curricularmatrix`, `lunch`, `quiz`, `timesheet`, cada um com só o `jquery-1.11.3.min.js`) e o `app/modules/lunch/resources/lib/semantic/` (91 arquivos).
  4. **JS órfão:** `themes/default/js/jquery/jquery.dataTables.min.js` (DataTables 1.10.7), `fullcalendar/fullcalendar.js`, `fullcalendar/gcal.js`, `js/datatables/config.js`, `js/courseplan/form/` (4 arquivos) e os `_initialization.js` de 4 relatórios.
- **Ficaram, por serem usados ou fora do escopo:** `sass/css/main.css`, `sass/css/notifications.css`, `themes/default/css/template.css`, `themes/default/js/datatables.min.js`, `fullcalendar.min.js`, `fullcalendar.css`, `fullcalendar.print.css`, `js/datatables/init.js`, `app/modules/resultsmanagement/resources/common/css/style.css` e tudo de `app/gii/**`.
- **Prova de que são órfãos** (`git grep -F`, por nome e por caminho, em `app`, `themes`, `js`, `sass`, `css`, `index.php`, `tests`, `composer.json`, `package.json` e `docker`, fora de `app/gii`, `docs` e `.agents`):

  | Arquivo(s) removido(s) | Padrões buscados | Resultado |
  |---|---|---|
  | `css/scss/main.css` | `css/scss/main` | 0 ocorrências |
  | `sass/css/main.map` | `main.map`, `sourceMappingURL` | `main.map` não aparece em lugar nenhum; só há comentários `sourceMappingURL` de arquivos de terceiros (`powerbi.js`, alguns `*.min.*`); `sass:build` usa `--no-source-map` e `sass/css/main.css` tem 0 `sourceMappingURL` |
  | `template.min.css` | `template.min.css` | 0 (o `fullmenu.php` registra `template.css`) |
  | `select2-bootstrap.css` | `select2-bootstrap` | 0 |
  | `jquery.dataTables.min.css`, `dataTables.fontAwesome.css`, `jquery/jquery.dataTables.min.js` | nome e caminho | só linhas **comentadas** de `app/modules/courseplan/views/courseplan/_form.php` (L16–18); comentário não conta e o arquivo não foi editado |
  | `fullcalendar.js`, `gcal.js` | `fullcalendar/fullcalendar.js`, `fullcalendar.js`, `gcal.js`, `fullcalendar/gcal` | 0 (só o `.min.js`, que fica, é referenciado) |
  | `schoolreport/.../common/css/style.css` | `common/css/style.css`, `schoolreport/resources/common/css/style` | 1: `themes/default/views/layouts/resultsmanagement.php` L34, que usa `$baseScriptUrl` do **módulo resultsmanagement** (`controller->module->baseScriptUrl`); esse layout só é usado por `ResultsmanagementModule`. As views do schoolreport só carregam `layout.css`, `login.css` e `grades.css`. As duas cópias de `style.css` **não são idênticas** (a única diferença de conteúdo é a linha `border-color:blueviolet ;`, só na cópia do resultsmanagement, mais espaços em branco no fim de linhas; a do schoolreport era uma versão antiga), mas a do schoolreport não tem referência nenhuma, então a diferença não é usada |
  | 5 × `lib/jquery/jquery-1.11.3.min.js` | `jquery-1.11.3`, `lib/jquery/` | 0 (os 5 têm o mesmo md5, `895323ed…`); a única citação é de `app/gii` |
  | `lunch/resources/lib/semantic/` | `lib/semantic`, `semantic.min`, `semantic.css` | só os `.import` dentro do próprio diretório e os CDNs do portal dos pais (`cdnjs`/`maxcdn`, não são este arquivo) |
  | `js/courseplan/form/**` | `js/courseplan`, `courseplan/form` | 0 |
  | `js/datatables/config.js` | `datatables/config`, `config.js` | 0 (o `init.js` é carregado pelo `fullmenu.php` L313 e **fica**) |
  | `js/reports/{DisciplineAndInstructorRelationReport, ResultBoardReport, StatisticalDataReport, StudentsUsingSchoolTransportationRelationReport}/_initialization.js` | nome do relatório, `js/reports/` concatenado | só os nomes das actions no `ReportsController`; as views carregam outro caminho ou nenhum script. **Os 4 arquivos eram stubs vazios** (só o cabeçalho de licença do NetBeans) |

  - **Caminhos montados:** busquei `js/reports/' . $x`, `/lib/' . $x`, `common/css/' . $x`, `$.getScript`, `glob(`, `scandir(` e `opendir(`: nenhum monta caminho para os arquivos removidos (o único `glob` é do log de `tools/DefaultController`).
- **Achado (não corrigido aqui):** `app/modules/schoolreport/views/reports/DisciplineAndInstructorRelationReport.php` (L5) carrega `/js/reports/DisciplineAnd**Intructor**RelationReport/_initialization.js`, com **erro de digitação** ("Intructor"); essa pasta não existe, então o navegador recebe 404 para esse script. É inofensivo hoje (o arquivo de nome certo era um stub vazio, removido), mas a view deveria apontar para o nome correto ou parar de pedir o script. A view está fora do escopo deste card.
- **Cards ajustados:** o `R1-FRONT-04` e o `R1-FRONT-05` citavam o Blueprint como do R1-FRONT-03; agora citam também o R1-FRONT-06, já mergeado.
- **Gates:**

  | Comando | Resultado |
  |---|---|
  | `git ls-files css/scss/main.css sass/css/main.map themes/default/css/template.min.css` | sem resultados |
  | Rebusca das referências depois das remoções | só linhas comentadas do `courseplan/_form.php` e a view com o erro de digitação acima |
  | `git status` | só os arquivos removidos e o card |
  | Nenhum PHP alterado | `composer lint`/`analyse` não se aplicam ao diff (só remoções e cards) |
  | Playwright (smoke e visual) | roda no `e2e.yml` do PR (dispara em `themes/**`, `css/**` e `js/**`); resultado no PR |
  | **Não verificado:** console do navegador sem 404 de recurso nas telas que **não** estão nas 28 páginas do E2E | a prova é estática (nenhuma referência), não por execução |

- **Pendências e cards sugeridos:**
  - Corrigir o caminho com erro de digitação na view `DisciplineAndInstructorRelationReport.php`.
  - O `R1-FRONT-05` ainda não rodou; ele não deve consolidar os `_initialization.js` removidos aqui.
- **Riscos:** baixo. Rollback: reverter o commit do grupo afetado (cada grupo é um commit).
