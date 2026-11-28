<?php

declare(strict_types=1);

namespace Crom\Import\Csv;

use Crom\Content\Entry;
use Crom\Contracts\EntryRepository;
use Crom\Jobs\ChunkableJob;
use Crom\Jobs\JobState;
use Crom\Resources\ResourceManager;
use Crom\Resources\ResourceWriter;
use Crom\Support\CsvSafe;
use Illuminate\Support\Str;

/**
 * Chunked CSV import into a collection or custom resource.
 */
final class CsvImporter implements ChunkableJob
{
    public const TYPE = 'csv_import';

    public function __construct(
        private readonly EntryRepository $entries,
        private readonly ResourceManager $resources,
        private readonly ResourceWriter $writer,
    ) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function prepare(JobState $state): void
    {
        $path = (string) ($state->options['path'] ?? '');
        if ($path === '' || ! is_file($path)) {
            throw new \InvalidArgumentException(__('CSV file not found.'));
        }

        $delimiter = (string) ($state->options['delimiter'] ?? ',');
        $fh = fopen($path, 'rb');
        if ($fh === false) {
            throw new \RuntimeException(__('Could not open CSV.'));
        }

        try {
            $headers = fgetcsv($fh, 0, $delimiter, '"', '');
            if ($headers === false || $headers === [null]) {
                throw new \RuntimeException(__('CSV has no header row.'));
            }
            $headers = array_map(fn ($h) => trim((string) $h), $headers);
            $state->summary['headers'] = $headers;
            $state->summary['preview'] = [];
            $count = 0;
            while (($row = fgetcsv($fh, 0, $delimiter, '"', '')) !== false) {
                if ($row === [null] || $this->rowEmpty($row)) {
                    continue;
                }
                $count++;
                if (count($state->summary['preview']) < 5) {
                    $assoc = [];
                    foreach ($headers as $i => $header) {
                        $assoc[$header] = CsvSafe::cell($row[$i] ?? '');
                    }
                    $state->summary['preview'][] = $assoc;
                }
            }
            $state->total = max(1, $count);
            $state->cursor = ['offset' => 0, 'phase' => 'import', 'done' => false];
            $state->summary['dry_run'] = (bool) ($state->options['dry_run'] ?? false);
            $state->summary['target'] = (string) ($state->options['target'] ?? 'collection');
            $state->summary['handle'] = (string) ($state->options['handle'] ?? '');
            $state->message = __('CSV ready (:count rows).', ['count' => $count]);
        } finally {
            fclose($fh);
        }
    }

    public function chunk(JobState $state, callable $shouldStop): void
    {
        $path = (string) ($state->options['path'] ?? '');
        $delimiter = (string) ($state->options['delimiter'] ?? ',');
        $mapping = is_array($state->options['mapping'] ?? null) ? $state->options['mapping'] : [];
        $mode = (string) ($state->options['mode'] ?? 'create'); // create|update|upsert
        $matchOn = (string) ($state->options['match_on'] ?? 'slug');
        $dryRun = (bool) ($state->options['dry_run'] ?? false);
        $target = (string) ($state->options['target'] ?? 'collection');
        $handle = (string) ($state->options['handle'] ?? '');
        $offset = (int) ($state->cursor['offset'] ?? 0);

        $fh = fopen($path, 'rb');
        if ($fh === false) {
            throw new \RuntimeException(__('Could not open CSV.'));
        }

        try {
            $headers = fgetcsv($fh, 0, $delimiter, '"', '');
            $headers = array_map(fn ($h) => trim((string) $h), $headers ?: []);
            $line = 0;
            $rowNum = 1; // header
            while (($row = fgetcsv($fh, 0, $delimiter, '"', '')) !== false) {
                $rowNum++;
                if ($row === [null] || $this->rowEmpty($row)) {
                    continue;
                }
                if ($line++ < $offset) {
                    continue;
                }
                if ($shouldStop()) {
                    $state->cursor['offset'] = $line;
                    $state->message = __('Importing CSV…');

                    return;
                }

                $assoc = [];
                foreach ($headers as $i => $header) {
                    $assoc[$header] = (string) ($row[$i] ?? '');
                }

                try {
                    $values = $this->mapRow($assoc, $mapping);
                    if ($dryRun) {
                        $state->summary['would_import'] = (int) ($state->summary['would_import'] ?? 0) + 1;
                    } elseif ($target === 'resource') {
                        $this->importResource($handle, $values, $mode, $matchOn);
                    } else {
                        $this->importEntry($handle, $values, $mode, $matchOn);
                    }
                } catch (\Throwable $e) {
                    $state->addError($e->getMessage(), $rowNum);
                    $state->summary['failed'] = (int) ($state->summary['failed'] ?? 0) + 1;
                }

                $state->bumpProcessed();
                $state->cursor['offset'] = $line;
            }
        } finally {
            fclose($fh);
        }

        $state->cursor['phase'] = 'done';
        $state->cursor['done'] = true;
        $state->status = JobState::STATUS_COMPLETED;
        $state->message = $dryRun ? __('CSV dry run finished.') : __('CSV import finished.');
    }

