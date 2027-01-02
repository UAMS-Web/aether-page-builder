<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Statamic\Assets\Asset;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Field;
use Statamic\Tags\Tags;

/**
 * Stands in for the host's `picture_with_alt` tag.
 */
final class ImageSetLinkPicture extends Tags
{
    /**
     * A picture whose alternative text is the override, or else the asset's.
     *
     * @return string The image element.
     */
    public function index(): string
    {
        $image = $this->params->get('image');
        $alt = $this->params->get('alt') ?: (is_array($image) ? ($image['alt'] ?? '') : '');

        return '<img alt="'.e(is_string($alt) ? $alt : '').'">';
    }
}

/**
 * Render the Single Image set.
 *
 * @param  array<string, mixed>  $values  The set's values besides the picture.
 * @param  string  $alt  The picture's own alternative text.
 * @return string The set's HTML, with runs of white space made single spaces.
 */
function renderImageSet(array $values = [], string $alt = 'Listen on Spotify'): string
{
    $html = (string) Antlers::parse('{{ partial:sets/image }}', ['image' => ['alt' => $alt], ...$values], true);

    return trim((string) preg_replace('/\s+/', ' ', $html));
}

/**
 * A picture in page text can be a link (UAMS-Web/aether-page-builder#281).
 *
 * @command  vendor/bin/pest tests/Integration/ImageSetLinkTest.php
 */
beforeEach(function (): void {
    app('statamic.tags')->put('picture_with_alt', ImageSetLinkPicture::class);
});

it('offers an optional link, new window switch and description', function (): void {
    Fieldset::setDirectory(__DIR__.'/../fixtures/host-fieldsets');
    $fields = Fieldset::find('aether-page-builder::uamsweb_set_image')?->fields()->all();

    // Each field is there, and none of them has to be filled
    foreach (['link_url', 'link_target', 'link_description'] as $handle) {
        $field = $fields?->get($handle);

        expect($field instanceof Field && ! $field->isRequired())->toBeTrue();
    }
});

it('puts the picture inside a link that its alternative text names', function (): void {
    expect(renderImageSet(['link_url' => 'https://open.spotify.com/show/x']))
        ->toMatch('~<a href="https://open\.spotify\.com/show/x" > <img alt="Listen on Spotify"> </a>~')
        ->not->toContain('aria-label')
        ->not->toContain('target=');
});

it('takes the name from the override of the alternative text', function (): void {
    expect(renderImageSet(['link_url' => '/podcast', 'alt_override' => 'Our podcast'], ''))
        ->toContain('<a href="/podcast"')
        ->toContain('<img alt="Our podcast">');
});

it('adds the description to the name and opens a new window when asked', function (): void {
    expect(renderImageSet(['link_url' => '/app', 'link_description' => 'Get the app', 'link_target' => true]))
        ->toContain('aria-label="Listen on Spotify: Get the app"')
        ->toContain('target="_blank"')
        ->toContain('rel="noopener noreferrer"');
});

it('names the link by the description when the picture has no alternative text', function (): void {
    expect(renderImageSet(['link_url' => '/app', 'link_description' => 'Get the app'], ''))
        ->toContain('aria-label="Get the app"');
});

it('prints the picture alone without a link, with no name for one, or with a script address', function (?string $url, string $alt): void {
    $values = $url === null ? [] : ['link_url' => $url];

    expect(renderImageSet($values, $alt))->not->toContain('<a')
        ->not->toContain('</a>')
        ->toContain('<img');
})->with([
    'no link' => [null, 'A garden'],
    'an empty link' => ['', 'A garden'],
    'nothing to name the link' => ['/app', ''],
    'a script address' => ['javascript:alert(1)', 'A garden'],
]);

it('stays in the same window when the switch is off', function (mixed $off): void {
    expect(renderImageSet(['link_url' => '/app', 'link_target' => $off]))->toContain('<a href="/app"')->not->toContain('target=')->not->toContain('rel=');
})->with([false, 'false', '', null]);

it('takes the name from the alternative text of a real asset', function (): void {
    // A directory of this test's own, so parallel workers never share one
    $root = sys_get_temp_dir().'/image-set-link-'.uniqid('', true);
    config()->set('filesystems.disks.image-set-link', ['driver' => 'local', 'root' => $root, 'url' => '/assets', 'throw' => true]);
    /** @var Statamic\Assets\AssetContainer $container */
    $container = AssetContainer::make('images');
    $container->disk('image-set-link');
    $container->save();
    Storage::disk('image-set-link')->put('badge.png', 'x');
    /** @var Asset $asset */
    $asset = $container->makeAsset('badge.png');
    $asset->data(['alt' => 'Get it on Google Play']);
    $asset->save();

    try {
        expect((string) Antlers::parse('{{ partial:sets/image }}', ['image' => $asset, 'link_url' => '/app', 'link_description' => 'Opens the store'], true))
            ->toContain('aria-label="Get it on Google Play: Opens the store"');
    } finally {
        File::deleteDirectory($root);
    }
});
