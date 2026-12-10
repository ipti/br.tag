---
name: tag-task-runner
description: >-
  Executa ou pré-audita cards de .agents/tasks/ no loop QA -> Refatorador -> QA -> Guardião
  (máximo de 3 tentativas), respeitando dependências, write_scope, gates e revisão humana.
  Use quando o usuário pedir para rodar, executar ou auditar um ou mais cards do Plano de Modernização.
---

# TAG Task Runner (`tag-task-runner`)

Skill neutra de provedor (Antigravity, Claude Code e Codex) para conduzir cards de `.agents/tasks/` em loop controlado até ficarem prontos para revisão humana e merge.

## Fontes de verdade (nesta ordem)
1. `AGENTS.md`
2. `.agents/rules/*.md`
3. `docs/arquitetura/plano-modernizacao.md`
4. O card em `.agents/tasks/<lançamento>/<ID>.md`
5. As skills em `.agents/skills/` (ou `.agents/playbooks/` enquanto a skill do card não existir) e os ADRs em `docs/adrs/`

## Entradas esperadas
- **Alvo:** um ou mais IDs de card (ex.: `R0-SQL-01`, `R0-SQL-03`) ou um lançamento (ex.: `R0`, limitando a 1–3 cards por rodada).
- **Modo:**
  - **Execução** *(padrão)*: implementa o card em branch própria e executa o loop completo.
  - **Pré-auditoria (`dry-run`)**: somente leitura; valida prontidão do card sem editar arquivos.
- **Teto do loop:** `3` tentativas por card (salvo se o usuário pedir outro limite).

## Como delegar os papéis em cada provedor

| Papel | Antigravity | Claude Code | Codex |
| :--- | :--- | :--- | :--- |
| **QA** (só testes e gates) | `tag-qa` | `tag-qa` | `tag_qa` |
| **Refatorador** (implementa no `write_scope`) | `tag-refactorer` | `tag-refactorer` | `tag_refactorer` |
| **Guardião** (só lê e valida conformidade) | `tag-plan-guardian` | `tag-plan-guardian` | `tag_plan_guardian` |
| **Ambiente E2E** (stack descartável, seed e execução do Playwright) | `tag-e2e-env` | `tag-e2e-env` | `tag_e2e_env` |
| **Auditor de segurança** (tenta quebrar; só em card SEC) | `tag-security-auditor` | `tag-security-auditor` | `tag_security_auditor` |

**Quem implementa depende do `type` do card:** `type: testes` (seed, fixtures, specs, snapshots) é implementado pelo **QA**, que já pode escrever em `tests/**`; os demais tipos, pelo **Refatorador**. O **Guardião** roda sempre antes do `concluido`, e o **Auditor** também em todo card de segurança (R0, R2, R3 e os SEC do R4).

**O orquestrador nunca aceita o relatório de um subagente sem conferir.** Releia o diff (`git diff --stat` e as partes que importam) e rode você mesmo, ou peça de novo, o que o relatório diz não ter verificado. O relatório é a palavra do subagente, não evidência.

> Se a sessão atual não puder invocar subagentes, execute as mesmas etapas em sequência assumindo explicitamente o checklist de cada papel em `.agents/agents/`. Quando possível, faça a revisão final do Guardião em outro provedor (revisão cruzada).

---

## Passo 1 — Leitura e pré-condições (obrigatório antes de tocar em código)
Para cada card solicitado:
1. Leia o card inteiro em `.agents/tasks/`, as seções indicadas em `plan_ref` e as regras aplicáveis em `.agents/rules/`.
2. Verifique:
   - `status` é `pronto`;
   - todas as `depends_on` estão com `status: concluido` e já integradas na `docs/plano-modernizacao` (branch de base até o fim da migração);
   - se houver vários cards na mesma rodada, os `write_scope` não se cruzam (se cruzarem, execute em sequência, nunca em paralelo);
   - nenhum **PR aberto** toca os mesmos arquivos do `write_scope` (`gh pr list --state open --json number,headRefName,files`). O seed do E2E (`tests/e2e/seed/`) é compartilhado por vários épicos: serialize os PRs que o alteram;
   - se for `type: refactor` em regra crítica (notas, frequência, aprovação, matrícula, exportações), existe golden master ou teste de caracterização antes de alterar produção.
