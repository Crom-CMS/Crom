<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Content\User;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Forms\TestMail;
use Crom\Settings\AccentContrast;
use Crom\Settings\ConfigLock;
use Crom\Settings\Settings;
use Crom\Settings\SettingsApplier;
use Crom\Settings\SitesManager;
use Crom\Sites\Sites;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * CP Settings section (Sites, Email, Maintenance, Appearance, Advanced).
 *
 * Site name / SEO content live under Globals (`settings`, `seo`); old Settings
 * URLs for those tabs redirect there.
 */
class SettingsController
{
    use AuthorizesPermission;

    public function __construct(
        private readonly Settings $settings,
        private readonly SitesManager $sitesManager,
        private readonly Sites $sites,
        private readonly SettingsApplier $applier,
    ) {}

    public function index(): RedirectResponse
    {
        $this->authorizeSettings();

        return redirect()->route('crom.settings.show', ['tab' => $this->firstAllowedTab()]);
    }

    public function show(string $tab): View|RedirectResponse
    {
        $tab = strtolower($tab);

        if ($tab === 'general') {
            return redirect()->route('crom.globals.edit', 'settings')->setStatusCode(301);
        }

        if ($tab === 'seo') {
            return redirect()->route('crom.globals.edit', 'seo')->setStatusCode(301);
        }

        $tab = $this->normalizeTab($tab);
        $this->authorizeTab($tab);

        $addonTabs = app(\Crom\Addon\AddonManager::class)->settingsTabs();
        if (isset($addonTabs[$tab])) {
            return view($addonTabs[$tab]['view'], array_merge([
                'tab' => $tab,
                'tabs' => $this->visibleTabs(),
                'addonTab' => $addonTabs[$tab],
            ], $this->tabData($tab)));
        }

        return view('crom::cp.settings.'.$tab, array_merge([
            'tab' => $tab,
            'tabs' => $this->visibleTabs(),
        ], $this->tabData($tab)));
    }

    public function update(Request $request, string $tab): RedirectResponse
    {
        $tab = $this->normalizeTab($tab);
        $this->authorizeTab($tab);

        return match ($tab) {
            'sites' => $this->updateSites($request),
            'email' => $this->updateEmail($request),
            'maintenance' => $this->updateMaintenance($request),
            'cp' => $this->updateCp($request),
            'advanced' => $this->updateAdvanced($request),
            default => abort(404),
        };
    }

    public function sendTestEmail(Request $request): RedirectResponse
    {
        $this->authorizeTab('email');
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        try {
            $this->applier->apply();
            Mail::to($data['email'])->send(new TestMail);
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages([
                'email' => __('Could not send the email: :error', ['error' => $e->getMessage()]),
            ]);
        }

        return back()->with('crom.status', __('Test email sent to :email.', ['email' => $data['email']]));
    }

    public function multisitePreview(Request $request): RedirectResponse
    {
        $this->authorizeTab('sites');
        $site = (string) $request->input('site', $this->sites->default()->handle());
        Artisan::call('crom:multisite', ['--site' => $site, '--dry-run' => true]);

        return back()->with('crom.multisite_preview', trim(Artisan::output()));
    }

    public function multisiteRun(Request $request): RedirectResponse
    {
        $this->authorizeTab('sites');
        $site = (string) $request->input('site', $this->sites->default()->handle());
        Artisan::call('crom:multisite', ['--site' => $site]);

        return back()->with('crom.status', __('Multisite conversion finished.')."\n".trim(Artisan::output()));
    }

