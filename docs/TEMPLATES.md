# Crom templates

Crom templates are HTML files ending in `.crom.html`, stored with your other views in `resources/views`. They can't run PHP: there is no `eval`, and `<?php` in a template is plain text. Every page can also be written in Blade. The two engines get the same data, and a Crom template can sit inside a Blade layout or the other way round.

When `default.crom.html` and `default.blade.php` both exist, the Crom template wins.

## Pages, templates and layouts

For each entry, Crom picks a template and a layout:

- Template: the entry's `template` field, else the collection's `template`, else `default`.
- Layout: the collection's `layout`, else `layout`. Set `layout: false` on a collection to render templates without one.

The template renders first. Its output is passed to the layout as `template_content`:

```html
<!-- resources/views/layout.crom.html -->
<!doctype html>
<html lang="{{ site:locale }}">
<head>
    {{ crom:seo }}
    {{ yield:head }}
</head>
<body>
    {{ partial:header }}
    {{ template_content }}
</body>
</html>
```

## Variables

| Variable | |
|---|---|
| every field of the entry | `{{ title }}`, `{{ content }}`, `{{ seo:description }}` |
| `entry` | the entry itself (`{{ entry:url }}`) |
| `site` | `name`, `url`, `locale` |
| `globals` | all global sets (`{{ globals:settings:phone }}`) |
| each global set by handle | `{{ settings:phone }}` (on entry pages `seo` is the entry's SEO tab, so use `{{ globals:seo:site_name }}`) |
| `current_uri`, `current_url` | `/blog/hello`, `https://example.com/blog/hello` |
| `now` | the current date and time |
| `logged_in` | true when a control panel user is logged in |
| `get` | query string bag (`{{ get:q }}`) |

Entry fields override global sets with the same handle. Use `globals:handle` to reach a hidden global. The reserved names above always win.

Paths use `:` or `.`: `{{ author:name }}`, `{{ author.name }}`, `{{ gallery:0:url }}`. Unknown variables print nothing.

## Output and escaping

`{{ value }}` is HTML-escaped. Values that are already HTML, such as rendered Markdown, `template_content`, partial slots and tag output, are printed as is. Use `| raw` to print a value without escaping, and only for values you trust.

```html
{{ title }}             escaped
{{ content }}           Markdown field: safe HTML
{{ custom_html | raw }} not escaped
```

`true` prints `1`, and `false` / `null` print nothing.

Write `@{{` to output literal braces. `{{ noparse }} ... {{ /noparse }}` outputs its content untouched.

Comments: `{{# never output #}}`.

## Expressions

- Literals: `'text'`, `"text"`, `12`, `1.5`, `true`, `false`, `null`.
- Arithmetic: `+ - * / %`, and `~` to join strings.
- Comparison: `== != < > <= >=`. Options compare by value, dates by time.
- Logic: `&&` / `and`, `||` / `or`, `!` / `not`.
- Fallbacks: `a ?? b` uses `b` when `a` is null, empty or missing. `a ?: b` uses `b` when `a` is falsy.
- Ternary: `featured ? 'yes' : 'no'`. Put spaces around the `:`.
- Parentheses: `(price + tax) * 2`.

Falsy values are `null`, `false`, `''`, `'0'`, `0`, empty lists and empty HTML. Everything else is truthy.

## Modifiers

`{{ value | modifier }}`, `{{ value | modifier(arg, arg) }}`. Modifiers chain: `{{ title | trim | upper }}`. They bind tighter than operators, so `{{ if tags | count > 2 }}` works. Use parentheses to modify a whole expression: `{{ (a ~ b) | upper }}`. You can read a path from the result: `{{ people | sort('age') | first:name }}`.

| Group | Modifiers |
|---|---|
| Output | `raw`, `escape`, `markdown`, `nl2br`, `strip_tags`, `json`, `url_encode` |
| Text | `upper`, `lower`, `title`, `ucfirst`, `slugify`, `trim`, `replace(search, replace)`, `truncate(length = 100, end = '…')`, `excerpt(length = 160)`, `word_count`, `reading_time(wpm = 200)`, `plural(count = 2)`, `singular`, `starts_with(x)`, `ends_with(x)`, `append(x)`, `prepend(x)`, `pad(length, pad?, type?)`, `split(sep)`, `ensure_left(x)`, `ensure_right(x)` |
| Lists | `count`, `length`, `first`, `last`, `limit(n)`, `offset(n)`, `reverse`, `sort(key?, 'asc'\|'desc')`, `unique`, `pluck(key)`, `where(key, value)`, `join(separator = ', ')`, `contains(value)`, `sum(key?)`, `is_empty`, `chunk(n)`, `shuffle`, `group_by(key)`, `flatten`, `keys`, `values` |
| Numbers | `round(precision)`, `floor`, `ceil`, `abs`, `number_format(decimals, point, thousands)`, `int`, `float`, `bool`, `money(decimals?, prefix?)` |
| Dates | `date(format = 'F j, Y')`, `iso`, `relative`, `ago`, `timestamp`, `add_days(n)`, `sub_days(n)` |
| Fallback | `default(value)` |

`json` output is escaped like any string, which is right for HTML attributes. Inside `<script>`, use `| json | raw`.

## Conditions

```html
{{ if featured && image }}
    ...
{{ elseif date > now }}
    ...
{{ else }}
    ...
{{ /if }}

{{ unless hide_title }}<h1>{{ title }}</h1>{{ /unless }}
```

### switch / case

```html
{{ switch type }}
{{ case 'hero' }}…{{ case 'cta' }}…{{ default }}…{{ /switch }}
```

### Assignment

```html
{{ $heading = title | upper }}
<h1>{{ heading }}</h1>
```

## Loops and scopes

A variable with a closing tag is a pair:

- A list loops. Scalar items are available as `value`, and array or entry items expose their fields.
- A single array or object scopes into it: `{{ author }}{{ name }}{{ /author }}`.
- Any other truthy value renders the body once. Falsy values render nothing.

```html
{{ tags }}
    <a href="/tags/{{ value | slugify }}">{{ value }}</a>{{ unless last }}, {{ /unless }}
{{ /tags }}
```

Loop variables are `index` (from 0), `count` (from 1), `first`, `last` and `total_results`. Outer variables stay visible inside loops.

## Tags

Tags look like `{{ name:method param="value" :param="expression" }}`. Use the pair form when the tag has a body, and close it with its full name: `{{ /collection:blog }}`. A bare tag name with no parameters (`{{ collection }}`) is treated as a variable.

### collection

```html
{{ collection:blog limit="5" sort="date:desc" where="featured:true" }}
    <article>
        <a href="{{ url }}">{{ title }}</a>
        <time>{{ date | date('j M Y') }}</time>
    </article>
    {{ if no_results }}<p>No posts yet.</p>{{ /if }}
{{ /collection:blog }}
```

| Param | |
|---|---|
| `from` | collection handle(s) instead of the method: `from="blog\|news"` |
| `limit`, `offset` | |
| `sort` | `field:dir`, several separated by `\|` (default: the collection's sort) |
| `where` | `field:value`, several separated by `\|`. `true`, `false`, `null` and numbers are typed. |
| `status` | `published` (default), `draft` or `any` |
| `paginate` | entries per page. Adds `paginate:current_page`, `last_page`, `total`, `per_page`, `prev_url`, `next_url`, `has_pages`. |
| `page_name` | query string key for pagination (default `page`) |
| `as` | render the body once with the results in this variable |

| `term` | only entries tagged with a term: `term="tags:php"` |

The body variables are the entry fields plus the loop variables, `no_results` and `total_results`.

### taxonomy

```html
{{ taxonomy:tags sort="count:desc" limit="10" }}
    <a href="{{ url }}">#{{ title }} ({{ entries_count }})</a>
{{ /taxonomy:tags }}
```

| Param | |
|---|---|
| `from` | taxonomy handle instead of the method |
| `collection` | count only entries of these collections: `collection="blog\|news"` |
| `sort` | `title` (default), `slug` or `count`, with `:desc` |
| `limit` | |
| `show_empty` | `true` to include terms without published entries |
| `as` | render the body once with the terms in this variable |

Each term has `title`, `slug`, `url`, `entries_count` and its own fields. A `terms` field on an entry gives the same values: `{{ tags }}<a href="{{ url }}">{{ title }}</a>{{ /tags }}`.

### Term pages

A taxonomy with a `route` (`/blog/tags/{slug}`) gives each term a page, rendered with the `taxonomy` template (or the taxonomy's `template`) inside its layout. Variables: the term's fields (`title`, `slug`, `url`, `content`...), `term`, `taxonomy` (use `{{ taxonomy.title }}`; `taxonomy:...` is the tag above) and `entries`, the published entries tagged with it, newest first.

### nav

```html
<ul>
{{ nav:pages depth="2" include_home="false" }}
    <li{{ if is_active }} class="active"{{ /if }}>
        <a href="{{ url }}"{{ if is_current }} aria-current="page"{{ /if }}>{{ title }}</a>
        {{ if children }}<ul>{{ *recursive children* }}</ul>{{ /if }}
    </li>
{{ /nav:pages }}
</ul>
```

`nav:{handle}` reads the menu with that handle (built under **Navigation** in the CP, stored in `content/navigation/{handle}.yaml`). Without such a menu it lists the collection with that handle: the page tree of a structured collection, or its entries in order.

| Param | |
|---|---|
| `from` | handle instead of the method |
| `depth` | levels to show (default: the whole menu, or its `max_depth`; 1 for a collection) |
| `include_home` | collections only: `false` leaves out the `/` page |

Each item has `title`, `url`, `type` (`entry`, `term`, `url` or `text` for a heading without a link), `is_current`, `is_active` (the current page or one of its ancestors), `is_external`, `new_window`, `depth`, `children` and `has_children`, plus any extra keys of the menu item and the linked entry's or term's fields. Only published entries are listed; a link to a draft or deleted entry is left out with its children. `{{ *recursive children* }}` renders the enclosing loop's body again for `children`.

```html
{{ nav:footer }}
    {{ if url }}<a href="{{ url }}"{{ if new_window }} target="_blank" rel="noopener"{{ /if }}>{{ title }}</a>{{ else }}<strong>{{ title }}</strong>{{ /if }}
{{ /nav:footer }}
```

### partial

```html
{{ partial:header }}
{{ partial:cards/post :post="entry" variant="wide" }}
{{ partial:callout type="warning" }}<p>Careful!</p>{{ /partial:callout }}
```

Crom looks for `partials/{name}` first, then `{name}`, in either engine. A partial sees the current variables plus its parameters. In the pair form, the rendered body is `slot`.

### page_builder

```html
{{ page_builder:blocks }}
{{ page_builder field="sections" }}
```

Renders a `page_builder` (or replicator) field’s blocks through `partials/blocks/{type}` (theme), then package fallbacks. Needs a method or params — bare `{{ page_builder }}` is treated as a variable.

### section and yield

```html
{{# template #}}
{{ section:head }}<link rel="preload" href="/hero.jpg" as="image">{{ /section:head }}

{{# layout #}}
{{ yield:head }}
{{ yield:sidebar default="No sidebar" }}
{{ yield:footer }}Default footer{{ /yield:footer }}
```

Sections are shared with Blade's `@section` / `@yield`.

### asset

```html
{{ asset src="photos/hero.jpg" }}            → URL
{{ asset :src="image" }}
    <img src="{{ url }}" alt="{{ alt }}" width="{{ width }}" height="{{ height }}">
{{ /asset }}
```

Asset fields are already asset values, so `{{ image:url }}` and `{{ image:alt }}` work directly.

### crom:image

```html
{{ crom:image :src="photo" w="800" fit="crop" }}
{{ crom:image :src="photo" w="800" srcset="400,800,1200" sizes="(max-width: 800px) 100vw, 800px" tag="true" }}
{{ crom:image :src="photo" w="800" }}
    <img src="{{ url }}" srcset="{{ srcset }}" alt="{{ alt }}" loading="lazy">
{{ /crom:image }}
```

Not a top-level `{{ image }}` tag — that would clash with asset fields named `image` (`{{ image:url }}`). Params: `w`/`width`, `h`/`height`, `fit` (`contain`, `cover`, `crop`), `fm`/`format`, `q`/`quality`, `srcset`, `sizes`, `tag`. Blade: `<x-crom::image :src="$photo" width="800" fit="crop" srcset="400,800" />`. Helper: `crom_image($photo, ['w' => 800])`.

### search (stub)

```html
{{ search:results :query="get:q" }}
    {{ if no_results }}No results for “{{ query }}”.{{ /if }}
{{ /search:results }}
```

Returns an empty result set until a search index ships.

### user / session / cache / dump

```html
{{ user:name }}
{{ user:current }}Hello {{ name }}{{ /user:current }}
{{ session:flash key="status" }}
{{ cache key="home-nav" for="3600" }}…{{ /cache }}
{{ dump :var="entry" }}   {{# only when APP_DEBUG #}}
```

### crom:seo

`{{ crom:seo }}` prints the title, meta description, canonical URL, Open Graph and robots tags for the page. See the SEO section of the README.

## Custom tags and modifiers

Register them in a service provider's `boot` method:

```php
use Crom\Facades\Crom;
use Crom\Templates\TagCall;

Crom::modifier('initials', fn ($value) => collect(explode(' ', (string) $value))
    ->map(fn ($word) => mb_substr($word, 0, 1))->implode(''));

Crom::tag('weather', function (TagCall $tag) {
    $city = $tag->string('city', 'London');      // params: string(), int(), bool(), param()

    return e(app(Weather::class)->for($city));   // returned strings are printed as is: escape them
});

Crom::tag('products', function (TagCall $tag) {
    return $tag->loop(Product::latest()->take($tag->int('limit', 3))->get()->toArray());
});

Crom::tag('panel', fn (TagCall $tag) => '<div class="panel">'.$tag->parse(['tone' => 'info']).'</div>');
```

A tag handler can return:

- a string or `Htmlable`, printed without escaping;
- an array or list, which a pair tag uses like a variable pair;
- `null`, which prints nothing.

It can also be an invokable class name, resolved from the container.

## Errors and caching

Syntax errors name the file, line and column: `Unclosed {{ if featured }}, expected {{ /if }} in resources/views/default.crom.html on line 12, column 5.`

Parsed templates are cached in `storage/framework/crom`, keyed by file path and modification time, so edits show up immediately. Deleting that directory is always safe.
