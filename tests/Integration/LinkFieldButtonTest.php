<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Collection as ValueCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Assets\AssetContainer as FileAssetContainer;
use Statamic\Entries\Entry as FileEntry;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\Value;
use Statamic\Fieldtypes\Link\ArrayableLink;
use Statamic\Modifiers\Modifier;
use Statamic\Stache\Stores\Store;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\PageBuilder\Modifiers\SafeButtonUrl;

/**
 * Stands in for the host's `safe_count` modifier, which the block templates use and this package does not ship.
 */
final class LinkFieldButtonSafeCount extends Modifier
{
    /** @var string */
    protected static $handle = 'safe_count';

    public function index(mixed $value): int
    {
        return is_countable($value) ? count($value) : ($value ? 1 : 0);
    }
}

/**
 * Stands in for the `glide` tag, so a block with an image renders without cropping one.
 */
final class LinkFieldButtonGlide extends Tags
{
    /** @var string */
    protected static $handle = 'glide';

    public function index(): string
    {
        return '/test-image';
    }
}

/**
 * A button prints when its address comes from the block's own `link` field, which returns an object and not a string.
 *
 * Every block here is rendered with values augmented by the fieldset it ships, so the templates receive what a page gives them.
 *
 * @command  vendor/bin/pest tests/Integration/LinkFieldButtonTest.php
 *
 * @see https://github.com/UAMS-Web/aether-page-builder/issues/248
 */
beforeEach(function (): void {
    LinkFieldButtonSafeCount::register();
    LinkFieldButtonGlide::register();

    // The tests only read the content, so the first one writes it and the rest use the same files
    [$root, $write] = linkFieldContentRoot();
    foreach (['collections' => 'collections', 'entries' => 'collections', 'asset-containers' => 'asset-containers'] as $handle => $directory) {
        $store = Stache::store($handle);
        if (! $store instanceof Store) {
            throw new RuntimeException("The {$handle} store is unavailable.");
        }

        $store->directory("{$root}/{$directory}");
    }

    // Serve the text set the host owns, which the Call-to-Action Bar prints its body through
    if ($write) {
        File::ensureDirectoryExists("{$root}/views/sets");
        File::put("{$root}/views/sets/_text.antlers.html", '{{ text }}');
    }

    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder is not a file view finder.');
    }

    $finder->prependLocation("{$root}/views");

    // Serve the folders of the containers the shipped fields name
    foreach (['files', 'images'] as $handle) {
        config()->set("filesystems.disks.link-field-{$handle}", [
            'driver' => 'local',
            'root' => "{$root}/{$handle}",
            'url' => "/{$handle}",
            'visibility' => 'public',
        ]);
    }

    if (! $write) {
        return;
    }

    // Make the containers, with the file and the picture the blocks use
    foreach (['files' => 'handbook.pdf', 'images' => 'photo.jpg'] as $handle => $file) {
        Storage::disk("link-field-{$handle}")->put($file, 'Test file');

        $container = AssetContainer::make($handle);
        if (! $container instanceof FileAssetContainer) {
            throw new RuntimeException('The test needs a file-backed asset container.');
        }

        $container->disk("link-field-{$handle}");
        $container->save();
    }

    // Make the entry a link can point to
    $collection = Collection::make('link_field_destinations');
    $collection->routes('/{slug}');
    $collection->save();

    $entry = Entry::make();
    if (! $entry instanceof FileEntry) {
        throw new RuntimeException('The test needs a file-backed entry.');
    }

    $entry->id('staff-resources');
    $entry->collection($collection);
    $entry->slug('staff-resources');
    $entry->data(['title' => 'Staff Resources']);
    $entry->save();
});

/**
 * Name the folder this file's content is in, which one process writes once and removes when it ends.
 *
 * Writing it for each of the tests made this class the slowest of the suite wherever disk writes are slow (#266).
 *
 * @return array{string, bool} The folder, and whether the caller is the first and has to write the content.
 */
