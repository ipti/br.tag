---
id: R1-AGT-05
title: "Criar a skill tag-golden-master em .agents/skills"
release: R1
module: plataforma
type: docs
skill: tag-task-runner
agents: [tag-qa, tag-plan-guardian]
status: em-revisao
depends_on: [R1-AGT-04]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seções 8.2 (tabela de skills) e 8.3 (skill pronta antes do card) e seção 4 (golden master antes de refatorar)"
write_scope:
  - .agents/skills/tag-golden-master/**
  - .claude/skills/tag-golden-master/**
  - .claude/skills/.agents-sync.json
read_only:
  - .agents/agents/**
  - .agents/rules/**
  - .agents/tasks/**
  - tests/**
  - scripts/sync-agent-skills
forbidden:
  - app/**
  - themes/**
  - composer.json
  - .github/**
  - CLAUDE.md
  - AGENTS.md
acceptance:
  - "php scripts/sync-agent-skills --check   (sai com 0)"
  - "test -f .agents/skills/tag-golden-master/SKILL.md && test -f .claude/skills/tag-golden-master/SKILL.md"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes tests composer.json   (vazio)"
---

# R1-AGT-05: Criar a skill tag-golden-master em .agents/skills

## Contexto
O painel de status marcava a skill `tag-golden-master` como **ausente**. Ela é citada como `skill:` por `R2-GRADES-01` e `R3-FOODS-01` e pelo agente `tag-qa`, mas o `R1-AGT-04` deixou a criação das skills novas do plano "para os cards que dependem delas" e nenhum card a criava. O plano (seção 8.3) diz que um card só pode começar com a skill pronta, então esses dois cards ficavam em "Prontos, mas aguardam".

O conteúdo vem do que já existe: a seção "Como montar um golden master" e as regras de `.agents/agents/tag-qa.md`, o passo 1 do piloto de notas (plano, seção 6) e as convenções dos golden masters de dependências do `R1-BASE-09`. Este card **não** inventa comandos nem helpers novos.

## Objetivo
Existe a skill `.agents/skills/tag-golden-master/SKILL.md` (com a cópia em `.claude/skills/`), com o conteúdo que o plano pede a toda skill: quando usar, entradas, passo a passo, o que é proibido tocar, comandos de verificação, modelo de descrição do PR e referência.

## Passos
1. Criar `.agents/skills/tag-golden-master/SKILL.md`, com `name` igual à pasta e `description` dizendo quando usar.
2. Rodar `php scripts/sync-agent-skills` para gerar `.claude/skills/tag-golden-master/` e depois `--check`.
3. Conferir que o painel deixa de marcar a skill como ausente (o robô regenera o painel quando o card entra na base).

## Fora de escopo
- Criar as outras skills novas do plano (`tag-extract-service`, `tag-write-tests`, `tag-add-api-endpoint`, `tag-js-page-migration`, `tag-css-cleanup`, `tag-review`).
- Montar um golden master de verdade (isso é o `R2-GRADES-01`) ou criar helper de snapshot em `tests/`.
- Alterar `CLAUDE.md`, `AGENTS.md`, agentes ou regras.

## Critérios de aceite
- [x] A skill existe em `.agents/skills/tag-golden-master/SKILL.md` e a cópia em `.claude/skills/`.
- [x] `php scripts/sync-agent-skills --check` sai com 0.
- [x] Nenhum arquivo de `app/`, `themes/`, `tests/` ou configuração foi alterado.

## Como verificar
```bash
php scripts/sync-agent-skills
php scripts/sync-agent-skills --check; echo "saída: $?"      # esperado: 0
git diff --stat origin/docs/plano-modernizacao -- app themes tests composer.json   # esperado: vazio
```
Conferência humana: leia a seção 5 (regras inegociáveis) e confirme que bate com `tag-qa.md` e com o plano.

## Handoff
### Feito
- Criada a skill `tag-golden-master` (11 seções: quando usar, entradas, onde fica cada coisa, passo a passo, regras, bugs, depois do refactor, o que não tocar, verificação, modelo de PR e referências), a partir do `tag-qa.md`, do plano e dos golden masters do `R1-BASE-09`.

### Decisões
- Corpo em português, como `tag-secure-controller` e os agentes.
- O formato do snapshot (JSON ordenado, sem timestamps nem IDs do banco, `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES`) é a convenção proposta pela skill; não existe helper de snapshot no repositório. O `R2-GRADES-01`, como implementação de referência, confirma ou ajusta essa convenção e atualiza a skill.
- A referência da skill aponta, por enquanto, para os golden masters de dependências, até o de notas existir.

### Pendências e issues sugeridas
- Depois do `R2-GRADES-01`, revisar a skill com o que aprendeu (helper de snapshot, relógio falso, nome dos arquivos).
- As demais skills novas do plano seguem sem card.

### Riscos
- Baixo: só documentação de processo. Rollback: reverter o commit da branch `task/R1-AGT-05`.
