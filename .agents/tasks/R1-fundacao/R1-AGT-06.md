---
id: R1-AGT-06
title: "Criar as skills tag-write-tests, tag-review e tag-extract-service (v1) em .agents/skills"
release: R1
module: plataforma
type: docs
skill: tag-task-runner
agents: [tag-qa, tag-plan-guardian]
status: concluido
depends_on: [R1-AGT-05]
size: M
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seções 8.2 (tabela de skills) e 8.3 (skill pronta antes do card) e seção 6 (B3, piloto de notas)"
write_scope:
  - .agents/skills/tag-write-tests/**
  - .agents/skills/tag-review/**
  - .agents/skills/tag-extract-service/**
  - .claude/skills/tag-write-tests/**
  - .claude/skills/tag-review/**
  - .claude/skills/tag-extract-service/**
  - .claude/skills/.agents-sync.json
read_only:
  - .agents/agents/**
  - .agents/checklists/**
  - .agents/rules/**
  - .agents/tasks/**
  - app/src/**
  - tests/**
  - phpstan.src.neon
  - scripts/sync-agent-skills
forbidden:
  - app/**
  - themes/**
  - tests/**
  - composer.json
  - .github/**
  - CLAUDE.md
  - AGENTS.md
acceptance:
  - "php scripts/sync-agent-skills --check   (sai com 0)"
  - "test -f .agents/skills/tag-write-tests/SKILL.md && test -f .agents/skills/tag-review/SKILL.md && test -f .agents/skills/tag-extract-service/SKILL.md"
  - "git diff --stat origin/docs/plano-modernizacao -- app themes tests composer.json   (vazio)"
---

# R1-AGT-06: Criar as skills tag-write-tests, tag-review e tag-extract-service (v1) em .agents/skills

## Contexto
O painel marca como **ausentes** seis skills novas do plano, e o R1-AGT-04 deixou a criação delas "para os cards que dependem delas". O R1-AGT-05 criou a `tag-golden-master`. Este card cria as três para as quais já existe uma implementação de referência no repositório:

| Skill | Referência | Cards que a usam como `skill:` |
|---|---|---|
| `tag-write-tests` | `tests/Unit/Grades`, `tests/Support` | nenhum (só aparece em texto de outros cards) |
| `tag-review` | `tag-plan-guardian` e `.agents/checklists/pr-review.md` | nenhum (só aparece em texto de outros cards) |
| `tag-extract-service` | `app/src/Grades/Domain` (R2-GRADES-02) | 8 cards (R2-GRADES-02 a 07, R3-FOODS-02 e outro) |

Ficam **fora** deste card: `tag-add-api-endpoint` (não há OpenAPI, módulo de API nem JWT; a referência é o primeiro endpoint M2M do foods, R3-API), `tag-js-page-migration` (a infraestrutura do Vite existe, mas nenhuma página foi migrada; referência é o MACETE, R3-MACETE-01) e `tag-css-cleanup` (referência são as primeiras páginas da F5).

O conteúdo vem do que já existe: o plano (seção 3, 3.1 e B3), `.agents/agents/` (`tag-qa`, `tag-refactorer`, `tag-plan-guardian`), `phpstan.src.neon`, `app/src/Shared`, os testes de `tests/` e o Handoff do R2-GRADES-02. Este card não inventa comandos nem classes.

## Objetivo
Existem as skills `tag-write-tests`, `tag-review` e `tag-extract-service` em `.agents/skills/` (com as cópias em `.claude/skills/`), com o conteúdo que o plano pede a toda skill: quando usar, entradas, passo a passo, o que é proibido tocar, comandos de verificação, modelo de descrição do PR e referência.

## Passos
1. Criar as três pastas em `.agents/skills/<nome>/SKILL.md`, com `name` igual à pasta e `description` dizendo quando usar.
2. Rodar `php scripts/sync-agent-skills` para gerar `.claude/skills/` e depois `--check`.
3. Conferir que cada caminho, comando e classe citado nas skills existe (`git grep` e `ls`).

## Fora de escopo
- As skills `tag-add-api-endpoint`, `tag-js-page-migration` e `tag-css-cleanup`.
- Revisar a `tag-golden-master` com o que o `R2-GRADES-01` ensinou (item de pendência do R1-AGT-05).
- Alterar agentes, regras, `CLAUDE.md`, `AGENTS.md`, `app/` ou `tests/`.

## Critérios de aceite
- [x] As três skills existem em `.agents/skills/` e as cópias em `.claude/skills/`.
- [x] `php scripts/sync-agent-skills --check` sai com 0.
- [x] Nenhum arquivo de `app/`, `themes/`, `tests/` ou configuração foi alterado.
- [x] Todo caminho, comando e classe citado nas skills existe no repositório.

## Como verificar
```bash
php scripts/sync-agent-skills
php scripts/sync-agent-skills --check; echo "saída: $?"      # esperado: 0
git diff --stat origin/docs/plano-modernizacao -- app themes tests composer.json   # esperado: vazio
```
Conferência humana: leia a seção 4 de `tag-extract-service` (passo a passo) e confirme que bate com o plano (B3) e com o que o R2-GRADES-02 fez.

## Handoff
### Feito
- Criadas `tag-write-tests`, `tag-review` e `tag-extract-service` (v1), a partir do plano, dos agentes `tag-qa`, `tag-refactorer` e `tag-plan-guardian`, de `phpstan.src.neon`, de `app/src/Shared`, dos testes existentes e do Handoff do R2-GRADES-02.
- `tag-review` é a versão neutra de provedor do `tag-plan-guardian`: aponta para o checklist do guardião em vez de duplicá-lo, e define como conduzir a revisão, o formato do relatório e os limites.

### Decisões
- `tag-extract-service` é uma **v1**: só a camada `Domain` do piloto existe (`GradeFormula`, `FormulaCalculator`). `Application` e `Infrastructure/Yii` seguem o plano e `app/src/Shared`, sem exemplo ainda. Pendência: revisar depois do R2-GRADES-07.
- `tag-write-tests` registra que **não existe uma classe `Clock`** no repositório, embora o `tag-qa` e o guardião falem em "Clock falso": manda receber a data pelo Input ou propor a interface em `Tag\Shared` num card próprio.
- `tag-extract-service` mostra a action com `try/catch` e `ExceptionMapper`: o mapper **não está ligado ao `Controller`** (Handoff do R1-BASE-07), então `renderJson()` sozinho não devolve o status certo numa falha. Apontado pelo Codex no PR.
- `tag-write-tests` avisa que o `ClassroomDataBuilder` **não é determinístico** (`generateRandom*` do `CustomProvider` usam `array_rand` e `random_int`; só `withName()` existe como override, sem override para os horários), ao contrário do `StudentDataBuilder`. Apontado pelo Codex no PR.
- As cópias em `.claude/skills/` vêm do `scripts/sync-agent-skills`.

### Gates
| Comando / verificação | Resultado |
|---|---|
| `php scripts/sync-agent-skills --check` | OK, saída 0 (13 skills) |
| `git diff --stat origin/docs/plano-modernizacao -- app themes tests composer.json` | Vazio |
| `check-task-scope` (escopo) e `--validate-cards` | 8 arquivos no escopo; 124 cards OK |
| Todo caminho explícito citado nas skills (`ls`/`test -e`) | Existe |
| Guardião (`tag-plan-guardian`) | APROVADO; 4 sugestões, aplicadas |

### Pendências e issues sugeridas
- Decidir o relógio testável: `Psr\Clock\ClockInterface` (previsto no R3-API-03) ou uma interface em `Tag\Shared`.
- Revisar `tag-extract-service` depois do R2-GRADES-07 (exemplos de `Application` e de `Infrastructure/Yii`).
- Revisar a `tag-golden-master` com o que o R2-GRADES-01 mostrou (pendência do R1-AGT-05).
- As skills `tag-add-api-endpoint`, `tag-js-page-migration` e `tag-css-cleanup` seguem sem card, à espera das referências. **Atualização (2026-12-01):** as três foram criadas como versão 1, a partir do que já existe no repositório (R3-API-01 e 02, R3-FRONT-01 a 04 e R3-CSS-01 a 03); o que depende de R3-API-03 a 05 e do piloto MACETE está marcado como PLANEJADO nelas e deve ser atualizado quando esses cards forem mergeados.
- O `tag-qa.md` e o `tag-plan-guardian.md` falam em "`Clock` falso", que não existe: vale ajustar o texto ou criar a interface num card.

### Riscos
- Baixo: só documentação de processo. Rollback: reverter o commit da branch `task/R1-AGT-06`.
