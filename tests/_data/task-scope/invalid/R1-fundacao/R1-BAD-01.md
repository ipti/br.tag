---
id: R1-WRONG-ID-99
title: "Card com id diferente do arquivo, depends_on inexistente e caminho absoluto"
release: R2
module: plataforma
type: invalido
skill: tag-task-runner
agents: [tag-qa]
status: pronto
depends_on: [R9-INEXISTENTE-01]
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md"
write_scope:
  - /etc/passwd
read_only: []
forbidden: []
acceptance:
  - "teste"
---

# R1-BAD-01: Card com multiplos erros

## Contexto
Multiplos erros.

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

## Handoff
_Preenchido por quem executar._
