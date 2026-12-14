<?php

declare(strict_types=1);

namespace Crom\Cp\Livewire;

use Crom\Blueprints\Blueprint;
use Crom\Blueprints\BlueprintRepository;
use Crom\Content\Collection;
use Crom\Content\Entry;
use Crom\Content\Homepage;
use Crom\Content\User;
use Crom\Contracts\CollectionRepository;
use Crom\Contracts\EntryRepository;
use Crom\Contracts\UserRepository;
use Crom\Cp\Livewire\Concerns\HasBlueprintForm;
use Crom\Cp\Support\EntryTree;
use Crom\Revisions\ReviewRequestedMail;
use Crom\Revisions\Revision;
use Crom\Revisions\RevisionManager;
use Crom\Seo\Redirect;
use Crom\Seo\RedirectRepository;
use Crom\Seo\SocialImage\SocialImageService;
use Crom\Sites\Sites;
use Crom\View\PageRenderer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Throwable;

/**
 * Creates and edits an entry through its blueprint.
 */
class EntryEditor extends CpComponent
{
    use HasBlueprintForm;

    #[Locked]
    public string $collection;

    #[Locked]
    public ?string $entryId = null;

    #[Locked]
    public string $blueprintHandle;

    #[Locked]
    public string $status = Entry::DRAFT;

    public ?string $parent = null;

    /** @var list<string> */
    public array $overrideHandles = [];

    /** @var list<string> fields reset to origin on next save */
    public array $resetFields = [];

    public bool $isLocalization = false;

    public bool $hasWorkingCopy = false;

    public bool $revisionsEnabled = false;

    public bool $reviewWorkflow = false;

    public ?string $diffFrom = null;

    public ?string $diffTo = null;

    public string $revisionMessage = '';

    public string $reviewComment = '';

    public function mount(string $collection, ?string $entryId = null, ?string $blueprint = null, ?string $parent = null): void
    {
        $this->collection = $collection;
        $this->entryId = $entryId;
        $this->authorizeAbility('collections.'.$collection.'.'.($entryId ? 'edit' : 'create'));
        $model = $this->collectionModel();

        $entry = $entryId ? $this->entry() : null;
        $this->blueprintHandle = app(BlueprintRepository::class)
            ->forCollection($model, $entry?->blueprintHandle() ?? $blueprint)
            ->handle();

        $this->revisionsEnabled = app(RevisionManager::class)->enabledFor(
            $entry ?? Entry::make($collection)->setSite(app(Sites::class)->current()->handle())
        );
        $this->reviewWorkflow = $model->usesReviewWorkflow();

        if ($entry) {
            $this->status = $entry->status();
            $this->parent = $entry->parent();
            $this->isLocalization = $entry->isLocalization();
            $this->overrideHandles = $entry->overrideHandles();

            $working = $this->revisionsEnabled ? app(RevisionManager::class)->workingCopy($entry) : null;
            $this->hasWorkingCopy = $working !== null;

            if ($working) {
                $snap = $working->snapshot();
                $data = (array) ($snap['data'] ?? []) + [
                    'slug' => $snap['slug'] ?? $entry->slug(),
                    'date' => $snap['date'] ?? $entry->date()?->format('Y-m-d H:i'),
                ];
                $this->parent = $snap['parent'] ?? $this->parent;
            } else {
                $data = $entry->data() + [
                    'slug' => $entry->slug(),
                    'date' => $entry->date()?->format('Y-m-d H:i'),
                ];
            }
        } else {
            $this->parent = $model->structured() && $parent && app(EntryRepository::class)->find($parent) ? $parent : null;
            $data = $model->dated() ? ['date' => Carbon::now()->format('Y-m-d')] : [];
        }

        $this->values = $this->blueprint()->preProcess($data);
    }

    public function resetField(string $handle): void
    {
        $entry = $this->entry();
        abort_unless($entry?->isLocalization(), 404);
        abort_unless($entry->fieldIsLocalizable($handle), 422);

        $origin = $entry->origin();
        $raw = $origin?->get($handle);
        $field = $this->blueprint()->field($handle);
        data_set($this->values, $handle, $field ? $field->fieldtype()->preProcess($raw) : $raw);

        $this->resetFields = array_values(array_unique([...$this->resetFields, $handle]));
        $this->overrideHandles = array_values(array_filter(
            $this->overrideHandles,
            fn ($h) => $h !== $handle && ! str_starts_with($h, $handle.'.')
        ));
    }

