---
name: tag-database-migration
description: >-
  Cria e valida migrations SQL do TAG sob app/migrations/ usando SqlMigrationCommand
  com dry-run prévio e SQL idempotente. Use quando forem necessárias alterações de schema ou dados SQL.
---

# Skill: Database Migration (`tag-database-migration`)

## When to use

Use this when schema or seed-like SQL changes are required.

## Inputs

- Target schema or seed change and current `TAG_VERSION` in `config.php`.
- Nearby migration files in `app/migrations/` to match the active release convention.

## Steps

1. Check `TAG_VERSION` in `config.php`.
2. Inspect nearby files in `app/migrations/` and match the active naming/layout pattern. Do not assume a single migration naming convention; inspect nearby files first.
3. Create or update the SQL migration file.
4. Prefer idempotent SQL when possible.
5. Run a dry-run path first when practical:
   - `composer run migrate:dry <path-to-sql> -- --dry-run`
6. If execution is required and approved:
   - `composer run migrate <path-to-sql>`

## Do not touch / Avoid

- inventing a migration naming convention without checking nearby files
- manual production SQL outside the migration path
- unsafe `DELETE` statements without `WHERE` filters
- irreversible destructive statements unless explicitly required

## Verify

- Confirm the file path is correct for the repo's current release organization.
- Mention whether dry-run (`composer run migrate:dry <path-to-sql> -- --dry-run`) was executed.
- Mention whether actual execution (`composer run migrate <path-to-sql>`) was intentionally skipped.
- If the migration affects UI forms or reports, point to the follow-up test surfaces that should validate the new column or table.
