<?php

declare(strict_types=1);

namespace Crom\Settings;

use Crom\Contracts\EntryRepository;
use Crom\Contracts\SettingsRepository;
use Crom\Sites\Sites;

/**
 * CP-managed sites when config('crom.sites') is null.
 */
class SitesManager
{
    public function __construct(
        private readonly SettingsRepository $repository,
        private readonly Sites $sites,
    ) {}

    public function configLocked(): bool
    {
        return $this->sites->configLocked();
    }

    /**
     * @return array<string, array{name: string, locale: string, lang: string, url: string, direction: string}>
     */
    public function all(): array
    {
        if ($this->configLocked()) {
            $out = [];
            foreach ($this->sites->all() as $site) {
                $out[$site->handle()] = [
                    'name' => $site->name(),
                    'locale' => $site->locale(),
                    'lang' => $site->lang(),
                    'url' => (string) (config('crom.sites.'.$site->handle().'.url') ?? $site->url()),
                    'direction' => $site->direction(),
                ];
            }

            return $out;
        }

        $stored = $this->repository->get('sites');
        if ($stored === []) {
            return [];
        }

        // Normalize list or map forms.
        if (array_is_list($stored)) {
            $map = [];
            foreach ($stored as $row) {
                if (! is_array($row) || empty($row['handle'])) {
                    continue;
                }
                $handle = (string) $row['handle'];
                unset($row['handle']);
                $map[$handle] = $this->normalize($row);
            }

            return $map;
        }

        $map = [];
        foreach ($stored as $handle => $row) {
            if (! is_array($row)) {
                continue;
            }
            $map[(string) $handle] = $this->normalize($row);
        }

        return $map;
    }

    /**
     * @param  array<string, array<string, mixed>>  $sites
     */
    public function save(array $sites): void
    {
        if ($this->configLocked()) {
            throw new \RuntimeException('Sites are locked by config/crom.php.');
        }

        $normalized = [];
        foreach ($sites as $handle => $attrs) {
            $normalized[(string) $handle] = $this->normalize(is_array($attrs) ? $attrs : []);
        }

        $this->repository->put('sites', $normalized);
        $this->sites->flush();
    }

    public function siteHasContent(string $handle): bool
    {
        try {
            $count = app(EntryRepository::class)->query()->where('site', $handle)->count();
        } catch (\Throwable) {
            return false;
        }

        return $count > 0;
    }

    /**
     * @param  array<string, mixed>  $attrs
     * @return array{name: string, locale: string, lang: string, url: string, direction: string}
     */
    private function normalize(array $attrs): array
    {
        $dir = strtolower((string) ($attrs['direction'] ?? 'ltr'));

        return [
            'name' => (string) ($attrs['name'] ?? ''),
            'locale' => (string) ($attrs['locale'] ?? 'en_US'),
            'lang' => (string) ($attrs['lang'] ?? 'en'),
            'url' => (string) ($attrs['url'] ?? '/'),
            'direction' => $dir === 'rtl' ? 'rtl' : 'ltr',
        ];
    }
}
