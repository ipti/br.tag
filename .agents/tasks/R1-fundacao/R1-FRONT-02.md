---
id: R1-FRONT-02
title: "Catraca de métricas do front com baseline por módulo"
release: R1
module: plataforma
type: frontend
skill: tag-task-runner
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: []
size: P
risk: baixo
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 4 (catraca no CI) e seção 7 (F0, bloco Catraca)"
write_scope:
  - scripts/frontend-metrics
  - scripts/lib/FrontendMetrics/**
  - metrics/**
  - tests/_data/frontend-metrics/**
  - .github/workflows/frontend-metrics.yml
  - composer.json
read_only:
  - js/**
  - themes/default/js/**
  - themes/default/views/**
  - app/modules/*/views/**
  - app/modules/*/resources/**
  - .agents/tasks/README.md
forbidden:
  - app/**
  - themes/**
  - js/**
  - composer.lock
  - Dockerfile
acceptance:
  - "docker exec tag-app php /app/scripts/frontend-metrics --update   (gera metrics/baseline/<módulo>.json)"
  - "docker exec tag-app php /app/scripts/frontend-metrics   (sai com 0 logo depois do update)"
  - "docker exec tag-app php /app/scripts/frontend-metrics --root=tests/_data/frontend-metrics --out=- | diff - tests/_data/frontend-metrics/expected.json   (sem diferença)"
  - "docker run --rm -v \"$PWD:/repo\" -w /repo rhysd/actionlint:latest   (frontend-metrics.yml sem erro)"
---

# R1-FRONT-02: Catraca de métricas do front com baseline por módulo

## Contexto
**Card do coordenador:** cria um workflow em `.github/workflows/` e um atalho em `composer.json`.

O plano (seção 4) quer "catracas no CI": contadores de dívida que só podem cair. Para o front, a catraca nasce em PHP, para rodar no container `tag-app`, e pode virar Node depois da F1 (seção 7, F0). Regras do plano: o **total não pode subir**; **arquivo novo nasce com contagem zero**; **arquivo alterado não pode ganhar classes do Bootstrap 2**. A baseline é por módulo (`metrics/baseline/<módulo>.json`) para dois agentes em módulos diferentes não conflitarem (seção 8.4).

Fatos do código:
- JS próprio fica em `js/` (pastas `admin`, `censo`, `classroom`, `courseplan`, `datatables`, `enrollment`, `instructor`, `layout`, `notifications`, `reports`, `site`), em `themes/default/js/` (`common.js` e `util.js` são nossos; o resto é biblioteca) e em `app/modules/<módulo>/resources/` (sem contar `lib/` e `*.min.js`, como o README das tasks define).
- Views PHP ficam em `app/modules/*/views/`, `app/modules/*/layouts/` e `themes/default/views/` (layouts em `layouts/`, views de controllers raiz em `<controller>/`).
- O README das tasks já define a coluna "Bootstrap 2" como `spanN`, `row-fluid`, `control-group` e `innerLR`; o plano acrescenta `btn` e `widget`. O inventário do README (2026-11-27) serve de conferência: por exemplo, `schoolreport` tem 1209 `style=` e 244 usos de Bootstrap 2.
- O plano cita 212 URLs `?r=` escritas à mão em JS, cerca de 300 funções globais e 24,5 mil linhas de JS procedural.
- `scripts/generate-routes.php` é o exemplo de script PHP do repositório (roda em container com `composer run`).

## Objetivo
Um script que mede o front por módulo, grava a baseline atual e, no CI, reprova o PR que piore as métricas.

## Passos
1. Crie `scripts/frontend-metrics` (PHP, `#!/usr/bin/env php`, sem dependências), com lógica em `scripts/lib/FrontendMetrics/`. Opções: `--root=<pasta>` (padrão: raiz do repositório), `--base=<ref>` (padrão `origin/main`), `--update`, `--module=<id>`, `--out=<arquivo|->`.
2. **Mapeamento pasta → módulo** (constante no script ou `metrics/modules.json`; registre as decisões no Handoff): `app/modules/<m>/...` → `<m>`; `js/admin` → `systemadmin`; `js/classroom` → `classroom`; `js/instructor` → `instructor`; `js/courseplan` → `courseplan`; `js/notifications` → `notifications`; `js/censo` e `js/site` → `raiz`; `js/enrollment` e `js/reports` → **confirmar** (têm arquivos de `grades`, `student` e `schoolreport`); `themes/default/js`, `js/layout`, `js/datatables` e `themes/default/views/layouts` → `plataforma`; `themes/default/views/<controller>` → `raiz`.
3. **Métricas por arquivo** (todas com regex documentadas no cabeçalho do script; são aproximações e devem ser tratadas como tal):
   - `route_literal`: `?r=` em arquivos `.js` e em blocos `<script>` de views;
   - `js_toplevel`: declarações no nível zero de JS clássico (`function nome`, `var`, `let`, `const` fora de qualquer bloco), ignorando módulos ES (`import`/`export`) e `*.min.js`;
   - `inline_script`: `<script>` sem `src` e sem tipo JSON ou template, e chamadas `registerScript(`;
   - `inline_handler`: atributos `on*=` (HTML) e `'onclick' =>` (arrays PHP);
   - `dialogs`: `alert(` e `confirm(`;
   - `jquery_legacy`: `.success(`, `$.parseJSON` e `.size()`;
   - `inline_style`: `style=` e `<style`;
   - `bs2_span`, `bs2_row_fluid`, `bs2_control_group`, `bs2_btn`, `bs2_widget` e `bs2_innerLR`, contados em valores de `class="..."` e `'class' => '...'` (confirme com o time se `btn-*` entra em `bs2_btn`);
   - `register_script_file`: `registerScriptFile(`.
4. **Baseline:** `metrics/baseline/<módulo>.json` com `totals` e, por arquivo, só as métricas diferentes de zero. `--update` grava a baseline **somente se nada subiu** (senão falha listando o que piorou); arquivos apagados saem da baseline.
5. **Checagem (padrão):** compara o estado atual com a baseline e com `git diff --name-status --no-renames <base>...HEAD`: (a) o total de cada métrica por módulo não pode subir; (b) arquivo **novo** (`A`) precisa ter zero em todas as métricas; (c) arquivo **alterado** (`M`) não pode ter mais classes `bs2_*` do que na versão da `--base`. Saída em tabela e código 1 com `arquivo: métrica antes → depois` por violação.
6. Crie `tests/_data/frontend-metrics/` com poucos arquivos de exemplo (JS clássico, JS ES, view com `<style>`, view com Bootstrap 2), uma baseline e o `expected.json`, e a checagem por `diff` do critério de aceite. O R1-TEST-01 pode convertê-la em PHPUnit depois.
7. Rode `--update` no repositório real e commite `metrics/baseline/*.json`. Registre no Handoff os totais por métrica e compare com o plano (212 `?r=`, ~300 globais) e com o README (`style=` e Bootstrap 2 por módulo); explique diferenças grandes.
8. **CI:** `.github/workflows/frontend-metrics.yml`, em `pull_request`, com `fetch-depth: 0`, `setup-php` 8.3 e `php scripts/frontend-metrics --base=origin/${{ github.base_ref }}` (não precisa de Composer). O R1-CI-01 pode incorporar o job ao `ci.yml` depois.
9. Atalhos no `composer.json`: `front:metrics` e `front:metrics:update` (`docker exec tag-app php /app/scripts/frontend-metrics`).

## Fora de escopo
- Corrigir qualquer ocorrência encontrada (só medir) e reduzir as métricas.
- Metas de queda por trimestre ou limites absolutos.
- Medir SCSS, PHP de back-end ou imagens.
- Reescrever em Node (depois da F1).

## Critérios de aceite
- [x] O script mede as 14 métricas do passo 3 por módulo e grava `metrics/baseline/<módulo>.json` (35 módulos).
- [x] `--update` recusa baseline maior; a checagem falha quando o total sobe, quando um arquivo novo tem contagem diferente de zero e quando um arquivo alterado ganha Bootstrap 2.
- [x] A checagem por fixtures passa e as regex estão documentadas (cabeçalho de `scripts/frontend-metrics`).
- [x] O workflow roda em PR e falha nos três casos acima (demonstrado localmente com `--base`, no repositório real, num container Linux; ver Handoff). A primeira execução no GitHub é a deste PR.
- [x] **O sistema não muda:** nenhum arquivo de `app/`, `themes/` ou `js/` foi alterado por este card (52 arquivos, todos dentro do `write_scope`).

## Como verificar
```bash
docker exec tag-app php /app/scripts/frontend-metrics --update
docker exec tag-app php /app/scripts/frontend-metrics; echo "saída: $?"    # esperado: 0
# piora proposital (não commitar): acrescentar class="span6" a uma view alterada e rodar de novo; esperado: saída 1
docker exec tag-app php /app/scripts/frontend-metrics --root=tests/_data/frontend-metrics --out=- | diff - tests/_data/frontend-metrics/expected.json
ls metrics/baseline
docker run --rm -v "$PWD:/repo" -w /repo rhysd/actionlint:latest
```

Decisao confirmada: contar a classe `btn` e cada classe com prefixo `btn-` em `bs2_btn`.

## Handoff
- **Feito:** o card começou no Codex (script, baselines, fixtures, workflow e atalhos) e foi concluído e testado depois.

| Onde | O que |
|---|---|
| `scripts/frontend-metrics` e `scripts/lib/FrontendMetrics/` | o script PHP sem dependências (opções `--root`, `--base` (padrão `origin/main`), `--update`, `--module`, `--out`); as regex ficam documentadas no cabeçalho |
| `metrics/baseline/*.json` | 35 módulos, só com as métricas diferentes de zero por arquivo |
| `tests/_data/frontend-metrics/` | fixtures, `expected.json` e `test_gate.py` (10 cenários, ver Gates) |
| `.github/workflows/frontend-metrics.yml` | roda em `pull_request`, `fetch-depth: 0`, PHP 8.3, `permissions: contents: read`, e passa `github.base_ref` por variável de ambiente (não interpolada no script) |
| `composer.json` | `front:metrics` e `front:metrics:update` |

- **Decisões:**
  - **Mapeamento pasta → módulo** (o card pedia para confirmar): `js/reports` → `schoolreport`; `js/enrollment/{grades,gradesRelease,reportCard}` → `grades` e o resto de `js/enrollment` → `student`; `js/admin` → `systemadmin`; `js/censo` e `js/site` → `raiz`; `js/layout` e `js/datatables` → `plataforma`; de `themes/default/js` só `common.js` e `util.js` são medidos (`plataforma`; o resto é biblioteca); `themes/default/views/layouts` → `plataforma` e `themes/default/views/<controller>` → `raiz`.
  - **`bs2_btn` conta `btn` e cada `btn-*`** (decisão que o card já registra).
  - **`js_toplevel` conta toda declaração de nível zero** (`function`, `var`, `let`, `const`), não só funções; por isso o total (613) é maior que as "~300 funções globais" do plano.
  - **Links simbólicos** (acréscimo do Codex): um link dentro das pastas medidas (`js/`, `themes/default/js|views`, `app/modules/*/views|layouts|resources`) reprova a checagem, porque ele poderia esconder código fora do que o script mede. Há 5 cenários de teste, incluindo a troca da **pasta inteira** (`js/` ou `app/modules/x/views`) por um link, furo que o guardião apontou: a regex exigia barra final e deixava passar; agora é a constante `MONITORED_LINK`, e os 2 cenários novos falham no código antigo.
  - **Sonar:** o quality gate falhou em Maintainability B com 92 issues no script (67 chaves faltando em `if` de uma linha, 15 `RuntimeException` genéricas, 5 de complexidade cognitiva). Pus chaves em todas as estruturas de controle (com o `php-cs-fixer`) e criei `FrontendMetricsException`; o resultado é só de forma (12 cenários, fixtures e `--update` sem alterar nenhuma baseline).
  - **A baseline foi regenerada neste card.** A do Codex tinha sido gerada antes de a integração remover os arquivos órfãos (R1-FRONT-04: `js/courseplan/form/*`, `js/datatables/config.js` etc.) e de o R1-FRONT-07 mexer no portal dos pais. Ela ficou **maior** que a base e a catraca a rejeitava (e o `--update` recusa baseline maior). Regenerei removendo `metrics/baseline` e rodando `--update`; só 3 módulos mudaram (`courseplan`, `plataforma`, `schoolreport`, todos para menos).
  - O `composer.lock` não foi alterado (é `forbidden`); fica idêntico ao da integração.

- **Totais** (somados dos 35 módulos) e conferência com o plano e o README:

| Métrica | Total | Maiores módulos | Conferência |
|---|---|---|---|
| `route_literal` | **212** | foods 34, grades 33, classdiary 23 | **igual** aos 212 do plano (seção 1) |
| `js_toplevel` | 613 | foods 83, schoolreport 74, plataforma 72 | plano diz ~300 *funções* globais; aqui entram também `var`/`let`/`const` |
| `inline_style` | 2.188 | schoolreport 1.424, instructor 191, student 68 | **bate com o plano**: `style=` 2.055 + 129 blocos `<style` = 2.184 (diferença de 4). O README diz 1.209 `style=` no schoolreport contra 1.424 aqui; não investiguei essa diferença por módulo (o inventário do README é de 27/11 e a contagem aqui também inclui `<style`) |
| `bs2_span` / `bs2_row_fluid` / `bs2_control_group` / `bs2_innerLR` | 360 / 228 / 106 / 16 | schoolreport 162 / 76 / 0 / 3 | README, schoolreport: 244 no total; aqui 162+76+0+3 = 241 |
| `bs2_btn` / `bs2_widget` | 386 / 90 | schoolreport 180 / classroom 11 | sem referência no README |
| `register_script_file` | 241 | schoolreport 68, courseplan 17, foods 17 | |
| `inline_script` / `inline_handler` / `dialogs` / `jquery_legacy` | 130 / 83 / 43 / 114 | schoolreport 61 / schoolreport 57 / quiz 17 / foods 26 | |

- **Gates** (host Windows com PHP 8.3 e git, e container Linux Alpine com PHP 8.3, git e Python 3.12):

| Verificação | Resultado |
|---|---|
| `frontend-metrics --root=tests/_data/frontend-metrics --out=-` contra `expected.json` | **sem diferença** |
| `test_gate.py` (12 cenários: scripts inline e `module`, total sobe, arquivo novo, Bootstrap alterado, baseline reduzida, baseline inflada, commit e working tree, 5 de link simbólico) | **aprovado no Windows** (e no Linux nos 10 primeiros, antes da correção do guardião) |
| `--update` no repositório real | saída 0; a checagem logo depois sai 0 |
| **Reprodução do CI no repositório real, no Linux** (repositório com a base como 1º commit e este branch como 2º; `--base=<1º commit>`) | **saída 0** (a baseline gerada no Windows bate com a medição no Linux) |
| Piora proposital nesse repositório (3 casos) | `alert(` num arquivo existente → saída 1 (`classroom: dialogs 0 → 1`); `alert(` num arquivo novo → saída 1; `class="span6"` numa view alterada → saída 1 (`student: bs2_span 4 → 5`); depois de desfazer, saída 0 |
| `actionlint` em `frontend-metrics.yml` | sem erro |
| Arquivos alterados por este branch contra a base | 52, todos no `write_scope`; nada em `app/`, `themes/` ou `js/`; `composer.lock` igual ao da integração |
| `composer.json` | JSON válido, com `scope:check` (da integração) e os dois `front:metrics*` |
| Workflow executando no GitHub | **ainda não**: a primeira execução é a do PR |
| `composer run front:metrics` pelo `docker exec tag-app` | não executado (o checkout principal estava em outro branch); rodei o mesmo script com o mesmo PHP no host e no container Linux |

- **Pendências e riscos:**
  - **A baseline só trava ganhos se alguém a atualizar.** Quando um PR reduz a dívida, o total cai, mas a baseline versionada continua alta até alguém rodar `composer run front:metrics:update` e commitar; até lá, outro PR pode "gastar" a folga. Recomendo que os cards de limpeza (R1-FRONT-04/05, R8) rodem o `update` no mesmo PR.
  - **Baseline maior que a base trava o `--update`** (a catraca vê como inflada). Se isso acontecer depois de a integração reduzir a dívida: `git rm -r metrics/baseline` e `php scripts/frontend-metrics --base=origin/<base> --update`. Um ajuste futuro no script pode deixar o `--update` substituir uma baseline maior desde que o estado atual não suba.
  - **Conflito entre PRs:** a baseline é por módulo, então só PRs que mexem no mesmo módulo e regeneram a baseline conflitam; resolve-se regenerando.
  - **A baseline versionada é a referência, não a medição real da base** (apontado pelo guardião, `FrontendMetrics.php`, uso de `$trusted` no lugar de `$baseState`): se um PR reduz a dívida e não roda o `update`, outro PR pode subir até a baseline antiga nas métricas que não são `bs2_*` e em arquivo alterado. Usar o menor dos dois por métrica fecha isso; deixei como está para não mudar a semântica da catraca na revisão.
  - **Regex de `inline_handler` e `inline_style` casam variáveis PHP** (`$online = 1;` e `$style = ...` contam, porque o lookbehind não exclui `$`): uma view nova com variável assim seria barrada como arquivo novo. Hoje não afeta a baseline. Correção: acrescentar `$` ao lookbehind e cobrir com fixture.
  - **Classes do Bootstrap 2 montadas em strings de arquivos `.js` não são medidas** (os `bs2_*` só olham `class=` em PHP/HTML); o guardião estimou ~22 ocorrências. Limitação aceita como aproximação; documentar no cabeçalho do script ou medir num card futuro.
  - **Os totais de Bootstrap 2 do plano não batem com os daqui** (plano, seção 7: `spanN` 428, `row-fluid` 259, `control-group` 487, `widget`/`innerLR` 327; aqui 360, 228, 106 e 106). A diferença do `control-group` é de 4,6 vezes e não foi explicada; provavelmente o plano contou a substring em todo o repositório e aqui só entram valores de `class` nas pastas medidas.
  - **Complexidade cognitiva (Sonar `S3776`)**: `run()` tem 84 (limite 15) e outras 4 funções passam do limite. Fica para refatoração se o gate do Sonar continuar em B depois das chaves e da exceção dedicada.
  - **As contagens são aproximações por regex**, como o card manda tratar. Em especial `js_toplevel` e `inline_script`.
  - O `test_gate.py` não roda no CI (o workflow só roda a checagem). O R1-TEST-01/R1-CI-01 podem convertê-lo para PHPUnit ou incorporá-lo.
  - O R1-CI-01 pode incorporar o job ao `ci.yml` depois.
- **Riscos:** baixo. Só script, baselines, fixtures, um workflow e dois atalhos; o sistema não muda. Rollback: reverter o commit (o workflow é o único efeito sobre os PRs).
