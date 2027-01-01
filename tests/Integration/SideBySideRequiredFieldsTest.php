<?php

declare(strict_types=1);

use Illuminate\Support\Collection as ValueCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Statamic\Assets\AssetContainer as FileAssetContainer;
use Statamic\Facades\Antlers;
use Statamic\Facades\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Stache;
use Statamic\Facades\YAML;
use Statamic\Fields\Fields;
use Statamic\Fields\Value;
use Statamic\Modifiers\Modifier;
use Statamic\Stache\Stores\Store;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\PageBuilder\Modifiers\ImageAtLeast;

/**
 * Stands in for the host's `safe_count` modifier, which this package does not ship.
 */
final class RequiredFieldsSafeCount extends Modifier
{
    /**
     * The handle templates use.
     *
     * @var list<string>|string
     */
    protected static $handle = 'safe_count';

    /**
     * Count a list.
     *
     * @param  mixed  $value  The value to count.
     * @return int The number of items, or 0 when the value is not countable.
     */
    public function index(mixed $value): int
    {
        return is_countable($value) ? count($value) : 0;
    }
}

/**
 * Stands in for the host's `wrap_in_quotes` modifier, which this package does not ship.
 */
final class RequiredFieldsWrapInQuotes extends Modifier
{
    /**
     * The handle templates use.
     *
     * @var list<string>|string
     */
    protected static $handle = 'wrap_in_quotes';

    /**
     * Put a value in quotation marks.
     *
     * @param  mixed  $value  The value to wrap.
     * @return string The quoted value, or an empty string when there is none.
     */
    public function index(mixed $value): string
    {
        return is_string($value) && $value !== '' ? "\u{201C}{$value}\u{201D}" : '';
    }
}

/**
 * Stands in for the host's `glide` tag.
 */
final class RequiredFieldsGlide extends Tags
{
    /**
     * The handle templates use.
     *
     * @var string
     */
    protected static $handle = 'glide';

    /**
     * An image path.
     *
     * @return string A fixed path.
     */
    public function index(): string
    {
        return '/test-image';
    }
}

/**
 * The start of a PNG file that states a size, which is all that reading the size takes.
 *
 * @param  int  $width  The width in pixels.
 * @param  int  $height  The height in pixels.
 * @return string The file's bytes.
 */
function pngOfSize(int $width, int $height): string
{
    // The header chunk: its name, the two sizes and five settings
    // cspell:ignore IHDR
    $header = 'IHDR'.pack('N2', $width, $height).pack('C5', 8, 2, 0, 0, 0);

    return "\x89PNG\r\n\x1a\n".pack('N', 13).$header.pack('N', crc32($header));
}

/**
 * The stored values of a complete Side-by-Side block in one text layout.
 *
 * @param  string  $layout  The text layout.
 * @return array<string, mixed> The values as an entry stores them.
 */
function completeSideBySide(string $layout): array
{
    $button = ['button_text' => 'Go', 'button_url' => 'https://example.com/go', 'button_target' => false];

    return [
        'text_layout' => $layout,
        'block_heading' => 'Resources',
        'image' => 'large.png',
        'image_crop' => 'center',
        'image_anchor' => 'center',
        'image_position' => 'left',
        'background_color' => 'bg-auto',
        ...match ($layout) {
            'body-only' => ['body_body_only' => 'Words'],
            'paragraph_and_button' => ['body_with_button' => 'Words', ...$button],
            'link-list' => ['body_link_list' => 'Words', 'link_list' => [['type' => 'new_set', 'enabled' => true, 'text' => 'First', 'url' => '/first', 'target' => false]], ...$button],
            'paragraph_and_simple_list' => ['body_simple_list' => 'Words', 'simple_list' => [['text' => 'First'], ['text' => 'Second']], ...$button],
            'simple_list_only' => ['simple_list' => [['text' => 'First'], ['text' => 'Second']], ...$button],
            'blockquote_with_citation' => ['quote_text' => 'Words', 'speaker_name' => 'Speaker', 'speaker_title' => 'Role'],
            'blockquote_with_citation_and_link' => ['quote_text_with_link' => 'Words', 'speaker_name' => 'Speaker', 'speaker_title' => 'Role', ...$button],
            default => [],
        },
    ];
}

/**
 * Render a Side-by-Side block with its stored values augmented by the fieldset it ships.
 *
 * @param  array<array-key, mixed>  $stored  The values as an entry stores them.
 * @return string The block's HTML, trimmed.
 */
