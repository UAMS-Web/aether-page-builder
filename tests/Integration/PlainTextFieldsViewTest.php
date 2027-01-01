<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;
use Statamic\Modifiers\Modifier;
use Statamic\Tags\Tags;

/**
 * Stands in for the host's `safe_count` modifier, which this package does not ship.
 */
class PlainTextSafeCount extends Modifier
{
    /**
     * The handle templates use.
     *
     * @var list<string>|string
     */
    protected static $handle = 'safe_count';

    /**
     * Count a list, and count a single item, such as one image, as 1.
     *
     * @param  mixed  $value  The value to count.
     * @param  array<int, mixed>  $params  Unused.
     * @param  array<string, mixed>  $context  Unused.
     * @return int The number of items, 1 for a single item, or 0 when the value is not countable.
     */
    public function index($value, $params, $context): int
    {
        // An image is given as one array of its own fields, where a site gives an asset
        if (is_array($value) && $value !== [] && ! array_is_list($value)) {
            return 1;
        }

        return is_countable($value) ? count($value) : 0;
    }
}

/**
 * Stands in for the host's `wrap_in_quotes` modifier, which this package does not ship.
 */
class PlainTextWrapInQuotes extends Modifier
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
     * @param  array<int, mixed>  $params  Unused.
     * @param  array<string, mixed>  $context  Unused.
     * @return string The quoted value, or an empty string when there is none.
     */
    public function index($value, $params, $context): string
    {
        return is_string($value) && $value !== '' ? "\u{201C}{$value}\u{201D}" : '';
    }
}

/**
 * Stands in for the host's `glide` tag.
 */
class PlainTextGlide extends Tags
{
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
 * A text or textarea field prints as the text the editor typed, and a rich text field keeps its markup.
 *
 * @command  vendor/bin/pest tests/Integration/PlainTextFieldsViewTest.php
 */
beforeEach(function (): void {
    // Serve the pieces the host owns, so the views render into plain markup
    $this->host = sys_get_temp_dir().'/aether-plain-text-host-'.uniqid('', true);
    File::ensureDirectoryExists("{$this->host}/page_builder");
    File::ensureDirectoryExists("{$this->host}/components");
    File::ensureDirectoryExists("{$this->host}/typography");
    File::put("{$this->host}/page_builder/_uamsweb_block.antlers.html", '<section>{{ slot }}</section>');
    File::put("{$this->host}/components/_new_window_indicator.antlers.html", '');
    File::put("{$this->host}/typography/_caption.antlers.html", '<{{ as or \'footer\' }}>{{ caption }}</{{ as or \'footer\' }}>');

    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder is not a file view finder.');
    }

    $finder->prependLocation($this->host);

    // Register the stand-ins for the host's tags and modifiers
    app('statamic.tags')->put('glide', PlainTextGlide::class);
    PlainTextSafeCount::register();
    PlainTextWrapInQuotes::register();
});

afterEach(function (): void {
    // Remove the host view folder this test wrote
    File::deleteDirectory($this->host);
});

/**
 * Render a view as the host does.
 *
 * @param  string  $partial  The partial's name.
 * @param  array<string, mixed>  $fields  The field values.
 * @return string The rendered markup, trimmed.
 */
function renderPlainTextView(string $partial, array $fields): string
{
    return trim((string) Antlers::parse("{{ partial:{$partial} }}", array_merge($fields, ['block' => $fields]), true));
}

