---
id: R1-FRONT-01
title: "Playwright: suíte de ~25 páginas com screenshots e smoke de erros de console"
release: R1
module: plataforma
type: testes
skill: .agents/playbooks/e2e-testing.md
agents: [tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: []
size: M
risk: baixo
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 7 (F0, bloco Playwright) e seção 8.5"
write_scope:
  - tests/e2e/**
  - scripts/e2e-seed.sh
  - .github/workflows/e2e.yml
read_only:
  - tests/acceptance/**
  - tests/robots/**
  - tests/providers/CustomProvider.php
  - instance.php
  - docker-compose.yml
  - themes/default/views/layouts/**
  - .agents/rules/e2e-testing.md
forbidden:
  - app/**
  - themes/**
  - composer.json
  - package.json
  - docker-compose.yml
  - Dockerfile
acceptance:
  - "cd tests/e2e && npx playwright test --list   (lista ~25 páginas nos projetos smoke e visual)"
  - "npx playwright test (em tests/e2e), contra a stack local, com URL, credenciais e aprovação pedidas ao usuário: smoke e visual passam e os snapshots-base ficam commitados"
  - "docker run --rm -v \"$PWD:/repo\" -w /repo rhysd/actionlint:latest   (e2e.yml sem erro)"
---

# R1-FRONT-01: Playwright: suíte de ~25 páginas com screenshots e smoke de erros de console

## Contexto
É a **rede de segurança visual** das limpezas de front (R1-FRONT-03 a 05) e, mais adiante, do bloqueio de acesso e do CSRF (R2/R3). O plano (F0) pede Playwright rodando contra o docker-compose, com tenant demo semeado de um dump fixo, `toHaveScreenshot` mascarando datas e contadores e smoke que falha em qualquer `pageerror` ou `console.error`. Os 14 Cests do Codeception continuam até serem portados; a meta é um único framework de E2E.

Fatos:
- Hoje não há Playwright nem Node no projeto. O `package.json` da raiz só tem `selenium-standalone ^9.5.0`; a F1 vai usá-lo para o Vite. **Decisão deste card:** o Playwright vive isolado em `tests/e2e/` com `package.json` e lockfile próprios (e o `package.json` da raiz fica intocado). Registre a decisão no Handoff.
- `tests/acceptance.suite.yml` usa Chrome 1280x960 em `http://localhost/`; reaproveite o tamanho de janela. O `InstructorHistoryCest` lê `TAG_TEST_USER` e `TAG_TEST_PASSWORD`: use os mesmos nomes de variável.
- `instance.php` mapeia `localhost` para o tenant `demo.tag.ong.br` (banco do compose). O fuso é `America/Sao_Paulo` (`config.php`). A home e vários formulários usam o ano corrente (`SiteController` ≈L117), então o seed precisa fixar o ano letivo.
- O `layouts/fullmenu.php` carrega o Google Tag (`googletagmanager.com`) e o Sentry (`websupport/yii-sentry` injeta o Raven de `cdn.ravenjs.com`): bloqueie esses domínios nos testes para o smoke ser determinístico e offline.
- O `themes/default/js/common.js` (≈L222) chama `Raven.captureMessage` sem checar a existência de `Raven`; com o CDN bloqueado, um erro AJAX gera `ReferenceError`. Isso é um bug conhecido, tratado no R1-FRONT-05; o smoke deve **registrar** o caso, e o allowlist de ruído precisa ser explícito.
- Rotas reais (conferidas por `function action...` nos controllers): `site/login`, `site/index`, `student/student/index|create|update`, `instructor/default/index|create`, `school/school/index|update`, `classroom/default/index|create`, `grades/default/grades` e `grades/entry/grades`, `classdiary/default/index`, `classdiary/classes/frequency`, `courseplan/courseplan/index|create`, `macete/lessonsplan/index`, `foods/foodmenu/index`, `inventory/item/index`, `timesheet/timesheet/index`, `calendar/default/index`, `notifications/notifications/index`, `systemadmin/default/index`, `resultsmanagement/default/index`, `schoolreport/default/select`, `schoolreport/reports/index`, `enrollmentonline/default/index`. Os relatórios `reports` (layout `reports.php`, por exemplo as actions de `schoolreport/forms`) e `reportsclean` (`foods/reports`, `aeerecord/reports`) precisam de parâmetros: **confirmar** as URLs e os ids de dados no seed.
- Regra do repositório (`.agents/rules/e2e-testing.md`): rodar localmente exige pedir antes URL base, credenciais, dados necessários e aprovação do plano de testes.

## Objetivo
Uma suíte Playwright com cerca de 25 páginas, em dois projetos (`smoke`: sem erro de JS; `visual`: screenshots comparados), um seed reproduzível e uma stack descartável no CI.

## Passos
1. Crie `tests/e2e/` com `package.json`, `playwright.config.ts` e lockfile. Fixe a versão do Playwright. Config: viewport 1280x960, `locale: pt-BR`, `timezoneId: America/Sao_Paulo`, `animations: disabled`, `baseURL` de `TAG_BASE_URL`, e dois projetos (`smoke`, `visual`). Snapshots gerados e comparados na imagem oficial `mcr.microsoft.com/playwright` (Linux), para não variar por máquina.
2. **Login por `storageState`:** um `global-setup` autentica com `TAG_TEST_USER`/`TAG_TEST_PASSWORD` e escolhe escola e ano fixos; sem as variáveis, a suíte falha com mensagem clara.
3. **Seed:** `scripts/e2e-seed.sh` carrega um dump **fixo e anonimizado** (`tests/e2e/seed/`) no tenant `demo.tag.ong.br`. **Confirmar com o time** a origem e quem anonimiza o dump: nunca versionar dado real de aluno, professor ou responsável (use o Faker pt_BR e o `CustomProvider` se for preciso gerar massa).
4. **As ~25 páginas:** login; home; lista e formulário de aluno; lista e formulário de professor; formulário de escola; lista e formulário de turma; notas; frequência; diário de classe; plano de curso; MACETE; cardápio; almoxarifado; quadro de horários; calendário; um relatório `reports`; um relatório `reportsclean`; notificações; systemadmin; e as ilhas `resultsmanagement`, `schoolreport` e `enrollmentonline`. Uma página por teste, em arquivo por módulo.
5. **Smoke:** cada página registra `pageerror` e `console.error` e falha se houver; bloqueie `googletagmanager.com` e `cdn.ravenjs.com` e documente o allowlist (ruído conhecido) em um único arquivo.
6. **Visual:** `toHaveScreenshot` por página, com `mask` nos elementos de data, hora e contadores (gráficos da home, "Bem vindo", logs) e `maxDiffPixelRatio` baixo e explícito. Commite os snapshots-base (`--update-snapshots` uma vez, revisados por uma pessoa).
7. **CI:** `.github/workflows/e2e.yml` sobe uma stack descartável (`docker compose up -d tag mysql`, seed, Playwright na imagem oficial) e publica relatório e traces como artefato; roda em `pull_request` que toque em `themes/**`, `css/**`, `js/**`, `sass/**` ou `app/modules/**/views/**`. O R1-CI-01 pode incorporá-lo depois.
8. Rode localmente, **pedindo antes URL, credenciais e aprovação**, e registre passou/falhou por página.

## Fora de escopo
- Portar ou apagar os Cests do Codeception (R1-TEST-02 só os estabiliza).
- Corrigir qualquer erro de JS ou de CSS que o smoke achar: só registrar (R1-FRONT-05 e os cards de módulo).
- Vitest e testes de unidade de JS (F1).
- Alterar `docker-compose.yml`, `Dockerfile` ou arquivos de `app/` e `themes/`.

## Critérios de aceite
- [ ] A suíte cobre ≥ 25 páginas, nos projetos `smoke` e `visual`, com login por `storageState`.
- [ ] O smoke falha em `pageerror` e `console.error`, com allowlist explícito e documentado.
- [ ] Os screenshots mascaram datas e contadores, os snapshots-base estão versionados e geram diferença zero em duas execuções seguidas.
- [ ] O seed é reproduzível e anonimizado; nenhuma credencial está no repositório.
- [ ] O workflow `e2e.yml` roda numa stack descartável.
- [ ] **O sistema não muda:** nenhum arquivo de `app/` ou `themes/` foi alterado.

## Como verificar
```bash
cd tests/e2e && npm ci && npx playwright test --list
# execução local: peça URL base, credenciais e aprovação do plano antes (regra e2e-testing)
TAG_BASE_URL=http://localhost TAG_TEST_USER=<usuário> TAG_TEST_PASSWORD=<senha> npx playwright test
# estabilidade: rodar duas vezes seguidas, sem --update-snapshots; esperado: zero diferenças
docker run --rm -v "$PWD:/repo" -w /repo rhysd/actionlint:latest
```
Entregue no Handoff: tabela página → rota → resultado (smoke e visual) e a lista do allowlist de ruído.

## Handoff
- **Feito:**
  - Suíte Playwright em `tests/e2e/` (`@playwright/test` 1.65.1 fixado, lockfile próprio) com os projetos `smoke` e `visual`, viewport 1280x960, `pt-BR`, fuso `America/Sao_Paulo`, animações desligadas e login por `storageState` (`global-setup.ts`, ano letivo fixo em 2026). Sem `TAG_TEST_USER`/`TAG_TEST_PASSWORD` a suíte falha com mensagem clara.
  - 25 páginas, um spec por módulo (`specs/*.spec.ts`), cada uma vira um teste em cada projeto (`npx playwright test --list` lista 25 + 25).
  - Smoke: falha em HTTP ≥ 400, `pageerror` e `console.error`; todo host que não é o da aplicação (Google Tag, Sentry/Raven, Hotjar, fontes) é bloqueado.
  - Visual: `toHaveScreenshot` da página inteira, com `mask` em `canvas`, gráficos, `.dataTables_info`, `time` e `[data-e2e-mask]`, `maxDiffPixelRatio` 0.002. 23 snapshots-base versionados em `tests/e2e/specs/__snapshots__/`, gerados na imagem oficial `mcr.microsoft.com/playwright:v1.65.1-noble`.
  - Seed reproduzível e sem dado real: `scripts/e2e-seed.sh` + `tests/e2e/seed/` (`schema.sql`, `reference.sql.gz`, `fixtures.sql` gerado por `generate-fixtures.mjs`, `ids.json`).
  - `.github/workflows/e2e.yml` (stack `tag` + `mysql` do compose, seed com senha gerada na execução, Playwright na imagem oficial, relatório e traces como artefato) e `tests/e2e/README.md`.
- **Decisões:**
  - **Playwright isolado em `tests/e2e/`** com `package.json` e lockfile próprios; o `package.json` da raiz ficou intocado, como o card manda.
  - **Seed gerada por script, não um dump** (aprovado pelo usuário): nenhum dado real de aluno, professor ou responsável entra no repositório. O banco local de desenvolvimento tem dado real (milhares de alunos e usuários) e não foi usado como fonte de dados. Só vieram dele o schema (DDL) e dados públicos de referência.
  - **O schema vem de um banco com a migration 3.15.26 aplicada**, não do banco local, que está atrasado (faltam `school_identification.territory_context` e as tabelas `macete_lesson_plan_template*`). A 3.15.26 é idempotente e rodou limpa pelo `SqlMigrationCommand`.
  - A migration cria a flag `TASK_MACETE` desativada; o gerador de fixtures a liga (`UPDATE feature_flags`), senão a página do MACETE responde 403.
  - **Usuário do E2E:** `teste_superuser` (cobre `systemadmin`). A senha nunca fica no repositório: vem de `TAG_TEST_PASSWORD` (no CI, `openssl rand` na execução).
  - `e2e-seed.sh` se recusa a apagar um banco que já tenha tabelas, a menos que receba `--recreate`, para não destruir um banco de desenvolvimento por engano.
  - `knownIssue` por página: o smoke vira "falha esperada" (`test.fail`, que avisa quando a página for corrigida) e o visual é pulado, para não gravar uma página quebrada como snapshot-base. Usado em `resultsmanagement-index` (HTTP 500) e em `classdiary-index` (`pageerror` e corpo em branco). Os dois estão registrados nos cards de correção (ver Pendências).
  - **Revisão do Guardião (APROVADO COM RESSALVAS):** o `classdiary-index` tinha entrado como ruído no allowlist e o snapshot-base era uma página em branco; passou a `knownIssue`, o snapshot foi apagado e a entrada saiu do allowlist. O `e2e-seed.sh` ganhou o aviso de que `--recreate` apaga o banco `demo.tag.ong.br` (que, num ambiente de desenvolvimento, é o banco local).
  - `root`/`root` no `e2e-seed.sh` e no `e2e.yml` repetem o `MYSQL_ROOT_PASSWORD: root` do `docker-compose.yml` (senha descartável da stack local e do CI); não é segredo novo.
- **Gates** (stack descartável: mysql 8.0 novo + app com nginx e php-fpm da imagem do projeto + Playwright na imagem oficial):

  | Comando | Resultado |
  |---|---|
  | `npx playwright test --list` | 25 testes em `smoke` e 25 em `visual` |
  | `npx tsc --noEmit` | sem erro |
  | `scripts/e2e-seed.sh --recreate` (a partir só dos arquivos versionados) | ok em ≈ 24 s; 9 usuários `teste_*` criados |
  | `playwright test --project=smoke` | 25 passaram (dois deles são falhas esperadas: `resultsmanagement-index` e `classdiary-index`) |
  | `playwright test --project=visual --update-snapshots` | 24 gravados, 1 pulado (antes do `classdiary-index` virar `knownIssue`; o snapshot dele foi apagado) |
  | `playwright test --project=visual` duas vezes seguidas, sem `--update-snapshots` (depois da correção) | 23 passaram nas duas, 2 pulados, diferença zero |
  | `actionlint` em `e2e.yml` | sem erro |
  | **Não verificado:** o `e2e.yml` rodando no GitHub Actions | só validado por `actionlint`; a stack do CI usa o `docker compose` (`tag` + `mysql`), e a local usei os mesmos containers com nomes próprios |
  | Revisão humana dos 23 snapshots (passo 6) | aprovada pelo usuário em 2026-11-30 ("por mim pode dar merge"); o Guardião conferiu 7 por amostra |

- **Página → rota → resultado (smoke / visual):**

  | Página | Rota | Smoke | Visual |
  |---|---|---|---|
  | login | `site/login` (sem sessão) | ok | ok |
  | home | `site/index` | ok | ok |
  | student-list / student-form | `student/student/index` / `create` | ok / ok | ok / ok |
  | instructor-list / instructor-form | `instructor/default/index` / `create` | ok / ok | ok / ok |
  | school-form | `school/school/update&id=29999901` | ok | ok |
  | classroom-list / classroom-form | `classroom/default/index` / `create` | ok / ok | ok / ok |
  | grades-entry | `grades/entry/grades` | ok | ok |
  | classdiary-frequency | `classdiary/classes/frequency` | ok | ok |
  | classdiary-index | `classdiary/default/index` | **defeito conhecido**: `pageerror` de `.reduce` e corpo em branco (falha esperada) | pulado |
  | courseplan-list | `courseplan/courseplan/index` | ok | ok |
  | macete-lessonsplan | `macete/lessonsplan/index` | ok | ok |
  | foods-menu | `foods/foodmenu/index` | ok | ok |
  | inventory-item | `inventory/item/index` | ok | ok |
  | timesheet-index | `timesheet/timesheet/index` | ok | ok |
  | calendar-index | `calendar/default/index` | ok | ok |
  | report-reports-layout | `schoolreport/reports/TotalNumberOfStudentsEnrolled` | ok | ok |
  | report-reportsclean-layout | `foods/reports/ShoppingListReport` | ok | ok |
  | notifications-index | `notifications/notifications/index` | ok | ok |
  | systemadmin-index | `systemadmin/default/index` | ok | ok |
  | resultsmanagement-index | `resultsmanagement/default/index` | **defeito conhecido**: HTTP 500 (falha esperada) | pulado |
  | schoolreport-index | `schoolreport/reports/index` | ok | ok |
  | enrollmentonline-index | `enrollmentonline/default/index` | ok | ok |

- **Allowlist de ruído** (`tests/e2e/support/noise-allowlist.ts`, único lugar onde um erro pode ser ignorado):

  | Entrada | Vale para | Motivo | Removida por |
  |---|---|---|---|
  | `raven-undefined` (`Raven is not defined`) | todas | `common.js` (≈L222) chama `Raven.captureMessage` sem checar; com o CDN do Sentry bloqueado, um erro AJAX vira `ReferenceError`. Entrada **preventiva** (prevista pelo card): não foi disparada nesta suíte | R1-FRONT-05 |

- **Pendências e cards sugeridos:**
    - **Rodar o `e2e.yml` no GitHub** e ajustar o que o ambiente do runner mostrar. O R1-CI-01 pode incorporá-lo ao `ci.yml`.
  - **Defeito do `resultsmanagement/default/index`:** HTTP 500 com a resposta cortada antes do `sideInfoWidget`; a causa não foi investigada (o erro do PHP não chegou aos logs). Issue sugerida, a tratar em `R7-RESULTSMANAGEMENT`.
  - **Defeito do `classdiary/default/index`:** `Cannot read properties of undefined (reading 'reduce')` e corpo em branco; a tratar em `R4-CLASSDIARY`.
  - Os dois defeitos acima foram registrados, como achados de QA, nos cards de correção `R1-QA-01` (o 500 do `resultsmanagement`), `R7-RESULTSMANAGEMENT` e `R4-CLASSDIARY`; ao corrigir, tire o `knownIssue` da página em `tests/e2e/specs/` e grave o snapshot-base.
  - Os snapshots de calendário, quadro de horários e diário são rasos porque a seed tem pouco dado, e os contadores da `home` (5, 1, 2, 0) não são mascarados (dependem da seed). Aprofundar a seed é trabalho de card de módulo.
  - **O banco local de desenvolvimento está atrás das migrations** (sem a 3.15.26). Aplicar com `composer run migrate app/migrations/3.15.26/3.15.26.sql`, depois de um dry-run.
  - **Manutenção do seed:** quando entrarem novas migrations, regenerar `schema.sql` e `reference.sql.gz` a partir de um banco migrado (passos no `tests/e2e/README.md`).
  - O snapshot de `home` inclui contadores que dependem da seed (5 matrículas, 1 turma, 2 professores): se o `generate-fixtures.mjs` mudar, regrave os snapshots (por decisão humana).
- **Riscos:**
  - Os snapshots dependem da imagem do Playwright (versão fixada em dois lugares: `package.json` e `e2e.yml`); trocar a versão exige regravar os snapshots.
  - `reference.sql.gz` e `schema.sql` somam ≈ 0,9 MB no repositório.
  - O smoke ainda depende dos defeitos conhecidos acima: quando forem corrigidos, o `test.fail` os denuncia e a marca `knownIssue` deve sair.
  - Rollback: reverter o commit; nada em `app/`, `themes/`, `composer.json`, `package.json` da raiz nem `docker-compose.yml` foi alterado.
