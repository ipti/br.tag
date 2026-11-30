---
name: tag-code-quality
description: >-
  Executa a verificação de qualidade de código do TAG na ordem recomendada
  (lint, analyse, mess, test e build SASS quando aplicável). Use após alterações relevantes de código.
---

# Skill: Code Quality (`tag-code-quality`)

## When to use

Use this after meaningful code changes.

## Inputs

- Changed files or branch to validate.
- Running local Docker environment (`tag-app`) when running Composer Dockerized scripts.

## Goal

Run the cheapest relevant verification first, then escalate only if needed.

## Default order

1. `composer run lint`
2. `composer run analyse`
3. `composer run mess`
4. `composer run test`

If styles changed, also run `composer run sass:build`.

## Environment notes

- `lint`, `analyse`, and `mess` already route through Dockerized commands in `composer.json`.
- `test` runs PHPUnit inside the `tag-app` container (the Integration suite also needs the test database).
- Browser E2E is Playwright (`tests/e2e/`) and is not part of `composer run test`.
- If a suite could not run, say that clearly instead of implying full verification.

## Heuristics

- If only SASS changed, run `composer run sass:build` and validate impacted pages.
- If only docs changed, code-quality commands may be skipped.
- If a command is too expensive or blocked by environment, report that clearly.

## Do not touch

- Do not weaken static analysis configs, baselines, or tests to force a green check.
- Do not claim a check passed if it could not be executed.

## Output expectation (Verify)

Before closing work, summarize:
- what was run
- what passed
- what could not be run