function renderStoredSideBySide(array $stored): string
{
    $fields = new Fields([['import' => 'aether-page-builder::uamsweb_block_image_side_by_side']])->addValues($stored);
    $augmented = $fields instanceof Fields ? $fields->augment() : null;
    $values = $augmented instanceof Fields ? $augmented->values() : null;
    if (! $values instanceof ValueCollection) {
        throw new RuntimeException('The fields of the block could not be augmented.');
    }

    return trim((string) Antlers::parse('{{ partial:page_builder/uamsweb_block_image_side_by_side }}', $values->all(), true));
}

/**
 * A Side-by-Side block needs its picture, and prints only when what its fieldset requires is there and valid.
 *
 * Every block here is rendered with values augmented by the fieldset, so the template receives what a page gives it.
 *
 * @command  vendor/bin/pest tests/Integration/SideBySideRequiredFieldsTest.php
 *
 * @see https://github.com/UAMS-Web/aether-page-builder/issues/239
 */
beforeEach(function (): void {
    RequiredFieldsSafeCount::register();
    RequiredFieldsWrapInQuotes::register();
    RequiredFieldsGlide::register();

    // Keep the container and the pictures this test writes in a folder of its own, removed afterwards
    $root = storage_path('framework/testing/side-by-side-'.uniqid('', true));
    $this->beforeApplicationDestroyed(static function () use ($root): void {
        File::deleteDirectory($root);
    });
    $store = Stache::store('asset-containers');
    if (! $store instanceof Store) {
        throw new RuntimeException('The asset-containers store is unavailable.');
    }

    $store->directory("{$root}/asset-containers");

    // Make the container the picture field names, with a picture of each kind
    config()->set('filesystems.disks.side-by-side', ['driver' => 'local', 'root' => "{$root}/images", 'url' => '/images', 'visibility' => 'public']);
    $disk = Storage::disk('side-by-side');
    $disk->put('large.png', pngOfSize(1920, 1080));
    $disk->put('narrow.png', pngOfSize(1919, 1080));
    $disk->put('short.png', pngOfSize(1920, 1079));
    $disk->put('unreadable.jpg', 'Not a picture');
    $disk->put('small.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 10 10"></svg>');

    $container = AssetContainer::make('images');
    if (! $container instanceof FileAssetContainer) {
        throw new RuntimeException('The test needs a file-backed asset container.');
    }

    $container->disk('side-by-side');
    $container->save();
});

dataset('text layouts', [
    'body-only', 'paragraph_and_button', 'link-list', 'paragraph_and_simple_list', 'simple_list_only', 'blockquote_with_citation', 'blockquote_with_citation_and_link',
]);

it('prints a complete block in every text layout', function (string $layout): void {
    $html = renderStoredSideBySide(completeSideBySide($layout));

    // Expect the heading, the picture and the layout's own words
    expect($html)->toContain('Resources')
        ->toContain('/test-image')
        ->toContain($layout === 'simple_list_only' ? 'Second' : 'Words');
})->with('text layouts');

it('prints a block whose optional fields are empty', function (string $layout): void {
    $optional = ['speaker_title' => null, 'alt_text' => null, 'button_text' => null, 'button_url' => null, 'button_target' => null, 'button_link_description' => null];

    expect(renderStoredSideBySide([...completeSideBySide($layout), ...$optional]))->toContain('Resources');
})->with('text layouts');

it('ignores what another text layout left behind', function (string $layout): void {
    // Leave a broken value in every field that belongs to a text layout, then fill in this one's
    $leftover = [
        'body_body_only' => ' ', 'body_with_button' => '', 'body_link_list' => '', 'body_simple_list' => '',
        'link_list' => [['type' => 'new_set', 'enabled' => true, 'text' => '', 'url' => 'javascript:alert(1)', 'target' => false]],
        'simple_list' => [['text' => '']], 'quote_text' => '', 'quote_text_with_link' => '', 'speaker_name' => '',
    ];
    if (in_array($layout, ['body-only', 'blockquote_with_citation'], true)) {
        $leftover += ['button_text' => 'Old button', 'button_url' => 'javascript:alert(1)'];
    }

    $html = renderStoredSideBySide([...$leftover, ...completeSideBySide($layout)]);

    expect($html)->toContain('Resources')->not->toContain('Old button')->not->toContain('javascript');
})->with('text layouts');

