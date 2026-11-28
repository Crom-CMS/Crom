<?php

declare(strict_types=1);

namespace Crom\Stores\File;

use Crom\Contracts\FormRepository;
use Crom\Forms\Form;
use Crom\Support\Files;
use Crom\Support\Yaml;
use Illuminate\Support\Collection;

/**
 * Form definitions stored as content/forms/{handle}.yaml.
 */
class FileFormRepository implements FormRepository
{
    /** @var Collection<string, Form>|null */
    private ?Collection $forms = null;

    public function __construct(private readonly string $contentPath) {}

    public function all(): Collection
    {
        return $this->forms ??= (new Collection(glob($this->directory().'/*.yaml') ?: []))
            ->mapWithKeys(fn (string $file) => [
                basename($file, '.yaml') => Form::make(basename($file, '.yaml'), (array) Yaml::parseFile($file)),
            ])
            ->sortBy(fn (Form $form) => $form->title());
    }

    public function find(string $handle): ?Form
    {
        return $this->all()->get($handle);
    }

    public function save(Form $form): Form
    {
        Files::atomicWrite($this->path($form), Yaml::dump($form->config()));
        $this->forms = null;

        return $form;
    }

    public function delete(Form $form): void
    {
        Files::delete($this->path($form));
        $this->forms = null;
    }

    private function path(Form $form): string
    {
        return $this->directory().'/'.Files::safeHandle($form->handle()).'.yaml';
    }

    private function directory(): string
    {
        return $this->contentPath.'/forms';
    }
}
