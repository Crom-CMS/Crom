<?php

use Crom\Facades\Crom;
use Crom\Templates\TagCall;
use Crom\Templates\TemplateException;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

it('prints variables and nested paths with : and .', function () {
    $data = ['title' => 'Hello', 'author' => ['name' => 'Ada', 'tags' => ['x', 'y']]];

    expect(tpl('{{ title }} {{ author:name }} {{ author.name }} {{ author:tags:1 }}', $data))->toBe('Hello Ada Ada y');
});

it('prints nothing for unknown variables', function () {
    expect(tpl('[{{ nope }}][{{ a:b:c }}]', ['a' => 'string']))->toBe('[][]');
});

it('escapes output by default and trusts safe HTML', function () {
    $data = ['html' => '<b>"x"</b>', 'safe' => new HtmlString('<i>ok</i>')];

    expect(tpl('{{ html }}|{{ html | raw }}|{{ safe }}', $data))
        ->toBe('&lt;b&gt;&quot;x&quot;&lt;/b&gt;|<b>"x"</b>|<i>ok</i>');
});

it('never executes PHP', function () {
    $source = '<?php echo "pwned"; ?>{{ "<?php echo 1; ?>" }}';

    expect(tpl($source))->toBe('<?php echo "pwned"; ?>&lt;?php echo 1; ?&gt;');
    expect(fn () => tpl('{{ system("ls") }}'))->toThrow(TemplateException::class);
    expect(fn () => tpl('{{ title | phpinfo }}'))->toThrow(TemplateException::class, 'Unknown modifier "phpinfo"');
});

it('supports literals and operators', function () {
    $data = ['a' => 5, 'b' => 2, 's' => 'x', 'yes' => true, 'no' => false];

    expect(tpl('{{ a + b }} {{ a - b }} {{ a * b }} {{ a / b }} {{ a % b }} {{ -a }}', $data))->toBe('7 3 10 2.5 1 -5')
        ->and(tpl('{{ a > b }}|{{ a < b }}|{{ a >= 5 }}|{{ a <= 4 }}|{{ a == "5" }}|{{ a != 5 }}', $data))->toBe('1||1||1|')
        ->and(tpl('{{ yes && no }}|{{ yes || no }}|{{ yes and not no }}|{{ !yes or no }}', $data))->toBe('|1|1|')
        ->and(tpl('{{ "a" ~ s ~ \'b\' }}|{{ (a + b) * 2 }}|{{ 1.5 + 1 }}', $data))->toBe('axb|14|2.5')
        ->and(tpl('{{ yes ? "on" : "off" }}|{{ no ? "on" : "off" }}|{{ s ?: "empty" }}|{{ "" ?: "empty" }}', $data))->toBe('on|off|x|empty');
});

it('falls back with ??', function () {
    expect(tpl('{{ missing ?? "fallback" }}|{{ empty ?? other ?? "last" }}|{{ zero ?? "no" }}', ['empty' => '', 'zero' => 0]))
        ->toBe('fallback|last|0');
});

it('chains modifiers with arguments', function () {
    $data = ['title' => '  Hello World  ', 'body' => 'one two three four'];

    expect(tpl('{{ title | trim | upper }}', $data))->toBe('HELLO WORLD')
        ->and(tpl('{{ body | truncate(7) }}', $data))->toBe('one two…')
        ->and(tpl('{{ body | truncate(7, "...") | upper }}', $data))->toBe('ONE TWO...')
        ->and(tpl('{{ title | trim | slugify }}', $data))->toBe('hello-world')
        ->and(tpl('{{ body | word_count > 3 }}', $data))->toBe('1');
});

