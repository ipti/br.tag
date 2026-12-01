---
id: R1-TEST-03
title: "Regenerar tests/_data/schema.sql e remover o ajuste de schema do harness do golden master de foods"
release: R1
module: plataforma
type: testes
skill: tag-task-runner
agents: [tag-qa, tag-plan-guardian]
status: pronto
depends_on: [R1-TEST-01, R3-FOODS-01]
size: P
risk: medio
human_review: obrigatoria
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md, seção 6 (B1, infraestrutura de testes: banco de teste e scripts/dump-test-schema.sh)"
write_scope:
  - tests/_data/schema.sql
  - tests/Support/Builders/FoodsGoldenMasterDatasetBuilder.php
  - tests/Integration/Foods/GoldenMaster/**
  - .agents/tasks/R1-fundacao/R1-TEST-03.md
read_only:
  - scripts/dump-test-schema.sh
  - app/migrations/**
  - app/modules/foods/models/**
forbidden:
  - app/**
  - composer.json
  - .github/**
acceptance:
  - "git diff -- tests/_data/schema.sql   (traz, no mínimo, a tabela food_request_item_accepted e food_request.status como VARCHAR(100); toda outra diferença está listada e justificada no Handoff)"
  - "composer test:integration   (passa inteira, sem o método alignSchemaWithProduction)"
  - "git grep -n alignSchemaWithProduction -- tests   (sem resultados)"
---

# R1-TEST-03: Regenerar tests/_data/schema.sql e remover o ajuste de schema do harness do golden master de foods

## Contexto
O `tests/_data/schema.sql` (R1-TEST-01, gerado por `scripts/dump-test-schema.sh` a partir do tenant `demo`) ficou defasado em relação à produção. O golden master de foods (R3-FOODS-01) esbarrou em duas diferenças:
- a tabela `food_request_item_accepted` não existe no `schema.sql` (a migration `app/migrations/old_migrations/2025-28-03_update_food_request_item/default.sql` a cria);
- `food_request.status` está como `ENUM('Em andamento','Finalizado')`, e a mesma migration o torna `VARCHAR(100)`.

Como o `schema.sql` estava fora do escopo do R3-FOODS-01, o harness (`FoodsGoldenMasterDatasetBuilder::alignSchemaWithProduction()`) aplica essas duas diferenças no `setUpBeforeClass`, de forma idempotente. Isso altera o banco de teste compartilhado, faz commit implícito (DDL) e faz a ordem de execução importar: uma classe de teste nova que precise da tabela e rode antes dessa falha num banco recém-criado pelo `schema.sql`. O CI aplica só as migrations da pasta da versão corrente (`app/migrations/<TAG_VERSION>/`), então a migration de `old_migrations` não chega ao banco de teste.

Decidido no **R3-FOODS-03** (2026-12-01): um card de infraestrutura próprio, antes do R3-FOODS-02, que passa a depender deste.

Este card pode revelar **outras** defasagens além das duas: o `schema.sql` foi gerado antes de várias migrations. Cada uma é listada no Handoff, e só entra o que corresponde ao schema real de produção.

## Objetivo
O `tests/_data/schema.sql` reflete o schema atual de produção, e o harness do golden master de foods não altera mais o banco de teste.

## Passos
1. Suba um banco `demo.tag.ong.br` com o schema atual de produção (estrutura da versão corrente com as migrations aplicadas, inclusive a de `old_migrations` de foods). **Não use dado de produção**: só a estrutura e as tabelas de referência que o script já exporta. Se o seu `demo` local estiver defasado, aplique as migrations pendentes com `composer migrate:dry` primeiro, e depois com `composer migrate`.
2. Rode `bash scripts/dump-test-schema.sh` (variáveis `MYSQL_CONTAINER`, `SOURCE_DB` e `OUTPUT_FILE` conforme o ambiente) e examine **todo** o `git diff -- tests/_data/schema.sql`. Esperado: a tabela `food_request_item_accepted` e `food_request.status` como `VARCHAR(100)`. Para cada diferença a mais, diga no Handoff de qual migration ela vem e se é legítima; se alguma for suspeita (dado, tabela de usuário), não a inclua.
3. Remova `alignSchemaWithProduction()` de `tests/Support/Builders/FoodsGoldenMasterDatasetBuilder.php` e a chamada em `tests/Integration/Foods/GoldenMaster/FoodsGoldenMasterTest.php` (`setUpBeforeClass`).
4. Recrie o banco de teste a partir do novo `schema.sql` (container `mysql-test`, que carrega o arquivo na criação) e rode a suíte inteira, **duas vezes**.
5. Confira que o job de integração do CI funciona com o novo schema (ele carrega `tests/_data/schema.sql` no banco `test.tag.ong.br`): o PR confirma.

## Fora de escopo
- Mudar `scripts/dump-test-schema.sh` (se ele precisar de ajuste, proponha um card).
- Corrigir testes de outros módulos que dependam do schema antigo: se algum quebrar, registre no Handoff.
- Aplicar migrations em ambiente real.

## Critérios de aceite
- [ ] O `schema.sql` tem `food_request_item_accepted` e `food_request.status` como `VARCHAR(100)`.
- [ ] Toda outra diferença do diff está listada no Handoff, com a migration de origem.
- [ ] `alignSchemaWithProduction` não existe mais em `tests/`.
- [ ] A suíte Unit e a Integration passam, duas vezes seguidas, no banco recriado a partir do novo schema.
- [ ] Nenhum dado de aluno, professor, usuário ou escola entrou no `schema.sql`.

## Como verificar
```bash
bash scripts/dump-test-schema.sh
git diff --stat -- tests/_data/schema.sql
git grep -n alignSchemaWithProduction -- tests          # sem resultados
composer test:unit && composer test:integration
composer test:integration -- --filter FoodsGoldenMaster   # 13 testes, snapshots iguais
git status --short tests/_data/foods                      # vazio
```

## Handoff
_Preenchido por quem executar._
