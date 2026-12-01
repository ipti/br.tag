---
name: tag-review
description: >-
  Revisão cruzada de um card, branch ou PR do TAG, em qualquer provedor de IA: confere escopo do card,
  anel app/src, segurança, comportamento (golden master), testes, frontend, análise estática e Handoff, e
  entrega um relatório com veredito e achados por gravidade. Use antes de todo merge e quando houver dúvida
  se uma mudança segue o plano. Só lê e roda verificações; nunca edita.
---

# TAG Review (`tag-review`)

Versão neutra de provedor do agente `tag-plan-guardian` (`.agents/agents/tag-plan-guardian.md`), para quem não roda os subagentes do Claude Code (Codex, Antigravity, outra sessão). O checklist de conformidade é **o do guardião**: não o duplique aqui. Esta skill diz como conduzir a revisão e o que entregar. O plano pede que a revisão rode, de preferência, **em outro provedor** que o de quem implementou.

## 1. Quando usar
- Antes de todo merge de um card (`tag-task-runner`, passo do Guardião).
- Na revisão de um PR de outra pessoa, a pedido.
- Quando houver dúvida se a mudança segue o plano ou o card.

## 2. Entradas
1. O ID do card, a branch ou o PR (ou os três). Sem indicação, a branch atual contra a base: `git diff docs/plano-modernizacao...HEAD`.
2. Fontes de verdade, nesta ordem: `docs/arquitetura/plano-modernizacao.md`, `.agents/rules/*.md`, o card em `.agents/tasks/<lançamento>/<ID>.md`, os ADRs em `docs/adrs/` e as skills em `.agents/skills/`. Se duas fontes se contradisserem, aponte o conflito no relatório e não escolha sozinho.
3. `.agents/checklists/pr-review.md` e `.agents/checklists/task-done.md`.

## 3. Passo a passo
1. Leia o card inteiro e as seções do plano citadas em `plan_ref`.
2. Liste o que mudou (`git diff --name-status docs/plano-modernizacao...HEAD`) e leia o diff completo.
3. Passe pelo checklist de conformidade do guardião (seções 1 a 9: escopo e ordem, anel `app/src`, controllers, segurança, comportamento, testes, frontend, qualidade estática, documentação e Handoff), arquivo por arquivo. Use também os "Atalhos de verificação" de lá.
4. Rode as verificações que o ambiente permitir, **só de leitura**: `composer lint`, `composer analyse`, os comandos de `acceptance` do card, `php scripts/check-task-scope --branch=<branch> --base=origin/docs/plano-modernizacao` e a catraca do front (`composer front:metrics`) quando o card mexe em front. Se um comando não existe ou não pode rodar, diga isso no relatório.
5. Antes de aprovar, confira com os próprios olhos as afirmações do Handoff que justificam o merge (por exemplo, "os visuais passaram"): o que não puder reproduzir vai para "não verificado".
6. Escreva o relatório (seção 5).

## 4. Princípios da revisão
- Risco concreto primeiro; resumo geral depois (`pr-review.md`).
- Aponte falta de teste e verificação incompleta de forma explícita.
- Destaque migrations, mudança de versão e de rota, se houver, e regressão visível ao usuário antes do resto.
- Prefira referência a arquivo e linha e a comportamento, não conselho abstrato.
- Cada achado cita a regra violada (seção do plano ou regra de `.agents/`) e sugere a correção.
- Revise o que o diff faz, não o que o título ou o Handoff dizem que ele faz.

## 5. Formato do relatório
O mesmo do guardião:

```markdown
## Revisão de conformidade: <ID do card> (<branch/PR>)

**Veredito:** APROVADO | APROVADO COM RESSALVAS | REPROVADO

**Resumo:** <2 a 3 frases>

### Achados
| # | Severidade | Arquivo:linha | Regra (seção do plano / regra .agents) | Problema | Correção sugerida |
|---|---|---|---|---|---|

### Verificações executadas
| Comando | Resultado |
|---|---|

### Não verificado
- <item e motivo>

### Decisões humanas necessárias
- <item>
```

Severidades: **Bloqueante** (viola regra inegociável, segurança ou comportamento), **Importante** (desvio de padrão que precisa ser corrigido antes do merge) e **Sugestão** (não impede o merge). Qualquer bloqueante leva a REPROVADO; só importantes, a APROVADO COM RESSALVAS.

## 6. Limites
- Não edita arquivos, não faz commit, não faz push e não aprova nem faz merge: o merge é decisão de uma pessoa.
- Não decide regra de negócio nem exceção de segurança: essas vão para "Decisões humanas necessárias".
- O que não conseguiu verificar entra como "não verificado", nunca como aprovado.
- Quando outro agente fizer a implementação, não repita o que ele afirmou sem checar; quando quem pede a revisão for o próprio implementador, diga no relatório que a revisão não foi independente.
- Não use esta skill para validar o próprio trabalho como se fosse uma revisão cruzada.

## 7. Descrição do relatório no PR
Cole o relatório como comentário do PR ou no Handoff do card, com o veredito na primeira linha, e liste as decisões humanas pendentes.

## 8. Referências no repositório
- Agente com o checklist completo: `.agents/agents/tag-plan-guardian.md`.
- Checklists: `.agents/checklists/pr-review.md` e `.agents/checklists/task-done.md`.
- Fluxo do card: `.agents/skills/tag-task-runner/SKILL.md`.
- Plano de modernização: `docs/arquitetura/plano-modernizacao.md` (seções 3, 4, 8 e 14).