3. Se qualquer pré-condição falhar, **pare** aquele card e informe o motivo ao usuário.

### Se o modo for Pré-auditoria (`dry-run`)
1. Delegue em paralelo (somente leitura) ao **QA** e ao **Guardião** para conferir se arquivos/linhas do card batem com o código atual, se o `write_scope` respeita arquivos com dono e se há decisões humanas prévias.
2. Não edite nenhum arquivo. Entregue um resumo com veredito por card (`PRONTO`, `COM RESSALVAS` ou `REPROVADO`) e pare.

---

## Passo 2 — Preparação (modo execução)
1. Crie a branch `task/<ID>` **num worktree isolado**, sempre, a partir da `docs/plano-modernizacao` atualizada: `git fetch origin && git worktree add -b task/<ID> .claude/worktrees/task-<ID> origin/docs/plano-modernizacao`. Nunca use `git checkout` no diretório principal: outras sessões trabalham nele e podem trocar a branch debaixo de você (já aconteceu). Todos os comandos seguintes rodam dentro do worktree.
   - O worktree não traz os arquivos ignorados pelo git. Antes dos gates, prepare o que o card exigir: `composer install` (sem o autoload, `scripts/check-task-scope` falha com `Class ... TaskScopeRunner not found`) e `npm ci && npm run build` (sem o `build/`, as páginas dão HTTP 500 por `ViteManifestException`). Não copie o `build/` de outro checkout: ele pode estar velho.
2. Mude o frontmatter `status` do card para `em-andamento`.
3. Todo commit deve levar o ID do card no início da mensagem (ex.: `R0-SQL-01: usa bind nos gráficos do SiteController`).

---

## Passo 3 — Loop de execução (máximo de 3 tentativas)

### 3.1 Pré-check / Caracterização (antes da tentativa 1)
- Acione o **QA** para validar pré-condições e criar golden master ou teste de caracterização quando o card exigir (sem alterar código de produção).
- Se o QA apontar bloqueio prévio, pare e escale para o usuário.

### 3.2 Ciclo `Refatorador → QA → Guardião` (repetir até `tentativa = 3`)
1. **Implementar / corrigir (`Refatorador`, ou `QA` quando o card é `type: testes`):**
   - Na tentativa 1: execute os passos do card seguindo a skill/playbook indicado.
   - Nas tentativas 2–3: corrija exatamente os achados listados pelo QA e pelo Guardião na rodada anterior.
   - Altere **somente** arquivos listados em `write_scope`. Nunca toque em `forbidden` nem em arquivos com dono listados em `.agents/tasks/README.md` (`composer.json`, `app/config/main.php`, `themes/default/views/layouts/`, `sass/scss/main.scss`, `.github/workflows/`, `app/models/`), exceto quando o card declarar explicitamente ser um **card do coordenador** com esses arquivos em `write_scope`.
2. **Testar e rodar gates (`QA`):**
   - Escreva/atualize os testes pedidos pelo card.
   - Rode cada comando listado em `acceptance` e `scripts/check-task-scope` (quando existir).
   - O que não puder rodar no ambiente atual deve ser reportado explicitamente como **não verificado** (nunca como aprovado).
   - **Teste de navegador:** use o **`tag-e2e-env`** (stack descartável, nunca a de desenvolvimento), depois que a pessoa aprovar URL, credenciais e plano.
   - **Falhou algo?** Antes de culpar a mudança, compare com a **linha de base** (a mesma suíte contra o seed/código da base) e investigue o ambiente (`application.log`, `docker logs`). Muitas falhas com o mesmo sintoma costumam ser ambiente.
   - **Falha fora do `write_scope`** causada pela mudança (um spec ou snapshot que o card lista em `read_only`, ou que não lista): **pare** e peça à pessoa a ampliação do escopo. Não edite por conta própria e não regrave snapshot. Com a aprovação, ajuste o `write_scope` do card, registre a ampliação e o motivo no Handoff e siga.
   - Teste visual: rode **duas vezes seguidas** sem atualizar. Passou numa e falhou na outra é teste instável (registre), não regressão.