it('provides the documented modifiers', function (string $source, string $expected) {
    $data = [
        'list' => ['b', 'a', 'c'],
        'people' => [['name' => 'Bo', 'age' => 30], ['name' => 'Al', 'age' => 20]],
        'md' => '**bold**',
        'date' => Carbon::parse('2026-03-04 10:00'),
        'text' => "a\nb",
        'n' => 1234.567,
    ];

    expect(tpl($source, $data))->toBe($expected);
})->with([
    ['{{ list | count }}', '3'],
    ['{{ list | join("-") }}', 'b-a-c'],
    ['{{ list | sort | join }}', 'a, b, c'],
    ['{{ list | reverse | first }}', 'c'],
    ['{{ list | limit(2) | last }}', 'a'],
    ['{{ list | offset(1) | join("") }}', 'ac'],
    ['{{ people | sort("age") | pluck("name") | join }}', 'Al, Bo'],
    ['{{ people | sort("age", "desc") | first:name }}', 'Bo'],
    ['{{ people | where("name", "Al") | first:age }}', '20'],
    ['{{ people | sum("age") }}', '50'],
    ['{{ list | contains("a") }}', '1'],
    ['{{ md | markdown }}', '<p><strong>bold</strong></p>'],
    ['{{ text | nl2br }}', "a<br>\nb"],
    ['{{ date | date("Y-m-d") }}', '2026-03-04'],
    ['{{ "2026-01-02" | date("j M") }}', '2 Jan'],
    ['{{ date | iso }}', '2026-03-04T10:00:00+00:00'],
    ['{{ n | number_format(2) }}', '1,234.57'],
    ['{{ n | round(1) }}', '1234.6'],
    ['{{ n | floor }}|{{ n | ceil }}', '1234|1235'],
    ['{{ "Hi" | lower }}{{ "hi" | ucfirst }}{{ "a b" | title }}', 'hiHiA B'],
    ['{{ "<p>Hi there</p>" | strip_tags }}', 'Hi there'],
    ['{{ "<p>Hi there friend</p>" | excerpt(8) }}', 'Hi there…'],
    ['{{ "a&b c" | url_encode }}', 'a%26b%20c'],
    ['{{ list | json | raw }}', '["b","a","c"]'],
    ['{{ missing | default("none") }}', 'none'],
    ['{{ "post" | plural }}|{{ "posts" | singular }}', 'posts|post'],
    ['{{ "hello" | length }}|{{ list | length }}', '5|3'],
    ['{{ "hello" | replace("l", "L") }}', 'heLLo'],
    ['{{ list | is_empty }}|{{ missing | is_empty }}', '|1'],
]);

it('handles if, elseif, else and unless, nested', function () {
    $source = '{{ if n > 10 }}big{{ elseif n > 5 }}medium{{ if odd }} odd{{ /if }}{{ else }}small{{ /if }}';

    expect(tpl($source, ['n' => 20]))->toBe('big')
        ->and(tpl($source, ['n' => 7, 'odd' => true]))->toBe('medium odd')
        ->and(tpl($source, ['n' => 1]))->toBe('small')
        ->and(tpl('{{ unless hidden }}shown{{ else }}hidden{{ /unless }}', ['hidden' => false]))->toBe('shown')
        ->and(tpl('{{ unless hidden }}shown{{ /unless }}', ['hidden' => true]))->toBe('');
});

it('treats empty values as false', function () {
    $data = ['list' => [], 'html' => new HtmlString(''), 'zero' => '0', 'col' => collect()];

    expect(tpl('{{ if list }}a{{ /if }}{{ if html }}b{{ /if }}{{ if zero }}c{{ /if }}{{ if col }}d{{ /if }}{{ if missing }}e{{ /if }}', $data))->toBe('');
});

it('drops comments and keeps noparse and @{{ literally', function () {
    expect(tpl('a{{# a comment with {{ tags }} #}}b'))->toBe('ab')
        ->and(tpl('{{ noparse }}{{ not parsed }}{{ /noparse }}'))->toBe('{{ not parsed }}')
        ->and(tpl('@{{ literal }}', ['literal' => 'x']))->toBe('{{ literal }}');
});

it('loops over lists with loop variables and value', function () {
    $source = '{{ tags }}{{ index }}/{{ count }}/{{ total_results }}:{{ value }}{{ if first }}^{{ /if }}{{ if last }}${{ /if }} {{ /tags }}';

    expect(tpl($source, ['tags' => ['a', 'b', 'c']]))->toBe('0/1/3:a^ 1/2/3:b 2/3/3:c$ ');
});

