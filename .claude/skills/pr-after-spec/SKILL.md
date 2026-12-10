---
name: pr-after-spec
description: Use when the implementation of a spec or plan in gouwwaas.be is finished and the suite is green, at the point where superpowers:finishing-a-development-branch would ask "What would you like to do?" (merge locally / push and create a PR / keep the branch).
---

# PR after a finished spec

## Rule

In this repo, a finished spec always ends in a pull request. Don't ask how to integrate. The
user decided this once: `main` is protected (every change goes through a PR, and merging deploys
to production), so the answer is always "push and create a PR".

When the work for a spec or plan is done:

1. Run the full suite (`php artisan test`). If it fails, report the failures and stop: no PR.
2. Push the feature branch: `git push -u origin <branch>`.
3. Open the PR against `main` with `gh pr create`. In the body, cover what changed and why,
   link the spec and plan under `docs/superpowers/`, give the test result, and list anything
   not verified (for example "not checked in a browser"). End with the attribution line.
4. Put the user's main checkout on the PR's branch, ready to try out:
   `php scripts/dev-pr.php <PR number> --no-serve`, run from the main checkout
   (`C:/Users/robin/PhpstormProjects/gouwwaas.be`). It removes the spec's worktree (only when
   everything in it is committed and pushed), switches the checkout, runs `composer install` and
   rebuilds the local database like `composer dev:local`. A server already running on :8000
   picks up the new code. If the script refuses (for example uncommitted changes in the main
   checkout), don't work around it: report why and leave the checkout as it is.
5. Report the PR URL, which branch the checkout is on now, the rulings and the deferred minors.
   Don't ask a merge/PR/keep question.

This replaces step 4 ("Present Options") of superpowers:finishing-a-development-branch for this
repo. Its other steps still apply.

## When to ask after all

- The user said something else for this piece of work in the current conversation (keep the
  branch, merge locally, don't push yet).
- You are on `main` or a detached HEAD. Create a branch first; ask only if it's unclear which
  commits belong to it.
- The push is rejected. Investigate; never force-push without being asked.

## Never

- Merge the PR yourself.
- Push to `main` directly.
