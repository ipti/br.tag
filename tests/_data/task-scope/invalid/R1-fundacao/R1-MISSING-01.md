---
id: R1-MISSING-01
title: "Card sem campo acceptance e sem secao Handoff"
release: R1
module: plataforma
type: fundacao
skill: tag-task-runner
agents: [tag-qa]
status: pronto
depends_on: []
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md"
write_scope:
  - scripts/**
read_only: []
forbidden: []
---

# R1-MISSING-01: Card incompleto

## Contexto
Falta acceptance e Handoff.

## Objetivo
Falhar na validacao.

## Passos
1. Rodar validador.

## Fora de escopo
- Nada.

## Critérios de aceite
- [ ] Falha.

## Como verificar
```bash
php scripts/check-task-scope --validate-cards
```