3. **Revisar conformidade (`Guardião`) e, em card de segurança, auditar (`Auditor`):**
   - O Guardião revisa o diff contra o card, as regras de `.agents/rules/` e `docs/arquitetura/plano-modernizacao.md`.
   - Devolve veredito: `APROVADO`, `APROVADO COM RESSALVAS` ou `REPROVADO`, com lista de achados bloqueantes, importantes e decisões humanas.
   - O Auditor (`tag-security-auditor`) tenta explorar o escopo na stack descartável. Achado Crítico ou Alto reprova o card.
4. **Decisão ao fim da rodada:**
   - **QA com gates verdes + Guardião `APROVADO` (+ Auditor sem achado Crítico/Alto, nos cards de segurança)** → encerre o loop e siga para o **Passo 4**.
   - **Há achados corrigíveis dentro do escopo e `tentativa < 3`** → volte ao item 1 com os achados.
   - **Atingiu 3 tentativas sem aprovação**, **divergência de golden master**, **necessidade de tocar arquivo fora do escopo/com dono**, ou **decisão humana obrigatória** → **pare o loop imediatamente**, registre no Handoff e reporte ao usuário.

---

## Passo 4 — Fechamento e entrega para revisão humana
1. Preencha a seção `## Handoff` do card:
   - **Feito:** resumo objetivo do que mudou;
   - **Decisões:** escolhas feitas e justificativa;
   - **Gates:** tabela `comando → resultado` (incluindo o que não pôde ser verificado);
   - **Pendências e issues sugeridas:** bugs alheios encontrados ou cards de contrato necessários;
   - **Riscos:** pontos de atenção para a revisão.
2. Atualize o frontmatter `status` do card para **`concluido`** (ou `bloqueado`, se o loop parou por impedimento). O card já entra como `concluido` no próprio PR (decisão de 2026-12-01): não deixe em `em-revisao` esperando um PR separado só para trocar o status, que foi o que prendeu os cards R4-CLASSDIARY-01 a 03 e R4-API-01 até o PR #1368. O workflow `modernization-status.yml` regenera o painel sozinho; não edite o painel à mão. A revisão humana continua obrigatória no PR; o merge só acontece com ela.
3. Apresente ao usuário a descrição pronta do PR contendo:
   - `<ID>: <título do card>`
   - Link para o card e seção do plano (`plan_ref`)
   - Resumo das mudanças e tabela de gates
   - Riscos e rollback
   - Indicação clara se `human_review` é `obrigatoria` ou `recomendada`

---

## Passo 5 — Depois do merge (limpeza)
Só quando a pessoa disser que o PR foi mergeado, ou quando `gh pr view <n> --json state` devolver `MERGED`:
1. Confirme que o worktree está limpo (`git -C <worktree> status --short` sem alteração rastreada) e que não há commit pendente de push. Em PR com squash o `ahead` da branch não zera: use `git cherry -v origin/<base> <branch>` (linha com `-` quer dizer que o patch já está na base).
2. Remova o worktree (`git worktree remove --force <caminho>`, pois sobram `build/`, `node_modules/` e `test-results/` ignorados) e a branch local (`git branch -D`, só depois de confirmar o PR mergeado).
3. **Não remova** worktree com PR aberto, com alteração não commitada, sem remoto ou sem PR: avise a pessoa em vez de decidir.
4. Derrube a stack E2E descartável, se houver (`tag-e2e-env`), e confirme com `docker ps` que sobraram só os containers de desenvolvimento.

---

## Regras inegociáveis (proibições)
- **Não mudar regra de negócio** por conta própria; se o golden master divergir, pare e registre.
- **Não corrigir bugs fora do escopo em silêncio**; registre como issue sugerida no Handoff.
- **Não enfraquecer testes, baselines ou catracas** nem usar `@phpstan-ignore` sem justificativa.
- **Não rodar testes de navegador** sem pedir URL base, credenciais e aprovação antes (`.agents/rules/e2e-testing.md`).
- **Não fazer merge automático**; o merge depende sempre de aprovação humana.
- **Não tocar na stack de desenvolvimento** (`tag-app`, `mysql`, `mysql-test`, adminer e seus volumes) e **não ler segredo de dentro de um container**. O `scripts/e2e-seed.sh` aponta por padrão para o banco de desenvolvimento: sempre use a stack descartável.
- **Não trabalhar no diretório principal compartilhado**: um worktree por card.
