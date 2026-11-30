---
id: R1-VALID-02
title: "Segundo card valido dependendo de R1-VALID-01"
release: R1
module: plataforma
type: testes
skill: tag-task-runner
agents: [tag-qa]
status: em-andamento
depends_on: [R1-VALID-01]
size: M
risk: medio
human_review: obrigatoria
jira: "TAG-123"
plan_ref: "docs/arquitetura/plano-modernizacao.md, secao 8"
write_scope:
  - tests/Unit/**
read_only: []
forbidden: []
acceptance:
  - "composer test:unit"
---

# R1-VALID-02: Segundo card valido

## Contexto (com qualificador)
Fixture valida com qualificador no titulo.

## Objetivo
Validar depends_on existente e titulos com qualificador.

## Passos (execucao)
1. Passo unico.

## Fora de escopo
- Nada.

## Critérios de aceite
- [ ] Passa na validacao.

## Como verificar
```bash
composer test:unit
```

## Handoff
_Preenchido por quem executar._
