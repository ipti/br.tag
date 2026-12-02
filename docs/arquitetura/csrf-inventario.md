# Inventário de CSRF (R2-SEC-03)

Entrada para os cards que vão corrigir os pontos que **ainda não enviam o token CSRF** antes de o `CSRF_MODE=enforce`
ser ligado (R3-SEC-02). Gerado a partir do código em 2026-12-01; releia com os comandos da última seção, porque os números mudam.

## Como o token chega hoje

| Origem | Como envia o token | Cobre |
|---|---|---|
| `CHtml::beginForm`, `CActiveForm` | O Yii acrescenta o campo `YII_CSRF_TOKEN` sozinho (a validação está ligada em `main.php`) | Todos os formulários feitos com os helpers do Yii |
| `$.ajax`, `$.post`, `$.getJSON` do jQuery | `$.ajaxPrefilter` da ponte legada (`frontend/legacy-bridge/ajax.js`, que desde o R3-FRONT-04 ocupa o lugar do `common.js` nos layouts) lê o `<meta name="csrf-token">` (via `core/config.js`) e manda o header `X-CSRF-Token`, em métodos fora de GET, HEAD e OPTIONS e só no mesmo domínio | Todas as páginas que carregam a ponte (`fullmenu`, `reports`, enrollmentonline). Os layouts `reportsclean` e `login` têm o `<meta>` mas **não** carregam a ponte: um `$.ajax` ali não leva o token |
| `<form>` escrito à mão, `fetch`, `XMLHttpRequest`, `sendBeacon` | **Todos os 44 `<form method="post">` isolados (`R2-SEC-03` e `R2-SEC-06`) e as 2 chamadas `fetch`/`XMLHttpRequest` POST (`R2-SEC-04`) já enviam o token.** `CsrfFormsTest` impede regressão de novos `<form method="post">` sem token | — |

O `TagHttpRequest` aceita o token no corpo (`YII_CSRF_TOKEN`) ou no header `X-CSRF-Token`. Em modo `log` (padrão) a requisição sem token
segue e gera uma linha `security.csrf` (rota, método, AJAX; nunca o token): esse log mostra quais dos pontos abaixo são usados de verdade.

## Números

| Item | Quantidade |
|---|---|
| `$.ajax(` / `jQuery.ajax(` | 153 (128 com `type: 'POST'` na janela de 12 linhas da chamada; 47 com `beforeSend` próprio na mesma janela, e 54 ocorrências de `beforeSend` no total; o prefilter não perde nenhuma) |
| `$.post` | 2 |
| `$.get` e `$.getJSON` | 8 (leitura, não precisam de token) |
| `fetch(` | 4 ocorrências, 1 é só comentário (`TUrlBridge.php`); **0** POST sem token (o único POST foi corrigido no `R2-SEC-04`) |
| `XMLHttpRequest` | 2 (1 já enviava o token; o outro POST foi corrigido no `R2-SEC-04` → **0** POST sem token) |
| `sendBeacon` | 0 |
| `<form` | 60 no total: 54 com `method="post"` (**0** isolados sem token — os 44 isolados receberam o campo em `R2-SEC-03` e `R2-SEC-06`; 10 aninhados num formulário do Yii, ver a seção 1) e 6 GET (não precisam de token) |

## 1. `<form>` escritos à mão (POST) sem campo de token

O que importa não é só a tag estar escrita à mão: um `<form>` **dentro** de um `CActiveForm`/`CHtml::beginForm` é ignorado pelo
navegador (o HTML não aceita formulário aninhado), e quem envia é o formulário externo do Yii, que já leva o token. Por isso há duas listas.

Tratamento sugerido para os isolados: acrescentar `<?= CHtml::hiddenField(Yii::app()->request->csrfTokenName, Yii::app()->request->csrfToken, ['id' => false]) ?>`
dentro do `<form>` (o padrão do `fullmenu.php`, corrigido no R2-SEC-03, e de `tools/views/default/index.php`) ou trocar o `<form>` por `CHtml::beginForm(...)`,
que já inclui o campo. Se o formulário é enviado por `$.ajax`, o prefilter já cobre e o campo é opcional (confira no JS da tela).

