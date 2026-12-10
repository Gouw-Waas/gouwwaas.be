---
name: worktree-per-spec
description: Use when starting work on a new spec, feature or fix in gouwwaas.be: before the first commit (the design doc included), before superpowers:writing-plans or superpowers:executing-plans, and whenever superpowers:using-git-worktrees asks whether to create a worktree.
---

# One worktree per spec

## Rule

Every spec gets its own git worktree and branch, created from `origin/main`. Never write or commit
a spec's design doc, plan or code in the main checkout (`C:/Users/robin/PhpstormProjects/gouwwaas.be`).
The main checkout belongs to the user: they have it open in PhpStorm on their own branch, and
switching it or committing there gets in their way.

Do this without asking. The user decided it once for this repo.

## Steps

At the start of a new spec, before the first commit:

1. `git fetch origin main`
2. Create the worktree under `.claude/worktrees/` (already excluded in `.git/info/exclude`), with
   a branch named after the topic:
   `git worktree add .claude/worktrees/<topic> -b feature/<topic> origin/main`
   (`fix/<topic>` for a bug fix, `chore/<topic>` for tooling). If the harness offers a worktree
   tool (EnterWorktree), use it with the same branch name and base.
3. Work from the worktree from then on: every file path and every command uses
   `.claude/worktrees/<topic>`.
4. Make it runnable: `composer install --no-interaction` in the worktree. The tests need
   nothing else (phpunit.xml sets the app key and an in-memory sqlite database). Copy
   `.env.local` only if you have to run the app itself, never `.env.prod`.
5. Check the baseline: `php artisan test` passes before you change anything. If it doesn't,
   report that before starting.

Brainstorming questions and reading code may happen before the worktree exists. The worktree
must exist before anything is written.

## After the PR

Once the PR is open, the `pr-after-spec` skill moves the branch to the main checkout
(`scripts/dev-pr.php` removes the worktree), because the user wants to try the PR there. From then
on, review fixes for that PR happen in the main checkout on that branch: it is checked out there
at the user's request. A worktree that is still there (the PR wasn't opened yet) is where work on
the spec continues: `git worktree list`.

Never `git worktree remove --force` on your own: if removal is refused because of uncommitted
files, show them to the user.

## When to ask after all

- The user said to work in the main checkout for this piece of work.
- The user asks for a small change on the branch that is already checked out (like adding to
  an open PR's branch): that's not a new spec, so work where they said.
