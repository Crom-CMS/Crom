<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Content\Entry;
use Crom\Content\Taxonomy;
use Crom\Content\Term;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\MenuRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Navigation\Menu;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lists, creates and edits navigation menus. The tree editor saves the whole menu as JSON.
 */
class NavigationController
{
    use AuthorizesPermission;

    public const MAX_DEPTH = 10;

    private const TYPES = ['entry', 'term', 'url', 'text'];

    public function __construct(
        private readonly MenuRepository $menus,
        private readonly EntryRepository $entries,
        private readonly CollectionRepository $collections,
        private readonly TaxonomyRepository $taxonomies,
        private readonly TermRepository $terms,
    ) {}

    public function index(): View
    {
        $this->authorize('navigation');

        return view('crom::cp.navigation.index', ['menus' => $this->menus->all()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('navigation');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'handle' => ['nullable', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/'],
        ]);
        $handle = ($data['handle'] ?? null) ?: Str::snake(Str::slug($data['title'], '_'));

        if (! preg_match('/^[a-z][a-z0-9_]*$/', $handle) || $this->menus->find($handle)) {
            return back()->withErrors(['handle' => __('A menu with this handle already exists, or the handle is invalid.')])->withInput();
        }

        $this->menus->save(Menu::make($handle, ['title' => $data['title']]));

        return redirect()->route('crom.navigation.show', $handle)->with('crom.status', __('Menu created.'));
    }

    public function show(string $menu): View
    {
        $this->authorize('navigation');
        $model = $this->find($menu);

        return view('crom::cp.navigation.show', [
            'menu' => $model,
            'state' => $this->state($model),
            'terms' => $this->termChoices(),
            'collections' => $this->collections->all()->mapWithKeys(fn ($collection) => [$collection->handle() => $collection->title()])->all(),
        ]);
    }

    public function update(Request $request, string $menu): JsonResponse
    {
        $this->authorize('navigation');
        $model = $this->find($menu);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'max_depth' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_DEPTH],
            'tree' => ['present', 'array'],
        ]);

        $config = $model->config();
        $config['title'] = $data['title'];
        $config['tree'] = $this->parseTree($data['tree'], 'tree', 1);

        if (($data['max_depth'] ?? null) === null) {
            unset($config['max_depth']);
        } else {
            $config['max_depth'] = (int) $data['max_depth'];
        }

        $saved = $this->menus->save(Menu::make($model->handle(), $config));

        return response()->json(['message' => __('Menu saved.'), 'menu' => $this->state($saved)]);
    }

    public function destroy(string $menu): RedirectResponse
    {
        $this->authorize('navigation');
        $this->menus->delete($this->find($menu));

        return redirect()->route('crom.navigation.index')->with('crom.status', __('Menu deleted.'));
    }

    /**
     * Editor nodes back to stored items, validating each one.
     *
     * @return array<int, array<string, mixed>>
     */
    private function parseTree(array $nodes, string $path, int $depth): array
    {
        if ($depth > self::MAX_DEPTH && $nodes !== []) {
            throw ValidationException::withMessages([$path => __('Menus can be at most :depth levels deep.', ['depth' => self::MAX_DEPTH])]);
        }

        $items = [];

        foreach (array_values($nodes) as $index => $node) {
            $at = "{$path}.{$index}";
            $node = is_array($node) ? $node : [];
            $type = $node['type'] ?? null;
            $title = trim((string) ($node['title'] ?? ''));
            $extra = is_array($node['extra'] ?? null) ? $node['extra'] : [];
            $fail = fn (string $message) => throw ValidationException::withMessages([$at => $message]);

            if (! in_array($type, self::TYPES, true)) {
                $fail(__('Choose what this item links to.'));
            }

            if (mb_strlen($title) > 200) {
                $fail(__('The title may not be longer than 200 characters.'));
            }

            $item = match ($type) {
                'entry' => ['entry' => $this->entryValue($node['entry'] ?? null) ?? $fail(__('Choose an entry.'))],
                'term' => ['term' => $this->termValue($node['term'] ?? null) ?? $fail(__('Choose a term.'))],
                'url' => ['url' => $this->urlValue($node['url'] ?? null) ?? $fail(__('Enter a URL starting with /, #, http://, https://, mailto: or tel:.'))],
                'text' => $title === '' ? $fail(__('A text item needs a title.')) : [],
            };

            if ($title !== '') {
                $item['title'] = $title;
            }

            if (! empty($node['new_window'])) {
                $item['new_window'] = true;
            }

            foreach ($extra as $key => $value) {
                if (is_string($key) && ! in_array($key, ['entry', 'term', 'url', 'title', 'children', 'new_window'], true)) {
                    $item[$key] = $value;
                }
            }

            $children = $this->parseTree(is_array($node['children'] ?? null) ? $node['children'] : [], "{$at}.children", $depth + 1);

            if ($children !== []) {
                $item['children'] = $children;
            }

            $items[] = $item;
        }

        return $items;
    }

    private function entryValue(mixed $id): ?string
    {
        return is_string($id) && $id !== '' && $this->entries->find($id) ? $id : null;
    }

    private function termValue(mixed $key): ?string
    {
        if (! is_string($key) || ! str_contains($key, Menu::TERM_SEPARATOR)) {
            return null;
        }

        [$taxonomy, $slug] = explode(Menu::TERM_SEPARATOR, $key, 2);

        return $this->terms->find($taxonomy, $slug) ? $key : null;
    }

    private function urlValue(mixed $url): ?string
    {
        $url = trim((string) $url);

        return $url !== '' && mb_strlen($url) <= 2000 && preg_match('~^(/|#|\?|https?://|mailto:|tel:)\S*$~i', $url) ? $url : null;
    }

    /**
     * The menu as editor state: settings plus nodes with display labels.
     *
     * @return array<string, mixed>
     */
    private function state(Menu $menu): array
    {
        $entryIds = [];
        $walk = function (array $items) use (&$walk, &$entryIds): void {
            foreach ($items as $item) {
                if (is_string($item['entry'] ?? null)) {
                    $entryIds[] = $item['entry'];
                }
                $walk($item['children'] ?? []);
            }
        };
        $walk($menu->tree());

        $entries = $entryIds === [] ? collect() : $this->entries->findMany(array_values(array_unique($entryIds)))->keyBy(fn (Entry $entry) => $entry->id());
        $terms = collect($this->termChoices())->keyBy('value');

        $nodes = function (array $items) use (&$nodes, $entries, $terms): array {
            return array_map(function (array $item) use ($nodes, $entries, $terms) {
                $type = match (true) {
                    isset($item['entry']) => 'entry',
                    isset($item['term']) => 'term',
                    isset($item['url']) => 'url',
                    default => 'text',
                };
                $entry = $type === 'entry' ? $entries->get($item['entry']) : null;
                $term = $type === 'term' ? $terms->get($item['term']) : null;

                return [
                    'type' => $type,
                    'entry' => $item['entry'] ?? null,
                    'term' => $item['term'] ?? null,
                    'url' => $item['url'] ?? null,
                    'title' => $item['title'] ?? '',
                    'new_window' => (bool) ($item['new_window'] ?? false),
                    'target' => match ($type) {
                        'entry' => $entry ? ['label' => $entry->title(), 'hint' => $entry->url() ?? $entry->collectionHandle(), 'status' => $entry->status()] : null,
                        'term' => $term ? ['label' => $term['label'], 'hint' => $term['group'], 'status' => 'published'] : null,
                        default => null,
                    },
                    'extra' => (object) array_diff_key($item, array_flip(['entry', 'term', 'url', 'title', 'children', 'new_window'])),
                    'children' => $nodes($item['children'] ?? []),
                ];
            }, $items);
        };

        return [
            'title' => $menu->title(),
            'max_depth' => $menu->maxDepth(),
            'tree' => $nodes($menu->tree()),
        ];
    }

    /**
     * Every term, for the term picker.
     *
     * @return array<int, array{value: string, label: string, group: string}>
     */
    private function termChoices(): array
    {
        return $this->taxonomies->all()->flatMap(fn (Taxonomy $taxonomy) => $taxonomy->terms()->map(fn (Term $term) => [
            'value' => $taxonomy->handle().Menu::TERM_SEPARATOR.$term->slug(),
            'label' => $term->title(),
            'group' => $taxonomy->title(),
        ])->values())->values()->all();
    }

    private function find(string $handle): Menu
    {
        return $this->menus->find($handle) ?? abort(404);
    }
}
