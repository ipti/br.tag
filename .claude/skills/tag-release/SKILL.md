---
name: tag-release
description: >-
  Prepara releases, patches e PRs no TAG alinhando versão em config.php, CHANGELOG.md,
  lista de migrations e resumo de PR. Use ao preparar release, deploy ou pull request.
---

# Skill: Release (`tag-release`)

## When to use

Use this when preparing a release, deploy, or release-like patch.

## Inputs

- Target version (`TAG_VERSION` in `config.php`), shipped changes, and any SQL migrations under `app/migrations/`.

## Core expectations

- version aligned with `config.php`
- changelog updated in user-facing language
- migrations listed explicitly when present

## Steps

1. Confirm target version in `config.php`.
2. Update `CHANGELOG.md` with user-facing language.
3. List migrations involved, if any.
4. Prepare the PR information expected by `.github/pull_request_template.md`:
   - motivation
   - high-level changes
   - prerequisites
   - test flow
   - migrations used
5. Run relevant quality checks (`tag-code-quality`).
6. Prepare branch, commit, and PR workflow only if requested.

## Do not touch

- Do not invent missing test evidence in the PR summary.
- Do not push, tag, or merge automatically unless explicitly requested.

## Verify

- version bump matches release intent
- changelog reflects actual shipped changes
- migration list is explicit
- PR summary can be filled without inventing missing test evidence
- apply `.agents/checklists/pr-review.md`