it('prints nothing when a field every layout needs is empty or holds an unknown value', function (string $handle, mixed $value): void {
    expect(renderStoredSideBySide([...completeSideBySide('body-only'), $handle => $value]))->toBe('');
})->with([
    'unknown text layout' => ['text_layout', 'body-text'],
    'no heading' => ['block_heading', null],
    'heading of spaces' => ['block_heading', '  '],
    'no picture' => ['image', null],
    'picture whose file is not there' => ['image', 'gone.png'],
    'picture too narrow' => ['image', 'narrow.png'],
    'picture too short' => ['image', 'short.png'],
    'unknown crop' => ['image_crop', 'middle'],
    'unknown anchor' => ['image_anchor', 'top'],
    'unknown position' => ['image_position', 'above'],
    'unknown background color' => ['background_color', 'bg-red'],
]);

it('prints a block with every value its options allow', function (): void {
    /** @var array{fields: list<array{handle: string, field: mixed}>} $fieldset */
    $fieldset = YAML::file(__DIR__.'/../../resources/fieldsets/uamsweb_block_image_side_by_side.yaml')->parse();
    $allowed = ['background_color' => ['bg-auto', 'bg-white', 'bg-gray']];

    // Read the options from the fieldset, so that one added there and not in the template fails
    foreach ($fieldset['fields'] as $item) {
        if (in_array($item['handle'], ['image_crop', 'image_anchor', 'image_position'], true) && is_array($item['field'])) {
            /** @var list<array{key: string}> $options */
            $options = $item['field']['options'];
            $allowed[$item['handle']] = array_column($options, 'key');
        }
    }

    expect($allowed)->toHaveCount(4);
    foreach ($allowed as $handle => $values) {
        foreach ($values as $value) {
            expect(renderStoredSideBySide([...completeSideBySide('body-only'), $handle => $value]))->toContain('Resources');
        }
    }
});

it('prints a block that stores no choice where the fieldset has a default', function (string $handle): void {
    // Expect the default: Statamic fills it in when the page reads the field
    expect(renderStoredSideBySide([...completeSideBySide('body-only'), $handle => null]))->toContain('Resources');
})->with(['text_layout', 'image_crop', 'image_anchor', 'image_position', 'background_color']);

it('prints nothing when a field its text layout needs is empty or not valid', function (string $layout, array $values): void {
    expect(renderStoredSideBySide([...completeSideBySide($layout), ...$values]))->toBe('');
})->with([
    'paragraph only, no paragraph' => ['body-only', ['body_body_only' => null]],
    'paragraph only, spaces' => ['body-only', ['body_body_only' => ' ']],
    'paragraph and button, no paragraph' => ['paragraph_and_button', ['body_with_button' => null]],
    'paragraph and button, no address' => ['paragraph_and_button', ['button_url' => null]],
    'paragraph and button, script address' => ['paragraph_and_button', ['button_url' => 'javascript:alert(1)']],
    'link list, no paragraph' => ['link-list', ['body_link_list' => null]],
    'link list, no links' => ['link-list', ['link_list' => []]],
    'link list, a link with no text' => ['link-list', ['link_list' => [['type' => 'new_set', 'enabled' => true, 'text' => '', 'url' => '/first', 'target' => false]]]],
    'link list, script address on its button' => ['link-list', ['button_url' => 'javascript:alert(1)']],
    'paragraph and list, no paragraph' => ['paragraph_and_simple_list', ['body_simple_list' => null]],
    'paragraph and list, no items' => ['paragraph_and_simple_list', ['simple_list' => []]],
    'paragraph and list, an empty item' => ['paragraph_and_simple_list', ['simple_list' => [['text' => 'First'], ['text' => '']]]],
    'list only, no items' => ['simple_list_only', ['simple_list' => []]],
    'list only, only empty items' => ['simple_list_only', ['simple_list' => [['text' => ''], ['text' => null]]]],
    'list only, an empty item' => ['simple_list_only', ['simple_list' => [['text' => ''], ['text' => 'Second']]]],
    'quote, no words' => ['blockquote_with_citation', ['quote_text' => null]],
    'quote, no speaker' => ['blockquote_with_citation', ['speaker_name' => null]],
    'quote and link, no words' => ['blockquote_with_citation_and_link', ['quote_text_with_link' => null]],
    'quote and link, no speaker' => ['blockquote_with_citation_and_link', ['speaker_name' => ' ']],
    'quote and link, script address' => ['blockquote_with_citation_and_link', ['button_url' => 'javascript:alert(1)']],
]);

it('accepts an SVG of any size, and a picture whose size cannot be read', function (string $file): void {
    expect(renderStoredSideBySide([...completeSideBySide('body-only'), 'image' => $file]))->toContain('Resources');
})->with(['small.svg', 'unreadable.jpg']);

