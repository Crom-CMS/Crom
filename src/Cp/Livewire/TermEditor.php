<?php

declare(strict_types=1);

namespace Crom\Cp\Livewire;

use Crom\Blueprints\Blueprint;
use Crom\Content\Taxonomy;
use Crom\Content\Term;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\TaxonomyRepository;
use Crom\Contracts\TermRepository;
use Crom\Cp\Livewire\Concerns\HasBlueprintForm;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Locked;

/**
 * Creates and edits a taxonomy term through the taxonomy's blueprint.
 */
class TermEditor extends CpComponent
{
    use HasBlueprintForm;

    #[Locked]
    public string $taxonomy;

    #[Locked]
    public ?string $slug = null;

    public function mount(string $taxonomy, ?string $slug = null): void
    {
        $this->authorizeAbility('taxonomies');
        $this->taxonomy = $taxonomy;
        $this->slug = $slug;
        $term = $slug ? $this->term() : null;

        $this->values = $this->blueprint()->preProcess($term ? $term->data() + ['slug' => $term->slug()] : []);
    }

    public function save(): void
    {
        $this->authorizeAbility('taxonomies');
        $data = $this->validatedValues();
        $slug = Str::slug((string) ($data['slug'] ?? '')) ?: Str::slug((string) ($data['title'] ?? ''));
        unset($data['slug']);

        if ($slug === '') {
            $this->addError('values.slug', __('The slug is required.'));

            return;
        }

        $repository = app(TermRepository::class);
        $term = $this->slug ? $this->term() : null;

        if ($slug !== $this->slug && $repository->find($this->taxonomy, $slug)) {
            $this->addError('values.slug', __('Another term already uses the slug :slug.', ['slug' => $slug]));

            return;
        }

        $term ??= Term::make($this->taxonomy, $slug);
        $previous = $this->slug;
        $term->setData($data)->setSlug($slug);

        try {
            $repository->save($term);
        } catch (InvalidArgumentException $e) {
            $this->addError('values.slug', $e->getMessage());

            return;
        }

        if ($previous !== null && $previous !== $slug) {
            $this->renameInEntries($previous, $slug);
        }

        if ($previous !== $slug) {
            session()->flash('crom.status', $previous === null ? __('Term created.') : __('Saved.'));
            $this->redirectRoute('crom.terms.edit', [$this->taxonomy, $slug]);

            return;
        }

        $this->dispatch('crom-saved');
        $this->toast(__('Saved.'));
    }

    public function render(): View
    {
        $term = $this->slug ? $this->term() : null;

        return view('crom::cp.livewire.term-editor', [
            'taxonomyModel' => $this->taxonomyModel(),
            'term' => $term,
            'blueprint' => $this->blueprint(),
            'entriesCount' => $term?->entriesCount(),
        ]);
    }

    protected function blueprint(): Blueprint
    {
        return $this->taxonomyModel()->blueprint();
    }

    /**
     * Point entries tagged with the old slug at the new one (drafts included).
     */
    private function renameInEntries(string $from, string $to): void
    {
        $taxonomy = $this->taxonomyModel();
        $field = $taxonomy->fieldHandle();
        $query = app(EntryRepository::class)->query()->whereContains($field, $from);

        if ($taxonomy->collections() !== []) {
            $query->whereCollection($taxonomy->collections());
        }

        foreach ($query->get() as $entry) {
            $value = $entry->get($field);
            $entry->set($field, is_array($value)
                ? array_values(array_unique(array_map(fn ($slug) => $slug === $from ? $to : $slug, $value)))
                : $to);
            $entry->save();
        }
    }

    private function taxonomyModel(): Taxonomy
    {
        return app(TaxonomyRepository::class)->find($this->taxonomy) ?? abort(404);
    }

    private function term(): Term
    {
        return app(TermRepository::class)->find($this->taxonomy, (string) $this->slug) ?? abort(404);
    }
}
