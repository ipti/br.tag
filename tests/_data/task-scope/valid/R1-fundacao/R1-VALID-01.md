---
id: R1-VALID-01
title: "Card valido para fixtures do check-task-scope"
release: R1
module: plataforma
type: fundacao
skill: tag-task-runner
agents: [tag-refactorer, tag-qa, tag-plan-guardian]
status: pronto
depends_on: []
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, secao 8"
write_scope:
  - scripts/check-task-scope
  - scripts/lib/TaskScope/**
  - app/modules/*/models/*.php
  - composer.json
read_only:
  - .agents/tasks/**
forbidden:
  - app/modules/forbidden/**
  - composer.json
acceptance:
  - "php scripts/check-task-scope --validate-cards"
---

# R1-VALID-01: Card valido

## Contexto
Fixture valida.

## Objetivo
Validar o comportamento esperado do parser e validador.

## Passos
1. Passo unico.

## Fora de escopo
- Nada.

## Critérios de aceite
- [ ] Passa na validacao.

## Como verificar
```bash
php scripts/check-task-scope --validate-cards
```

## Handoff
_Preenchido por quem executar._
