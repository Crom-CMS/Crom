<?php

declare(strict_types=1);

namespace Crom\Git;

use Crom\Content\User;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\Process\Exception\ProcessFailedException;

/**
 * Git status / commit / push / pull with tracked-path staging and push safety.
 */
class GitManager
{
    /** @var list<PendingChange> */
    private array $queue = [];

    private bool $terminatingRegistered = false;

    public function __construct(
        private readonly GitEnvironment $environment,
        private readonly GitProcess $process,
        private readonly GitPaths $paths,
        private readonly GitLock $lock,
        private readonly GitLog $log,
    ) {}

    public function enabled(): bool
    {
        return (bool) config('crom.git.enabled', false)
            && $this->environment->available();
    }

    public function unavailableReason(): ?string
    {
        if (! (bool) config('crom.git.enabled', false)) {
            return __('Git integration is disabled. Enable it in Settings → Advanced or set CROM_GIT=true.');
        }

        return $this->environment->disableReason();
    }

    /**
     * Whether any content repository uses the database driver (not tracked by Git).
     *
     * @return list<string>
     */
    public function databaseStoredHandles(): array
    {
        $keys = ['entries', 'globals', 'navigation', 'taxonomies', 'terms', 'collections', 'settings', 'assets'];
        $db = [];
        foreach ($keys as $key) {
            $driver = config("crom.storage.{$key}") ?: config('crom.storage.default', 'file');
            if ($driver === 'database') {
                $db[] = $key;
            }
        }

        return $db;
    }

    public function queue(PendingChange $change): void
    {
        if (! $this->enabled() || ! (bool) config('crom.git.auto_commit', true)) {
            return;
        }

        $this->queue[] = $change;
        $this->registerTerminating();
    }

    /**
     * @return list<PendingChange>
     */
    public function queued(): array
    {
        return $this->queue;
    }

    public function flushQueue(): void
    {
        if ($this->queue === []) {
            return;
        }

        $changes = $this->queue;
        $this->queue = [];

        try {
            $message = $this->composeMessage($changes);
            $result = $this->commit($message, fromQueue: true);
            if ($result['committed'] && (bool) config('crom.git.auto_push', false)) {
                $this->push();
            }
        } catch (\Throwable $e) {
            $this->log->error($e->getMessage());
            // Never bubble to the visitor.
        }
    }

    /**
     * @return array{
     *     available: bool,
     *     enabled: bool,
     *     reason: ?string,
     *     branch: ?string,
     *     ahead: int,
     *     behind: int,
     *     dirty: list<array{path: string, status: string}>,
     *     commits: list<array{hash: string, short: string, message: string, author: string, date: string}>,
     *     database_handles: list<string>,
     *     alert: ?array{at: string, level: string, message: string},
     *     log: list<array{at: string, level: string, message: string}>
     * }
     */
    public function dashboard(): array
    {
        $base = [
            'available' => $this->environment->available(),
            'enabled' => (bool) config('crom.git.enabled', false),
            'reason' => $this->unavailableReason(),
            'branch' => null,
            'ahead' => 0,
            'behind' => 0,
            'dirty' => [],
            'commits' => [],
            'database_handles' => $this->databaseStoredHandles(),
            'alert' => $this->log->latestAlert(),
            'log' => $this->log->all(30),
        ];

        if (! $this->environment->available() || ! $this->isRepo()) {
            if ($this->environment->available() && ! $this->isRepo()) {
                $base['reason'] = __('No Git repository was found at :path.', ['path' => $this->paths->repoPath()]);
            }

            return $base;
        }

        try {
            $base['branch'] = $this->currentBranch();
            $base['dirty'] = $this->changedFiles();
            $base['commits'] = $this->recentCommits(15);
            [$ahead, $behind] = $this->aheadBehind();
            $base['ahead'] = $ahead;
            $base['behind'] = $behind;
        } catch (\Throwable $e) {
            $this->log->error($e->getMessage());
            $base['alert'] = $this->log->latestAlert();
            $base['log'] = $this->log->all(30);
        }

        return $base;
    }

    public function isRepo(): bool
    {
        if (! $this->environment->available()) {
            return false;
        }

        $path = $this->paths->repoPath();
        if (! is_dir($path)) {
            return false;
        }

        $process = $this->process->run(['rev-parse', '--is-inside-work-tree'], $path);

        return $process->isSuccessful() && trim($process->getOutput()) === 'true';
    }

