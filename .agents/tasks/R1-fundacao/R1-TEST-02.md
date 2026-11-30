---
id: R1-TEST-02
title: "Aposentar a aceitação legada (Codeception): remover os Cests, robots e builders e registrar a cobertura que falta no Playwright"
release: R1
module: plataforma
type: testes
skill: .agents/playbooks/e2e-testing.md
agents: [tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R1-TEST-01, R1-FRONT-01]
size: P
risk: baixo
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B1, bloco Infraestrutura de testes) e seção 7 (F0, Playwright)"
write_scope:
  - tests/acceptance/*Cest.php
  - tests/acceptance.suite.yml
  - tests/robots/**
  - tests/builders/**
  - package.json
  - package-lock.json
  - rector.php
  - phpstan.src.neon
  - .env.example
  - .agents/tasks/R1-fundacao/R1-TEST-02.md
  - .agents/rules/e2e-testing.md
  - .agents/rules/php-standards.md
  - .agents/skills/tag-e2e-testing/**
  - .agents/skills/tag-code-quality/**
  - .claude/skills/tag-e2e-testing/**
  - .claude/skills/tag-code-quality/**
  - .agents/agents/tag-qa.md
  - docs/arquitetura/plano-modernizacao.md
read_only:
  - tests/e2e/**
  - tests/Support/**
  - tests/providers/**
  - tests/acceptance/R0*
  - composer.json
  - .github/workflows/e2e.yml
forbidden:
  - app/**
  - themes/**
  - docker-compose.yml
  - tests/e2e/specs/**
acceptance:
  - "git ls-files tests/acceptance tests/robots tests/builders | grep -E 'Cest|robots|builders'   (sem resultados)"
  - "git grep -n -i -E 'codecept|AcceptanceTester|tests/robots|tests/builders|acceptance\\.suite|selenium' -- . ':!.agents/tasks' ':!docs/migracao_modulos' ':!docs/arquitetura/status-modernizacao.html' ':!composer.lock' ':!phpstan/baseline'   (só menções históricas de que o Codeception foi removido)"
  - "php scripts/sync-agent-skills --check   (cópias das skills em dia)"
  - "O workflow e2e.yml continua verde (ele só usa tests/e2e/package.json)"
---

# R1-TEST-02: Aposentar a aceitação legada (Codeception)

## Contexto
O R1-TEST-01 já tirou o Codeception e o WebDriver do `composer.json` e deixou os 14 Cests em `tests/acceptance/`, os `tests/robots/` e os `tests/builders/` como referência, a pedido do humano, para este card. O plano (seção 7, F0) diz que a meta é ter um único framework de E2E, e esse framework é o Playwright (`tests/e2e/`, workflow `e2e.yml`).

A versão anterior deste card previa estabilizar os Cests (trocar 200 `sleep()`, tirar credenciais do código, rodar à noite no CI). Ela foi **substituída por decisão humana**: ninguém mais roda os Cests, nada no CI os chama e o `composer run test` já aponta para o PHPUnit. Estabilizá-los seria trabalho jogado fora.

Fatos conferidos antes de remover:
- Nenhum workflow nem script do `composer.json` chama `codecept`.
- `tests/Support/` (R1-TEST-01) não usa `tests/builders/` nem `tests/robots/`. Só `tests/providers/CustomProvider.php` é usado (pelo `FakerFactory`), e ele fica.
- O `package.json` da raiz só declarava `selenium-standalone`, usado apenas pelos Cests. O E2E tem o próprio `tests/e2e/package.json`, e o `e2e.yml` roda `npm ci` nele.
- Em `tests/acceptance/` há também 20 arquivos `R0*` (`.php`, `.py`, `.json`) que **não são Cests**: são os scripts de caracterização e smoke dos cards de segurança R0, citados nesses cards como evidência. Ficam onde estão.

## Objetivo
Sair do repositório todo o resto do Codeception/WebDriver, deixar as regras, skills e agentes falando só de Playwright e PHPUnit, e registrar quais fluxos os Cests cobriam e o Playwright ainda não cobre, para o humano decidir o que portar.

## Passos
1. Mapear cada Cest para os specs de Playwright existentes (tabela no Handoff).
2. Remover `tests/acceptance/*Cest.php`, `tests/acceptance.suite.yml`, `tests/robots/`, `tests/builders/`, `package.json` e `package-lock.json` da raiz.
3. Manter os `tests/acceptance/R0*` e o `tests/providers/`.
4. Atualizar `rector.php`, `phpstan.src.neon`, `.env.example`, as regras `e2e-testing` e `php-standards`, as skills `tag-e2e-testing` e `tag-code-quality` (e as cópias em `.claude/skills/` com `scripts/sync-agent-skills`), o agente `tag-qa` e o plano.
5. Não editar `composer.json`, `e2e.yml` nem os specs de `tests/e2e/`.

## Fora de escopo
- Portar os fluxos funcionais para Playwright (lista no Handoff; vira card quando o humano decidir).
- Mover ou renomear os scripts `tests/acceptance/R0*`.
- Qualquer mudança em `app/`, `themes/` ou nas dependências do Composer.

## Critérios de aceite
- [x] Nenhum Cest, robot ou builder do Codeception no repositório.
- [x] Nenhuma referência ativa a Codeception, `AcceptanceTester`, `acceptance.suite.yml` ou `selenium` fora de cards antigos, documentos históricos e do painel gerado.
- [x] Os scripts `tests/acceptance/R0*` continuam no lugar (20 arquivos).
- [x] `php scripts/sync-agent-skills --check` passa.
- [x] `rector.php` sem erro de sintaxe.
- [x] Cobertura que falta no Playwright registrada por Cest.

## Como verificar
```bash
git ls-files tests/acceptance tests/robots tests/builders | grep -E 'Cest|robots|builders'
git ls-files tests/acceptance | grep -v 'tests/acceptance/R0'
git grep -n -i -E 'codecept|AcceptanceTester|tests/robots|tests/builders|acceptance\.suite|selenium' -- . ':!.agents/tasks' ':!docs/migracao_modulos' ':!docs/arquitetura/status-modernizacao.html' ':!composer.lock' ':!phpstan/baseline'
php scripts/sync-agent-skills --check
php -l rector.php
```

## Handoff
- **Feito:** removidos 14 Cests, 11 robots, 6 builders, `tests/acceptance.suite.yml`, `package.json` e `package-lock.json` da raiz (só tinham `selenium-standalone`). Atualizados `rector.php`, `phpstan.src.neon`, `.env.example`, as regras `e2e-testing` e `php-standards`, as skills `tag-e2e-testing` e `tag-code-quality` (e as cópias em `.claude/skills/`), o agente `tag-qa` e o plano.
- **Decisões:**
  - **Scripts `R0*` mantidos em `tests/acceptance/`:** são evidência dos cards R0 (os cards citam o caminho). Mover seria mexer em referências de cards fechados. Se o nome da pasta incomodar, um card futuro pode movê-los para `tests/security/` junto com a atualização dos cards.
  - **`.env.example`:** `TAG_TEST_USER` e `TAG_TEST_PASSWORD` continuam, porque `e2e.yml`, `scripts/e2e-seed.sh` e os smokes R0 os usam. Só o comentário mudou.
  - **`rector.php`:** `tests/acceptance` continua no skip por causa dos scripts `R0*`; saíram `robots` e `builders`.
- **Cobertura que falta no Playwright.** Os specs atuais (`tests/e2e/specs/`) são smoke e visual: abrem a página, esperam o elemento e comparam a captura. Nenhum deles cria, edita, remove ou submete formulário. Por isso **nenhum fluxo funcional dos Cests tem equivalente**:

| Cest | O que cobria | Playwright hoje |
|---|---|---|
| `LoginCest` (3) | tela de login; usuário inválido; senha inválida | Só a tela de login abre (`auth.spec.ts`). Falta: mensagens de erro |
| `ExitCest` (1) | sair do sistema | Nada |
| `ChangePasswordCest` (1) | trocar a senha | Nada |
| `RegisterUserCest` (1) | cadastrar usuário | Nada (a action foi endurecida no R0-SYSADMIN-01 / R0-ADMIN-01) |
| `StudentsCest` (3) | cadastro rápido de aluno (com e sem pai e mãe) e cadastro completo | Só lista e formulário novo abrem (`student.spec.ts`) |
| `StudentsEditCest` (4) | editar aluno (certidão nova e antiga, com e sem pai e mãe) | Nada |
| `StudentsRemoveCest` (2) | remover aluno (falha e sucesso) | Nada |
| `ClassroomCest` (4) | turma: campos obrigatórios, EAD, presencial, todos os campos | Só lista e formulário novo abrem (`classroom.spec.ts`) |
| `ClassroomRemoveCest` (1) | remover turma | Nada |
| `InstructorCest` (2) | professor sem e com graduação | Só lista e formulário novo abrem (`instructor.spec.ts`) |
| `InstructorHistoryCest` (5) | botão de impressão do histórico, logo no relatório, resumo anual (regência sem quebra por disciplina) | Nada (`reports.spec.ts` é só smoke de relatórios) |
| `ManageStagesCest` (4) | etapas: obrigatórios, adicionar, alterar, excluir | **Nenhum spec de etapas** (sem nem smoke) |
| `MatrixCest` (1) | matriz curricular | **Nenhum spec** (sem nem smoke) |
| `WizardCest` | só `_before`/`_after`, nenhum teste | — |

  O código antigo continua no histórico do git. Para consultar um Cest: `git show 6ee3cad38:tests/acceptance/StudentsCest.php` (6ee3cad38 é o último commit da branch de integração antes deste card).
- **Gates:**

| Verificação | Resultado |
|---|---|
| Cests, robots e builders restantes no `git ls-files` | **0** |
| Arquivos em `tests/acceptance/` que não são `R0*` | **0** (20 scripts R0 preservados) |
| `php scripts/sync-agent-skills --check` | OK, 9 skills sincronizadas |
| `php -l rector.php` | sem erros |
| Referências ativas restantes a Codeception, `AcceptanceTester`, `acceptance.suite`, `selenium` | só as menções de que foi removido (regra, agente `tag-qa`, plano) e o `nginx/default.conf`, que cita o nome `package.json` num bloqueio |
| `e2e.yml` | não depende do `package.json` da raiz (usa `tests/e2e`); **não executado aqui** |
| `composer run analyse`, `composer run test` | **não executados** (o card só remove arquivos de teste e muda texto e comentários) |

- **Pendências:**
  - **Decisão humana:** quais fluxos da tabela viram specs de Playwright. Recomendo começar por login (erros), cadastro e edição de aluno, e turma, que são os de maior risco. Cada módulo ganha seus specs funcionais quando for migrado (R4 em diante), com o seed de `tests/e2e/seed`.
  - O `R1-FRONT-01` cita "Portar ou apagar os Cests (R1-TEST-02 só os estabiliza)": está desatualizado, a decisão foi apagar.
  - `docs/migracao_modulos/PROGRESSO.md` menciona `ClassroomCest`, `RegisterUserCest` etc. como histórico; não alterei.
- **Riscos:** baixo. Só saem arquivos de teste que nada executava e dependências que só eles usavam. Rollback: reverter o commit.