it('prints typed text as text', function (string $partial, array $fields, int $times): void {
    /** @var array<string, mixed> $fields */
    $out = renderPlainTextView($partial, $fields);

    // Expect every typed value printed, and none of them as markup
    expect(substr_count($out, '&lt;b&gt;Typed&lt;/b&gt;'))->toBeGreaterThanOrEqual($times)
        ->and($out)->not->toContain('<b>');
})->with(function (): array {
    $typed = '<b>Typed</b>';
    $image = ['id' => 'images::photo.jpg', 'url' => '/images/photo.jpg', 'alt' => $typed];
    $side = [
        'block_heading' => $typed,
        'image' => $image,
        'image_crop' => 'top',
        'image_anchor' => 'right',
        'image_position' => 'left',
        'background_color' => 'bg-auto',
    ];
    $action = ['heading' => $typed, 'body' => $typed, 'button_text' => $typed, 'button_url' => '/one'];

    return [
        'action bar' => ['page_builder/uamsweb_block_action_bar', ['block_heading' => 'Actions', 'items' => [$action, $action, $action]], 9],
        'call out' => ['page_builder/uamsweb_block_call_out', ['block_heading' => $typed, 'body' => $typed], 2],
        'counter' => ['page_builder/uamsweb_block_counter', [
            'block_heading' => $typed,
            'block_description' => $typed,
            'start' => 'year',
            'items' => [['heading' => $typed, 'unit' => $typed, 'units' => $typed, 'rate' => 1, 'start_inherit' => true]],
        ], 6],
        'call to action' => ['page_builder/uamsweb_block_cta', [
            'block_heading' => $typed,
            'body' => '<p>Body</p>',
            'action_type' => 'none',
            'layout' => 'centered',
            'size' => 'small',
            'background_color' => 'bg-auto',
        ], 1],
        'side by side, body only' => ['page_builder/uamsweb_block_image_side_by_side', [...$side, 'text_layout' => 'body-only', 'body_body_only' => $typed], 3],
        'side by side, simple list' => ['page_builder/uamsweb_block_image_side_by_side', [...$side, 'text_layout' => 'simple_list_only', 'simple_list' => [['text' => $typed]]], 3],
        'side by side, quote' => ['page_builder/uamsweb_block_image_side_by_side', [
            ...$side,
            'text_layout' => 'blockquote_with_citation',
            'quote_text' => $typed,
            'speaker_name' => $typed,
            'speaker_title' => $typed,
        ], 4],
        'overlay' => ['page_builder/uamsweb_block_overlay', [
            'items' => [['heading' => $typed, 'body' => $typed, 'background_color' => 'bg-auto', 'background_image' => $image]],
        ], 3],
        'stacked' => ['page_builder/uamsweb_block_stacked', [
            'block_heading' => 'Cards',
            'block_description' => $typed,
            'background_color' => 'bg-auto',
            'items' => [['heading' => 'Card', 'body' => $typed, 'image' => $image]],
        ], 2],
        'link list wrapper' => ['page_builder/components/block_link_list', ['block_heading' => $typed, 'block_description' => $typed], 2],
        'link list item' => ['page_builder/components/block_link_list_item', ['url' => '/one', 'text' => $typed, 'body' => $typed], 2],
        'more' => ['page_builder/components/block_more', [
            'more_query' => true,
            'more_heading' => $typed,
            'more_button_text' => $typed,
            'more_button_url' => '/one',
        ], 2],
        'button' => ['page_builder/components/item_button', ['button_text' => $typed, 'button_url' => '/one'], 1],
        'phone link' => ['page_builder/components/item_tel', ['phone_prepend' => $typed, 'phone' => '501-555-0100'], 1],
        'email link' => ['page_builder/components/item_email', ['email_prepend' => $typed, 'email_address' => 'someone@example.com'], 1],
        'text message link' => ['page_builder/components/item_sms', [
            'sms_prepend' => $typed,
            'sms_message' => $typed,
            'sms_phone_type_group' => ['sms_phone_type' => 'phone', 'phone' => '501-555-0100'],
        ], 2],
        'file set' => ['sets/file', ['id' => 'abc', 'title' => $typed, 'file' => ['url' => '/a.pdf'], 'download_button_query' => true], 2],
        'pull quote set' => ['sets/pull_quote', ['quote' => '<p>Quote</p>', 'author' => $typed], 1],
    ];
});

it('keeps a character that is already an entity as typed', function (): void {
    $out = renderPlainTextView('page_builder/uamsweb_block_call_out', ['block_heading' => 'Research &amp; Care', 'body' => 'Fish & chips']);

    // Expect one level of encoding, whichever way the editor typed the character
    expect($out)->toContain('&amp;')->not->toContain('&amp;amp;');
});

it('keeps the markup of a rich text field', function (): void {
    $out = renderPlainTextView('sets/pull_quote', ['quote' => '<p><strong>Quote</strong></p>', 'author' => 'Author']);

    expect($out)->toContain('<p><strong>Quote</strong></p>');
});

it("prints the block's own description as text in the shared header", function (): void {
    $out = renderPlainTextView('page_builder/components/block_header', ['block_heading' => 'Heading', 'block_description' => '<b>Typed</b>']);

    expect($out)->toContain('<p>&lt;b&gt;Typed&lt;/b&gt;</p>')->not->toContain('<b>');
});

it('keeps the markup of a description passed to the shared header', function (): void {
    $out = (string) Antlers::parse(
        '{{ partial:page_builder/components/block_header :description="rich" }}',
        ['rich' => '<p><strong>Rich</strong></p>', 'block' => ['block_heading' => 'Heading', 'block_description' => 'Unused']],
        true
    );

    expect($out)->toContain('<p><strong>Rich</strong></p>')->not->toContain('Unused');
});

it('encodes a description once when the block sanitizes it first', function (): void {
    $block = [
        'block_heading' => 'Cards',
        'block_description' => 'Fish & chips',
        'background_color' => 'bg-auto',
        'items' => [['heading' => 'Card', 'body' => 'Body', 'image' => ['id' => 'images::photo.jpg', 'url' => '/images/photo.jpg', 'alt' => 'Photo']]],
    ];

    expect(renderPlainTextView('page_builder/uamsweb_block_stacked', $block))->toContain('Fish &amp;')->not->toContain('&amp;amp;');
});

it('keeps the markup of the gallery description', function (): void {
    $image = ['id' => 'images::photo.jpg', 'url' => '/images/photo.jpg', 'alt' => 'Photo'];
    $out = renderPlainTextView('page_builder/uamsweb_block_gallery', [
        'block_heading' => 'Gallery',
        'block_description' => '<p><strong>Rich</strong></p>',
        'background_color' => 'bg-auto',
        'columns' => '3',
        'images' => [$image, $image],
        'crop' => 0,
        'modal' => false,
        'more_query' => false,
    ]);

    expect($out)->toContain('<p><strong>Rich</strong></p>');
});

it('prints a pull quote with the WordPress quote markup', function (string $align, string $classes): void {
    $out = renderPlainTextView('sets/pull_quote', ['quote' => '<p>Quote</p>', 'author' => 'Author', 'align' => $align]);

    expect($out)->toContain('class="'.$classes.'"')
        ->toContain('<cite>Author</cite>')
        ->not->toContain('blockquote-footer')
        ->not->toContain('<footer');
})->with([
    'centered, the default' => ['aligncenter', 'wp-block-quote is-layout-flow'],
    'wide' => ['alignwide', 'wp-block-quote is-layout-flow lead alignwide'],
    'left' => ['alignleft', 'wp-block-quote is-layout-flow alignleft'],
]);
