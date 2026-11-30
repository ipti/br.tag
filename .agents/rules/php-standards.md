---
trigger: always_on
---

# PHP Standards and Quality

Use repo-verified commands and Yii 1.1 patterns that match TAG's current architecture.

## Preferred verification commands

Prefer Composer scripts when they exist:
- Format check: `composer run lint`
- Auto-fix formatting: `composer run fix`
- Static analysis: `composer run analyse`
- PHPMD: `composer run mess`
- PHPUnit tests: `composer run test` (all suites), `composer run test:unit`, `composer run test:integration`

These scripts already encode the expected Docker container usage.

## Test command reality

- `composer run test` maps to `docker exec tag-app ./vendor/bin/phpunit`. The Integration suite needs the `tag-app` container and the test database (card R1-TEST-01).
- Browser E2E is Playwright only (`tests/e2e/`, workflow `e2e.yml`); it is not part of `composer run test`.
- Do not promise a command will run successfully unless the container and database it needs are available.

## PHP and Yii conventions

- Runtime target is PHP 8.3, but coding style must stay compatible with the repo's Yii 1.1 architecture.
- Keep controllers thin.
- Put business rules in models, services, or domain-oriented classes.
- Views should render data, not query or decide business rules.
- Use parameter binding in SQL and criteria objects where feasible.
- Reuse existing helpers and widget patterns before inventing parallel abstractions.

## New feature placement

- New features belong in `app/modules/<module_name>/`.
- Avoid adding new root controllers in `app/controllers/`.
- If a model is shared broadly across modules, keep it where current architecture expects it.
- Do not move shared root models into a module just to satisfy an abstract purity rule.

## Change discipline

Before introducing a new pattern:
1. Search the module or nearby domain for an existing implementation.
2. Match local conventions first.
3. Only generalize after verifying repeated usage.

## Definition of done for PHP work

For meaningful PHP changes, Codex should try to leave the branch in a state where:
- formatting is valid
- static analysis is considered
- affected flows were reviewed or tested

If a check could not be run, say so explicitly in the final report.
