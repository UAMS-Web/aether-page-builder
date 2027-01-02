<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Tags\Tags;

/**
 * Stands in for the host's `glide` tag.
 */
final class GalleryLightboxGlide extends Tags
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
 * Render the Image Gallery set.
 *
 * @param  list<array<string, string>>  $images  The pictures, each with a `url` and optionally an `alt` and a `caption`.
 * @return string The set's HTML.
 */
function renderGalleryLightboxSet(array $images): string
{
    return (string) Antlers::parse('{{ partial:sets/gallery }}', ['heading' => 'Gallery', 'columns' => '3', 'images' => $images], true);
}

/**
 * The Image Gallery set tells a screen reader which picture the lightbox shows, and ties each caption to its picture.
 *
 * @command  vendor/bin/pest tests/Integration/GalleryLightboxViewTest.php
 */
beforeEach(function (): void {
    app('statamic.tags')->put('glide', GalleryLightboxGlide::class);
});

it('announces the position and description of the picture the lightbox shows', function (): void {
    $html = renderGalleryLightboxSet([['url' => '/a.jpg', 'alt' => 'A garden'], ['url' => '/b.jpg', 'caption' => 'The lobby']]);

    // Expect a status region, inside the dialog, that follows the current picture
    expect(preg_match('/<div class="gallery-lightbox__dialog".*?<div class="sr-only" role="status" aria-atomic="true">(.*?)<\/div>/s', $html, $status))->toBe(1)
        ->and($status[1] ?? '')->toContain('x-text="current + 1"')
        ->toContain('x-text="images.length"')
        ->toContain('x-text="currentImage.alt || currentImage.caption"');
});

it('leaves the position out of the announcement for a gallery of one picture', function (): void {
    $html = renderGalleryLightboxSet([['url' => '/a.jpg', 'alt' => 'A garden']]);

    // Expect the position to show only when there is more than one picture
    expect($html)->toMatch('/<span x-show="images\.length > 1">Image <span x-text="current \+ 1"><\/span> of /');
});

it('puts each caption in the figure of its picture', function (): void {
    $html = renderGalleryLightboxSet([['url' => '/a.jpg', 'alt' => 'A', 'caption' => 'First'], ['url' => '/b.jpg', 'alt' => 'B'], ['url' => '/c.jpg', 'alt' => 'C', 'caption' => 'Third']]);

    preg_match('/<ul class="gallery-set__grid".*?<\/ul>/s', $html, $grid);
    preg_match_all('/<figure class="gallery-set__figure"[^>]*>(.*?)<\/figure>/s', $grid[0] ?? '', $figures);

    // Expect one figure for each picture, with its caption inside it and no caption outside
    expect($figures[1])->toHaveCount(3)
        ->and($figures[1][0])->toContain('data-gallery-item')->toContain('<figcaption class="gallery-set__caption">First</figcaption>')
        ->and($figures[1][1])->not->toContain('<figcaption')
        ->and($figures[1][2])->toContain('<figcaption class="gallery-set__caption">Third</figcaption>')
        ->and(preg_replace('/<figure class="gallery-set__figure".*?<\/figure>/s', '', $grid[0] ?? ''))->not->toContain('<figcaption');
});