it('loops over lists of arrays and scopes into single arrays', function () {
    $data = ['people' => [['name' => 'Ada'], ['name' => 'Bob']], 'author' => ['name' => 'Cy'], 'site' => 'S'];

    expect(tpl('{{ people }}{{ name }}-{{ site }} {{ /people }}', $data))->toBe('Ada-S Bob-S ')
        ->and(tpl('{{ author }}{{ name }}{{ /author }}', $data))->toBe('Cy')
        ->and(tpl('{{ nothing }}x{{ /nothing }}{{ empty }}y{{ /empty }}', ['empty' => []]))->toBe('');
});

it('supports nested loops with the outer scope visible', function () {
    $data = ['groups' => [['name' => 'A', 'items' => [1, 2]], ['name' => 'B', 'items' => [3]]]];

    expect(tpl('{{ groups }}{{ name }}:{{ items }}{{ value }}{{ name }}{{ /items }};{{ /groups }}', $data))->toBe('A:1A2A;B:3B;');
});

it('reports syntax errors with file, line and column', function (string $source, string $message, int $line, int $column) {
    try {
        tpl($source);
        $this->fail('Expected a TemplateException');
    } catch (TemplateException $e) {
        expect($e->getMessage())->toContain($message)
            ->and($e->templateLine)->toBe($line)
            ->and($e->templateColumn)->toBe($column);
    }
})->with([
    'unclosed if' => ["a\n  {{ if x }}b", 'Unclosed {{ if x }}', 2, 3],
    'stray closing tag' => ['{{ /if }}', 'Unexpected closing tag', 1, 1],
    'else without if' => ['x {{ else }}', 'without a matching {{ if }}', 1, 3],
    'unclosed tag' => ["\n\n{{ title", 'Unclosed tag', 3, 1],
    'bad expression' => ['{{ a + }}', 'Unexpected end of expression', 1, 1],
    'unknown modifier' => ["\n {{ a | nope }}", 'Unknown modifier "nope"', 2, 2],
    'unclosed comment' => ['{{# oops', 'Unclosed comment', 1, 1],
    'unclosed noparse' => ['{{ noparse }} x', 'Unclosed {{ noparse }}', 1, 1],
]);

it('registers custom tags and modifiers', function () {
    Crom::tag('greet', fn (TagCall $tag) => 'Hello '.e($tag->string('name', 'world')).'!');
    Crom::tag('repeat', fn (TagCall $tag) => $tag->loop(range(1, $tag->int('times', 1))));
    Crom::modifier('shout', fn ($value, array $args) => strtoupper((string) $value).str_repeat('!', (int) ($args[0] ?? 1)));

    expect(tpl('{{ greet name="<Ada>" }}'))->toBe('Hello &lt;Ada&gt;!')
        ->and(tpl('{{ greet:x }}'))->toBe('Hello world!')
        ->and(tpl('{{ repeat times="3" }}{{ value }}{{ /repeat }}'))->toBe('123')
        ->and(tpl('{{ word | shout(2) }}', ['word' => 'hey']))->toBe('HEY!!');
});

it('evaluates dynamic tag parameters', function () {
    Crom::tag('echo', fn (TagCall $tag) => e(json_encode($tag->params)));

    expect(tpl('{{ echo a="lit" :b="n + 1" :c="name | upper" }}', ['n' => 1, 'name' => 'x']))
        ->toBe(e(json_encode(['a' => 'lit', 'b' => 2, 'c' => 'X'])));
});

it('treats a bare tag name as a variable', function () {
    expect(tpl('{{ collection }}', ['collection' => 'blog']))->toBe('blog');
});

it('renders a 200 item loop in under 50ms', function () {
    $items = array_map(fn ($i) => ['title' => 'Item '.$i, 'url' => '/item-'.$i, 'featured' => $i % 3 === 0], range(1, 200));
    $source = '<ul>{{ items }}<li{{ if featured }} class="featured"{{ /if }}><a href="{{ url }}">{{ title | upper }}</a>{{ if last }}!{{ /if }}</li>{{ /items }}</ul>';

    tpl($source, ['items' => $items]);

    $start = hrtime(true);
    $html = tpl($source, ['items' => $items]);
    $elapsed = (hrtime(true) - $start) / 1e6;

    expect(substr_count($html, '<li'))->toBe(200)
        ->and($elapsed)->toBeLessThan(50);
});
