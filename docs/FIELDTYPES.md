# Crom fieldtypes

A **field** lives in a blueprint and points to a **fieldtype** through `type`. The fieldtype decides:

- how the value is edited in the control panel (`view()`),
- how CP input becomes the stored value (`process()`), and the reverse (`preProcess()`),
- how the stored value becomes the template value (`augment()`), used by Blade *and* Crom templates.

## Options every field supports

| Option | Meaning |
|---|---|
| `display` | Label in the CP. Defaults to the handle in sentence case. |
| `instructions` | Help text below the label. |
| `validate` | Laravel rules, as a list (`[required, 'max:150']`) or a pipe string. Fields without `required` are `nullable`. |
| `default` | Value used when nothing is stored. |
| `width` | 25, 33, 50, 66, 75 or 100 (percent of the row). |
| `if` | Show-when conditions: `{ featured: true }` or `{ type: [video, audio] }`. Hidden fields are not validated. |

Handles can be dotted (`seo.title`): the value is stored nested (`seo: { title: ... }`) and augmented under the top-level key.

## Reference

| Type | Options | Stored | Augmented (template value) |
|---|---|---|---|
| `text` | `input_type` (text/email/url/tel), `placeholder`, `character_limit` (enforced), `counter` (soft, shows a counter) | string | string |
| `textarea` | `rows`, `placeholder`, `character_limit`, `counter` | string | string |
| `markdown` | `rows` | Markdown string | Safe HTML (`HtmlString`), rendered with GitHub-flavoured Markdown. Raw HTML is escaped by default (`crom.markdown.html_input`), `javascript:` links are removed. Empty → `null`. |
| `toggle` | | bool | bool |
| `select` | `options` (list or `value: Label` map), `multiple`, `placeholder` | string, or list with `multiple` | `Option` (`value`, `label`; prints as the value), or a list of them |
| `radio` | `options`, `inline` | string | `Option` |
| `checkboxes` | `options`, `inline` | list | list of `Option` |
| `date` | `time_enabled` | `Y-m-d`, or `Y-m-d H:i` with `time_enabled` | `Carbon` instance |
| `integer` | `min`, `max` | int | int |
| `slug` | `from` (default `title`) | string | string |
| `assets` | `max_files` (1 = single path), `folder` | path relative to the assets root, or list | `Asset` (`url`, `path`, `alt`, `width`, `height`, `mime`, `size`, `extension`, `is_image`), or list. Missing files are skipped. |
| `files` | `max_files` (default 1), `max_size` (KB), `extensions` | path relative to the assets root, or list | same paths (front-end form uploads under `form-uploads/{form}/`) |
| `entries` | `collections`, `max_items` (1 = single id) | entry id, or list | `Entry`, or list. Drafts are skipped. Loaded with one query per field; use `->with(['field'])` on queries for lists. |
| `terms` | `taxonomy` (default: the field handle), `max_items` (1 = single slug), `restrict` (only existing terms) | term slug, or list | `Term` (`title`, `slug`, `url`, `entries_count` and its fields; prints as the title), or list. Unknown slugs are skipped. New names typed in the CP become terms on save. |
| `rich_text` | `buttons` (toolbar list) | sanitized HTML string | Safe `HtmlString` (allowed tags only; `javascript:` links stripped) |
| `code` | `mode`, `rows` | string | string |
| `color` | `swatches` | CSS colour string | string |
| `time` | | `H:i` | string |
| `range` | `min`, `max`, `step` | number | number |
| `button_group` | `options` | string | `Option` |
| `html` | `rows` | HTML string | `HtmlString` (scripts/iframes/handlers stripped) |
| `section` | `instructions` | _(not stored)_ | `null` |
| `hidden` | | any | same |
| `icon` | `options` (optional allow-list) | icon name | string |
| `yaml` | `parse`, `rows` | YAML string, or parsed data when `parse` | string / array |
| `list` | `max_items` | list of strings | list of strings |
| `array` | `value_mode` (`keyed` / `single`) | map | map |
| `link` | `with_text` | URL string, or `{ url, text?, new_window? }` | `{ url, text, new_window }` |
| `video` | | URL string | `{ url, embed_url, provider, is_embed }` |
| `table` | `max_rows`, `max_columns` | `{ headers, rows }` | same |
| `group` | `fields` (YAML or list) | associative array | augmented nested values |
| `grid` | `fields`, `max_rows`, `min_rows`, `add_row` | list of row objects | list of augmented rows |
| `replicator` | `sets` (YAML map of named sets), `max_sets`, `collapse` | list of `{ type, … }` | same, fields augmented |
| `users` | `max_items` (1 = single id) | user id, or list | `User`, or list |
| `resource` | `resource` (handle), `max_items` (1 = single id), `relation` (optional belongsTo / belongsToMany method) | id, or list (or synced via relation) | `AugmentedResource`, or list |
| `page_builder` | same as `replicator` (`sets` optional) | list of `{ type, … }` | same; starter sets when `sets` is empty (hero, text, image, image_text, columns, cta, cards, faq, testimonials, gallery, video, form, spacer) |

