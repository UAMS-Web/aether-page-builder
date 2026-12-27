<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Modifiers\Modifier;
use Statamic\Tags\Tags;

/**
 * Stands in for the host's `safe_count` modifier, which the overlay, gallery and link list templates use.
 */
final class BlockSectionNameSafeCount extends Modifier
{
    /**
     * Count what can be counted.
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
 * Stands in for the host's `glide` tag.
 */
final class BlockSectionNameGlide extends Tags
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
 * Render a block inside the add-on's own wrapper.
 *
 * @param  string  $block  The block's handle after `uamsweb_block_`.
 * @param  array<array-key, mixed>  $values  The block's values.
 * @return string The block's HTML.
 */
function renderNamedBlock(string $block, array $values): string
{
    return (string) Antlers::parse('{{ partial:page_builder/uamsweb_block_'.$block.' }}', [...$values, 'block' => $values], true);
}

/**
 * Every section a page builder block prints is named by an element that is there, or claims no name.
 *
 * @command  vendor/bin/pest tests/Integration/BlockSectionNameTest.php
 */
beforeEach(function (): void {
    app('statamic.tags')->put('glide', BlockSectionNameGlide::class);
    app('statamic.modifiers')->put('safe_count', BlockSectionNameSafeCount::class);
});

it('names the section with the heading the block prints', function (string $block, array $values): void {
    $html = renderNamedBlock($block, ['block_heading' => 'Visiting', 'background_color' => 'bg-auto', ...$values]);

    // Expect the section to point at the heading, by the id that heading has
    expect(preg_match('/<section\b[^>]*\saria-labelledby="([^"]+)"/', $html, $section))->toBe(1)
        ->and($html)->toMatch('/<h2\b[^>]*\sid="'.preg_quote($section[1] ?? '', '/').'"[^>]*>(?:\s*<span\b[^>]*>)?\s*Visiting\b/')
        ->and($html)->not->toMatch('/<section\b[^>]*\saria-label=/');
})->with([
    'call-out' => ['call_out', ['body' => 'Text']],
    'call to action' => ['cta', ['body' => [['type' => 'file', 'title' => 'Map', 'file' => ['url' => '/map.pdf']]], 'action_type' => 'none', 'layout' => 'cta-bar-centered', 'size' => 'small']],
    'side by side' => ['image_side_by_side', ['text_layout' => 'body-only', 'body_body_only' => 'Text', 'image' => ['url' => '/a.jpg'], 'image_crop' => 'top', 'image_anchor' => 'right', 'image_position' => 'left']],
    'link list' => ['link_list', ['items' => [['type' => 'url', 'heading' => 'One', 'url' => '/one'], ['type' => 'url', 'heading' => 'Two', 'url' => '/two'], ['type' => 'url', 'heading' => 'Three', 'url' => '/three']]]],
    'gallery, with the shared header' => ['gallery', ['block_description' => '<p>Text</p>', 'columns' => '3', 'images' => [['url' => '/a.jpg'], ['url' => '/b.jpg']], 'crop' => 0, 'modal' => true, 'more_query' => false]],
]);

it('names a block that prints no heading by its label, or not at all', function (array $values, string $attributes): void {
    $html = renderNamedBlock('button', ['button_text' => 'Apply', 'button_url' => '/apply', ...$values]);

    expect(preg_match('/<section\b[^>]*>/', $html, $section))->toBe(1)
        ->and($section[0] ?? '')->not->toContain('aria-labelledby')
        ->and(str_contains($section[0] ?? '', 'aria-label='))->toBe($attributes !== '')
        ->and($section[0] ?? '')->toContain($attributes);
})->with([
    'a label, as plain text' => [['block_heading' => 'Visit "us"'], 'aria-label="Visit &quot;us&quot;"'],
    'no label' => [[], ''],
]);

it('gives the overlay block no name of its own, because each of its items has one', function (): void {
    $html = renderNamedBlock('overlay', ['items' => [
        ['heading' => 'Care', 'body' => 'Text', 'background_color' => 'bg-red', 'background_image' => ['url' => '/a.jpg']],
    ]]);

    // Expect the block's own section first, unnamed, then its item's
    expect(preg_match_all('/<section\b[^>]*>/', $html, $sections))->toBe(2)
        ->and($sections[0][0] ?? '')->not->toContain('aria-label')
        ->and($sections[0][1] ?? '')->toContain('aria-label="Care"');
});

it('opens a gallery picture with a button', function (): void {
    $html = renderNamedBlock('gallery', [
        'block_heading' => 'Visiting',
        'block_description' => '<p>Text</p>',
        'background_color' => 'bg-auto',
        'columns' => '3',
        'images' => [['url' => '/a.jpg', 'alt' => 'A garden'], ['url' => '/b.jpg']],
        'crop' => 0,
        'modal' => true,
        'more_query' => false,
    ]);

    preg_match_all('/<button type="button" class="bg-transparent border-0 p-0 w-100 text-left" data-toggle="modal" data-target="#([^"]+)" aria-label="([^"]+)">/', $html, $buttons);

    // Expect one button for each picture, named after it, that opens a dialog on the page
    expect($buttons[2])->toBe(['Show larger version of image 1: A garden', 'Show larger version of image 2'])
        ->and($html)->toContain('id="'.($buttons[1][0] ?? 'missing').'"')
        ->toContain('id="'.($buttons[1][1] ?? 'missing').'"')
        ->not->toContain('href="#"');
});
