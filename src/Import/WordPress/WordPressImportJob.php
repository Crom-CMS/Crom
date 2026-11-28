<?php

declare(strict_types=1);

namespace Crom\Import\WordPress;

use Crom\Content\Collection;
use Crom\Content\Entry;
use Crom\Content\Taxonomy;
use Crom\Content\Term;
use Crom\Content\User;
use Crom\Contracts\AssetRepository;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Crom\Contracts\UserRepository;
use Crom\Jobs\ChunkableJob;
use Crom\Jobs\JobState;
use Crom\Seo\Redirect;
use Crom\Seo\RedirectRepository;
use Crom\Sites\Sites;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Chunked WordPress WXR import for shared hosting (no queue workers).
 */
final class WordPressImportJob implements ChunkableJob
{
    public const TYPE = 'wordpress_import';

    public function __construct(
        private readonly WxRReader $reader,
        private readonly HtmlContentConverter $converter,
        private readonly EntryRepository $entries,
        private readonly CollectionRepository $collections,
        private readonly TaxonomyRepository $taxonomies,
        private readonly TermRepository $terms,
        private readonly UserRepository $users,
        private readonly AssetRepository $assets,
        private readonly RedirectRepository $redirects,
        private readonly Sites $sites,
    ) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function prepare(JobState $state): void
    {
        $wxr = (string) ($state->options['wxr'] ?? '');
        if ($wxr === '' || ! is_file($wxr)) {
            throw new \InvalidArgumentException(__('WordPress export file not found.'));
        }

        $workdir = $state->workdir ?? throw new \RuntimeException('Missing workdir.');
        File::ensureDirectoryExists($workdir);

        $itemsPath = $workdir.'/items.jsonl';
        $fh = fopen($itemsPath, 'wb');
        if ($fh === false) {
            throw new \RuntimeException('Could not open items.jsonl for writing.');
        }

        $counts = [
            'authors' => 0,
            'category_defs' => 0,
            'tag_defs' => 0,
            'attachments' => 0,
            'posts' => 0,
            'pages' => 0,
            'other' => 0,
            'has_wpml' => false,
            'has_polylang' => false,
        ];

        foreach ($this->reader->items($wxr) as $row) {
            fwrite($fh, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            match ($row['type']) {
                'author' => $counts['authors']++,
                'category_def' => $counts['category_defs']++,
                'tag_def' => $counts['tag_defs']++,
                'item' => $this->tallyItem($row['data'], $counts),
                default => null,
            };
        }
        fclose($fh);

        $postsCollection = (string) ($state->options['posts_collection'] ?? 'blog');
        $pagesCollection = (string) ($state->options['pages_collection'] ?? 'pages');
        $this->ensureCollections($postsCollection, $pagesCollection);
        $this->ensureTaxonomies();

        if (! empty($counts['has_wpml']) || ! empty($counts['has_polylang'])) {
            $state->summary['multilingual_note'] = __('WPML/Polylang data was detected. Crom maps language meta onto sites when a matching site locale exists; otherwise multilingual rows are imported into the default site. See docs/IMPORT.md.');
        }

        $state->summary = array_merge($state->summary, $counts, [
            'dry_run' => (bool) ($state->options['dry_run'] ?? false),
        ]);
        $state->total = max(1, $counts['authors'] + $counts['category_defs'] + $counts['tag_defs'] + $counts['attachments'] + $counts['posts'] + $counts['pages']);
        $state->cursor = [
            'phase' => 'authors',
            'offset' => 0,
            'id_map' => [],
            'author_map' => [],
            'attachment_map' => [],
            'done' => false,
        ];
        $state->message = __('Parsed WXR — ready to import.');
    }

    public function chunk(JobState $state, callable $shouldStop): void
    {
        if (($state->options['dry_run'] ?? false) === true) {
            $state->processed = $state->total;
            $state->cursor['phase'] = 'done';
            $state->cursor['done'] = true;
            $state->status = JobState::STATUS_COMPLETED;
            $state->message = __('Dry run complete — nothing was written.');

            return;
        }

        $workdir = $state->workdir ?? '';
        $itemsPath = $workdir.'/items.jsonl';
        $phase = (string) ($state->cursor['phase'] ?? 'authors');

        while (! $shouldStop()) {
            if ($phase === 'done') {
                $state->cursor['done'] = true;
                $state->status = JobState::STATUS_COMPLETED;

                return;
            }

            $advanced = match ($phase) {
                'authors' => $this->phaseAuthors($state, $itemsPath, $shouldStop),
                'terms' => $this->phaseTerms($state, $itemsPath, $shouldStop),
                'attachments' => $this->phaseAttachments($state, $itemsPath, $shouldStop),
                'posts' => $this->phaseEntries($state, $itemsPath, 'post', $shouldStop),
                'pages' => $this->phaseEntries($state, $itemsPath, 'page', $shouldStop),
                'redirects' => $this->phaseRedirects($state, $itemsPath, $shouldStop),
                default => true,
            };

            $phase = (string) ($state->cursor['phase'] ?? 'done');
            if ($advanced && $phase === 'done') {
                $state->cursor['done'] = true;
                $state->status = JobState::STATUS_COMPLETED;
                $state->message = __('WordPress import finished.');

                return;
            }
            if ($shouldStop()) {
                return;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $counts
     */
    private function tallyItem(array $data, array &$counts): void
    {
        $type = (string) ($data['post_type'] ?? 'post');
        match ($type) {
            'post' => $counts['posts']++,
            'page' => $counts['pages']++,
            'attachment' => $counts['attachments']++,
            default => $counts['other']++,
        };
        foreach ($data['meta'] ?? [] as $key => $_) {
            $k = (string) $key;
            if (str_starts_with($k, '_icl_') || str_starts_with($k, 'wpml_')) {
                $counts['has_wpml'] = true;
            }
            if (str_starts_with($k, 'pll_')) {
                $counts['has_polylang'] = true;
            }
        }
    }

    private function ensureCollections(string $posts, string $pages): void
    {
        if (! $this->collections->find($posts)) {
            Collection::make($posts, [
                'title' => Str::headline($posts),
                'route' => '/'.$posts.'/{slug}',
                'dated' => true,
                'template' => 'blog/show',
            ])->save();
        }
        if (! $this->collections->find($pages)) {
            Collection::make($pages, [
                'title' => Str::headline($pages),
                'route' => '/{parent_uri}/{slug}',
                'structured' => true,
                'template' => 'default',
            ])->save();
        }
    }

    private function ensureTaxonomies(): void
    {
        $posts = 'blog';
        if (! $this->taxonomies->find('categories')) {
            Taxonomy::make('categories', [
                'title' => 'Categories',
                'collections' => [$posts],
            ])->save();
        }
        if (! $this->taxonomies->find('tags')) {
            Taxonomy::make('tags', [
                'title' => 'Tags',
                'collections' => [$posts],
            ])->save();
        }
    }

    /**
     * @param  callable(): bool  $shouldStop
     */
    private function phaseAuthors(JobState $state, string $itemsPath, callable $shouldStop): bool
    {
        $offset = (int) ($state->cursor['offset'] ?? 0);
        $line = 0;
        foreach ($this->readJsonl($itemsPath) as $row) {
            if ($row['type'] !== 'author') {
                continue;
            }
            if ($line++ < $offset) {
                continue;
            }
            if ($shouldStop()) {
                $state->cursor['offset'] = $line;
                $state->message = __('Importing authors…');

                return false;
            }

            $data = $row['data'];
            $email = strtolower(trim((string) ($data['email'] ?? '')));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $state->addError(__('Skipped author without a valid email.'), $data['login'] ?? $line);
                $state->bumpProcessed();
                $offset = $line + 1;
                $state->cursor['offset'] = $offset;

                continue;
            }

            $user = $this->users->findByEmail($email);
            if (! $user) {
                $name = trim((string) ($data['display_name'] ?? ''))
                    ?: trim(((string) ($data['first_name'] ?? '')).' '.((string) ($data['last_name'] ?? '')))
                    ?: (string) ($data['login'] ?? 'Author');
                $user = User::make()
                    ->setName($name)
                    ->setEmail($email)
                    ->setPassword(Str::password(32))
                    ->setSuper(false)
                    ->setPermissions([])
                    ->save();
                try {
                    Password::broker('crom')->sendResetLink(['email' => $email]);
                } catch (\Throwable) {
                    // Mail may be unconfigured during import; user can reset later.
                }
            }

            $login = (string) ($data['login'] ?? '');
            if ($login !== '') {
                $state->cursor['author_map'][$login] = $user->id();
            }
            $state->bumpProcessed();
            $offset = $line + 1;
            $state->cursor['offset'] = $offset;
        }

        $state->cursor['phase'] = 'terms';
        $state->cursor['offset'] = 0;
        $state->message = __('Authors imported.');

        return true;
    }

    /**
     * @param  callable(): bool  $shouldStop
     */
    private function phaseTerms(JobState $state, string $itemsPath, callable $shouldStop): bool
    {
        $offset = (int) ($state->cursor['offset'] ?? 0);
        $line = 0;
        foreach ($this->readJsonl($itemsPath) as $row) {
            if (! in_array($row['type'], ['category_def', 'tag_def'], true)) {
                continue;
            }
            if ($line++ < $offset) {
                continue;
            }
            if ($shouldStop()) {
                $state->cursor['offset'] = $line;

                return false;
            }

            $data = $row['data'];
            $taxonomy = $row['type'] === 'tag_def' ? 'tags' : 'categories';
            $slug = Str::slug((string) ($data['slug'] ?? $data['name'] ?? 'term')) ?: 'term';
            $name = (string) ($data['name'] ?? $slug);
            if (! $this->terms->find($taxonomy, $slug)) {
                Term::make($taxonomy, $slug, ['title' => $name])->save();
            }
            $state->bumpProcessed();
            $state->cursor['offset'] = $line + 1;
        }

        $state->cursor['phase'] = 'attachments';
        $state->cursor['offset'] = 0;
        $state->message = __('Terms imported.');

        return true;
    }

    /**
     * @param  callable(): bool  $shouldStop
     */
    private function phaseAttachments(JobState $state, string $itemsPath, callable $shouldStop): bool
    {
        $offset = (int) ($state->cursor['offset'] ?? 0);
        $line = 0;
        $uploadsPath = (string) ($state->options['uploads_path'] ?? '');
        $download = (bool) ($state->options['download_images'] ?? false);

        foreach ($this->readJsonl($itemsPath) as $row) {
            if ($row['type'] !== 'item' || ($row['data']['post_type'] ?? '') !== 'attachment') {
                continue;
            }
            if ($line++ < $offset) {
                continue;
            }
            if ($shouldStop()) {
                $state->cursor['offset'] = $line;

                return false;
            }

            $data = $row['data'];
            $url = (string) ($data['attachment_url'] ?: $data['guid'] ?? '');
            $postId = (string) ($data['post_id'] ?? '');
            try {
                $asset = $this->importMedia($url, $uploadsPath, $download, $workdir = $state->workdir.'/media');
                if ($asset && $postId !== '') {
                    $state->cursor['attachment_map'][$postId] = $asset->path();
                }
            } catch (\Throwable $e) {
                $state->addError($e->getMessage(), $postId ?: $url);
            }
            $state->bumpProcessed();
            $state->cursor['offset'] = $line + 1;
        }

        $state->cursor['phase'] = 'posts';
        $state->cursor['offset'] = 0;
        $state->message = __('Attachments imported.');

        return true;
    }

    /**
     * @param  callable(): bool  $shouldStop
     */
    private function phaseEntries(JobState $state, string $itemsPath, string $postType, callable $shouldStop): bool
    {
        $offset = (int) ($state->cursor['offset'] ?? 0);
        $line = 0;
        $collection = $postType === 'page'
            ? (string) ($state->options['pages_collection'] ?? 'pages')
            : (string) ($state->options['posts_collection'] ?? 'blog');
        $format = (string) ($state->options['content_format'] ?? 'rich_text');
        $field = $format === 'markdown' ? 'content' : 'content';

        foreach ($this->readJsonl($itemsPath) as $row) {
            if ($row['type'] !== 'item' || ($row['data']['post_type'] ?? '') !== $postType) {
                continue;
            }
            if ($line++ < $offset) {
                continue;
            }
            if ($shouldStop()) {
                $state->cursor['offset'] = $line;

                return false;
            }

            $data = $row['data'];
            try {
                $entry = $this->importEntry($state, $data, $collection, $format, $field);
                $state->cursor['id_map'][(string) ($data['post_id'] ?? '')] = $entry->id();
            } catch (\Throwable $e) {
                $state->addError($e->getMessage(), (string) ($data['post_name'] ?? $data['post_id'] ?? $line));
            }
            $state->bumpProcessed();
            $state->cursor['offset'] = $line + 1;
        }

        // Second pass for page parents
        if ($postType === 'page') {
            $this->relinkParents($state, $itemsPath, $collection);
            $state->cursor['phase'] = 'redirects';
        } else {
            $state->cursor['phase'] = 'pages';
        }
        $state->cursor['offset'] = 0;
        $state->message = __(':type imported.', ['type' => Str::headline($postType.'s')]);

        return true;
    }

    /**
     * @param  callable(): bool  $shouldStop
     */
    private function phaseRedirects(JobState $state, string $itemsPath, callable $shouldStop): bool
    {
        foreach ($this->readJsonl($itemsPath) as $row) {
            if ($shouldStop()) {
                return false;
            }
            if ($row['type'] !== 'item') {
                continue;
            }
            $data = $row['data'];
            $type = (string) ($data['post_type'] ?? '');
            if (! in_array($type, ['post', 'page'], true)) {
                continue;
            }
            $link = (string) ($data['link'] ?? '');
            $postId = (string) ($data['post_id'] ?? '');
            $entryId = $state->cursor['id_map'][$postId] ?? null;
            if (! $entryId || $link === '') {
                continue;
            }
            $entry = $this->entries->find($entryId);
            if (! $entry || ! $entry->uri()) {
                continue;
            }
            $from = parse_url($link, PHP_URL_PATH) ?: $link;
            $from = Redirect::normalizeUri($from);
            if ($from === null) {
                continue;
            }
            $this->redirects->put(new Redirect($from, $entry->uri(), 301, true));
        }

        $state->cursor['phase'] = 'done';
        $state->cursor['done'] = true;
        $state->status = JobState::STATUS_COMPLETED;
        $state->message = __('Redirects created.');

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function importEntry(JobState $state, array $data, string $collection, string $format, string $field): Entry
    {
        $slug = Str::slug((string) ($data['post_name'] ?? '')) ?: Str::slug((string) ($data['title'] ?? 'entry')) ?: 'entry';
        $status = match ((string) ($data['status'] ?? 'publish')) {
            'publish' => 'published',
            'draft', 'auto-draft' => 'draft',
            'private' => 'draft',
            default => 'draft',
        };

        $body = $this->converter->convert((string) ($data['content'] ?? ''), $format);
        $body = $this->rewriteMediaUrls($body, $state->cursor['attachment_map'] ?? []);

        $seo = $this->seoFromMeta($data['meta'] ?? []);
        $site = $this->siteFromMeta($data['meta'] ?? []);

        $entryData = [
            'title' => (string) ($data['title'] ?? $slug),
            $field => $body,
        ];
        if ($seo !== []) {
            $entryData['seo'] = $seo;
        }

        $categories = [];
        foreach ($data['categories'] ?? [] as $cat) {
            $s = Str::slug((string) ($cat['slug'] ?? $cat['name'] ?? ''));
            if ($s !== '') {
                if (! $this->terms->find('categories', $s)) {
                    Term::make('categories', $s, ['title' => (string) ($cat['name'] ?? $s)])->save();
                }
                $categories[] = $s;
            }
        }
        $tags = [];
        foreach ($data['tags'] ?? [] as $tag) {
            $s = Str::slug((string) ($tag['slug'] ?? $tag['name'] ?? ''));
            if ($s !== '') {
                if (! $this->terms->find('tags', $s)) {
                    Term::make('tags', $s, ['title' => (string) ($tag['name'] ?? $s)])->save();
                }
                $tags[] = $s;
            }
        }
        if ($categories !== []) {
            $entryData['categories'] = array_values(array_unique($categories));
        }
        if ($tags !== []) {
            $entryData['tags'] = array_values(array_unique($tags));
        }

        $thumbId = (string) (($data['meta']['_thumbnail_id'] ?? '') ?: '');
        if ($thumbId !== '' && isset($state->cursor['attachment_map'][$thumbId])) {
            $entryData['featured_image'] = $state->cursor['attachment_map'][$thumbId];
        }

        $existing = $this->entries->query()->where('collection', $collection)->where('slug', $slug)->first();
        $entry = $existing ?? Entry::make($collection);
        $entry->setSlug($slug)
            ->setStatus($status)
            ->setData(array_merge($entry->data(), $entryData));

        if ($site !== null) {
            $entry->setSite($site);
        }

        $date = (string) ($data['post_date'] ?? $data['pubDate'] ?? '');
        if ($date !== '') {
            try {
                $entry->setDate(\Illuminate\Support\Carbon::parse($date));
            } catch (\Throwable) {
            }
        }

        $creator = (string) ($data['creator'] ?? '');
        if ($creator !== '' && isset($state->cursor['author_map'][$creator])) {
            $entry->set('author', $state->cursor['author_map'][$creator]);
        }

        return $entry->save();
    }

    private function relinkParents(JobState $state, string $itemsPath, string $collection): void
    {
        foreach ($this->readJsonl($itemsPath) as $row) {
            if ($row['type'] !== 'item' || ($row['data']['post_type'] ?? '') !== 'page') {
                continue;
            }
            $parentWp = (string) ($row['data']['post_parent'] ?? '0');
            if ($parentWp === '' || $parentWp === '0') {
                continue;
            }
            $childId = $state->cursor['id_map'][(string) ($row['data']['post_id'] ?? '')] ?? null;
            $parentId = $state->cursor['id_map'][$parentWp] ?? null;
            if (! $childId || ! $parentId) {
                continue;
            }
            $child = $this->entries->find($childId);
            if ($child) {
                $child->setParent($parentId)->save();
            }
        }
    }

    /**
     * @param  array<string, string>  $meta
     * @return array<string, mixed>
     */
    private function seoFromMeta(array $meta): array
    {
        $seo = [];
        $map = [
            '_yoast_wpseo_title' => 'title',
            '_yoast_wpseo_metadesc' => 'description',
            '_yoast_wpseo_canonical' => 'canonical',
            '_yoast_wpseo_meta-robots-noindex' => 'noindex',
            '_yoast_wpseo_meta-robots-nofollow' => 'nofollow',
            'rank_math_title' => 'title',
            'rank_math_description' => 'description',
            'rank_math_canonical_url' => 'canonical',
            'rank_math_robots' => 'robots',
        ];
        foreach ($map as $wp => $crom) {
            if (! isset($meta[$wp]) || $meta[$wp] === '') {
                continue;
            }
            if ($crom === 'noindex' || $crom === 'nofollow') {
                $seo[$crom] = in_array((string) $meta[$wp], ['1', 'yes', 'true'], true);
            } elseif ($crom === 'robots') {
                $robots = is_string($meta[$wp]) ? $meta[$wp] : '';
                if (str_contains($robots, 'noindex')) {
                    $seo['noindex'] = true;
                }
                if (str_contains($robots, 'nofollow')) {
                    $seo['nofollow'] = true;
                }
            } else {
                $seo[$crom] = (string) $meta[$wp];
            }
        }

        return $seo;
    }

    /**
     * @param  array<string, string>  $meta
     */
    private function siteFromMeta(array $meta): ?string
    {
        $locale = $meta['pll_language'] ?? $meta['language_code'] ?? $meta['_icl_lang_duplicate_of'] ?? null;
        // Prefer explicit language code keys used by Polylang / WPML.
        foreach (['language_code', 'pll_language', 'wpml_language'] as $key) {
            if (! empty($meta[$key]) && is_string($meta[$key])) {
                $locale = $meta[$key];
                break;
            }
        }
        if (! is_string($locale) || $locale === '') {
            return null;
        }
        foreach ($this->sites->all() as $site) {
            if (strcasecmp($site->handle(), $locale) === 0
                || str_starts_with(strtolower($site->locale()), strtolower($locale))
                || strcasecmp($site->lang(), $locale) === 0) {
                return $site->handle();
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $attachmentMap
     */
    private function rewriteMediaUrls(string $body, array $attachmentMap): string
    {
        // Attachment IDs aren't in HTML; leave absolute URLs. Featured images use the map.
        return $body;
    }

    private function importMedia(string $url, string $uploadsPath, bool $download, string $mediaDir): ?\Crom\Content\Asset
    {
        if ($url === '') {
            return null;
        }

        File::ensureDirectoryExists($mediaDir);
        $basename = basename(parse_url($url, PHP_URL_PATH) ?: $url);
        $basename = $basename !== '' ? $basename : 'file.bin';

        $local = null;
        if ($uploadsPath !== '') {
            $pathPart = parse_url($url, PHP_URL_PATH) ?: '';
            // Common WP pattern: …/wp-content/uploads/2020/01/file.jpg
            if (preg_match('#/wp-content/uploads/(.+)$#', $pathPart, $m)) {
                $candidate = rtrim($uploadsPath, '/').'/'.$m[1];
                if (is_file($candidate)) {
                    $local = $candidate;
                }
            }
            $direct = rtrim($uploadsPath, '/').'/'.$basename;
            if ($local === null && is_file($direct)) {
                $local = $direct;
            }
        }

        if ($local === null && $download && str_starts_with($url, 'http')) {
            $response = Http::timeout(20)->withOptions(['allow_redirects' => true])->get($url);
            if ($response->successful()) {
                $tmp = $mediaDir.'/'.$basename;
                File::put($tmp, $response->body());
                $local = $tmp;
            }
        }

        if ($local === null || ! is_file($local)) {
            return null;
        }

        $uploaded = new UploadedFile($local, $basename, null, null, true);

        return $this->assets->upload($uploaded, 'wordpress');
    }

    /**
     * @return \Generator<int, array{type: string, data: array<string, mixed>}>
     */
    private function readJsonl(string $path): \Generator
    {
        if (! is_file($path)) {
            return;
        }
        $fh = fopen($path, 'rb');
        if ($fh === false) {
            return;
        }
        try {
            while (($line = fgets($fh)) !== false) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $row = json_decode($line, true);
                if (is_array($row) && isset($row['type'], $row['data']) && is_array($row['data'])) {
                    yield $row;
                }
            }
        } finally {
            fclose($fh);
        }
    }
}