    public function currentBranch(): ?string
    {
        $process = $this->process->run(['rev-parse', '--abbrev-ref', 'HEAD']);
        if (! $process->isSuccessful()) {
            return null;
        }

        $name = trim($process->getOutput());

        return $name === 'HEAD' ? null : $name;
    }

    /**
     * @return list<array{path: string, status: string}>
     */
    public function changedFiles(): array
    {
        $tracked = $this->paths->tracked();
        if ($tracked === []) {
            return [];
        }

        $process = $this->process->run(array_merge(['status', '--porcelain', '-uall', '--'], $tracked));
        if (! $process->isSuccessful()) {
            return [];
        }

        $rows = [];
        foreach (preg_split('/\R/', trim($process->getOutput())) ?: [] as $line) {
            if ($line === '') {
                continue;
            }
            $status = trim(substr($line, 0, 2));
            $path = trim(substr($line, 3));
            if (str_contains($path, ' -> ')) {
                $path = trim(explode(' -> ', $path, 2)[1]);
            }
            $path = trim($path, '"');
            if (! $this->paths->isTracked($path)) {
                continue;
            }
            $rows[] = ['path' => $path, 'status' => $status];
        }

        return $rows;
    }

    /**
     * @return list<array{hash: string, short: string, message: string, author: string, date: string}>
     */
    public function recentCommits(int $limit = 15): array
    {
        $format = '%H%x09%h%x09%s%x09%an%x09%cI';
        $process = $this->process->run(['log', '-n', (string) $limit, '--pretty=format:'.$format]);
        if (! $process->isSuccessful()) {
            return [];
        }

        $out = [];
        foreach (preg_split('/\R/', trim($process->getOutput())) ?: [] as $line) {
            if ($line === '') {
                continue;
            }
            $parts = explode("\t", $line, 5);
            if (count($parts) < 5) {
                continue;
            }
            $out[] = [
                'hash' => $parts[0],
                'short' => $parts[1],
                'message' => $parts[2],
                'author' => $parts[3],
                'date' => $parts[4],
            ];
        }

        return $out;
    }

    /**
     * @return array{0: int, 1: int}
     */
    public function aheadBehind(): array
    {
        $remote = (string) config('crom.git.remote', 'origin');
        $branch = $this->pushBranch();
        $upstream = $remote.'/'.$branch;

        // Use existing remote-tracking refs; push/pull perform fetch.
        $process = $this->process->run(['rev-list', '--left-right', '--count', 'HEAD...'.$upstream]);
        if (! $process->isSuccessful()) {
            return [0, 0];
        }

        $parts = preg_split('/\s+/', trim($process->getOutput())) ?: [];

        return [(int) ($parts[0] ?? 0), (int) ($parts[1] ?? 0)];
    }

