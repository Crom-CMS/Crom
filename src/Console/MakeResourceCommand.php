<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Blueprints\BlueprintRepository;
use Crom\Support\Files;
use Crom\Support\Yaml;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Generate a crom.resources config stub and a blueprint from a model's table.
 */
class MakeResourceCommand extends Command
{
    protected $signature = 'crom:make-resource
        {model : Eloquent model class (e.g. App\\Models\\Product)}
        {--handle= : Resource handle (default: plural snake of the model)}
        {--title= : CP title}
        {--force : Overwrite an existing blueprint}';

    protected $description = 'Generate a Crom custom resource config entry and blueprint from a model table';

    public function handle(BlueprintRepository $blueprints): int
    {
        $class = ltrim((string) $this->argument('model'), '\\');

        if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
            $this->components->error("[{$class}] is not an Eloquent model.");

            return self::FAILURE;
        }

        /** @var Model $model */
        $model = new $class;
        $handle = $this->option('handle') ?: Str::snake(Str::pluralStudly(class_basename($class)));
        $title = $this->option('title') ?: Str::headline($handle);
        $table = $model->getTable();
        $connection = $model->getConnectionName();

        if (! Schema::connection($connection)->hasTable($table)) {
            $this->components->error("Table [{$table}] does not exist.");

            return self::FAILURE;
        }

        $columns = Schema::connection($connection)->getColumnListing($table);
        // Never scaffold secret / auth columns into the public blueprint.
        $skip = [
            $model->getKeyName(),
            'created_at',
            'updated_at',
            'deleted_at',
            'remember_token',
            'password',
            'password_confirmation',
            'secret',
            'secret_token',
            'api_token',
            'api_key',
            'token',
        ];
        $titleField = in_array('name', $columns, true) ? 'name'
            : (in_array('title', $columns, true) ? 'title' : ($columns[1] ?? $columns[0] ?? 'id'));

        $fields = [];
        foreach ($columns as $column) {
            if (in_array($column, $skip, true)) {
                continue;
            }

            $fields[] = [
                'handle' => $column,
                'field' => $this->fieldForColumn($column, $connection, $table, $titleField),
            ];
        }

        if ($fields === []) {
            $fields[] = [
                'handle' => $titleField,
                'field' => ['type' => 'text', 'display' => Str::headline($titleField), 'validate' => ['required']],
            ];
        }

        $key = 'resources/'.$handle;
        if ($blueprints->existsInApp($key) && ! $this->option('force')) {
            $this->components->error("Blueprint [{$key}] already exists. Use --force to overwrite.");

            return self::FAILURE;
        }

        $blueprints->write($key, [
            'title' => $title,
            'tabs' => ['main' => ['title' => __('Content'), 'fields' => $fields]],
        ]);

        $listingColumns = array_values(array_filter(
            array_map(fn ($f) => $f['handle'], $fields),
            fn ($h) => ! in_array($h, ['content', 'body', 'description', 'meta'], true),
        ));
        $listingColumns = array_slice($listingColumns, 0, 4);
        if ($listingColumns === []) {
            $listingColumns = [$titleField];
        }

        $search = array_values(array_filter([$titleField, in_array('sku', $columns, true) ? 'sku' : null, in_array('slug', $columns, true) ? 'slug' : null]));

        $entry = [
            'model' => '\\'.$class,
            'title' => $title,
            'blueprint' => $handle,
            'title_field' => $titleField,
            'listing' => [
                'columns' => $listingColumns,
                'sort' => $titleField,
            ],
            'search' => $search,
            'read_only' => false,
        ];

        if (in_array('slug', $columns, true)) {
            $entry['route'] = '/'.$handle.'/{slug}';
            $entry['template'] = $handle.'/show';
            $entry['sitemap'] = true;
        }

        $this->components->info("Blueprint written to resources/blueprints/{$key}.yaml");
        $this->newLine();
        $this->line('Add this to config/crom.php under \'resources\':');
        $this->newLine();
        $this->line("    '{$handle}' => ".rtrim($this->exportArray($entry, 2)).',');
        $this->newLine();

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function fieldForColumn(string $column, ?string $connection, string $table, string $titleField): array
    {
        $type = Schema::connection($connection)->getColumnType($table, $column);
        $display = Str::headline($column);
        $field = ['display' => $display];

        $field['type'] = match (true) {
            in_array($type, ['boolean', 'bool'], true) => 'toggle',
            in_array($type, ['integer', 'bigint', 'smallint', 'tinyint', 'int'], true) => 'integer',
            in_array($type, ['float', 'double', 'decimal', 'real'], true) => 'text',
            in_array($type, ['date'], true) => 'date',
            in_array($type, ['datetime', 'datetimetz', 'timestamp'], true) => 'date',
            in_array($type, ['text', 'mediumtext', 'longtext'], true) => 'textarea',
            in_array($type, ['json', 'jsonb'], true) => 'textarea',
            default => 'text',
        };

        if (in_array($type, ['datetime', 'datetimetz', 'timestamp'], true)) {
            $field['time_enabled'] = true;
        }

        if ($column === $titleField) {
            $field['validate'] = ['required'];
        }

        if ($column === 'slug') {
            $field['type'] = 'slug';
            $field['from'] = $titleField;
        }

        return $field;
    }

    private function exportArray(array $data, int $indent = 0): string
    {
        $pad = str_repeat('    ', $indent);
        $inner = str_repeat('    ', $indent + 1);
        $lines = ["[\n"];

        foreach ($data as $key => $value) {
            $exported = match (true) {
                is_array($value) => $this->exportArray($value, $indent + 1),
                is_bool($value) => $value ? 'true' : 'false',
                is_int($value), is_float($value) => (string) $value,
                default => "'".addslashes((string) $value)."'",
            };
            $lines[] = "{$inner}'{$key}' => {$exported},\n";
        }

        $lines[] = "{$pad}]";

        return implode('', $lines);
    }
}