### 1a. Isolados (precisam do token antes do `enforce`)

**Situação (atualizada em `R2-SEC-06`): 0 formulários pendentes.**

- Os 2 formulários de `themes/default/views/layouts/fullmenu.php` (L185 e L271 — trocar escola e trocar ano) receberam `CHtml::hiddenField(Yii::app()->request->csrfTokenName, Yii::app()->request->csrfToken, ['id' => false])` no **R2-SEC-03**.
- Os 42 formulários restantes em 16 views de módulos receberam o mesmo campo oculto no **R2-SEC-06**:
  - `app/modules/calendar/components/views/calendar.php` (1)
  - `app/modules/classdiary/views/classes/frequency.php` (1)
  - `app/modules/classdiary/views/classes/frequencyInstructor.php` (1)
  - `app/modules/classroom/views/default/_form.php` (1)
  - `app/modules/classroom/views/default/index.php` (1)
  - `app/modules/curricularmatrix/views/curricularmatrix/index.php` (1)
  - `app/modules/foods/views/foodalert/index.php` (1)
  - `app/modules/foods/views/foodrequest/index.php` (1)
  - `app/modules/instructor/views/default/frequency.php` (1)
  - `app/modules/lunch/views/lunch/_form.php` (4)
  - `app/modules/notifications/views/notifications/create.php` (1)
  - `app/modules/schoolreport/views/reports/index.php` (17)
  - `app/modules/sedsp/views/default/index.php` (4)
  - `app/modules/student/views/student/_form.php` (1)
  - `app/modules/student/views/student/index.php` (1)
  - `app/modules/timesheet/views/timesheet/index.php` (5)
- A regressão é bloqueada por `tests/Integration/Shared/CsrfFormsTest.php` com baseline vazia (`tests/_data/csrf-forms-baseline.json`).

Total pendente: **0**.

### 1b. Aninhados num formulário do Yii (não precisam de ação)

O formulário externo (`CActiveForm`) envia o campo `YII_CSRF_TOKEN`. **O login está aqui**: `themes/default/views/site/login.php` abre um `CActiveForm`
(L19) e tem um `<form method="post">` à mão (L53) dentro dele. Confirmado no navegador com `CSRF_MODE=enforce`: o login entra (POST 302). Heurística (marcadores
`beginWidget('CActiveForm'` e `endWidget` antes da tag): confira o arquivo antes de assumir, porque um `<form>` depois do `endWidget` volta à lista 1a.

| Módulo | Arquivo | Linhas do `<form method="post">` |
|---|---|---|
| classdiary | `app/modules/classdiary/views/classes/classContents.php` | L179 |
| classdiary | `app/modules/classdiary/views/classes/validateClassContents.php` | L173 |
| courseplan | `app/modules/courseplan/views/courseplan/_form.php` | L221 |
| courseplan | `app/modules/courseplan/views/courseplan/formValidate.php` | L205 |
| foods | `app/modules/foods/views/foodinventory/_form.php` | L90, L113, L184 |
| foods | `app/modules/foods/views/foodnotice/_form.php` | L161 |
| grades | `app/modules/grades/views/structure/gradesStructure.php` | L191 |
| tema (layout) | `themes/default/views/site/login.php` | L53 |

Total: 10 formulários POST aninhados em 8 arquivos. Os 6 formulários GET (filtros e buscas) também não precisam de token.

> **Ressalva HTML5 (`foodinventory/_form.php`):** no parser HTML5 (WHATWG), o `</form>` do primeiro modal aninhado (L101) encerra o `CActiveForm` externo no DOM, deixando L113 (`#js-entry-stock-modal`) e L184 (`#js-status-modal`) como formulários não aninhados. Hoje não quebram com `enforce` porque são enviados por botões `type="button"` + `$.ajax` (`inventory/_initialization.js`, coberto pelo prefilter). Acompanhar nos logs do `R3-SEC-02` ou limpar os `<form>` aninhados nos modais em card próprio.

## 2. `fetch(`, `XMLHttpRequest` e `sendBeacon` com POST

O prefilter do jQuery **não** cobre estas chamadas.