    public function saveDraft(): void
    {
        $this->authorizeAbility('collections.'.$this->collection.'.'.($this->entryId ? 'edit' : 'create'));
        $this->persist(Entry::DRAFT);
    }

    public function publish(): void
    {
        $this->authorizeAbility('collections.'.$this->collection.'.publish');
        $this->persist(Entry::PUBLISHED);
    }

    public function unpublish(): void
    {
        $this->authorizeAbility('collections.'.$this->collection.'.publish');
        $this->persist(Entry::DRAFT, Revision::ACTION_UNPUBLISH);
    }

    public function save(): void
    {
        $this->authorizeAbility('collections.'.$this->collection.'.'.($this->entryId ? 'edit' : 'create'));
        $this->persist($this->status);
    }

    public function publishChanges(): void
    {
        $this->authorizeAbility('collections.'.$this->collection.'.publish');
        $entry = $this->entry();
        abort_unless($entry && $this->hasWorkingCopy, 404);

        $previousUri = $entry->published() ? $entry->url() : null;

        // Persist the current form into the working copy, then publish it.
        $this->persist(Entry::PUBLISHED, null, null, forceWorkingCopy: true);

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $entry = $this->entry();
        app(RevisionManager::class)->publishWorkingCopy(
            $entry,
            $this->revisionMessage !== '' ? $this->revisionMessage : null,
        );

        $newUri = $entry->published() ? $entry->url() : null;
        if ($previousUri && $newUri && $previousUri !== $newUri && $previousUri !== '/') {
            app(RedirectRepository::class)->put(new Redirect($previousUri, $newUri, 301));
        }

        $this->hasWorkingCopy = false;
        $this->status = Entry::PUBLISHED;
        $this->values['slug'] = $entry->slug();
        $this->revisionMessage = '';
        $this->dispatch('crom-saved');
        $this->toast(__('Published changes.'));
    }

    public function discardChanges(): void
    {
        $this->authorizeAbility('collections.'.$this->collection.'.edit');
        $entry = $this->entry();
        abort_unless($entry && $this->hasWorkingCopy, 404);

        app(RevisionManager::class)->discardWorkingCopy($entry);
        $this->hasWorkingCopy = false;

        $data = $entry->data() + [
            'slug' => $entry->slug(),
            'date' => $entry->date()?->format('Y-m-d H:i'),
        ];
        $this->values = $this->blueprint()->preProcess($data);
        $this->parent = $entry->parent();
        $this->toast(__('Discarded unpublished changes.'));
    }

    public function submitForReview(): void
    {
        $this->authorizeAbility('collections.'.$this->collection.'.'.($this->entryId ? 'edit' : 'create'));
        abort_unless($this->reviewWorkflow, 404);
        $this->persist(Entry::IN_REVIEW, Revision::ACTION_SUBMIT);
        $this->notifyReviewers();
    }

    public function requestChanges(): void
    {
        $this->authorizeAbility('collections.'.$this->collection.'.publish');
        abort_unless($this->reviewWorkflow, 404);
        $this->persist(Entry::DRAFT, Revision::ACTION_REQUEST_CHANGES, $this->reviewComment ?: __('Changes requested'));
        $this->reviewComment = '';
    }

    public function restoreRevision(string $revisionId): void
    {
        $this->authorizeAbility('collections.'.$this->collection.'.edit');
        $entry = $this->entry();
        $revision = app(RevisionManager::class)->find($revisionId);
        abort_unless($entry && $revision && $revision->entryId() === $entry->id(), 404);

        app(RevisionManager::class)->restore($entry, $revision);
        $this->hasWorkingCopy = app(RevisionManager::class)->hasWorkingCopy($entry);

        $source = $this->hasWorkingCopy
            ? app(RevisionManager::class)->workingCopy($entry)?->snapshot()
            : app(RevisionManager::class)->snapshot($entry);

        $data = (array) ($source['data'] ?? []) + [
            'slug' => $source['slug'] ?? $entry->slug(),
            'date' => $source['date'] ?? $entry->date()?->format('Y-m-d H:i'),
        ];
        $this->values = $this->blueprint()->preProcess($data);
        $this->status = $entry->status();
        $this->toast(__('Revision restored.'));
    }

    public function delete(): void
    {
        $this->authorizeAbility('collections.'.$this->collection.'.delete');
        $entry = $this->entry();

        if ($entry) {
            $entry->delete();
        }

        session()->flash('crom.status', __('Entry deleted.'));
        $this->redirectRoute('crom.collections.show', $this->collection);
    }