## Page builder

Use a `blocks` field with `type: page_builder` on a page blueprint. Templates:

```html
{{ page_builder:blocks }}
```

```blade
<x-crom::page-builder :blocks="$blocks" />
{{-- or --}}
{!! crom_blocks($blocks) !!}
```

Each block type renders `partials/blocks/{type}` from the theme (Crom or Blade). If missing, Crom falls back to the package views under `crom::blocks.*`.

## Fields injected automatically into collection blueprints

- `title` (text, required) at the top of the first tab, if missing.
- `slug` (slug from `title`) at the top of the sidebar, if missing.
- `date` (date, required) in the sidebar for dated collections, if missing.
- An **SEO** tab (unless the blueprint sets `seo: false`): `seo.title` (counter 60), `seo.description` (counter 160), `seo.canonical`, `seo.image`, `seo.noindex`, `seo.nofollow`, `seo.sitemap_exclude`, `seo.changefreq`, `seo.priority`.

## Writing your own fieldtype

```php
use Crom\Fieldtypes\Fieldtype;

class Color extends Fieldtype
{
    protected static string $handle = 'color';

    public function rules(): array
    {
        return ['regex:/^#[0-9a-f]{6}$/i'];
    }

    public function augment(mixed $value): mixed
    {
        return $value ?: '#000000';
    }

    public function view(): string
    {
        return 'fieldtypes.color'; // your Blade view
    }
}

// In a service provider's boot():
Crom::fieldtype(Color::class);
```

The CP view receives `$field` (the `Crom\Blueprints\Field`), `$fieldtype`, `$model` (the Livewire model path, e.g. `values.color`), `$id` (input id) and `$meta` (from `preload()`). Bind your input with `wire:model="{{ $model }}"`.

### Options in the blueprint editor

The blueprint editor (CP → Fields → Blueprints) lists your fieldtype in its picker with `title()` and `description()`, and shows a form for the options declared in `configFields()`:

```php
public static function description(): string
{
    return 'A hex colour with a picker.';
}

public function configFields(): array
{
    return [
        'default_color' => ['type' => 'text', 'display' => 'Default colour', 'instructions' => 'For example #4f46e5.'],
        'palette' => ['type' => 'list', 'display' => 'Palette'],
        'allow_alpha' => ['type' => 'toggle'],
    ];
}
```

Option types: `text`, `textarea`, `integer`, `toggle`, `select` (with `choices: [value => label]`), `list` (several strings; with `choices` it becomes a set of checkboxes) and `options` (value/label rows, saved as a list or a `value: Label` map). A plain string entry (`'placeholder' => 'Placeholder'`) is a text option. Options the editor doesn't know about are kept untouched when a blueprint is saved.