function linkFieldContentRoot(): array
{
    static $root = null;
    if (is_string($root)) {
        return [$root, false];
    }

    $root = storage_path('framework/testing/link-field-button-'.uniqid('', true));

    // No application is left at this point, so the folder is removed without a facade
    register_shutdown_function(static function () use ($root): void {
        (new Filesystem)->deleteDirectory($root);
    });

    return [$root, true];
}

/**
 * Render a block with values augmented by the fieldset it ships.
 *
 * @param  string  $block  The block's handle, without its `uamsweb_block_` prefix.
 * @param  array<string, mixed>  $stored  The values as an entry stores them.
 * @return string The rendered markup, trimmed.
 */
function renderAugmentedBlock(string $block, array $stored): string
{
    // Give the block's own fields the stored values, then augment them as a page does
    $fields = new Fields([['import' => "aether-page-builder::uamsweb_block_{$block}"]])->addValues($stored);
    $augmented = $fields instanceof Fields ? $fields->augment() : null;
    $values = $augmented instanceof Fields ? $augmented->values() : null;
    if (! $values instanceof ValueCollection) {
        throw new RuntimeException("The fields of the block {$block} could not be augmented.");
    }

    return trim((string) Antlers::parse(
        "{{ partial:page_builder/uamsweb_block_{$block} }}",
        $values->all(),
        true,
    ));
}

/**
 * Build the stored values of a block whose one button, or first link, has the given address.
 *
 * @param  string  $block  The block's handle, without its `uamsweb_block_` prefix, or `link_list_layout` for the Side-by-Side link list.
 * @param  ?string  $url  The address as the `link` field stores it.
 * @return array{string, array<string, mixed>} The block's handle and its stored values.
 */
function blockWithLink(string $block, ?string $url): array
{
    $sideBySide = [
        'block_heading' => 'Resources',
        'image' => 'photo.jpg',
        'image_crop' => 'center',
        'image_anchor' => 'center',
        'image_position' => 'left',
        'background_color' => 'bg-auto',
    ];
    $barItem = static fn (?string $link): array => [
        'type' => 'section', 'enabled' => true, 'heading' => 'Item', 'body' => 'Body', 'button_text' => 'Go', 'button_url' => $link, 'button_target' => false,
    ];

    return match ($block) {
        'button' => ['button', [
            'block_heading' => 'Resources', 'button_text' => 'Go', 'button_url' => $url, 'button_style' => 'solid', 'button_alignment' => 'left', 'background_color' => 'bg-auto',
        ]],
        'cta' => ['cta', [
            'block_heading' => 'Resources',
            'body' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Hello']]]],
            'action_type' => 'url', 'button_text' => 'Go', 'button_url' => $url,
            'layout' => 'cta-bar-centered', 'size' => 'normal', 'background_color' => 'bg-auto', 'background_image_query' => false,
        ]],
        'overlay' => ['overlay', ['items' => [[
            'type' => 'new_set', 'enabled' => true, 'heading' => 'Item', 'body' => 'Body', 'button_text' => 'Go', 'button_url' => $url,
            'background_color' => 'bg-red', 'background_image' => 'photo.jpg',
        ]]]],
        'stacked' => ['stacked', ['block_heading' => 'Resources', 'background_color' => 'bg-auto', 'items' => [[
            'type' => 'new_set', 'enabled' => true, 'heading' => 'Item', 'body' => 'Body', 'image' => 'photo.jpg', 'button_text' => 'Go', 'button_url' => $url,
        ]]]],
        'image_side_by_side' => ['image_side_by_side', [
            ...$sideBySide, 'text_layout' => 'paragraph_and_button', 'body_with_button' => 'Body', 'button_text' => 'Go', 'button_url' => $url,
        ]],
        'link_list_layout' => ['image_side_by_side', [
            ...$sideBySide, 'text_layout' => 'link-list', 'body_link_list' => 'Body',
            'link_list' => [['type' => 'new_set', 'enabled' => true, 'text' => 'Go', 'url' => $url, 'target' => false]],
        ]],
        'action_bar' => ['action_bar', [
            'block_heading' => 'Resources', 'background_color' => 'bg-auto',
            'items' => [$barItem($url), $barItem('https://example.com/2'), $barItem('https://example.com/3')],
        ]],
        default => throw new InvalidArgumentException("No values for the block {$block}."),
    };
}

