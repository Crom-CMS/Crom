<?php

declare(strict_types=1);

namespace Crom\Cp\Livewire;

use Crom\Git\GitLog;
use Crom\Git\GitManager;
use Illuminate\Contracts\View\View;

/**
 * CP Tools → Git: status, commit, push, pull, log.
 */
class GitDashboard extends CpComponent
{
    public string $message = '';

    public function mount(): void
    {
        $this->authorizeAbility('git.view');
    }

    public function commitNow(): void
    {
        $this->authorizeAbility('git.view');

        try {
            $result = app(GitManager::class)->commit($this->message !== '' ? $this->message : null);
            if ($result['committed']) {
                $this->toast(__('Committed: :msg', ['msg' => $result['message'] ?? '']));
                $this->message = '';
            } else {
                $this->toast(__('Nothing to commit.'), 'info');
            }
        } catch (\Throwable $e) {
            app(GitLog::class)->error($e->getMessage());
            $this->toast($e->getMessage(), 'error');
        }
    }

    public function push(): void
    {
        $this->authorizeAbility('git.view');

        try {
            $result = app(GitManager::class)->push();
            $this->toast($result['message']);
        } catch (\Throwable $e) {
            app(GitLog::class)->error($e->getMessage());
            $this->toast($e->getMessage(), 'error');
        }
    }

    public function pullRemote(): void
    {
        $this->authorizeAbility('git.view');

        try {
            $result = app(GitManager::class)->pull();
            $this->toast($result['message']);
        } catch (\Throwable $e) {
            app(GitLog::class)->error($e->getMessage());
            $this->toast($e->getMessage(), 'error');
        }
    }

    public function clearLog(): void
    {
        $this->authorizeAbility('git.view');
        app(GitLog::class)->clear();
        $this->toast(__('Git log cleared.'));
    }

    public function render(): View
    {
        return view('crom::cp.livewire.git', [
            'data' => app(GitManager::class)->dashboard(),
        ]);
    }
}