    public function setHomepage(): void
    {
        $this->authorizeAbility('collections.'.$this->collection.'.edit');
        $entry = $this->entry();
        $collection = $this->collectionModel();
        abort_unless($entry && $collection->expectsRoot() && $collection->structured(), 404);

        app(Homepage::class)->assign($collection, $entry);
        $this->parent = null;
        $this->toast(__('This page is now the homepage.'));
    }

    /**
     * Render the current form values as HTML for the in-CP live preview pane (unsaved OK).
     */
    #[Renderless]
    public function livePreview(): string
    {
        $this->authorizeAbility('collections.'.$this->collection.'.'.($this->entryId ? 'edit' : 'create'));

        try {
            $data = $this->blueprint()->process($this->values);
            $slug = Str::slug((string) ($data['slug'] ?? '')) ?: Str::slug((string) ($data['title'] ?? 'preview'));
            $date = $data['date'] ?? null;
            unset($data['slug'], $data['date']);

            $collection = $this->collectionModel();
            $entry = ($this->entryId ? $this->entry() : null) ?? Entry::make($collection->handle());
            $entry->setData($data)
                ->setSlug($slug ?: 'preview')
                ->setBlueprint($this->blueprintHandle)
                ->setStatus($this->status ?: Entry::DRAFT);

            if ($this->entryId === null) {
                $entry->setId('preview');
            }

            if ($collection->dated()) {
                $entry->setDate($date ?: Carbon::now()->startOfDay());
            }

            if ($collection->structured()) {
                $entry->setParent($this->parent ?: null);
            }

            $html = app(PageRenderer::class)->renderEntry($entry, Request::create($entry->url() ?: '/', 'GET'));

            return $html !== '' ? $html : '<p style="padding:2rem;font-family:sans-serif">'.e(__('Nothing to preview.')).'</p>';
        } catch (Throwable $e) {
            return '<p style="padding:2rem;font-family:sans-serif;color:#b91c1c">'.e($e->getMessage()).'</p>';
        }
    }

    public function render(): View
    {
        $entry = $this->entryId ? $this->entry() : null;
        $collection = $this->collectionModel();
        $manager = app(RevisionManager::class);

        $localizations = [];

        if ($entry && app(Sites::class)->enabled()) {
            foreach (app(Sites::class)->all() as $site) {
                $loc = $entry->localization($site->handle());
                $localizations[] = [
                    'handle' => $site->handle(),
                    'name' => $site->name(),
                    'entry_id' => $loc?->id(),
                    'status' => $loc?->status(),
                    'is_current' => $loc?->id() === $entry->id(),
                    'url' => $loc ? route('crom.entries.edit', [$collection->handle(), $loc->id()]) : null,
                ];
            }
        }

        $fieldMeta = [];

        if ($entry?->isLocalization()) {
            foreach ($this->blueprint()->fields() as $field) {
                $handle = $field->handle();
                $fieldMeta[$handle] = [
                    'locked' => $entry->fieldIsLocked($handle),
                    'inherited' => in_array($handle, $this->resetFields, true)
                        || ($entry->fieldIsInherited($handle) && ! in_array($handle, $this->overrideHandles, true)),
                    'localizable' => $entry->fieldIsLocalizable($handle),
                ];
            }
        }

        $revisions = $entry && $this->revisionsEnabled ? $manager->history($entry) : collect();
        $diff = [];

        if ($this->diffFrom && $this->diffTo) {
            $from = $manager->find($this->diffFrom);
            $to = $manager->find($this->diffTo);

            if ($from && $to && $from->entryId() === $entry?->id() && $to->entryId() === $entry?->id()) {
                $diff = $manager->diff($from, $to);
            }
        }

        $canPublish = $this->userCan('collections.'.$this->collection.'.publish');

        $reviewFeedback = null;
        if ($entry && $this->revisionsEnabled) {
            $feedback = $revisions->first(fn (Revision $r) => $r->action() === Revision::ACTION_REQUEST_CHANGES);
            if ($feedback?->message()) {
                $reviewFeedback = $feedback->message();
            }
        }

        $ogPreviewUrl = null;
        if ($entry && app(SocialImageService::class)->enabled()) {
            $ogPreviewUrl = app(SocialImageService::class)->entryUrl($entry).'?v='.($entry->updatedAt()?->timestamp ?? time());
        }

        return view('crom::cp.livewire.entry-editor', [
            'blueprint' => $this->blueprint(),
            'collectionModel' => $collection,
            'entry' => $entry,
            'parentOptions' => $collection->structured() ? $this->parentOptions($collection) : [],
            'isHomepage' => $entry !== null && $entry->uri() === '/',
            'previewUrl' => $entry?->url() ? $entry->url().($entry->published() ? '' : '?preview=1') : null,
            'ogPreviewUrl' => $ogPreviewUrl,
            'localizations' => $localizations,
            'fieldMeta' => $fieldMeta,
            'revisions' => $revisions,
            'diff' => $diff,
            'canPublish' => $canPublish,
            'displayStatus' => $entry?->displayStatus() ?? $this->status,
            'reviewFeedback' => $reviewFeedback,
        ]);
    }

