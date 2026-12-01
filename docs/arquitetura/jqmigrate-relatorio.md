# Relatório do jQuery Migrate

> Gerado por `tests/e2e/jqmigrate` (card R2-FRONT-04). Não edite à mão: rode o teste e `node tests/e2e/jqmigrate/report.mjs`.

Cada página abaixo foi aberta num navegador com a aplicação em modo desenvolvimento (jQuery Migrate 1.4.1 **sem** minificar, que é o que escreve os avisos `JQMIGRATE`). O Migrate avisa uma vez por tipo de uso depreciado em cada carga de página; a coluna "Origem" é o primeiro arquivo da pilha que não é do jQuery nem do Migrate.

O que o relatório **não** cobre: só a carga da página. Cliques, envios de formulário, diálogos e chamadas AJAX que disparam outros usos depreciados não são percorridos (o Migrate só avisa quando o código roda). Páginas sem jQuery (traço nas colunas de versão) não carregam nenhum script: o layout do portal dos pais (desde o R1-FRONT-07) e o `reportsclean`; `resultsmanagement` responde HTTP 500 com a base semeada (R1-QA-01) e a ilha usa o jQuery sem Migrate.

## Resumo por página

| Página | Rota | jQuery | Migrate | Arquivos do jQuery baixados | Avisos |
|---|---|---|---|---|---|
| home | `site/index` | 1.12.4 | 1.4.1 | 1 | 2 |
| calendar-index | `calendar/default/index` | 1.12.4 | 1.4.1 | 1 | 2 |
| classdiary-frequency | `classdiary/classes/frequency` | 1.12.4 | 1.4.1 | 1 | 2 |
| classdiary-index (defeito conhecido: pageerror "reading 'reduce'": a tela fica em branco com a base semeada (removido pelo R4-CLASSDIARY)) | `classdiary/default/index` | 1.12.4 | 1.4.1 | 1 | 2 |
| classroom-list | `classroom/default/index` | 1.12.4 | 1.4.1 | 1 | 2 |
| classroom-form | `classroom/default/create` | 1.12.4 | 1.4.1 | 1 | 2 |
| courseplan-index | `courseplan/courseplan/index` | 1.12.4 | 1.4.1 | 1 | 2 |
| foods-menu | `foods/foodmenu/index` | 1.12.4 | 1.4.1 | 1 | 2 |
| grades-entry | `grades/entry/grades` | 1.12.4 | 1.4.1 | 1 | 2 |
| instructor-list | `instructor/default/index` | 1.12.4 | 1.4.1 | 1 | 2 |
| instructor-form | `instructor/default/create` | 1.12.4 | 1.4.1 | 1 | 3 |
| inventory-index | `inventory/item/index` | 1.12.4 | 1.4.1 | 1 | 2 |
| macete-lessonsplan | `macete/lessonsplan/index` | 1.12.4 | 1.4.1 | 1 | 2 |
| notifications-index | `notifications/notifications/index` | 1.12.4 | 1.4.1 | 1 | 2 |
| school-form | `school/school/update` | 1.12.4 | 1.4.1 | 1 | 3 |
| student-list | `student/student/index` | 1.12.4 | 1.4.1 | 1 | 2 |
| student-form | `student/student/create` | 1.12.4 | 1.4.1 | 1 | 2 |
| systemadmin-index | `systemadmin/default/index` | 1.12.4 | 1.4.1 | 1 | 2 |
| timesheet-index | `timesheet/timesheet/index` | 1.12.4 | 1.4.1 | 1 | 2 |
| enrollmentonline-index | `enrollmentonline/default/index` | 1.12.4 | 1.4.1 | 1 | 2 |
| report-reports-layout | `schoolreport/reports/TotalNumberOfStudentsEnrolled` | 1.12.4 | 1.4.1 | 1 | 2 |
| schoolreport-index | `schoolreport/reports/index` | 1.12.4 | 1.4.1 | 1 | 2 |
| report-reportsclean-layout | `foods/reports/ShoppingListReport` | — | — | 0 | 0 |
| resultsmanagement-index (defeito conhecido: HTTP 500 cortado antes do sideInfoWidget (R1-QA-01, removido pelo R7-RESULTSMANAGEMENT)) | `resultsmanagement/default/index` | — | — | 0 | 0 |
| login | `site/login` | 1.12.4 | 1.4.1 | 1 | 0 |
| portal-login | `schoolreport/default/login` | — | — | 0 | 0 |
| portal-select | `schoolreport/default/select` | — | — | 0 | 0 |
| portal-grades | `schoolreport/default/grades` | — | — | 0 | 0 |
| portal-frequency | `schoolreport/default/frequency` | — | — | 0 | 0 |

## Avisos por página

### home — `site/index`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### calendar-index — `calendar/default/index`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### classdiary-frequency — `classdiary/classes/frequency`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### classdiary-index — `classdiary/default/index`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### classroom-list — `classroom/default/index`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### classroom-form — `classroom/default/create`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### courseplan-index — `courseplan/courseplan/index`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### foods-menu — `foods/foodmenu/index`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### grades-entry — `grades/entry/grades`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### instructor-list — `instructor/default/index`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### instructor-form — `instructor/default/create`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.load() is deprecated | `/js/instructor/form/_initialization.js:5` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### inventory-index — `inventory/item/index`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### macete-lessonsplan — `macete/lessonsplan/index`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### notifications-index — `notifications/notifications/index`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### school-form — `school/school/update`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |
| jQuery.fn.load() is deprecated | `/assets/d48f9828/js/form/_initialization.js:11` |

### student-list — `student/student/index`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### student-form — `student/student/create`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### systemadmin-index — `systemadmin/default/index`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### timesheet-index — `timesheet/timesheet/index`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### enrollmentonline-index — `enrollmentonline/default/index`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### report-reports-layout — `schoolreport/reports/TotalNumberOfStudentsEnrolled`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

### schoolreport-index — `schoolreport/reports/index`

| Aviso | Origem |
|---|---|
| jQuery.browser is deprecated | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | `/themes/default/js/common.js:88` |

## Avisos agrupados (o que consertar antes do R8)

| Aviso | Páginas | Origens |
|---|---|---|
| jQuery.browser is deprecated | 22 | `/themes/default/js/jquery-ba-bbq.js:978` |
| jQuery.fn.size() is deprecated; use the .length property | 22 | `/themes/default/js/common.js:88` |
| jQuery.fn.load() is deprecated | 2 | `/js/instructor/form/_initialization.js:5`<br>`/assets/d48f9828/js/form/_initialization.js:11` |
