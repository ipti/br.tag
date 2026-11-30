---
id: R1-AGT-01
title: "Criar as skills tag-task-runner e tag-secure-controller e o script sync-agent-skills"
release: R1
module: plataforma
type: docs
skill: tag-task-runner
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: []
size: P
risk: baixo
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 8.2 (skills, formato e onde moram) e seção 8.3 (card de tarefa)"
write_scope:
  - .agents/skills/**
  - .claude/skills/**
  - scripts/sync-agent-skills
  - composer.json
  - .github/workflows/agents.yml
read_only:
  - docs/arquitetura/plano-modernizacao.md
  - .agents/tasks/README.md
  - .agents/tasks/_TEMPLATE.md
  - .agents/tasks/R0-seguranca/R0-SYSADMIN-01.md
  - .agents/agents/**
  - .agents/rules/**
  - app/components/utils/TagUtils.php
forbidden:
  - app/**
  - themes/**
  - .agents/playbooks/**
  - .agents/workflows/**
  - CLAUDE.md
  - AGENTS.md
acceptance:
  - "php scripts/sync-agent-skills"
  - "php scripts/sync-agent-skills --check   (sai com 0)"
  - "Alterar uma cópia em .claude/skills e rodar --check: sai com 1 e lista o arquivo divergente"
  - "composer agents:sync"
  - "docker run --rm -v \"$PWD:/repo\" -w /repo rhysd/actionlint:latest   (agents.yml sem erro)"
---

# R1-AGT-01: Criar as skills tag-task-runner e tag-secure-controller e o script sync-agent-skills

## Contexto
**Card do coordenador:** edita `composer.json` e cria um workflow em `.github/workflows/` (arquivos com dono).

O que existe hoje:
- `.agents/` tem `agents/`, `checklists/`, `playbooks/`, `rules/`, `tasks/` e `workflows/`. **Não existe** `.agents/skills/`; o `.agents/README.md` (≈L13) já anuncia a pasta "from card R1-AGT-01". O `.claude/` só tem `agents/`, `settings.json` e `settings.local.json`.
- O plano (seção 8.2) define o formato: `SKILL.md` com frontmatter `name` e `description`, na fonte única `.agents/skills/<skill>/SKILL.md`. Codex e Antigravity leem essa pasta; o **Claude Code não lê** e precisa de cópias em `.claude/skills/` (cópias, não symlinks, porque symlink no git do Windows é instável). Um job do CI falha se as cópias divergirem. Os caminhos mudam com frequência: conferir na documentação de cada ferramenta.
- O `.gitattributes` força `eol=lf` (`* text=auto eol=lf`), então a comparação de cópias pode ser por conteúdo exato.
- Convenções já escritas: o card de referência é `R0-seguranca/R0-SYSADMIN-01.md`; o modelo é `_TEMPLATE.md`; as regras ficam em `.agents/rules/`; o `AGENTS.md` define a ordem de precedência. Os scripts de apoio do repositório rodam em PHP no container (`routes:generate`, `scripts/generate-routes.php`).
- Controle de acesso no código: os helpers `TagUtils::isAdmin()` e `TagUtils::isSuperuser()` consultam o `authManager` pelo id numérico; `Yii::app()->user->checkAccess()` sempre retorna falso hoje (plano, seção 2, achado 6).

## Objetivo
Duas skills no padrão Agent Skills, um script que as copia para `.claude/skills/` (com modo `--check`) e o job de CI que garante que as cópias não divergem.

## Passos
1. **`.agents/skills/tag-task-runner/SKILL.md`** (`name: tag-task-runner`, `description` dizendo o que faz e quando usar). Conteúdo mínimo, neutro de provedor:
   - **Entrada:** ID do card; ler o card inteiro, o `plan_ref` e as regras.
   - **Antes de começar:** `status: pronto`; todas as `depends_on` com `status: concluido` e já na `main`; para `type: refactor` de regra crítica, golden master existente; senão parar e avisar.
   - **Execução:** criar a branch `task/<ID>` a partir da `main` atualizada (ou worktree); mudar o status para `em-andamento`; respeitar `write_scope`, `forbidden` e a lista de arquivos com dono (README das tasks); todo commit leva o ID na mensagem.
   - **Gates:** rodar cada comando de `acceptance`; quando existir, `scripts/check-task-scope`; dizer explicitamente o que não pôde ser rodado.
   - **Fechamento:** PR no modelo (ID, título, link do card, tabela de gates, riscos, flag de revisão humana), Handoff preenchido, `status: em-revisao`.
   - **Proibido:** mudar regra de negócio, editar arquivo com dono fora de card do coordenador, corrigir bug alheio em silêncio (vira issue sugerida no Handoff), rodar teste de navegador sem URL, credenciais e aprovação (`.agents/rules/e2e-testing.md`).
2. **`.agents/skills/tag-secure-controller/SKILL.md`** (`name: tag-secure-controller`). Conteúdo mínimo, só com o que o repositório confirma:
   - **Controle de acesso:** `filters()` com `accessControl` mais `accessRules()` terminando em `deny` para `'*'`; usar `'expression' => 'TagUtils::isAdmin()'` e afins; **nunca** `Yii::app()->user->checkAccess()`; `'users' => ['@']` na mesma regra da expressão. Rotas públicas só quando listadas (a partir de R2: `app/config/public-routes/<módulo>.php`).
   - **SQL:** nada de `$_GET`, `$_POST`, `user->school` ou `user->year` concatenado; usar `bindValue`, `addInCondition`, parâmetros de `CDbCriteria` ou cast inteiro. `school` e `year` vêm de estado de sessão que `SiteController::actionChangeSchool/ChangeYear` grava sem validar: tratar como não confiáveis.
   - **CSRF:** hoje desligado; o formulário novo deve usar `CHtml::beginForm`/`CActiveForm` e o AJAX deve estar pronto para enviar o token (o bloqueio chega em R2/R3).
   - **Verificação:** matriz com `curl` (visitante 302 para o login, perfil sem permissão 403, perfil com permissão 200) como no card R0-SYSADMIN-01; teste da matriz quando houver infraestrutura.
   - **Referência:** o card R0-SYSADMIN-01 e os PRs da B0/B2.
3. **`scripts/sync-agent-skills`** (PHP, com `#!/usr/bin/env php`, sem dependências): copia cada `.agents/skills/<skill>/` (todos os arquivos, com `\r\n` normalizado) para `.claude/skills/<skill>/`; registra o que gerenciou em `.claude/skills/.agents-sync.json` para só remover cópias órfãs de skills que ele mesmo criou (pode haver skills pessoais em `.claude/skills`). `--check` não grava nada, lista ausentes, diferentes e órfãs e sai com 1 se houver divergência. Em ambos os modos valida que cada `SKILL.md` tem `name` igual ao nome da pasta e `description` não vazia.
4. **Composer:** scripts `agents:sync` e `agents:check`, no estilo `routes:generate` (`docker exec tag-app php /app/scripts/sync-agent-skills [--check]`; confirme a permissão de escrita no bind mount).
5. **CI:** `.github/workflows/agents.yml` pequeno (`pull_request` filtrado por `paths`: `.agents/skills/**`, `.claude/skills/**`, `scripts/sync-agent-skills`), com `setup-php` 8.3 e `php scripts/sync-agent-skills --check`. O R1-CI-01 pode incorporá-lo ao `ci.yml` depois; registre isso no Handoff.
6. Rode `composer agents:sync` e commite as cópias de `.claude/skills/`.

## Fora de escopo
- As demais skills do plano (`tag-golden-master`, `tag-extract-service`, `tag-write-tests`, etc.) e a conversão dos playbooks (R1-AGT-04).
- Atualizar `CLAUDE.md` e `AGENTS.md` (R1-AGT-04).
- Os scripts `check-task-scope` e `inventory-actions` (R1-AGT-02 e R1-AGT-03).

## Critérios de aceite
- [x] Existem as duas skills em `.agents/skills/` com `name` e `description` válidos e todo o conteúdo mínimo acima.
- [x] `scripts/sync-agent-skills` copia para `.claude/skills/` e o `--check` sai com 0 depois da cópia e com 1 depois de uma alteração manual.
- [x] `composer agents:sync` e `agents:check` existem.
- [x] O workflow `agents.yml` falha quando as cópias divergem (validado com `actionlint` e execução local do comando exato em divergência; execução remota no GitHub Actions ocorre ao abrir o PR).
- [x] **O sistema não muda:** nenhum arquivo de `app/` ou `themes/` foi alterado.

## Como verificar
```bash
php scripts/sync-agent-skills
php scripts/sync-agent-skills --check; echo "saída: $?"      # esperado: 0
echo "x" >> .claude/skills/tag-task-runner/SKILL.md
php scripts/sync-agent-skills --check; echo "saída: $?"      # esperado: 1, listando SKILL.md
git checkout -- .claude/skills && php scripts/sync-agent-skills --check
composer agents:sync
```

## Handoff
### Feito
- Revisada e mantida `.agents/skills/tag-task-runner/SKILL.md` (com referência explícita à lista de arquivos com dono em `.agents/tasks/README.md`, atendendo a todos os requisitos mínimos do card).
- Criada `.agents/skills/tag-secure-controller/SKILL.md` cobrindo controle de acesso (`filters`/`accessRules`, `TagUtils::isAdmin()`/`isSuperuser()`/`checkAccess()`, proibição de `Yii::app()->user->checkAccess()`, `'users' => ['@']` na mesma regra da `'expression'`, rotas públicas), SQL injection (bind params, `addInCondition`, `FILTER_VALIDATE_INT`, `school`/`year` tratados como não confiáveis, validação de `Role` via `TRole::tryFrom()`), preparação para CSRF e matriz de verificação via `curl`.
- Criado `scripts/sync-agent-skills` (PHP 8.3 puro, `#!/usr/bin/env php`, sem dependências): valida frontmatter YAML (`name` igual à pasta, `description` não vazia, com suporte a blocos multiline `>`/`>-`/`|`/`|-`), normaliza quebras de linha para LF, copia `.agents/skills/<skill>/` para `.claude/skills/<skill>/`, mantém o manifesto determinístico `.claude/skills/.agents-sync.json` e remove apenas órfãos gerenciados (preservando eventuais skills pessoais em `.claude/skills/`). No modo `--check`, não grava nada e sai com código `1` listando ausentes, diferentes, órfãos ou manifesto desatualizado.
- Adicionados os scripts `agents:sync` e `agents:check` em `composer.json` (rodando em `tag-app`, com permissão de escrita confirmada no bind mount).
- Criado `.github/workflows/agents.yml` (`pull_request` filtrado pelos caminhos de skills/script + `workflow_dispatch`, PHP 8.3 com `tools: none`, rodando `php scripts/sync-agent-skills --check`).
- Executado `composer agents:sync` e geradas/atualizadas as cópias em `.claude/skills/` + `.claude/skills/.agents-sync.json`.

### Decisões
- **Manifesto determinístico sem timestamp:** `.claude/skills/.agents-sync.json` grava apenas `source`, `skills` e `files` ordenados alfabeticamente, evitando diffs espúrios em execuções repetidas de `composer agents:sync`.
- **Integração futura no `R1-CI-01`:** `.github/workflows/agents.yml` foi criado como workflow enxuto dedicado (conforme passo 5); o `R1-CI-01` pode incorporá-lo como job do `ci.yml` unificado se desejar.
- **Nota sobre `school` e `year` na skill `tag-secure-controller`:** o `R0-SQL-01` já endureceu `SiteController::actionChangeSchool/ChangeYear`, mas a skill mantém a diretriz de sempre parametrizar `user->school` e `user->year` em SQL (defesa em profundidade).

### Gates
| Comando / Verificação | Resultado |
|---|---|
| `docker exec tag-app php -l /app/scripts/sync-agent-skills` | **PASS** (`No syntax errors detected`) |
| Validação JSON de `composer.json` | **PASS** |
| `docker exec tag-app php /app/scripts/sync-agent-skills` (escrita como `www-data` no bind mount) | **PASS** (`exit 0`, 2 skills / 2 arquivos sincronizados) |
| `docker exec tag-app php /app/scripts/sync-agent-skills --check` | **PASS** (`exit 0`) |
| `composer run agents:sync` e `composer run agents:check` | **PASS** (`exit 0` em ambos) |
| Teste negativo: alterar `.claude/skills/tag-task-runner/SKILL.md` e rodar `--check` | **PASS** (`exit 1`, listou `[diferente] .claude/skills/tag-task-runner/SKILL.md`; restauração voltou para `exit 0`) |
| Testes de borda em `/tmp/sync-test` (CRLF→LF, preservação de skill pessoal, detecção/remoção de órfão gerenciado, erro em `name` divergente) | **PASS** (`EDGE_CASE_TESTS=ALL_PASSED`) |
| `docker run --rm -v "$PWD:/repo" -w /repo rhysd/actionlint:latest .github/workflows/agents.yml` | **PASS** (`exit 0`, sem erros) |
| `git status --short app themes` | **PASS** (vazio; zero alterações em código de produção) |
| Execução do workflow `agents.yml` no GitHub Actions | **Não verificado localmente** (executa ao abrir PR) |
| Revisão cruzada do Guardião (`tag-plan-guardian`) em outro provedor | **PENDENTE** (checagem local de `write_scope`/`forbidden`: APROVADO) |

### Pendências e issues sugeridas
- No `R1-CI-01`, avaliar incorporar o job `check-skills-sync` de `.github/workflows/agents.yml` ao `ci.yml` unificado.
- Atenção no merge paralelo com `R1-BASE-02` e `R1-FRONT-02`: todos adicionam linhas em `composer.json` (seções distintas ou final de `scripts`), podendo exigir resolução trivial de merge.

### Riscos
- **Revisão humana obrigatória** (card do coordenador: edita `composer.json` e cria `.github/workflows/agents.yml`).
- **Rollback:** reverter o commit da branch `task/R1-AGT-01`.