it('answers for a picture whatever a site gives the template', function (): void {
    $modifier = new ImageAtLeast;
    $check = fn (mixed $value): bool => $modifier->index($value, [1920, 1080], []);

    // Expect a web address, and values with no size or with a size of zero, to pass as unknown
    expect($check('https://example.com/a.jpg'))->toBeTrue()
        ->and($check(['url' => 'https://example.com/a.jpg']))->toBeTrue()
        ->and($check(['url' => '/a.jpg', 'width' => 0, 'height' => 0]))->toBeTrue()
        ->and($check(['url' => '/a.jpg', 'width' => 1920, 'height' => 1080]))->toBeTrue()
        ->and($check(['url' => '/a.jpg', 'width' => 1919, 'height' => 1080]))->toBeFalse()
        ->and($check(['url' => '/a.jpg', 'width' => 1920, 'height' => 1079]))->toBeFalse()
        ->and($check(['url' => '/a.jpg', 'width' => 1, 'height' => 1080]))->toBeFalse()
        ->and($check(['url' => '/a.jpg', 'width' => 1920, 'height' => 1]))->toBeFalse()
        // Expect one side that cannot be read to leave the other side to decide
        ->and($check(['url' => '/a.jpg', 'width' => 1920]))->toBeTrue()
        ->and($check(['url' => '/a.jpg', 'height' => 1080]))->toBeTrue()
        ->and($check(['url' => '/a.jpg', 'width' => 1919]))->toBeFalse()
        ->and($check(['url' => '/a.jpg', 'height' => 1079]))->toBeFalse()
        // Expect a field value to answer as the picture in it does
        ->and($check(new Value(['url' => '/a.jpg', 'width' => 1919, 'height' => 1080])))->toBeFalse()
        ->and($check(new Value(['url' => '/a.jpg', 'width' => 1920, 'height' => 1080])))->toBeTrue()
        ->and($check(new Value(null)))->toBeFalse()
        // Expect nothing at all to fail
        ->and($check(null))->toBeFalse()
        ->and($check(''))->toBeFalse()
        ->and($check([]))->toBeFalse()
        ->and($check(false))->toBeFalse();
});

it('checks the picture on a site that augments a single picture to a query', function (string $file, bool $prints): void {
    config()->set('statamic.system.always_augment_to_query', true);

    $html = renderStoredSideBySide([...completeSideBySide('body-only'), 'image' => $file]);

    expect(str_contains($html, 'Resources'))->toBe($prints);
})->with([
    'large enough' => ['large.png', true],
    'too small' => ['narrow.png', false],
    'file not there' => ['gone.png', false],
]);

it('fails a picture whose file was deleted after the site listed it', function (): void {
    $asset = Asset::find('images::large.png');
    Storage::disk('side-by-side')->delete('large.png');

    expect(new ImageAtLeast()->index($asset, [1920, 1080], []))->toBeFalse();
});

/**
 * Validate the block's picture as the Control Panel does, and return the messages on the picture field.
 *
 * @param  array<array-key, mixed>  $image  The chosen picture's id, or none.
 * @return array<array-key, mixed> The messages.
 */
function sideBySidePictureErrors(array $image): array
{
    $fields = new Fields([['import' => 'aether-page-builder::uamsweb_block_image_side_by_side']])
        ->addValues([...completeSideBySide('body-only'), 'image' => $image]);
    if (! $fields instanceof Fields) {
        throw new RuntimeException('The fields of the block could not be filled.');
    }

    try {
        $fields->validate();
    } catch (ValidationException $validationException) {
        return (array) ($validationException->errors()['image'] ?? []);
    }

    return [];
}

it('does not save without a picture, or with one that is too small', function (array $image, int $messages): void {
    expect(sideBySidePictureErrors($image))->toHaveCount($messages);
})->with([
    'no picture' => [[], 1],
    'too small' => [['images::narrow.png'], 1],
    'large enough' => [['images::large.png'], 0],
    'an SVG' => [['images::small.svg'], 0],
]);

it('leaves the shared picture field as it was', function (): void {
    /** @var array{fields: list<array{handle: string, field: array<string, mixed>}>} $fieldset */
    $fieldset = YAML::file(__DIR__.'/../../resources/fieldsets/uamsweb_common_images.yaml')->parse();
    $shared = array_column($fieldset['fields'], 'field', 'handle')['image_1920x1080'];

    // Expect the size rule alone, so that no other block starts to need a picture
    expect($shared['validate'])->toBe(['dimensions:min_width=1920,min_height=1080']);
});