    public function createLocalization(string $site): void
    {
        $this->authorizeAbility('collections.'.$this->collection.'.create');
        $entry = $this->entry();
        abort_unless($entry && ! $entry->originId(), 404);
        abort_unless(app(Sites::class)->find($site), 404);

        if ($existing = $entry->localization($site)) {
            $this->redirectRoute('crom.entries.edit', [$this->collection, $existing->id()]);

            return;
        }

        $localization = Entry::make($entry->collectionHandle())
            ->setSite($site)
            ->setOrigin($entry->id())
            ->setSlug($entry->slug())
            ->setStatus(Entry::DRAFT)
            ->setDate($entry->date())
            ->setBlueprint($entry->blueprintHandle())
            ->setData([]);

        app(EntryRepository::class)->save($localization);
        $this->redirectRoute('crom.entries.edit', [$this->collection, $localization->id()]);
    }

    protected function blueprint(): Blueprint
    {
        return app(BlueprintRepository::class)->forCollection($this->collectionModel(), $this->blueprintHandle);
    }

    private function persist(string $status, ?string $revisionAction = null, ?string $message = null, bool $forceWorkingCopy = false): void
    {
        $collection = $this->collectionModel();
        $data = $this->validatedValues();

        $slug = Str::slug((string) ($data['slug'] ?? '')) ?: Str::slug((string) ($data['title'] ?? ''));
        $date = $data['date'] ?? null;
        unset($data['slug'], $data['date']);

        if ($this->slugTaken($slug)) {
            $this->addError('values.slug', __('This slug is already used in this collection.'));

            return;
        }

        $entry = ($this->entryId ? $this->entry() : null) ?? Entry::make($collection->handle())
            ->setSite(app(Sites::class)->current()->handle());
        $isNew = $entry->id() === null;
        $previousUri = (! $isNew && $entry->published()) ? $entry->url() : null;
        $wasPublished = ! $isNew && $entry->published();
        $manager = app(RevisionManager::class);

        // Published entry + Save (or preparing Publish changes) → working copy.
        $useWorkingCopy = $forceWorkingCopy || (
            ! $isNew
            && $wasPublished
            && $manager->enabledFor($entry)
            && $status === Entry::PUBLISHED
            && $revisionAction === null
        );

        if ($entry->isLocalization()) {
            $origin = $entry->origin();
            $stored = [];

            foreach ($data as $key => $value) {
                if (! $entry->fieldIsLocalizable((string) $key)) {
                    continue;
                }

                if (in_array($key, $this->resetFields, true)) {
                    continue;
                }

                $wasOverride = in_array($key, $this->overrideHandles, true);
                $differs = $origin ? $origin->get($key) !== $value : true;

                if ($wasOverride || $differs) {
                    $stored[$key] = $value;
                }
            }

            $data = $stored;
        }

        $parent = null;

        if ($collection->structured()) {
            $parent = $this->parent ?: null;

            if (! $isNew && $collection->homeEntryId($entry->site()) === $entry->id()) {
                $parent = null;
            }
        }

        $snapshot = [
            'slug' => $slug ?: $entry->slug(),
            'status' => $status,
            'date' => $collection->dated() ? ($date ?: Carbon::now()->startOfDay()->format('Y-m-d')) : ($entry->date()?->format('Y-m-d H:i')),
            'parent' => $parent,
            'order' => $entry->order(),
            'blueprint' => $this->blueprintHandle,
            'data' => $data,
        ];

        if ($useWorkingCopy) {
            $manager->saveWorkingCopy(
                $entry,
                $snapshot,
                $this->revisionMessage !== '' ? $this->revisionMessage : $message,
            );
            $this->hasWorkingCopy = true;
            $this->revisionMessage = '';
            $this->dispatch('crom-saved');

            if (! $forceWorkingCopy) {
                $this->toast(__('Saved unpublished changes.'));
            }

            return;
        }

        $entry->setData($data)
            ->setSlug($slug ?: null)
            ->setBlueprint($this->blueprintHandle)
            ->setStatus($status);

        if ($collection->dated()) {
            $entry->setDate($date ?: Carbon::now()->startOfDay());
        }

        if ($collection->structured()) {
            $entry->setParent($parent);
        }

        try {
            app(EntryRepository::class)->save($entry);
        } catch (InvalidArgumentException $e) {
            $this->addError('values.slug', $e->getMessage());

            return;
        }

        if ($manager->enabledFor($entry)) {
            $action = $revisionAction ?? match (true) {
                $status === Entry::PUBLISHED && (! $wasPublished || $isNew) => Revision::ACTION_PUBLISH,
                $status === Entry::DRAFT && $wasPublished => Revision::ACTION_UNPUBLISH,
                $status === Entry::IN_REVIEW => Revision::ACTION_SUBMIT,
                default => Revision::ACTION_SAVE,
            };
            $manager->record($entry, $action, $message ?? ($this->revisionMessage !== '' ? $this->revisionMessage : null));
            $manager->discardWorkingCopy($entry);
            $this->hasWorkingCopy = false;
        }

        $this->finishPersist($entry, $previousUri, $isNew, $status);
    }

