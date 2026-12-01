---
id: R1-TEST-03
title: "Regenerar tests/_data/schema.sql e remover o ajuste de schema do harness do golden master de foods"
release: R1
module: plataforma
type: testes
skill: tag-task-runner
agents: [tag-qa, tag-plan-guardian]
status: concluido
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
- [x] O `schema.sql` tem `food_request_item_accepted` e `food_request.status` como `VARCHAR(100)`.
- [x] Toda outra diferença do diff está listada no Handoff, com a migration de origem.
- [x] `alignSchemaWithProduction` não existe mais em `tests/`.
- [x] A suíte Unit e a Integration passam, duas vezes seguidas, no banco recriado a partir do novo schema.
- [x] Nenhum dado de aluno, professor, usuário ou escola entrou no `schema.sql`.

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
### Feito
- `tests/_data/schema.sql` regenerado com `scripts/dump-test-schema.sh` (4401 → 4595 linhas, +219 e −25 no diff real). O script rodou contra um MySQL 8.0 descartável (`mysql-r1test03`, `--sql_mode=""`) carregado com o `schema.sql` anterior e com as migrations pendentes aplicadas em ordem; **nenhum banco do ambiente de desenvolvimento foi tocado**.
- O ajuste de schema do harness (`FoodsGoldenMasterDatasetBuilder::alignSchemaWithProduction()` e a chamada em `FoodsGoldenMasterTest::setUpBeforeClass`) foi removido; o README do golden master foi atualizado.

### Como achei o que estava defasado
O `schema.sql` foi gerado em 2026-11-30 do `demo` local, que não tinha as migrations mais recentes. Não existe controle de migrations aplicadas, então usei uma heurística (script em PHP, só leitura): para cada `.sql` de `app/migrations/**`, conferi se as tabelas criadas e as colunas adicionadas existem no `schema.sql`. Sinalizou 19 arquivos. Os recentes (a partir da 3.13.27) e o de foods de `old_migrations` são drift real; os antigos (por exemplo `farmer_foods`, de 2024, e `3.3.0`) apontam objetos que depois foram renomeados ou substituídos, e o dump do `demo` (o banco real) é a fonte de verdade deles, então **não** foram aplicados.

### Migrations aplicadas (nesta ordem, todas sem erro)
1. `old_migrations/2025-28-03_update_food_request_item/default.sql`
2. `3.13.27/v3.13.27_create_food_expiration_alert_group.sql` e `3.13.28/v3.13.28_food_expiration_alert_per_school.sql` (não alteraram o dump: o `schema.sql` já os refletia)
3. `3.14.22/add_macete_lesson_plan_code.sql`, `3.14.23/add_school_territory_context.sql`, `3.14.24/macete_lesson_plan_templates.sql`, `3.14.24/macete_lesson_record_drop_status.sql`, `3.14.25/macete_lesson_plan_adaptations.sql`, `3.14.26/inventory_quotation.sql`, `3.14.27/macete_module_flag.sql`
4. `3.15.26/3.15.26.sql`

Ficaram **de fora** de propósito: `3.13.29` (dados de um município: `INSERT`/`UPDATE` em `grade_*`), `3.14.28` (dados de notas) e `3.13.18` (só `UPDATE` de `edcenso_stage_vs_modality.unified_frequency`): não mudam estrutura.

**Migrations estruturais de 3.13.x e 3.14.x que conferi e já estavam refletidas no `schema.sql`** (por isso não foram aplicadas): `3.13.0` (view `studentsfile` com `cns`), `3.13.13` e `3.13.14` (censo 2026 e `classroom.organization_form`), `3.13.20` (`MODIFY height`), `3.13.21` (`food_inventory.supplier`), `3.13.25` (`student_food_allergy` e a view), e `3.14.20` e `3.14.21` (macete, substituídas pela consolidação `3.15.26`). Conferência feita pelo Guardião, arquivo a arquivo.

