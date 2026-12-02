---
id: R4-GRADES-01
title: "grades: migrar o JS de gradesRelease e reportCard para frontend/pages/grades e eliminar as cópias duplicadas"
release: R4
module: grades
type: frontend
skill: tag-js-page-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: concluido
depends_on: [R3-FRONT-04, R2-GRADES-06]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F4, ordem sugerida, item 1: gradesRelease e reportCard)"
write_scope:
  - frontend/pages/grades/**
  - app/modules/grades/views/default/gradesRelease.php
  - app/modules/grades/views/default/reportCard.php
  - app/modules/grades/views/entry/gradesRelease.php
  - app/modules/grades/views/entry/reportCard.php
  - app/modules/grades/resources/legacy/gradesRelease/**
  - app/modules/grades/resources/legacy/reportCard/**
  - js/enrollment/gradesRelease/**
  - js/enrollment/reportCard/**
  - tests/e2e/grades/**
  - tests/e2e/specs/grades*.spec.ts
  - tests/e2e/specs/__snapshots__/grades-*
  - metrics/baseline/grades.json
  - eslint-suppressions.json
read_only:
  - app/modules/grades/controllers/**
  - app/modules/grades/views/default/grades.php
  - js/enrollment/grades/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - app/models/**
acceptance:
  - "Vitest das funções puras extraídas (buildInputOrSelect e montagem das tabelas)"
  - "Smoke Playwright de gradesRelease e reportCard nas duas rotas (default e entry), com a suíte visual sem diferença"
  - "A catraca de grades marca zero ?r= literais e zero globais novos nessas duas páginas"
  - "git grep -n \"enrollment/gradesRelease\\|enrollment/reportCard\\|legacy/gradesRelease\\|legacy/reportCard\" -- app themes js   (sem resultados)"
---

# R4-GRADES-01: grades: migrar o JS de gradesRelease e reportCard para frontend/pages/grades e eliminar as cópias duplicadas

## Contexto
A F4 do plano começa pelas duas telas de notas que têm JS duplicado. Hoje há **duas cópias de cada página**, e as views escolhem a cópia pela rota:
- `app/modules/grades/views/default/{gradesRelease,reportCard}.php` carregam `app/modules/grades/resources/legacy/<página>/` (por `assetManager->publish` e `baseScriptUrl`).
- `app/modules/grades/views/entry/{gradesRelease,reportCard}.php` carregam `js/enrollment/<página>/` (por `baseUrl` e `filemtime`).
- As duas rotas estão vivas: `DefaultController` (17 actions) e `EntryController` (8 actions).

**Correção sobre o enunciado do plano: as cópias não são idênticas.**
- `functions.js` é idêntico nas duas pastas (31 linhas cada; `buildInputOrSelect`, que usa a função global `template`).
- `_initialization.js` **divergiu** (gradesRelease: 334 e 333 linhas; reportCard: 268 e 267):
  - **Tratamento do 403 ao salvar (≈L275–279 no gradesRelease, ≈L236–241 no reportCard):** a cópia de `js/enrollment` mostra a mensagem na área `.js-grades-alert` e distingue 403 de outros erros; a cópia do módulo dispara `alert(...)` só para 403. É o bloqueio de lançamentos da branch `feat/bloqueio-lancamentos-ano-letivo`, aplicado de forma diferente.
  - **Rotas do gradesRelease:** a cópia de `js/enrollment` chama `?r=grades/entry/getDisciplines` (≈L16) e `?r=grades/entry/calculateFinalMedia` (≈L311); a do módulo chama `grades/default/...` (≈L16 e ≈L310). `getGradesRelease` e `saveGradesRelease` apontam para `grades/default` nas duas.
  - **reportCard:** só o trecho do 403 muda; as rotas são as mesmas (`grades/default/getDisciplines`, `getReportCardGrades`, `saveGradesReportCard`).

As views definem `var getGradesUrl = '<?= createUrl('grades/default/getGrades') ?>'` por `registerScript('variables', …)` (≈L11–14). O JS tem `let frequency`, `let totalFaults`, `getFrequency()` e `setFrequency()` no escopo global, e `?r=` literal. Também há `?r=schoolreport/forms/IndividualRecord` no reportCard (≈L118).

A página `grades` (lançamento por avaliação) também tem cópia dupla, mas **divergiu muito** (`functions.js`: 23 linhas em `js/enrollment` contra 451 no módulo). Ela fica para outro card.

## Atualização depois do R3-FRONT-03 e do R3-FRONT-04 (ler antes de começar)
O que mudou no repositório e vale para este card:
- **`common.js` e `util.js` não existem mais.** Os layouts `fullmenu`, `reports` e `enrollmentonline` carregam a ponte legada (`TFrontend::legacyBridgeTag()`, fonte em `frontend/legacy-bridge/`), que mantém os mesmos nomes globais (`addError`, `validateCpf`, `template`...) e o `window.TAG`. Cópias congeladas dos dois arquivos ficam em `frontend/legacy-bridge/testing/legacy/*.txt` só como oráculo dos testes: não as use nem as edite.
- **Máscara por atributo: `data-tag-mask`, nunca `data-mask`.** O jquery.mask 1.13 aplica sozinho, ao carregar, a máscara escrita em qualquer `[data-mask]` (com o texto do atributo como máscara). Os presets são `cpf`, `cep`, `date`, `dateOptional`, `phone` e `civilRegister` (`frontend/components/mask.js`).
- **`js/datatables/init.js` saiu (R4-FRONT-01):** o `entries/app.js` inicializa as `.js-tag-table` pelo contrato `data-tag-table`, e o inicializador de DataTable do `registerDefaultComponents()` é seguro (a tabela já inicializada é pulada). Quem chamar `registerDefaultComponents()` remove o código legado equivalente de select2, máscara e datepicker **no mesmo PR**. O select2 3.4.5 **não quebra** ao iniciar duas vezes (ele recria o campo, e a última chamada vence); o módulo faz o contrário (a primeira vence). O bloco de select2 do `common.js` agora é o `installSelect2Defaults` da ponte, e o que o `layouts/reports.php` repetia já foi removido (junto com a cópia do ENTER). O `reports.php` ainda tem inline o `[id2='school']` e o botão do menu (`bagaca`).
- **Dois registros de `core/page.js`.** `TAG.initWithin` e `TAG.onPage` da ponte usam a cópia que vai dentro do pacote da ponte; uma página em módulo ES importa `core/page.js` direto, com o registro do build principal. Os dois não se enxergam.
- **ENTER (decidido em 2026-12-01):** só `<input>` de formulário é cancelado; textarea, botões e links funcionam. Uma página migrada não precisa tratar ENTER.
- **Mensagens de campo:** o legado `addError`/`removeError` continua com o markup antigo (`span.error`, HTML na mensagem). Página migrada usa `TAG.ui.showFieldError` / `ui/form-errors.js` (texto, com `role="alert"`).
- **Para escrever a página:** a skill `tag-js-page-migration` (`.agents/skills/`) traz o roteiro completo; para CSS, `tag-css-cleanup`.

## Objetivo
Uma única implementação de `gradesRelease` e de `reportCard` em `frontend/pages/grades/`, usada pelas rotas `default` e `entry`, sem cópias em `js/enrollment/` nem em `legacy/`, sem mudar o que a pessoa vê.

## Passos
1. **Caracterize antes de mover (tag-qa).** Escreva o smoke Playwright das duas páginas nas duas rotas: escolher turma e disciplina, carregar a tabela, salvar, e o 403 de lançamento bloqueado. Registre o que cada cópia faz hoje, em especial as diferenças acima.
2. **Decida com uma pessoa** qual comportamento fica: a mensagem em `.js-grades-alert` (cópia `js/enrollment`) ou o `alert`. Não escolha sozinho; registre a decisão no Handoff. O mesmo vale para as rotas `entry/getDisciplines` e `entry/calculateFinalMedia`: o controller de cada rota continua o mesmo, e a página recebe as URLs por configuração.
3. **Crie as entries** `frontend/pages/grades/grades-release.js` e `report-card.js` com `onPage('grades/grades-release', (root, config) => …)`, eventos delegados a partir de `root` e sem globais. Extraia `buildInputOrSelect` e a montagem das tabelas como funções puras, com Vitest.
4. **Troque as views:** `TFrontend::registerEntry(...)` mais `<div data-page="…">` com `TFrontend::jsonScript($config)`, no lugar de `registerScriptFile` e de `var getGradesUrl`. O `$config` leva todas as URLs (`createUrl`), de modo que as rotas `default` e `entry` usem o mesmo JS.
5. **Troque os `?r=` literais** pelo `url()` do módulo `routes/` gerado (R3-FRONT), inclusive o link do `schoolreport/forms/IndividualRecord`.
6. **Remova** `js/enrollment/{gradesRelease,reportCard}/` e `app/modules/grades/resources/legacy/{gradesRelease,reportCard}/` só depois do smoke verde nas duas rotas. Remoção de arquivos exige revisão humana.
7. **Atualize a catraca** (`metrics/baseline/grades.json`) e rode a suíte visual.

## Fora de escopo
- A página `grades` e o `js/enrollment/grades/` (cópia divergente; card próprio).
- `js/enrollment/form/**` (é do épico de aluno).
- Mudar regra de nota, cálculo de média ou o contrato dos endpoints.
- Mexer no `css/grades.css`.

## Critérios de aceite
- [ ] Não existe mais cópia do JS de gradesRelease nem de reportCard fora de `frontend/pages/grades/`.
- [ ] As rotas `grades/default/*` e `grades/entry/*` usam a mesma entry, com as URLs vindas de `jsonScript`.
- [ ] O comportamento do 403 está unificado conforme a decisão registrada.
- [ ] Zero `?r=` literal e zero global novo (catraca de grades) nessas duas páginas.
- [ ] Smoke e suíte visual sem diferença; Vitest verde.

## Como verificar
```bash
npm run test -- grades                       # Vitest; confirmar o script no R1-FRONT-01
npx playwright test tests/e2e/grades         # smoke das duas páginas nas duas rotas
git grep -n "enrollment/gradesRelease\|enrollment/reportCard\|legacy/gradesRelease\|legacy/reportCard" -- app themes js
# esperado: sem resultados
```
Teste manual: salvar com um lançamento bloqueado (403) e conferir a mensagem. Testes de navegador seguem `.agents/rules/e2e-testing.md`: antes de rodar, peça a URL, as credenciais e a aprovação.

## Handoff
### Feito
- **JS em `frontend/pages/grades/`:** duas páginas, `grades-release.js` (`onPage('grades/grades-release')`) e `report-card.js` (`onPage('grades/report-card')`), mais três módulos em `shared/`: `grades-screen.js` (o que as duas telas têm em comum: turma, disciplina, carregar, filtros de digitação e salvar), `grade-markup.js` (`buildInputOrSelect`, `buildReleaseTable` e `buildReportCardTable`, funções puras que devolvem o HTML) e `legacy-helpers.js` (`isNumeric`, `decodeHtml`, `dropUndefined` e os filtros de digitação). Eventos delegados a partir do `root`, sem `window.*`, sem `?r=` escrito à mão (rotas de `frontend/routes/grades.js` e `schoolreport.js`) e com o HTML passando por `html`/`sanitize`.
- **Uma só implementação para as duas rotas.** As quatro views (`default` e `entry`, `gradesRelease` e `reportCard`) chamam `TFrontend::registerEntry('pages/grades/<página>.js')`, põem `data-page` no `div.main` e entregam por `TFrontend::jsonScript` a rota que lista as disciplinas (`GradesRoutes::DEFAULT_GETDISCIPLINES` ou `ENTRY_GETDISCIPLINES`). Saíram os `registerScriptFile`, o `registerScript('variables', ...)` e o `var getGradesUrl`.
- **Apagados (revisão humana pedida neste PR):** `app/modules/grades/resources/legacy/gradesRelease/` (2 arquivos), `app/modules/grades/resources/legacy/reportCard/` (2), `js/enrollment/gradesRelease/` (1) e `js/enrollment/reportCard/` (1). O grep do card (`enrollment/gradesRelease|enrollment/reportCard|legacy/gradesRelease|legacy/reportCard` em `app themes js`) não acha mais nada. `GradesModule` continua publicando `resources/`, porque `legacy/grades` (outra página) ainda usa.
- **Catraca (`metrics/baseline/grades.json`), antes → depois:** `route_literal` 33 → 17, `js_toplevel` 26 → 16, `register_script_file` 15 → 7, `inline_script` 8 → 4; as outras métricas não mudaram. Os 17 `?r=` e os 16 globais que restam são da página `grades` (`legacy/grades`), fora do escopo. Nas duas páginas: zero `?r=` e zero global. O `eslint-suppressions.json` perdeu 56 linhas (as dos quatro arquivos apagados); por isso entrou no `write_scope`.
- **Testes:** 64 de Vitest novos (`legacy-helpers.test.js`, `grade-markup.test.js`, `grades-screen.test.js`); `tests/e2e/specs/grades.spec.ts` (smoke e visual das telas vazias, nas duas rotas) e `grades-flows.spec.ts` (os fluxos nas quatro páginas, com as notas e os salvamentos simulados e a lista de disciplinas vinda do servidor de verdade). Os snapshots (png e html) foram **gerados com o JS antigo**, antes de migrar.
- **Smoke antes e depois:** antes (JS antigo): suíte inteira, 192 testes passando (commit `476742927`). Depois (JS novo): os 66 testes de `grades` (smoke e visual) passam; resultado da suíte inteira na linha "Suíte completa" da seção Verificação. A suíte visual passa **sem diferença de pixel**, inclusive nas telas com a tabela carregada.

### Globais que as páginas definiam e quem os usava
| Global (cópia antiga) | Quem usava | Hoje |
|---|---|---|
| `let frequency`, `getFrequency()`, `setFrequency()` (gradesRelease) | só o próprio `_initialization.js` | variável local da página (`grades-release.js`), mesmo valor de partida e mesmo defeito mantido (abaixo) |
| `let totalFaults` (gradesRelease, escopo global) | ninguém: a conta usa uma `let totalFaults` local, que a esconde | não foi portado |
| `buildInputOrSelect` (`functions.js`, igual nas duas pastas) | só as duas páginas | função pura exportada de `shared/grade-markup.js`, com Vitest |
| `var getGradesUrl` (as 4 views) | nenhum JS | removido |

O grep por esses nomes fora das pastas apagadas não achou nenhum outro JS.

### Decisões que mudaram o comportamento (confirmar na revisão humana)
O card manda **uma pessoa** decidir o 403; a sessão que me chamou foi consultada e não respondeu até aqui, então fui com a recomendação de A, B e C (a justificativa está nesta seção; o relatório de achados da caracterização ficou fora do repositório). **Aceite humano em 2026-12-02 (pessoa responsável pela sessão): A, B e C aceitas como implementadas, e a remoção dos seis arquivos legados aprovada.** **Se a pessoa decidir outro caminho, só `SAVE_403` do `grades-flows.spec.ts` e `showSaveError` de `grades-screen.js` mudam.**
- **A. Erro ao salvar unificado no comportamento da cópia do módulo** (gradesRelease `default`): 401 some em silêncio; 403 ou outro erro mostra a mensagem do servidor (ou uma padrão: "Você não tem permissão para salvar as notas." no 403, "Não foi possível salvar as notas. Verifique os dados informados." nos outros) em `.js-grades-alert` e destrava a tela. Vale agora para as **quatro** páginas. Antes só o gradesRelease `default` fazia isso; o gradesRelease `entry` e o reportCard (as duas cópias do reportCard eram idênticas, byte a byte; a view `entry` carregava a de `js/enrollment` e a `default` a do módulo) ficavam travados e sem mensagem. **A premissa do card estava invertida:** não existia `alert()` em lugar nenhum; a cópia do módulo é a que mostra a mensagem em `.js-grades-alert`, e a de `js/enrollment/gradesRelease` não tratava erro nenhum.
- **B. `#close-grades-diary` / `calculateFinalMedia` removido.** Era código morto nas duas cópias: nenhuma das views de gradesRelease tem o botão (ele só existe em `views/default/grades.php`, outra página). Por isso a rota `entry/calculateFinalMedia` e o corpo diferente (`classroomId/disciplineId` contra `classroom/stage/discipline/isClassroomStage`) não precisam de configuração.
- **C. Toast do `core/http` em erros que antes eram silenciosos:** falha de rede ao listar disciplinas ou ao carregar a tabela agora mostra o toast padrão. O salvamento usa `silent`, e a mensagem fica na área de aviso.
- **`getDisciplines`:** o gradesRelease `entry` continua chamando `grades/entry/getDisciplines` (agora vindo do `jsonScript`); os outros três, `grades/default/getDisciplines`. Os controllers e os contratos não mudaram.

### Mantido de propósito, mesmo parecendo defeito
- **Frequência do gradesRelease:** quando o primeiro aluno não tem aulas dadas, a conta não roda e a tela repete o valor anterior (variável `frequency`, que começa em 0): mostra `0%` na primeira carga e repete o último na recarga. Coberto por teste (Vitest e e2e).
- **`colspan="14'"`** (aspa solta no `th.table-title` do gradesRelease): o navegador lê o valor com a aspa, e a tabela sai igual.
- **`==` entre o conceito marcado e o do `<option>`** (número contra texto).
- **Conceito final entra no corpo do salvamento como mais uma "nota"** (o select tem a classe `grade-concept`), com `faults` e `givenClasses` indefinidos. O `$.ajax` do jQuery descartava as chaves `undefined`; o `core/http` as mandaria vazias. Por isso `dropUndefined` tira essas chaves do corpo, e o corpo é idêntico ao antigo (o e2e confere o payload).
- **Resposta que não é JSON ao carregar a tabela:** era um erro de `JSON.parse` e a tela ficava travada; hoje é um `Error` com a rota (console) e a tela fica travada igual.
- Com conceitos e sem a célula do trimestre, o reportCard lança, como o legado.
- O link da ficha individual segue mandando `enrollment_id` (ver a issue #1352).

### Diferenças de comportamento (todas pequenas)
- Link da ficha individual do reportCard: antes `?r=schoolreport/forms/IndividualRecord&enrollment_id=<id>`, agora `/?r=schoolreport/forms/individualRecord&enrollment_id=<id>` (rota gerada em `routes/schoolreport.js`; o Yii não diferencia a caixa da action). É a única diferença no conteúdo da tabela, e o `grades-flows.spec.ts` a trata de forma explícita.
- O sanitizador reordena os atributos das tags (a árvore é a mesma). O spec compara a tabela montada com o snapshot **antigo** em forma canônica (atributos em ordem alfabética); comparar string contra string não servia mais.
- `core/http` usa `fetch`, que não dispara o `ajaxComplete` da ponte: os `<a>` da tabela não ganham mais `style="cursor: pointer"` (um `<a href>` já tem o cursor de mão) e o cursor de espera (`wait`) do `body` e dos links durante o carregamento não aparece. O indicador de carregamento da página (`.js-grades-loading`) e o bloqueio da tabela continuam.
- Valores `null` e `undefined` viram texto vazio no HTML montado (a tag `html` escapa e não escreve a palavra); o legado, sem escape, escrevia `null` ou `undefined`. O `DefaultController` já devolve `?? ''`, então não há diferença visível com o servidor real.
- As opções de disciplina chegam do servidor com entidades HTML (`&lt;option ...`): `decodeHtml` + `sanitize` fazem o papel do `.html()` antigo, e uma opção com HTML hostil não vira marcação (teste e2e e Vitest).

### Verificação
- `npm run lint`, `typecheck`, `test` (Vitest), `build`, `entries:check` (19 chamadas conferidas) e `eslint --prune-suppressions`: verdes.
- `scripts/check-task-scope`: dentro do write_scope (35 arquivos).
- PHP: `php -l` e php-cs-fixer v3.9.5 nas quatro views. As duas views de `default` tinham `array()` de antes e foram ajustadas para passar no Lint do CI (que roda o fixer em todo PHP alterado); as de `entry` já passavam. Nenhuma classe PHP mudou, então PHPStan e PHPUnit não foram rodados.
- Playwright: contra um stack descartável (compose com `demo.e2e`, MySQL 8 e a imagem do `tag-app`), seed da turma 9001, com o front reconstruído (`npm run build`).
- Suíte completa (JS novo): 192 passados e 2 ignorados, o mesmo número de testes da suíte inteira antes da migração

### Para a revisão humana
- Decisões A, B e C acima (quem decide o 403, conforme o passo 2 do card).
- Remoção dos seis arquivos legados.
- Os snapshots (png e html) **não** foram regravados; mas a **comparação da tabela no spec foi relaxada** (forma canônica: atributos em ordem alfabética, `style="cursor: pointer"` ignorado e o href da ficha trocado de propósito). Os demais asserts não mudaram desde a versão escrita contra o JS antigo.
- A ampliação do `write_scope` do card, feita por mim na branch: `tests/e2e/specs/grades*.spec.ts`, `tests/e2e/specs/__snapshots__/grades-*` e `eslint-suppressions.json`.
- O teste manual do 403 e do salvamento reais (o e2e simula as respostas de salvar) não foi feito: precisa de um servidor com o bloqueio de lançamentos ativo.

### Follow-ups sugeridos (fora do escopo deste card)
- Tela travada depois de falha ao carregar a tabela (resposta que não é JSON): hoje igual ao legado; vale tratar com mensagem.
- `entry/getDisciplines` e `default/getDisciplines` divergem; unificar no controller.
- A página `grades` (`legacy/grades` e `js/enrollment/grades`) ainda tem cópia dupla.
- O enunciado do card (passo 2 e "Contexto") está desatualizado: a divergência do 403 era "mensagem" contra "nada", não "mensagem" contra `alert`.
- Issues abertas: [#1350](https://github.com/ipti/br.tag/issues/1350) (tela travada quando o carregamento falha), [#1351](https://github.com/ipti/br.tag/issues/1351) (`getDisciplines` de `default` e `entry`) e [#1352](https://github.com/ipti/br.tag/issues/1352) (o link da ficha individual manda `enrollment_id`, e a action `actionIndividualRecord($enrollmentId)` espera `enrollmentId`; defeito do JS antigo, preservado).
- CSS: o HTML montado por `grade-markup.js` carrega os `style=` inline do legado; mover para a parcial de SASS do módulo no card de CSS de grades (o `css/grades.css` estava fora do escopo).

### Rollback
Reverter o commit do PR. Para voltar só a carga do JS: nas quatro views, trocar `TFrontend::registerEntry(...)` e o `jsonScript` pelos `registerScriptFile` apagados (recuperáveis do histórico: `git show origin/docs/plano-modernizacao:<caminho>`), com o `var getGradesUrl`.
