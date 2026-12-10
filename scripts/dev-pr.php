<?php

/**
 * composer dev:pr [PR number | branch] [--no-serve]
 *
 * Puts this checkout on a pull request's branch and rebuilds the local environment the way
 * `composer dev:local` does (Docker database, anonymised production copy, serve on :8000).
 *
 * - No argument: stays on the current branch and only refreshes it.
 * - A branch that is checked out in a worktree (.claude/worktrees/...) is taken over: the
 *   worktree is removed first, but only when it has no uncommitted or unpushed work.
 * - Refuses when this checkout has uncommitted changes: nothing is stashed or thrown away.
 * - Already serving on :8000 (PhpStorm's "Local" run configuration)? That server keeps running
 *   and picks up the new code; otherwise the server is started here, like dev:local.
 */

const PORT = 8000;

chdir(dirname(__DIR__));

$args = array_slice($argv, 1);
$serve = ! in_array('--no-serve', $args, true);
$target = array_values(array_filter($args, fn ($arg) => ! str_starts_with($arg, '--')))[0] ?? null;

if (output('git status --porcelain --untracked-files=no') !== '') {
    fail('This checkout has uncommitted changes. Commit or stash them first.');
}

$branch = match (true) {
    $target === null => output('git branch --show-current'),
    ctype_digit($target) => output('gh pr view '.$target.' --json headRefName -q .headRefName'),
    default => $target,
};

if ($branch === '') {
    fail('Not on a branch (detached HEAD). Name a PR number or branch.');
}

step("Branch {$branch}");
if (exitCode('git fetch origin '.escapeshellarg($branch)) !== 0) {
    fail("origin has no branch {$branch}: push it first, or check the name.");
}
releaseWorktree($branch);

if (output('git branch --show-current') !== $branch) {
    $exists = exitCode('git show-ref --verify --quiet '.escapeshellarg("refs/heads/{$branch}")) === 0;
    run($exists ? 'git switch '.escapeshellarg($branch) : 'git switch --track '.escapeshellarg("origin/{$branch}"));
}
if (exitCode('git merge --ff-only '.escapeshellarg("origin/{$branch}")) !== 0) {
    fail("Local {$branch} has diverged from origin/{$branch}. Sort that out first.");
}

step('Dependencies');
run('composer install --no-interaction');

step('Database (anonymised production copy)');
putenv('APP_ENV=local');
run('docker compose up -d --wait');
run('php artisan db:pull-production --force');

if (portInUse(PORT)) {
    step('Done: the server already running on http://localhost:'.PORT.' now serves '.$branch.'.');
} elseif ($serve) {
    step("Serving {$branch} on http://localhost:".PORT);
    run('php artisan serve --port='.PORT);
} else {
    step("Done: {$branch} is ready. Start the server with composer dev:local or PhpStorm's Local run configuration.");
}

/** A branch can be checked out in one place only: take it back from its worktree, if it's safe to. */
function releaseWorktree(string $branch): void
{
    $main = realpath(getcwd());

    foreach (preg_split('/\R\R/', trim(output('git worktree list --porcelain'))) as $block) {
        if (! preg_match('/^worktree (.+)$/m', $block, $path) || ! preg_match('/^branch refs\/heads\/'.preg_quote($branch, '/').'$/m', $block)) {
            continue;
        }
        $path = trim($path[1]);
        if (realpath($path) === $main) {
            return;
        }

        $dir = escapeshellarg($path);
        if (output("git -C {$dir} status --porcelain") !== '') {
            fail("{$branch} is checked out in {$path} with uncommitted changes. Commit and push them first.");
        }
        if (exitCode("git -C {$dir} rev-parse --verify --quiet @{u}") !== 0 || output("git -C {$dir} rev-list --count @{u}..HEAD") !== '0') {
            fail("{$branch} in {$path} has commits that are not pushed. Push them first.");
        }

        step("Removing worktree {$path}");
        run("git worktree remove {$dir}");
        run('git worktree prune');
    }
}

function portInUse(int $port): bool
{
    $socket = @fsockopen('127.0.0.1', $port, $errno, $error, 0.5);
    if ($socket === false) {
        return false;
    }
    fclose($socket);

    return true;
}

function run(string $command): void
{
    passthru($command, $code);
    if ($code !== 0) {
        fail("Failed ({$code}): {$command}");
    }
}

function output(string $command): string
{
    exec($command.' 2>'.(PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'), $lines, $code);

    return $code === 0 ? trim(implode("\n", $lines)) : '';
}

function exitCode(string $command): int
{
    exec($command.' 2>'.(PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'), $lines, $code);

    return $code;
}

function step(string $message): void
{
    fwrite(STDOUT, PHP_EOL."==> {$message}".PHP_EOL);
}

function fail(string $message): never
{
    fwrite(STDERR, PHP_EOL."dev:pr: {$message}".PHP_EOL);
    exit(1);
}