    /**
     * @return array{committed: bool, message: ?string, hash: ?string}
     */
    public function commit(?string $message = null, bool $fromQueue = false): array
    {
        if (! $this->environment->available()) {
            throw new \RuntimeException($this->environment->disableReason() ?? 'Git unavailable');
        }
        if (! (bool) config('crom.git.enabled', false)) {
            throw new \RuntimeException('Git integration is disabled.');
        }

        if (! $this->lock->acquire()) {
            throw new \RuntimeException(__('Another Git operation is already running. Try again in a moment.'));
        }

        try {
            $this->ensureCleanHeadState();

            $files = $this->changedFiles();
            if ($files === []) {
                return ['committed' => false, 'message' => null, 'hash' => null];
            }

            $paths = array_column($files, 'path');
            $secrets = $this->paths->findSecrets($paths);
            if ($secrets !== []) {
                $msg = __('Refused to commit secret-looking files: :files', ['files' => implode(', ', $secrets)]);
                $this->log->error($msg);
                throw new \RuntimeException($msg);
            }

            // Stage only tracked paths (never .env, storage, vendor, caches, uploads outside paths).
            $tracked = $this->paths->tracked();
            $add = $this->process->run(array_merge(['add', '--'], $tracked));
            if (! $add->isSuccessful()) {
                throw new \RuntimeException(trim($add->getErrorOutput() ?: $add->getOutput()) ?: 'git add failed');
            }

            // Re-check index for secrets that somehow got staged.
            $staged = $this->stagedPaths();
            $secrets = $this->paths->findSecrets($staged);
            if ($secrets !== []) {
                $this->process->run(['reset', 'HEAD', '--'], $this->paths->repoPath());
                $msg = __('Refused to commit secret-looking files: :files', ['files' => implode(', ', $secrets)]);
                $this->log->error($msg);
                throw new \RuntimeException($msg);
            }

            if ($staged === []) {
                return ['committed' => false, 'message' => null, 'hash' => null];
            }

            $message = trim((string) ($message ?: $this->defaultMessage()));
            if ($message === '') {
                $message = 'Update content';
            }

            [$name, $email] = $this->commitIdentity();
            $env = [
                'GIT_AUTHOR_NAME' => $name,
                'GIT_AUTHOR_EMAIL' => $email,
                'GIT_COMMITTER_NAME' => $name,
                'GIT_COMMITTER_EMAIL' => $email,
            ];

            $commit = $this->process->run(['commit', '-m', $message], env: $env);
            if (! $commit->isSuccessful()) {
                $err = trim($commit->getErrorOutput() ?: $commit->getOutput());
                // Nothing to commit after add (race) is fine.
                if (str_contains(strtolower($err), 'nothing to commit')) {
                    return ['committed' => false, 'message' => null, 'hash' => null];
                }
                throw new \RuntimeException($err !== '' ? $err : 'git commit failed');
            }

            $hash = $this->process->output(['rev-parse', 'HEAD']);

            return ['committed' => true, 'message' => $message, 'hash' => $hash];
        } finally {
            $this->lock->release();
        }
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function push(): array
    {
        if (! $this->environment->available() || ! (bool) config('crom.git.enabled', false)) {
            throw new \RuntimeException($this->unavailableReason() ?? 'Git unavailable');
        }

        if (! $this->lock->acquire()) {
            throw new \RuntimeException(__('Another Git operation is already running. Try again in a moment.'));
        }

        $remote = (string) config('crom.git.remote', 'origin');
        $target = $this->pushBranch();
        $startingBranch = $this->currentBranch();

        try {
            $this->ensureCleanHeadState();

            // Fetch + rebase onto the remote branch before pushing.
            $fetch = $this->process->run(['fetch', $remote, $target], timeout: 120);
            if (! $fetch->isSuccessful()) {
                // Remote branch may not exist yet — try a plain fetch.
                $this->process->run(['fetch', $remote], timeout: 120);
            }

            $upstreamRef = $remote.'/'.$target;
            $hasUpstream = $this->process->run(['rev-parse', '--verify', $upstreamRef])->isSuccessful();

            if ($hasUpstream) {
                $rebase = $this->process->run(['rebase', $upstreamRef]);
                if (! $rebase->isSuccessful()) {
                    $this->abortRebaseSafely($startingBranch);
                    $msg = __('Push aborted: rebase onto :ref conflicted. Your local commit was kept. Pull or resolve on a developer machine, then push again from Tools → Git.', ['ref' => $upstreamRef]);
                    $this->log->warning($msg, ['remote' => $remote, 'branch' => $target]);
                    throw new \RuntimeException($msg);
                }
            }

            $refspec = 'HEAD:'.$target;
            $push = $this->process->run(['push', $remote, $refspec], timeout: 120);
            if (! $push->isSuccessful()) {
                $err = trim($push->getErrorOutput() ?: $push->getOutput()) ?: 'git push failed';
                $this->log->error($err);
                throw new \RuntimeException($err);
            }

            $this->ensureCleanHeadState();
            if ($startingBranch && $this->currentBranch() !== $startingBranch) {
                $this->process->run(['checkout', $startingBranch]);
            }

            $ok = __('Pushed to :remote :branch.', ['remote' => $remote, 'branch' => $target]);
            $this->log->info($ok);

            return ['ok' => true, 'message' => $ok];
        } finally {
            $this->lock->release();
        }
    }

    /**
     * Fast-forward only pull.
     *
     * @return array{ok: bool, message: string}
     */
    public function pull(): array
    {
        if (! $this->environment->available() || ! (bool) config('crom.git.enabled', false)) {
            throw new \RuntimeException($this->unavailableReason() ?? 'Git unavailable');
        }

        if (! $this->lock->acquire()) {
            throw new \RuntimeException(__('Another Git operation is already running. Try again in a moment.'));
        }

        $remote = (string) config('crom.git.remote', 'origin');
        $branch = $this->pushBranch();

        try {
            $this->ensureCleanHeadState();
            $pull = $this->process->run(['pull', '--ff-only', $remote, $branch], timeout: 120);
            if (! $pull->isSuccessful()) {
                $err = trim($pull->getErrorOutput() ?: $pull->getOutput()) ?: 'git pull --ff-only failed';
                $this->log->error($err);
                throw new \RuntimeException($err);
            }

            $this->ensureCleanHeadState();
            $ok = __('Pulled (fast-forward) from :remote/:branch.', ['remote' => $remote, 'branch' => $branch]);
            $this->log->info($ok);

            return ['ok' => true, 'message' => $ok];
        } finally {
            $this->lock->release();
        }
    }

    public function messageTemplate(): string
    {
        return (string) config('crom.git.message', '{action} {type} "{title}" by {user}');
    }

    /**
     * @param  list<PendingChange>  $changes
     */
    public function composeMessage(array $changes): string
    {
        $template = $this->messageTemplate();
        if (count($changes) === 1) {
            return $changes[0]->message($template);
        }

        $user = $changes[0]->user ?? 'system';
        $lines = array_map(fn (PendingChange $c) => $c->message($template), $changes);

        return count($lines) <= 3
            ? implode('; ', $lines)
            : __(':count changes by :user', ['count' => count($lines), 'user' => $user])."\n\n".implode("\n", $lines);
    }

    private function pushBranch(): string
    {
        $content = config('crom.git.content_branch');
        if (is_string($content) && $content !== '') {
            return $content;
        }

        $configured = config('crom.git.branch');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return $this->currentBranch() ?: 'main';
    }

    /**
     * @return list<string>
     */
    private function stagedPaths(): array
    {
        $process = $this->process->run(['diff', '--cached', '--name-only', '-z']);
        if (! $process->isSuccessful()) {
            return [];
        }

        $raw = $process->getOutput();
        if ($raw === '') {
            return [];
        }

        return array_values(array_filter(explode("\0", $raw)));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function commitIdentity(): array
    {
        $useCp = (bool) config('crom.git.user.use_cp_user', true);
        $user = Auth::guard('crom')->user();

        if ($useCp && $user instanceof User) {
            $name = trim((string) $user->name()) ?: 'Crom';
            $email = trim((string) $user->email()) ?: 'crom@localhost';

            return [$name, $email];
        }

        $name = trim((string) config('crom.git.user.name', '')) ?: 'Crom';
        $email = trim((string) config('crom.git.user.email', '')) ?: 'crom@localhost';

        return [$name, $email];
    }

    private function defaultMessage(): string
    {
        $user = Auth::guard('crom')->user();
        $name = $user instanceof User ? (string) $user->name() : 'system';

        return strtr($this->messageTemplate(), [
            '{action}' => 'Update',
            '{type}' => 'content',
            '{title}' => 'manual',
            '{user}' => $name,
        ]);
    }

    private function registerTerminating(): void
    {
        if ($this->terminatingRegistered) {
            return;
        }

        $this->terminatingRegistered = true;
        app()->terminating(function (): void {
            $this->flushQueue();
        });
    }

    private function ensureCleanHeadState(): void
    {
        // Abort any leftover rebase/merge so we never leave the repo conflicted.
        if (is_dir($this->paths->repoPath().'/.git/rebase-merge') || is_dir($this->paths->repoPath().'/.git/rebase-apply')) {
            $this->process->run(['rebase', '--abort']);
        }
        if (is_file($this->paths->repoPath().'/.git/MERGE_HEAD')) {
            $this->process->run(['merge', '--abort']);
        }

        $head = $this->process->run(['rev-parse', '--abbrev-ref', 'HEAD']);
        if ($head->isSuccessful() && trim($head->getOutput()) === 'HEAD') {
            // Detached HEAD — try to return to configured / previous branch.
            $fallback = (string) (config('crom.git.branch') ?: 'main');
            $checkout = $this->process->run(['checkout', $fallback]);
            if (! $checkout->isSuccessful()) {
                $this->process->run(['checkout', '-b', $fallback]);
            }
        }
    }

    private function abortRebaseSafely(?string $startingBranch): void
    {
        $this->process->run(['rebase', '--abort']);
        $this->ensureCleanHeadState();
        if ($startingBranch) {
            $this->process->run(['checkout', $startingBranch]);
        }
        // Confirm not conflicted / detached.
        $this->ensureCleanHeadState();
    }
}
