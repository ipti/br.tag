# TAG — Guia para o Claude

Este projeto usa `.agents/` como mapa operacional. Leia as regras abaixo antes de qualquer tarefa.

## Regras sempre ativas

@.agents/rules/system-overview.md
@.agents/rules/php-standards.md
@.agents/rules/design-system-usage.md
@.agents/rules/migrations.md
@.agents/rules/legacy-routing-and-assets.md
@.agents/rules/e2e-testing.md

## Plano de modernização, backlog e agentes especialistas

- O plano aprovado está em `docs/arquitetura/plano-modernizacao.md` e substitui `docs/namespaces.md` e `docs/php83_yii1_static_analysis_plan.md`.
- O backlog fica em `.agents/tasks/README.md`, organizado em lançamentos de R0 a R8. Cada card tem sua branch `task/<ID>`; respeite o `write_scope`, o `forbidden` e o `acceptance` do card.
- Os subagentes do projeto ficam em `.claude/agents/`. As instruções completas de cada um estão em `.agents/agents/`.

| Subagente | Papel |
|---|---|
| `tag-plan-guardian` | Revisa se a mudança segue o plano. Só lê. |
| `tag-refactorer` | Executa o card dentro do escopo, sem mudar regra de negócio. |
| `tag-qa` | Cuida do golden master, dos testes e dos gates, e implementa os cards `type: testes`. Não altera código de produção. |
| `tag-e2e-env` | Sobe, semeia e derruba a stack E2E descartável e roda o Playwright. Nunca toca na stack de desenvolvimento. |
| `tag-security-auditor` | Tenta explorar controllers e fluxos (acesso, SQL, XSS, escola e tenant) em ambiente descartável. Só lê. |

- Fluxo de um card: `tag-qa` → `tag-refactorer` → `tag-qa` → `tag-plan-guardian` (de preferência em outro provedor) → aprovação humana. Card `type: testes`: o `tag-qa` implementa. Card de segurança: acrescente o `tag-security-auditor`. Testes de navegador: `tag-e2e-env`.
- Cada card roda num **worktree isolado** (`git worktree add`), nunca no checkout principal compartilhado, e entra como `concluido` no próprio PR. Depois do merge, remova o worktree e a branch (skill `tag-task-runner`, Passo 5).

## Skills e playbooks

Antes de iniciar uma tarefa, identifique a skill correspondente (fonte única em `.agents/skills/`, espelhada em `.claude/skills/` via `composer agents:sync`; `.agents/playbooks/` mantém apenas ponteiros de compatibilidade para cards antigos):

| Tarefa | Skill |
|---|---|
| Executar ou auditar card do backlog | `.agents/skills/tag-task-runner/SKILL.md` |
| Proteger controller (acesso, SQL e CSRF) | `.agents/skills/tag-secure-controller/SKILL.md` |
| Corrigir bug | `.agents/skills/tag-bugfix/SKILL.md` |
| Verificar qualidade de código | `.agents/skills/tag-code-quality/SKILL.md` |
| Criar ou aplicar migration SQL | `.agents/skills/tag-database-migration/SKILL.md` |
| Migrar controller legado para módulo | `.agents/skills/tag-module-migration/SKILL.md` |
| Refatorar UI para o design system TAG | `.agents/skills/tag-ui-refactor/SKILL.md` |
| Preparar release / PR | `.agents/skills/tag-release/SKILL.md` |
| Executar testes E2E | `.agents/skills/tag-e2e-testing/SKILL.md` |
| Montar golden master / testes de caracterização | `.agents/skills/tag-golden-master/SKILL.md` |
| Extrair service de action ou usecase legado | `.agents/skills/tag-extract-service/SKILL.md` |
| Escrever testes unitários e de integração de `app/src` | `.agents/skills/tag-write-tests/SKILL.md` |
| Adicionar endpoint à API JSON (v1) | `.agents/skills/tag-add-api-endpoint/SKILL.md` |
| Migrar o JS de uma página para `frontend/pages/` | `.agents/skills/tag-js-page-migration/SKILL.md` |
| Limpar o CSS de um módulo (escopo, catraca, visual) | `.agents/skills/tag-css-cleanup/SKILL.md` |
| Revisão cruzada de card, branch ou PR | `.agents/skills/tag-review/SKILL.md` |

## Checklists de encerramento

Antes de declarar qualquer tarefa concluída, aplique o checklist adequado:

- Qualquer tarefa → `.agents/checklists/task-done.md`
- Migração de módulo → `.agents/checklists/module-migration.md`
- Revisão de PR → `.agents/checklists/pr-review.md`