    private function updateSites(Request $request): RedirectResponse
    {
        if ($this->sitesManager->configLocked()) {
            return back()->with('crom.status', __('Sites are locked by config/crom.php.'));
        }

        $data = $request->validate([
            'sites' => ['nullable', 'array'],
            'sites.*.handle' => ['required', 'regex:/^[a-z0-9_-]+$/i', 'max:64'],
            'sites.*.name' => ['required', 'string', 'max:255'],
            'sites.*.locale' => ['required', 'string', 'max:32'],
            'sites.*.lang' => ['required', 'string', 'max:16'],
            'sites.*.url' => ['required', 'string', 'max:255'],
            'sites.*.direction' => ['required', Rule::in(['ltr', 'rtl'])],
            'delete_handle' => ['nullable', 'string'],
            'confirm_delete' => ['nullable', 'boolean'],
        ]);

        $rows = $data['sites'] ?? [];
        $map = [];
        foreach ($rows as $row) {
            $handle = (string) $row['handle'];
            $map[$handle] = [
                'name' => $row['name'],
                'locale' => $row['locale'],
                'lang' => $row['lang'],
                'url' => $row['url'],
                'direction' => $row['direction'],
            ];
        }

        $delete = $data['delete_handle'] ?? null;
        if ($delete) {
            if ($this->sitesManager->siteHasContent($delete) && empty($data['confirm_delete'])) {
                throw ValidationException::withMessages([
                    'confirm_delete' => __('This site still has content. Confirm deletion to remove it from the site list (content files are not deleted).'),
                ]);
            }
            unset($map[$delete]);
        }

        $this->sitesManager->save($map);
        $this->applier->apply();

        $message = __('Sites saved.');
        if (count($map) > 1) {
            $message .= ' '.__('With more than one site, run the multisite conversion so content uses per-site folders.');
        }

        return back()->with('crom.status', $message);
    }

