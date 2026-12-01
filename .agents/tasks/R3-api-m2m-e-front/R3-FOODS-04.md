---
id: R3-FOODS-04
title: "Índice único do aceite de alimentos (food_request_item_accepted) com limpeza dos duplicados"
release: R3
module: foods
type: fundacao
skill: tag-database-migration
agents: [tag-qa, tag-refactorer, tag-plan-guardian]
status: rascunho
depends_on: [R3-FOODS-02]
size: M
risk: alto
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B4, piloto M2M foods ↔ br-nham); .agents/tasks/R3-api-m2m-e-front/R3-FOODS-02.md (Handoff, decisão de concorrência)"
write_scope:
  - app/migrations/**
  - app/src/Foods/**
  - tests/Unit/Foods/**
  - tests/Integration/Foods/**
  - tests/_data/foods/**
  - tests/_data/schema.sql
  - CHANGELOG.md
read_only:
  - app/modules/foods/models/**
  - app/models/**
forbidden:
  - composer.json
  - app/config/main.php
  - themes/default/views/layouts/**
  - app/modules/foods/models/**
  - app/models/**
acceptance:
  - "composer lint"
  - "composer analyse"
  - "composer test:unit -- --filter Foods"
  - "composer test:integration -- --filter Foods"
  - "composer migrate:dry <migration>: sem erro, e idempotente (rodar duas vezes não falha nem muda nada na segunda)"
---

# R3-FOODS-04: Índice único do aceite de alimentos (food_request_item_accepted) com limpeza dos duplicados

## Contexto
O **R3-FOODS-02** tornou o reenvio do aceite idempotente (`RegisterAcceptedItemService`: `acceptedExists` e depois `saveAccepted`, numa transação). Isso protege o reenvio em sequência, mas **não protege duas chamadas simultâneas** do mesmo aceite: sem lock nem índice único, as duas podem passar pelo `acceptedExists` e gravar dois itens. A decisão de 2026-12-01 foi tratar isso em card próprio, porque é uma migration.

**Fatos conferidos em 2026-12-01 (releia antes de começar)**
- `food_request_item_accepted` (`tests/_data/schema.sql`) tem só a chave primária e três índices comuns, um por FK: `food_fk`, `farmer_fk` e `food_request_fk`. Não há índice único.
- O código antigo gravava um item novo a cada chamada do br-nham (sem idempotência), então **podem existir duplicados em produção** (mesmo `food_request_fk`, `food_fk` e `farmer_fk`). Também podem existir linhas com `farmer_fk` NULL, gravadas pelo defeito do CPF inexistente (corrigido no R3-FOODS-02).
- O `food_request_item_received` **não** entra: um agricultor pode entregar o mesmo alimento em várias remessas, e a soma é a regra (R3-FOODS-03).
- As migrations são SQL em `app/migrations/<versão>/` e rodam em todos os tenants pelo `SqlMigrationCommand` (`composer migrate`, `composer migrate:dry`). Confira `TAG_VERSION` em `config.php` e o padrão da pasta mais recente.

## Decisões prévias (humanas, antes de codar)
- **O que fazer com os duplicados existentes:** manter a linha mais antiga (e apagar as outras), somar as quantidades, ou manter a mais recente? Cada opção muda o que o br-nham vê como aceito. O agente não decide sozinho.
- **Linhas com `farmer_fk` NULL:** apagar, manter fora do índice (o MySQL aceita vários NULL num índice único) ou corrigir à mão com o time do foods.
- Rodar antes uma **contagem em produção/homologação** (quantos grupos duplicados, quantos NULL) e anexar ao Handoff.

## Objetivo
O banco impede dois aceites iguais, e o service trata o erro de chave duplicada como "já aceito" (idempotente), sem 500.

## Passos
1. **Análise (sem alterar dados):** consulta de duplicados por `(food_request_fk, food_fk, farmer_fk)` e de linhas com `farmer_fk` NULL, em homologação. Parar para a decisão humana acima.
2. Migration SQL **idempotente** (`app/migrations/<versão>/`): limpeza dos duplicados conforme a decisão e `ALTER TABLE ... ADD UNIQUE KEY` só se o índice ainda não existir (consulta ao `information_schema`). Nunca `DELETE` sem `WHERE`; `composer migrate:dry` antes.
3. Atualizar `tests/_data/schema.sql` (regenerar com `scripts/dump-test-schema.sh`) para o banco de teste ter o índice.
4. `FoodRequestItemRepository::saveAccepted`: converter a violação do índice único (`CDbException` com SQLSTATE 23000 e código 1062) em um resultado "já existia", e o `RegisterAcceptedItemService` responder idempotente (sucesso, `itemRecorded = false`) em vez de 500. Teste de integração com duas gravações do mesmo aceite.
5. Nota no `CHANGELOG.md` (vale para a operação: a migration limpa duplicados).

## Fora de escopo
- O recebimento (`food_request_item_received`) e a idempotência dele (decisão do R3-API-05: chave de idempotência no contrato novo).
- Mexer nos models do foods.

## Critérios de aceite
- [ ] A migration roda duas vezes sem erro e sem mudar nada na segunda (`composer migrate:dry` e execução real em homologação).
- [ ] Duas gravações do mesmo aceite: a segunda vira "já aceito", sem 500, com teste de integração.
- [ ] A decisão sobre os duplicados está registrada neste card, com a contagem de antes e depois.

## Como verificar
```bash
composer lint && composer analyse
composer test:unit -- --filter Foods
composer test:integration -- --filter Foods
composer migrate:dry <caminho da migration>
```

## Handoff
_Preenchido por quem executar._
