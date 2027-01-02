<?php

use Illuminate\Support\Facades\File;
use Modules\Extension\Application\Storefront\StorefrontApiDocument;
use Modules\Extension\Testing\StorefrontApiSurface;

/** Plugin giả chỉ gồm file mô tả API; `$files` là đường dẫn => nội dung JSON. */
function apiPlugin(string $name, array $spec, array $files = []): string
{
    $dir = test()->plugins."/{$name}";
    foreach (['vanishop.json' => ['id' => 'acme.'.strtolower($name)], 'openapi.json' => $spec, ...$files] as $file => $content) {
        File::ensureDirectoryExists(dirname("{$dir}/{$file}"));
        File::put("{$dir}/{$file}", json_encode($content, JSON_THROW_ON_ERROR));
    }

    return $dir;
}

/** `$ref` tương đối từ `schemas/` của plugin giả tới thẻ sản phẩm của Core. */
function coreCardRef(): string
{
    $depth = count(array_filter(explode('/', (string) realpath(sys_get_temp_dir())))) + 3;

    return str_repeat('../', $depth).ltrim(base_path('docs/api/schemas/storefront/product-card.v1.json'), '/');
}

function apiOperation(string $ref): array
{
    return ['get' => ['responses' => ['200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => ['$ref' => $ref]]]]]]];
}

beforeEach(function () {
    $this->plugins = sys_get_temp_dir().'/vani-api-'.bin2hex(random_bytes(6));
    $this->compose = fn (string ...$dirs): stdClass => StorefrontApiDocument::compose(base_path(), array_values($dirs));
});

afterEach(fn () => File::deleteDirectory($this->plugins));

it('ghép đường dẫn và schema của plugin; tài liệu tự chứa, không còn $ref ra file', function () {
    $dir = apiPlugin('Notes', [
        'servers' => [['url' => '/api/storefront/v1/x/acme-notes']],
        'paths' => ['/notes' => apiOperation('schemas/notes.json')],
    ], ['schemas/notes.json' => ['type' => 'object', 'properties' => ['children' => ['type' => 'array', 'items' => ['$ref' => 'notes.json']]]]]);

    $document = ($this->compose)($dir);
    $operation = $document->paths->{'/x/acme-notes/notes'}->get;

    expect($operation->responses->{'200'}->content->{'application/json'}->schema->{'$ref'})->toBe('#/components/schemas/acme-notes.notes')
        ->and(array_column($operation->parameters, '$ref'))->toContain('#/components/parameters/Locale')
        ->and($document->components->schemas->{'acme-notes.notes'}->properties->children->items->{'$ref'})->toBe('#/components/schemas/acme-notes.notes')
        ->and(preg_match('/"\$ref":"(?!#\/)/', json_encode($document, JSON_UNESCAPED_SLASHES)))->toBe(0)
        ->and(json_encode($document))->not->toContain('x-vani-slot');
});

it('đặt dữ liệu plugin vào đúng tài nguyên và loại khối; loại khối lạ vẫn hợp lệ', function () {
    $schema = ['type' => 'object', 'properties' => ['stars' => ['type' => 'integer']]];
    $dir = apiPlugin('Stars', ['components' => ['schemas' => [
        'extension.product' => ['$ref' => 'schemas/extensions/product.json'],
        'block.stars' => ['$ref' => 'schemas/blocks/stars.json'],
    ]]], ['schemas/extensions/product.json' => $schema, 'schemas/blocks/stars.json' => $schema]);

    $schemas = ($this->compose)($dir)->components->schemas;
    $blocks = $schemas->home->properties->data->items->oneOf;

    expect($schemas->{'product.v1'}->properties->extensions->properties->{'acme.stars'}->{'$ref'})->toBe('#/components/schemas/acme-stars.extensions.product')
        ->and($schemas->{'product-card.v1'}->properties->extensions->additionalProperties)->toBeTrue()
        ->and($blocks)->toHaveCount(2)
        ->and($blocks[0]->properties->type->const)->toBe('stars')
        ->and($blocks[1]->properties->type->not->enum)->toBe(['stars']);
});

it('dữ liệu của plugin vào đủ tài nguyên dù plugin khác đã tham chiếu schema đó trước', function () {
    $first = apiPlugin('Alpha', ['components' => ['schemas' => ['block.cards' => ['$ref' => 'schemas/cards.json']]]], [
        'schemas/cards.json' => ['type' => 'object', 'properties' => ['product' => ['$ref' => coreCardRef()]]],
    ]);
    $second = apiPlugin('Beta', ['components' => ['schemas' => ['extension.product_card' => ['$ref' => 'schemas/card.json']]]], ['schemas/card.json' => ['type' => 'object']]);

    $card = ($this->compose)($first, $second)->components->schemas->{'product-card.v1'};

    expect(array_keys((array) $card->properties->extensions->properties))->toBe(['acme.beta']);
});

it('báo lỗi khi mảnh của plugin xung đột hoặc trỏ sai', function (array $specs, string $message) {
    $dirs = [];
    foreach ($specs as $name => $spec) {
        $dirs[] = apiPlugin($name, $spec, ['schemas/a.json' => ['type' => 'object']]);
    }

    expect(fn () => ($this->compose)(...$dirs))->toThrow(RuntimeException::class, $message);
})->with([
    'trùng đường dẫn' => [array_fill_keys(['One', 'Two'], ['servers' => [['url' => '/api/storefront/v1/x/same']], 'paths' => ['/a' => ['get' => ['responses' => []]]]]), 'khai hai lần'],
    'trùng loại khối' => [array_fill_keys(['One', 'Two'], ['components' => ['schemas' => ['block.same' => ['$ref' => 'schemas/a.json']]]]), 'được khai ở cả acme.one và acme.two'],
    'thiếu file schema' => [['One' => ['components' => ['schemas' => ['block.a' => ['$ref' => 'schemas/missing.json']]]]], 'Không thấy schema'],
    'tài nguyên Core không có' => [['One' => ['components' => ['schemas' => ['extension.unknown' => ['$ref' => 'schemas/a.json']]]]], 'x-vani-slot'],
    'đường dẫn ngoài Storefront API' => [['One' => ['servers' => [['url' => '/api/other']], 'paths' => ['/a' => ['get' => ['responses' => []]]]]], 'servers[0].url'],
]);

it('bề mặt: thêm trường là thêm, đổi kiểu hoặc bỏ trường là phá vỡ; thêm loại khối không phải phá vỡ', function () {
    $spec = fn (array $blocks): array => ['servers' => [['url' => '/api/storefront/v1/x/acme-notes']], 'paths' => ['/notes' => apiOperation('schemas/notes.json')],
        'components' => ['schemas' => array_fill_keys(array_map(fn (string $type): string => "block.{$type}", $blocks), ['$ref' => 'schemas/block.json'])]];
    $surface = function (array $properties, array $blocks) use ($spec): array {
        return StorefrontApiSurface::lines(($this->compose)(apiPlugin('Notes', $spec($blocks), ['schemas/notes.json' => ['type' => 'object', 'properties' => $properties], 'schemas/block.json' => ['type' => 'object']])));
    };
    $before = $surface(['a' => ['type' => 'string']], ['one']);

    $added = StorefrontApiSurface::diff($before, $surface(['a' => ['type' => 'string'], 'b' => ['type' => 'string']], ['alpha', 'one']));
    $changed = StorefrontApiSurface::diff($before, $surface(['a' => ['type' => 'integer']], ['one']));

    expect($added['removed'])->toBe([])
        ->and($added['added'])->toContain('GET /x/acme-notes/notes security[] → 200 $.b: string optional')
        ->and($changed['removed'])->toBe(['GET /x/acme-notes/notes security[] → 200 $.a: string optional']);
});

it('vani:api:spec ghi tài liệu, --check báo khi file cũ', function () {
    $file = $this->plugins.'/out/api.json';

    $this->artisan('vani:api:spec', ['file' => $file])->assertSuccessful();
    $this->artisan('vani:api:spec', ['file' => $file, '--check' => true])->assertSuccessful();
    File::append($file, ' ');
    $this->artisan('vani:api:spec', ['file' => $file, '--check' => true])->assertFailed();
});