/**
 * Build a `link` field's value as an augmented entry carries it.
 *
 * @param  ?string  $url  The address as the field stores it.
 */
function linkFieldValue(?string $url): Value
{
    return new Value($url, 'url', new Field('url', ['type' => 'link', 'container' => 'files'])->fieldtype());
}

dataset('blocks with a link', [
    'Button' => 'button',
    'Call-to-Action Bar' => 'cta',
    'Text and Image Overlay' => 'overlay',
    'Stacked' => 'stacked',
    'Side-by-Side, button' => 'image_side_by_side',
    'Side-by-Side, link list' => 'link_list_layout',
    'Action Bar' => 'action_bar',
]);

dataset('link destinations', [
    'typed address' => ['https://example.com/a?b=1&c=2', 'https://example.com/a?b=1&amp;c=2'],
    'entry' => ['entry::staff-resources', '/staff-resources'],
    'file' => ['asset::files::handbook.pdf', '/files/handbook.pdf'],
]);

dataset('links with no destination', [
    'script address' => 'javascript:alert(1)',
    'mixed-case script address' => ' JaVaScRiPt:alert(1)',
    'data address' => 'data:text/html,x',
    'empty' => null,
    'entry that no longer exists' => 'entry::gone',
    'file that no longer exists' => 'asset::files::gone.pdf',
]);

it('prints the link of a block whose address comes from its own field', function (string $block, string $stored, string $href): void {
    expect(renderAugmentedBlock(...blockWithLink($block, $stored)))->toContain('href="'.$href.'"');
})->with('blocks with a link')->with('link destinations');

it('prints no link in a block whose field holds no address a visitor may follow', function (string $block, ?string $stored): void {
    $markup = renderAugmentedBlock(...blockWithLink($block, $stored));

    // The other items of an Action Bar have links of their own, but the bar is left out as a whole
    expect($markup)->not->toMatch('/<a\s/')
        ->not->toMatch('/script:|data:text/i');
})->with('blocks with a link')->with('links with no destination');

it('prints the link of a card title and of a link list item from a field value', function (string $partial, string $stored, string $href): void {
    $scope = ['url' => linkFieldValue($stored), 'has_link' => true, 'heading' => 'Item', 'text' => 'Item'];
    $markup = (string) Antlers::parse("{{ partial:page_builder/components/{$partial} }}", $scope, true);

    expect($markup)->toContain('href="'.$href.'"');
})->with(['card_title', 'block_link_list_item'])->with('link destinations');

it('prints no address in a card title or a link list item from a field value that holds none', function (string $partial, ?string $stored): void {
    $scope = ['url' => linkFieldValue($stored), 'has_link' => true, 'heading' => 'Item', 'text' => 'Item'];
    $markup = (string) Antlers::parse("{{ partial:page_builder/components/{$partial} }}", $scope, true);

    expect($markup)->toContain('Item')
        ->not->toContain('href=')
        ->not->toContain('content="javascript');
})->with(['card_title', 'block_link_list_item'])->with('links with no destination');

it('reads the address out of a link object and judges its scheme', function (mixed $link, ?string $expected): void {
    expect((new SafeButtonUrl)->index($link, [], []))->toBe($expected);
})->with([
    'typed address' => [new ArrayableLink(' /about '), '/about'],
    'script address' => [new ArrayableLink("java\tscript:alert(1)"), null],
    'empty' => [new ArrayableLink(null), null],
    'status code' => [new ArrayableLink(404), null],
    'other object' => [new ArrayObject(['https://example.com']), null],
]);

it('reads the address of an entry given to the check itself', function (): void {
    expect((new SafeButtonUrl)->index(Entry::find('staff-resources'), [], []))->toBe('/staff-resources');
});