| Arquivo | Linha | Tipo | O que faz | Tratamento sugerido |
|---|---|---|---|---|
| `app/modules/grades/views/default/batchclose.php` | 35 | `fetch` POST | Fecha a turma (`grades/default/ClassClosure`) | **Corrigido (R2-SEC-04):** envia o header `X-CSRF-Token` lendo o `<meta name="csrf-token">` (verificado no navegador) |
| `app/modules/courseplan/resources/_initialization.js` | 529 | `XMLHttpRequest` POST | Salva o plano de curso enviando o `FormData` de `#course-plan-form` | **Corrigido (R2-SEC-04), embora já funcionasse:** o `FormData` de `#course-plan-form` já leva o `YII_CSRF_TOKEN` (o formulário é um `CActiveForm`, `courseplan/_form.php` L21), e agora também vai o header `X-CSRF-Token` (redundante e inofensivo; conferido por leitura, o envio depende da validação do formulário) |
| `app/modules/tools/views/default/index.php` | 294 | `XMLHttpRequest` POST | Terminal de ferramentas | **Já envia** o token no corpo (`csrfTokenName`); é o padrão a copiar |
| `app/modules/schoolreport/resources/common/js/grades.js` | 38 | `fetch` GET | Notas do portal dos pais | Leitura, não precisa |
| `app/components/utils/TUrlBridge.php` | 21 | comentário | Exemplo na documentação | Nada |
| (todo o código) | | `sendBeacon` | Nenhum uso | Nada |

## 3. POST das ilhas (`schoolreport` e `resultsmanagement`)

As ilhas têm layout próprio e **não carregam o `common.js`** nem o `<meta name="csrf-token">`; o card deixou o token das ilhas fora de escopo.

| Ilha | Pontos de escrita | Situação |
|---|---|---|
| `schoolreport` (portal dos pais) | Login em `schoolreport/default/login` (`CActiveForm`, leva o token sozinho); os 17 `<form method="post">` isolados em `schoolreport/views/reports/index.php` (tela do `ReportsController`, layout do tema) foram corrigidos no `R2-SEC-06`; os 4 `jQuery.ajax` de `schoolreport/views/forms/*` são GET | `FormsController` e `ReportsController` usam os layouts `fullmenu`, `reports` e `reportsclean` do tema (não o layout da ilha), e os dois primeiros carregam o `common.js`. Só o portal (`schoolreport/default/*`, layouts `schoolreport` e `login` do módulo) não tem o prefilter |
| `resultsmanagement` | 0 `$.ajax`, 0 formulário POST | Nada a fazer (ilha depreciada) |

## 4. Endpoints servidor a servidor

Chamadas que nunca terão cookie nem token. Ficam em `app/config/csrf-exempt.php` (isentas da validação), com a justificativa na própria lista.

| Rota | Quem chama | Autenticação |
|---|---|---|
| `foods/foodrequest/updateAcceptedFoods` | br-nham (Cloud Function) | Bearer (`FOODS_API_TOKEN_IN`) |
| `foods/foodrequest/updateReceivedFoods` | br-nham (Cloud Function) | Bearer (`FOODS_API_TOKEN_IN`) |

Nenhum outro controller lê corpo cru (`php://input`) nem tem autenticação própria por token (grep em 2026-12-01). Saem da lista quando o R3 migrar os endpoints para a API com JWT (R3-API-05).

## Como refazer as contagens

```bash
git grep -n -E '\$\.ajax\(|jQuery\.ajax\(' -- app themes ':!*.min.js' ':!*/lib/*' ':!*/vendor/*' ':!*jquery*' | wc -l   # 153 em 2026-12-01
git grep -n 'beforeSend' -- app themes ':!*.min.js' ':!*/lib/*' ':!*/vendor/*' ':!*jquery*' | wc -l                       # 54
git grep -n -E '(^|[^.$[:alnum:]_])fetch\(|XMLHttpRequest|sendBeacon' -- app themes ':!*.min.js' ':!*/lib/*'
git grep -n -i '<form' -- app themes ':!*/vendor/*' ':!*.min.js'   # a tag pode ocupar várias linhas e ter PHP dentro: leia o arquivo
# log do modo log: linhas security.csrf em app/runtime/<INSTANCE>/<data>/application.log
```