### Toda diferença do diff, com a migration de origem
| Mudança no `schema.sql` | Migration |
|---|---|
| `food_request.status`: `ENUM('Em andamento','Finalizado')` → `VARCHAR(100)` | `old_migrations/2025-28-03_update_food_request_item` |
| Tabela nova `food_request_item_accepted` (com FKs) | idem |
| Tabelas novas `inventory_supplier`, `inventory_quotation`, `inventory_quotation_item` | `3.14.26` |
| Tabelas novas `macete_lesson_plan_template`, `_template_ability`, `_template_resource`, `_template_section`, `_template_stage` e `macete_lesson_material_template` | `3.14.24/macete_lesson_plan_templates`; a coluna `school_year` e o índice `idx_macete_lpt_school_year` de `macete_lesson_plan_template` vêm da `3.15.26` (consolidação), e `adaptations`, da `3.14.25` |
| `macete_lesson_plan`: colunas novas `code`, `origin_template_fk`, `adaptations`, índices `idx_macete_lesson_plan_code` e `idx_macete_lesson_plan_origin_template`; coluna `status` **removida** | `3.14.22`, `3.14.24/macete_lesson_plan_templates` (o `DROP COLUMN status`, linha 143) e `3.14.25` |
| `macete_lesson_record`: coluna `status` **removida** | `3.14.24/macete_lesson_record_drop_status` |
| `school_identification`: coluna nova `territory_context` | `3.14.23` |
| Dados de `auth_item`: linhas novas `FEAT_INVENTORY_QUOTATION`, `FEAT_INVENTORY_SUPPLIER` e `TASK_MACETE` | `3.14.26` e `3.14.27` |
| Anotações `CHARACTER SET utf8mb4` repetidas em colunas das tabelas `macete_*` | só formatação do `mysqldump` (colunas existentes, sem mudança de tipo) |

As remoções (`status` de `macete_lesson_plan` e de `macete_lesson_record`) são **legítimas**: são as da migration 3.14.24, e o código novo do módulo já não usa essas colunas.

### Gates
| Comando (stack descartável, imagem dev, banco criado a partir do novo `schema.sql`) | Resultado |
|---|---|
| `bash scripts/dump-test-schema.sh` (com `MYSQL_CONTAINER=mysql-r1test03`) | "Schema de teste gerado com sucesso" |
| Banco de teste recriado a partir do novo arquivo | 190 tabelas (antes 180); `food_request.status` é `varchar(100)` |
| `phpunit --testsuite Integration`, duas vezes seguidas | OK nas duas: 96 testes, 214 asserts, 10 incompletos (os mesmos de antes) |
| `phpunit --testsuite Unit` | OK: 139 testes |
| `phpunit --filter FoodsGoldenMaster` | OK: 13 testes, 39 asserts; `git status --short tests/_data/foods` vazio (snapshots iguais) |
| `git grep -n alignSchemaWithProduction -- tests` | Sem resultados |
| `php-cs-fixer --dry-run` (`.php-cs-fixer.src.php` e `.php-cs-fixer.dist.php`) e `parallel-lint` nos arquivos alterados | Sem diferenças |
| Tabelas com `INSERT` no `schema.sql` | Só `edcenso_*`, `auth_item`, `auth_item_child` e `grade_calculation` (nenhum dado de aluno, professor, usuário ou escola) |

### Decisões
- Apliquei só as migrations de **estrutura**; as de dados ficaram de fora (acima).
- Não alterei `scripts/dump-test-schema.sh`.

### Pendências e issues sugeridas
- **Não há registro de migrations aplicadas.** Isso obriga a heurística acima, que só vê tabelas e colunas novas (não vê `MODIFY`, índices nem dados). A próxima pessoa que mexer no `schema.sql` deve repetir a checagem. Vale um card para a infraestrutura registrar a versão do schema do `demo` no cabeçalho do dump.
- O dump novo foi feito a partir do `schema.sql` antigo mais as migrations, e não de um banco de produção real: se produção tiver drift que o repositório não descreve, ele não aparece aqui.
- **O CI ainda precisa confirmar** o job de integração com o novo schema (ele carrega o arquivo em `test.tag.ong.br`); o PR confirma.

### Riscos
- Baixo para produção (só arquivo de teste). Para os testes: qualquer teste que dependesse do schema antigo (por exemplo, da coluna `macete_lesson_plan.status`) passa a falhar; a suíte Unit e a Integration rodaram inteiras e passaram.
- **Rollback:** reverter o commit da branch `task/R1-TEST-03` (restaura o `schema.sql` e o ajuste do harness).