    /**
     * @param  array<string, string>  $assoc
     * @param  array<string, string>  $mapping  field => column
     * @return array<string, mixed>
     */
    private function mapRow(array $assoc, array $mapping): array
    {
        if ($mapping === []) {
            return $assoc;
        }
        $out = [];
        foreach ($mapping as $field => $column) {
            if ($column === '' || $column === null) {
                continue;
            }
            $out[$field] = $assoc[$column] ?? null;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function importEntry(string $collection, array $values, string $mode, string $matchOn): void
    {
        if ($collection === '') {
            throw new \InvalidArgumentException(__('Collection handle is required.'));
        }

        $matchValue = $values[$matchOn] ?? null;
        $existing = null;
        if (is_string($matchValue) && $matchValue !== '' && in_array($mode, ['update', 'upsert'], true)) {
            if ($matchOn === 'slug') {
                $existing = $this->entries->query()->whereCollection($collection)->where('slug', $matchValue)->first();
            } else {
                $existing = $this->entries->query()->whereCollection($collection)->where($matchOn, $matchValue)->first();
            }
        }

        if ($mode === 'update' && ! $existing) {
            throw new \RuntimeException(__('No matching entry for :field = :value', [
                'field' => $matchOn,
                'value' => (string) $matchValue,
            ]));
        }

        if ($mode === 'create' && $existing) {
            throw new \RuntimeException(__('Entry already exists for :field = :value', [
                'field' => $matchOn,
                'value' => (string) $matchValue,
            ]));
        }

        $entry = $existing ?? Entry::make($collection);
        $slug = (string) ($values['slug'] ?? $entry->slug() ?? '');
        if ($slug === '' && isset($values['title'])) {
            $slug = Str::slug((string) $values['title']);
        }
        if ($slug !== '') {
            $entry->setSlug($slug);
        }
        if (isset($values['status']) && is_string($values['status'])) {
            $entry->setStatus($values['status']);
        }

        $data = $values;
        unset($data['slug'], $data['status'], $data['id']);
        $entry->setData(array_merge($entry->data(), $data))->save();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function importResource(string $handle, array $values, string $mode, string $matchOn): void
    {
        $resource = $this->resources->find($handle);
        if (! $resource) {
            throw new \InvalidArgumentException(__('Unknown resource [:handle].', ['handle' => $handle]));
        }

        $model = null;
        $matchValue = $values[$matchOn] ?? null;
        if (is_string($matchValue) && $matchValue !== '' && in_array($mode, ['update', 'upsert'], true)) {
            $model = $resource->query()->where($matchOn, $matchValue)->first();
        }

        if ($mode === 'update' && ! $model) {
            throw new \RuntimeException(__('No matching resource row for :field = :value', [
                'field' => $matchOn,
                'value' => (string) $matchValue,
            ]));
        }

        if ($mode === 'create' && $model) {
            throw new \RuntimeException(__('Resource row already exists for :field = :value', [
                'field' => $matchOn,
                'value' => (string) $matchValue,
            ]));
        }

        $model ??= $resource->newModel();
        $this->writer->save($resource, $model, $values);
    }

    /**
     * @param  list<mixed>  $row
     */
    private function rowEmpty(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }
}
