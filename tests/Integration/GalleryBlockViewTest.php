<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Facades\YAML;
use Statamic\Modifiers\Modifier;
use Statamic\Tags\Tags;

/**
 * Stands in for the host's `safe_count` modifier, which this package does not ship.
 */
final class GalleryBlockSafeCount extends Modifier
{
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
 * Stands in for the host's `glide` tag.
 */
final class GalleryBlockGlide extends Tags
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
 * Render a gallery block of two pictures with no description.
 *
 * @param  array<array-key, mixed>  $values  The values to change; null leaves a field empty.
 * @return string The block's HTML, trimmed.
 */
function renderGalleryBlock(array $values = []): string
{
    $block = [
        'block_heading' => 'Our garden',
        'background_color' => 'bg-auto',
        'columns' => '3',
        'images' => [['url' => '/a.jpg', 'alt' => 'Roses'], ['url' => '/b.jpg', 'alt' => 'Tulips']],
        'crop' => 0,
        'modal' => false,
        'more_query' => false,
        ...$values,
    ];

    return trim((string) Antlers::parse('{{ partial:page_builder/uamsweb_block_gallery }}', [...$block, 'block' => $block], true));
}

/**
 * The gallery prints with or without a description, and still needs its required fields.
 *
 * @command  vendor/bin/pest tests/Integration/GalleryBlockViewTest.php
 */
beforeEach(function (): void {
    app('statamic.tags')->put('glide', GalleryBlockGlide::class);
    app('statamic.modifiers')->put('safe_count', GalleryBlockSafeCount::class);
});

dataset('empty gallery descriptions', [
    'no value' => [[]],
    'null' => [['block_description' => null]],
    'empty text' => [['block_description' => '']],
    'an empty paragraph' => [['block_description' => '<p></p>']],
    'a paragraph of spaces' => [['block_description' => '<p> </p>']],
]);

it('prints the heading and the pictures of a gallery with no description', function (array $values): void {
    $html = renderGalleryBlock($values);

    // Expect the visible heading and both pictures, and no element for the description
    expect($html)->toMatch('/<h2\b[^>]*class="module-title"[^>]*>\s*<span\b[^>]*>\s*Our/')
        ->toContain('Roses')
        ->toContain('Tulips')
        ->not->toContain('module-description');
})->with('empty gallery descriptions');

it('keeps a hidden heading for screen readers, and no wrapper that would leave a gap', function (array $values): void {
    $html = renderGalleryBlock(['hide_block_heading' => true, ...$values]);

    // Expect the heading straight in the row: a full-width column around it would take up space
    expect($html)->toMatch('/<h2\b[^>]*class="sr-only"[^>]*>\s*<span\b[^>]*>\s*Our garden/')
        ->toContain('Roses')
        ->not->toMatch('/<div class="col-12">\s*<h2/')
        ->not->toContain('module-title')
        ->not->toContain('module-description');
})->with('empty gallery descriptions');

it('prints the description of a gallery that has one', function (bool $hidden): void {
    $html = renderGalleryBlock(['hide_block_heading' => $hidden, 'block_description' => '<p>Open <strong>daily</strong></p>']);

    expect($html)->toMatch('/<div\s+class="module-description"\s*>\s*<p>Open(?: |&nbsp;)<strong>daily<\/strong><\/p>/')
        ->toMatch('/<div class="col-12">\s*<h2/')
        ->toContain('Roses');
})->with(['heading shown' => [false], 'heading hidden' => [true]]);

it('prints nothing when a required field is empty', function (array $values): void {
    expect(renderGalleryBlock($values))->toBe('');
})->with([
    'one picture' => [['images' => [['url' => '/a.jpg', 'alt' => 'Roses']]]],
    'no pictures' => [['images' => []]],
    'seven pictures' => [['images' => array_fill(0, 7, ['url' => '/a.jpg'])]],
    'no heading' => [['block_heading' => null]],
    'no background color' => [['background_color' => null]],
    'no columns' => [['columns' => null]],
    'no crop' => [['crop' => null]],
    'no larger version choice' => [['modal' => null]],
    'no more-link choice' => [['more_query' => null]],
    'a more link with no address' => [['more_query' => true, 'more_heading' => 'More', 'more_button_text' => 'See all']],
]);

it('leaves the description optional in the editor', function (): void {
    /** @var array{fields: list<array{handle?: string, field?: mixed, config?: array<string, mixed>}>} $fieldset */
    $fieldset = YAML::file(__DIR__.'/../../resources/fieldsets/uamsweb_block_gallery.yaml')->parse();
    $items = array_values(array_filter($fieldset['fields'], fn (array $item): bool => ($item['handle'] ?? null) === 'block_description'));

    // Expect the field, with no rule of its own
    expect($items)->toHaveCount(1)
        ->and($items[0]['config'] ?? [])->not->toHaveKeys(['validate', 'required']);
});
