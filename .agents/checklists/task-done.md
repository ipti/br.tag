# Checklist: Task Done

Use this before closing implementation work.

- The change matches existing project architecture.
- New feature code was placed in a module when applicable.
- Commands and examples used repo-verified scripts where possible.
- User-visible claims are backed by code references or test evidence.
- Relevant verification was run or explicitly reported as skipped.
- If SASS changed, `composer run sass:build` was considered.
- If behavior changed, correlated flows were at least reviewed.
- If routing or module structure changed, menus/layouts and legacy `?r=` references were considered.

## Cards do backlog (`.agents/tasks/`)

- The work was done in an isolated worktree (`task/<ID>`), not in the shared main checkout.
- The card `Handoff` is filled in: what changed, decisions, gates (command and result), pendencies, risks.
- Anything that could not be run is listed as **not verified**, never as passed.
- `status: concluido` is set in the PR itself (no separate status PR).
- Any `write_scope` amendment is recorded in the Handoff with the reason and who approved it.
- Every changed snapshot is listed in the Handoff, with what changed and who approved it.
- Browser tests ran in the disposable E2E stack, never against the development stack, and the stack was torn down.
- After the merge: worktree and local branch removed (only if the PR is merged and the worktree is clean).
