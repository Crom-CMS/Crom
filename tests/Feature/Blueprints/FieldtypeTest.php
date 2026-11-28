<?php

declare(strict_types=1);

use Crom\Blueprints\Field;
use Crom\Content\Asset;
use Crom\Content\Entry;
use Crom\Contracts\AssetRepository;
use Crom\Facades\Crom;
use Crom\Fieldtypes\Fieldtype;
use Crom\Fieldtypes\Option;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

function field(string $type, array $config = []): Field
{
    return new Field('f', ['type' => $type] + $config);
}

it('handles text', function () {
    $f = field('text', ['input_type' => 'email', 'character_limit' => 20]);

    expect($f->process('  a@b.co '))->toBe('a@b.co')
        ->and($f->process(''))->toBeNull()
        ->and($f->preProcess(null))->toBe('')
        ->and($f->rules())->toBe(['nullable', 'string', 'max:20', 'email'])
        ->and($f->augment('x'))->toBe('x');
});

it('handles textarea', function () {
    expect(field('textarea')->process("a\r\nb\n\n"))->toBe("a\nb");
});

it('renders markdown safely', function () {
    $html = field('markdown')->augment("# Hi\n\n<script>alert(1)</script>\n\nA [link](javascript:alert(1)) and <img src=x onerror=alert(1)>");

    expect($html)->toBeInstanceOf(HtmlString::class)
        ->and((string) $html)->toContain('<h1>Hi</h1>')
        ->and((string) $html)->not->toContain('<script>')
        ->and((string) $html)->not->toContain('href="javascript')
        ->and((string) $html)->not->toContain('<img')
        ->and(field('markdown')->augment(''))->toBeNull();
});

it('handles toggle', function () {
    expect(field('toggle')->process('1'))->toBeTrue()
        ->and(field('toggle')->process(null))->toBeFalse()
        ->and(field('toggle')->augment(null))->toBeFalse();
});

it('handles select, radio and checkboxes', function () {
    $options = ['options' => ['news' => 'News', 'tips' => 'Tips']];

    $single = field('select', $options)->augment('news');
    $multi = field('select', $options + ['multiple' => true])->augment(['news', 'tips']);

    expect($single)->toBeInstanceOf(Option::class)
        ->and($single->label)->toBe('News')
        ->and((string) $single)->toBe('news')
        ->and($single['label'])->toBe('News')
        ->and($multi)->toHaveCount(2)
        ->and(field('select', $options)->augment(null))->toBeNull()
        ->and(field('radio', ['options' => ['a', 'b']])->augment('b')->label)->toBe('b')
        ->and(field('checkboxes', $options)->process(['news', 'evil']))->toBe(['news'])
        ->and(field('checkboxes', $options)->augment(['tips'])[0]->toArray())->toBe(['value' => 'tips', 'label' => 'Tips']);
});

it('handles dates', function () {
    expect(field('date')->process('2026-11-24'))->toBe('2026-11-24')
        ->and(field('date', ['time_enabled' => true])->process('2026-11-24T14:30'))->toBe('2026-11-24 14:30')
        ->and(field('date', ['time_enabled' => true])->preProcess('2026-11-24 14:30'))->toBe('2026-11-24T14:30')
        ->and(field('date')->augment('2026-11-24'))->toBeInstanceOf(Carbon::class)
        ->and(field('date')->process('garbage'))->toBeNull();
});

it('handles integers and slugs', function () {
    expect(field('integer')->process('42'))->toBe(42)
        ->and(field('integer')->process('x'))->toBeNull()
        ->and(field('integer', ['min' => 1, 'max' => 5])->rules())->toBe(['nullable', 'integer', 'min:1', 'max:5'])
        ->and(field('slug')->process('Hello World!'))->toBe('hello-world');
});

it('handles assets', function () {
    app(AssetRepository::class)->upload(UploadedFile::fake()->image('a.jpg'));

    $single = field('assets', ['max_files' => 1]);
    $many = field('assets', ['max_files' => 3]);

    expect($single->process(['a.jpg', 'b.jpg']))->toBe('a.jpg')
        ->and($single->preProcess('a.jpg'))->toBe(['a.jpg'])
        ->and($single->augment('a.jpg'))->toBeInstanceOf(Asset::class)
        ->and($single->augment('missing.jpg'))->toBeNull()
        ->and($many->augment(['a.jpg', 'missing.jpg']))->toHaveCount(1)
        ->and($many->rules())->toBe(['nullable', 'array', 'max:3'])
        ->and($single->fieldtype()->preload('a.jpg')[0]['filename'])->toBe('a.jpg');
});

it('handles entries and hides drafts in templates', function () {
    makeCollection('authors');
    $ada = makeEntry('authors', ['title' => 'Ada'], ['status' => 'published']);
    $bob = makeEntry('authors', ['title' => 'Bob']);

    $single = field('entries', ['max_items' => 1]);
    $many = field('entries');

    expect($single->augment($ada->id()))->toBeInstanceOf(Entry::class)
        ->and($many->augment([$ada->id(), $bob->id()]))->toHaveCount(1)
        ->and($many->fieldtype()->preload([$ada->id(), $bob->id()]))->toHaveCount(2)
        ->and($many->process([$ada->id(), $ada->id(), '']))->toBe([$ada->id()]);
});