    private function updateEmail(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'from_name' => ['nullable', 'string', 'max:255'],
            'from_address' => ['nullable', 'email', 'max:255'],
        ]);

        $this->settings->saveBag('email', $data);
        $this->applier->apply();

        return back()->with('crom.status', __('Email settings saved.'));
    }

    private function updateMaintenance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'message' => ['nullable', 'string', 'max:2000'],
            'template' => ['nullable', 'string', 'max:50000'],
            'allowed_ips' => ['nullable', 'string', 'max:2000'],
            'retry_after' => ['nullable', 'integer', 'min:0', 'max:86400'],
        ]);

        $ips = preg_split('/[\s,]+/', (string) ($data['allowed_ips'] ?? '')) ?: [];

        $this->settings->saveBag('maintenance', [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'message' => $data['message'] ?? 'We will be right back.',
            'template' => $data['template'] ?? null,
            'allowed_ips' => array_values(array_filter(array_map('trim', $ips))),
            'retry_after' => (int) ($data['retry_after'] ?? 3600),
        ]);

        return back()->with('crom.status', __('Maintenance settings saved.'));
    }

    private function updateCp(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'string', 'max:500'],
            'accent' => ['nullable', 'string', 'max:32'],
            'login_background' => ['nullable', 'string', 'max:500'],
            'hide_branding' => ['nullable', 'boolean'],
        ]);

        $accent = $data['accent'] ?? '#4f46e5';
        if ($accent !== '' && ! AccentContrast::isValid($accent)) {
            throw ValidationException::withMessages([
                'accent' => __('Accent colour must contrast with a white background (WCAG AA).'),
            ]);
        }

        $this->settings->saveBag('cp', [
            'name' => ($data['name'] ?? '') !== '' ? $data['name'] : 'Crom',
            'logo' => ($data['logo'] ?? '') !== '' ? $data['logo'] : null,
            'accent' => $accent !== '' ? $accent : '#4f46e5',
            'login_background' => ($data['login_background'] ?? '') !== '' ? $data['login_background'] : null,
            'hide_branding' => (bool) ($data['hide_branding'] ?? false),
        ]);

        return back()->with('crom.status', __('Control panel appearance saved.'));
    }

    private function updateAdvanced(Request $request): RedirectResponse
    {
        $user = auth('crom')->user();
        abort_unless($user instanceof User && $user->isSuper(), 403);

        $data = $request->validate([
            'static_caching' => ['nullable', Rule::in(['', 'app', 'file'])],
            'api' => ['nullable', 'boolean'],
            'graphql' => ['nullable', 'boolean'],
            'revisions' => ['nullable', 'boolean'],
            'search_auto_update' => ['nullable', 'boolean'],
            'git' => ['nullable', 'boolean'],
            'git_auto_commit' => ['nullable', 'boolean'],
            'git_auto_push' => ['nullable', 'boolean'],
            'git_remote' => ['nullable', 'string', 'max:100'],
            'git_branch' => ['nullable', 'string', 'max:100'],
            'git_content_branch' => ['nullable', 'string', 'max:100'],
            'git_message' => ['nullable', 'string', 'max:255'],
            'git_use_cp_user' => ['nullable', 'boolean'],
            'backups' => ['nullable', 'boolean'],
            'backups_schedule' => ['nullable', Rule::in(['daily', 'weekly', 'hourly', 'off'])],
            'backups_retention' => ['nullable', 'integer', 'min:1', 'max:100'],
            'backups_include_assets' => ['nullable', 'boolean'],
        ]);

        $current = $this->settings->bag('advanced');
        $bag = [
            'static_caching' => ConfigLock::locked('static_caching')
                ? ($current['static_caching'] ?? null)
                : (($data['static_caching'] ?? '') === '' ? null : $data['static_caching']),
            'api' => ConfigLock::locked('api') ? (bool) ($current['api'] ?? false) : (bool) ($data['api'] ?? false),
            'graphql' => ConfigLock::locked('graphql') ? (bool) ($current['graphql'] ?? false) : (bool) ($data['graphql'] ?? false),
            'revisions' => ConfigLock::locked('revisions') ? (bool) ($current['revisions'] ?? true) : (bool) ($data['revisions'] ?? false),
            'search_auto_update' => ConfigLock::locked('search_auto_update')
                ? (bool) ($current['search_auto_update'] ?? true)
                : (bool) ($data['search_auto_update'] ?? false),
            'git' => ConfigLock::locked('git') ? (bool) ($current['git'] ?? false) : (bool) ($data['git'] ?? false),
            'git_auto_commit' => ConfigLock::locked('git_auto_commit')
                ? (bool) ($current['git_auto_commit'] ?? true)
                : (bool) ($data['git_auto_commit'] ?? false),
            'git_auto_push' => ConfigLock::locked('git_auto_push')
                ? (bool) ($current['git_auto_push'] ?? false)
                : (bool) ($data['git_auto_push'] ?? false),
            'git_remote' => ConfigLock::locked('git_remote')
                ? (string) ($current['git_remote'] ?? 'origin')
                : (string) ($data['git_remote'] ?? 'origin'),
            'git_branch' => ConfigLock::locked('git_branch')
                ? ($current['git_branch'] ?? null)
                : (($data['git_branch'] ?? '') === '' ? null : $data['git_branch']),
            'git_content_branch' => ConfigLock::locked('git_content_branch')
                ? ($current['git_content_branch'] ?? null)
                : (($data['git_content_branch'] ?? '') === '' ? null : $data['git_content_branch']),
            'git_message' => (string) ($data['git_message'] ?? $current['git_message'] ?? '{action} {type} "{title}" by {user}'),
            'git_use_cp_user' => (bool) ($data['git_use_cp_user'] ?? false),
            'backups' => ConfigLock::locked('backups') ? (bool) ($current['backups'] ?? true) : (bool) ($data['backups'] ?? false),
            'backups_schedule' => ConfigLock::locked('backups_schedule')
                ? (string) ($current['backups_schedule'] ?? 'daily')
                : (string) ($data['backups_schedule'] ?? 'daily'),
            'backups_retention' => ConfigLock::locked('backups_retention')
                ? (int) ($current['backups_retention'] ?? 7)
                : (int) ($data['backups_retention'] ?? 7),
            'backups_include_assets' => ConfigLock::locked('backups_include_assets')
                ? (bool) ($current['backups_include_assets'] ?? true)
                : (bool) ($data['backups_include_assets'] ?? false),
        ];

        $this->settings->saveBag('advanced', $bag);
        $this->applier->apply();

        return back()->with('crom.status', __('Advanced settings saved.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function tabData(string $tab): array
    {
        return match ($tab) {
            'sites' => [
                'sites' => $this->sitesManager->all(),
                'locked' => $this->sitesManager->configLocked(),
                'enabled' => $this->sites->enabled(),
                'defaultHandle' => $this->sites->default()->handle(),
            ],
            'email' => [
                'email' => $this->settings->bag('email'),
                'mailer' => [
                    'driver' => (string) config('mail.default'),
                    'host' => (string) config('mail.mailers.'.config('mail.default').'.host', ''),
                    'has_credentials' => $this->mailCredentialsSet(),
                ],
            ],
            'maintenance' => [
                'maintenance' => $this->settings->bag('maintenance'),
            ],
            'cp' => [
                'cp' => $this->settings->bag('cp'),
            ],
            'advanced' => [
                'advanced' => $this->settings->bag('advanced'),
                'locks' => ConfigLock::map(),
            ],
            default => [],
        };
    }

    private function mailCredentialsSet(): bool
    {
        $mailer = (string) config('mail.default');
        $cfg = (array) config('mail.mailers.'.$mailer, []);

        return filled($cfg['username'] ?? null) || filled($cfg['password'] ?? null) || filled(config('services.mailgun.secret')) || filled(config('services.postmark.token'));
    }

    private function normalizeTab(string $tab): string
    {
        $tab = strtolower($tab);
        $addonTabs = array_keys(app(\Crom\Addon\AddonManager::class)->settingsTabs());
        abort_unless(in_array($tab, Settings::TABS, true) || in_array($tab, $addonTabs, true), 404);

        return $tab;
    }

    private function authorizeSettings(): void
    {
        $user = auth('crom')->user();
        abort_unless($user instanceof User, 403);

        if ($user->isSuper() || $user->can('settings')) {
            return;
        }

        foreach (Settings::TABS as $tab) {
            if ($tab !== 'advanced' && $user->can('settings.'.$tab.'.edit')) {
                return;
            }
        }

        abort(403);
    }

    private function authorizeTab(string $tab): void
    {
        $user = auth('crom')->user();
        abort_unless($user instanceof User, 403);

        if ($tab === 'advanced') {
            abort_unless($user->isSuper(), 403);

            return;
        }

        $addonTabs = app(\Crom\Addon\AddonManager::class)->settingsTabs();
        if (isset($addonTabs[$tab])) {
            $perm = $addonTabs[$tab]['permission'] ?? 'settings';
            abort_unless($user->isSuper() || $user->can('settings') || $user->can($perm), 403);

            return;
        }

        abort_unless(
            $user->isSuper() || $user->can('settings') || $user->can('settings.'.$tab.'.edit'),
            403
        );
    }

    /**
     * @return array<string, string>
     */
    private function visibleTabs(): array
    {
        $user = auth('crom')->user();
        $labels = [
            'sites' => __('Sites'),
            'email' => __('Email'),
            'maintenance' => __('Maintenance'),
            'cp' => __('Control panel'),
            'advanced' => __('Advanced'),
        ];

        $out = [];
        foreach ($labels as $key => $label) {
            if ($key === 'advanced') {
                if ($user instanceof User && $user->isSuper()) {
                    $out[$key] = $label;
                }

                continue;
            }
            if ($user instanceof User && ($user->isSuper() || $user->can('settings') || $user->can('settings.'.$key.'.edit'))) {
                $out[$key] = $label;
            }
        }

        foreach (app(\Crom\Addon\AddonManager::class)->settingsTabs() as $key => $tab) {
            $perm = $tab['permission'] ?? 'settings';
            if ($user instanceof User && ($user->isSuper() || $user->can('settings') || $user->can($perm))) {
                $out[$key] = $tab['label'] ?? $key;
            }
        }

        return $out;
    }

    private function firstAllowedTab(): string
    {
        return array_key_first($this->visibleTabs()) ?? 'sites';
    }
}