    private function finishPersist(Entry $entry, ?string $previousUri, bool $isNew, string $status): void
    {
        $newUri = $entry->published() ? $entry->url() : null;
        if ($previousUri && $newUri && $previousUri !== $newUri && $previousUri !== '/') {
            app(RedirectRepository::class)->put(new Redirect($previousUri, $newUri, 301));
        }

        $message = match (true) {
            $status === Entry::IN_REVIEW => __('Submitted for review.'),
            $status === $this->status && ! $isNew => __('Saved.'),
            $status === Entry::PUBLISHED => __('Published.'),
            $this->status === Entry::PUBLISHED && ! $isNew => __('Unpublished.'),
            default => __('Saved.'),
        };

        if ($isNew) {
            session()->flash('crom.status', $message);
            $this->redirectRoute('crom.entries.edit', [$entry->collectionHandle(), $entry->id()]);

            return;
        }

        $this->status = $entry->status();
        $this->values['slug'] = $entry->slug();
        $this->revisionMessage = '';
        $this->dispatch('crom-saved');
        $this->toast($message);
    }

    private function notifyReviewers(): void
    {
        $entry = $this->entry();

        if (! $entry) {
            return;
        }

        $author = Auth::guard('crom')->user();
        $permission = 'collections.'.$this->collection.'.publish';

        foreach (app(UserRepository::class)->all() as $user) {
            if (! $user instanceof User || ! $user->can($permission)) {
                continue;
            }

            if ($author instanceof User && $user->id() === $author->id()) {
                continue;
            }

            if (! $user->email()) {
                continue;
            }

            try {
                Mail::to($user->email())->send(new ReviewRequestedMail($entry, $author instanceof User ? $author : null));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function userCan(string $ability): bool
    {
        $user = Auth::guard('crom')->user();

        return $user instanceof User && $user->can($ability);
    }

    private function slugTaken(string $slug): bool
    {
        if ($slug === '') {
            return false;
        }

        $entry = $this->entryId ? $this->entry() : null;
        $site = $entry?->site() ?? app(Sites::class)->current()->handle();

        $match = app(EntryRepository::class)->query()
            ->whereSite($site)
            ->whereCollection($this->collection)
            ->where('slug', $slug)
            ->first();

        return $match !== null && $match->id() !== $this->entryId;
    }

    /**
     * @return array<string, string> id => indented title, excluding this entry and its descendants
     */
    private function parentOptions(Collection $collection): array
    {
        $options = [];

        $walk = function (array $branches, int $depth) use (&$walk, &$options): void {
            foreach ($branches as $branch) {
                if ($branch['entry']->id() === $this->entryId) {
                    continue;
                }

                $options[$branch['entry']->id()] = str_repeat('— ', $depth).$branch['entry']->title();
                $walk($branch['children'], $depth + 1);
            }
        };

        $walk(app(EntryTree::class)->build($collection), 0);

        return $options;
    }

    private function collectionModel(): Collection
    {
        return app(CollectionRepository::class)->find($this->collection) ?? abort(404);
    }

    private function entry(): ?Entry
    {
        $entry = app(EntryRepository::class)->find((string) $this->entryId);

        abort_if(! $entry || $entry->collectionHandle() !== $this->collection, 404);

        return $entry;
    }
}