it('registers custom fieldtypes', function () {
    $type = new class extends Fieldtype
    {
        protected static string $handle = 'shout';

        public function augment(mixed $value): mixed
        {
            return strtoupper((string) $value);
        }
    };

    Crom::fieldtype($type::class);

    expect(field('shout')->augment('hey'))->toBe('HEY')
        ->and(field('unknown')->fieldtype()->handle())->toBe('text');
});

it('handles colour, time, range, code and button group', function () {
    expect(field('color')->process('  #ff00aa '))->toBe('#ff00aa')
        ->and(field('time')->process('14:30'))->toBe('14:30')
        ->and(field('time')->process('nope'))->toBeNull()
        ->and(field('range', ['min' => 0, 'max' => 10])->process('7'))->toBe(7)
        ->and(field('code')->process('const x = 1;'))->toBe('const x = 1;')
        ->and(field('button_group', ['options' => ['a' => 'A', 'b' => 'B']])->augment('a')->label)->toBe('A');
});

it('handles list, array, link, video and table', function () {
    expect(field('list')->process([' a ', '', 'b']))->toBe(['a', 'b'])
        ->and(field('array')->process([['key' => 'foo', 'value' => 'bar']]))->toBe(['foo' => 'bar'])
        ->and(field('link')->process(['url' => 'https://example.com', 'text' => 'Example', 'new_window' => true]))
        ->toBe(['url' => 'https://example.com', 'text' => 'Example', 'new_window' => true])
        ->and(field('link')->process(['url' => 'https://example.com']))->toBe('https://example.com')
        ->and(field('video')->augment('https://youtu.be/dQw4w9WgXcQ')['provider'])->toBe('youtube')
        ->and(field('table')->process(['headers' => ['A', 'B'], 'rows' => [['1', '2']]]))
        ->toBe(['headers' => ['A', 'B'], 'rows' => [['1', '2']]]);
});

it('handles html, rich text, yaml, section and hidden', function () {
    $html = field('html')->augment('<p onclick="x">Hi</p><script>bad</script>');
    $rich = field('rich_text')->augment('<p>Hi</p><script>bad</script><a href="javascript:alert(1)">x</a>');

    expect($html)->toBeInstanceOf(HtmlString::class)
        ->and((string) $html)->toContain('<p')
        ->and((string) $html)->not->toContain('script')
        ->and((string) $html)->not->toContain('onclick')
        ->and($rich)->toBeInstanceOf(HtmlString::class)
        ->and((string) $rich)->toContain('<p>Hi</p>')
        ->and((string) $rich)->not->toContain('script')
        ->and((string) $rich)->not->toContain('javascript:')
        ->and(field('yaml', ['parse' => true])->process("a: 1\nb: two"))->toBe(['a' => 1, 'b' => 'two'])
        ->and(field('section')->process('x'))->toBeNull()
        ->and(field('hidden')->process('secret'))->toBe('secret');
});

it('handles group, grid and replicator nested fields', function () {
    $fields = [
        ['handle' => 'label', 'field' => ['type' => 'text']],
        ['handle' => 'qty', 'field' => ['type' => 'integer']],
    ];

    $group = field('group', ['fields' => $fields]);
    expect($group->process(['label' => '  Hi ', 'qty' => '3']))->toBe(['label' => 'Hi', 'qty' => 3])
        ->and($group->augment(['label' => 'Hi', 'qty' => 3])['qty'])->toBe(3);

    $grid = field('grid', ['fields' => $fields]);
    expect($grid->process([['label' => 'A', 'qty' => '1'], ['label' => 'B', 'qty' => '2']]))
        ->toBe([['label' => 'A', 'qty' => 1], ['label' => 'B', 'qty' => 2]]);

    $sets = [
        'quote' => [
            'display' => 'Quote',
            'fields' => [['handle' => 'text', 'field' => ['type' => 'textarea']]],
        ],
        'cta' => [
            'display' => 'CTA',
            'fields' => [['handle' => 'label', 'field' => ['type' => 'text']]],
        ],
    ];
    $replicator = field('replicator', ['sets' => $sets]);
    expect($replicator->process([
        ['type' => 'quote', 'text' => 'Hello'],
        ['type' => 'unknown', 'text' => 'skip'],
        ['type' => 'cta', 'label' => ' Go '],
    ]))->toBe([
        ['type' => 'quote', 'text' => 'Hello'],
        ['type' => 'cta', 'label' => 'Go'],
    ]);
});

it('handles users fieldtype', function () {
    $ada = makeUser('ada@example.com');
    $bob = makeUser('bob@example.com');

    $single = field('users', ['max_items' => 1]);
    $many = field('users');

    expect($single->process([$ada->id(), $bob->id()]))->toBe($ada->id())
        ->and($many->augment([$ada->id(), 'missing']))->toHaveCount(1)
        ->and($many->fieldtype()->preload([$ada->id()])['selected'][0]['email'])->toBe('ada@example.com');
});
