<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Assets\AssetContainer as FileAssetContainer;
use Statamic\Contracts\Assets\Asset;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Stache;
use Statamic\Stache\Stores\Store;
use Statamic\Tags\Glide;
use Statamic\Tags\Tags;

/**
 * The Bio block offers its photos in several widths (UAMS-Web/aether-page-builder#237).
 *
 * @command  vendor/bin/pest tests/Integration/BioBlockImageTest.php
 */

/**
 * Stands in for the `glide` tag, and prints the size it was asked for.
 */
final class BioBlockImageGlide extends Tags
{
    /** @var string */
    protected static $handle = 'glide';

    /**
     * Name the asset and the parameters.
     */
    public function index(): string
    {
        $source = $this->params->get('src');
        $width = $this->params->int('w');
        $fit = $this->params->has('h') ? 'cropped' : $this->params->get('fit');
        if (! is_string($source) || ! is_int($width) || ! is_string($fit)) {
            throw new RuntimeException('The glide tag needs a source, a width and a fit.');
        }

        return "/sized/{$source}/{$width}-{$fit}";
    }
}

beforeEach(function (): void {
    BioBlockImageGlide::register();

    // Keep the files this test writes in a folder of its own
    $this->root = storage_path('framework/testing/bio-image-'.uniqid('', true));
    config()->set('filesystems.disks.bio', ['driver' => 'local', 'root' => $this->root.'/assets', 'url' => '/assets', 'throw' => true]);
    $store = Stache::store('asset-containers');
    if (! $store instanceof Store) {
        throw new RuntimeException('The asset container store is unavailable.');
    }

    $store->directory("{$this->root}/containers");
    $container = AssetContainer::make('bio');
    if (! $container instanceof FileAssetContainer) {
        throw new RuntimeException('The asset container is not file-backed.');
    }

    $container->disk('bio');
    $container->save();

    // Replace the text set, which uses a modifier the host owns
    File::ensureDirectoryExists("{$this->root}/views/sets");
    File::put("{$this->root}/views/sets/_text.antlers.html", '{{ text }}');
    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder is not a file view finder.');
    }

    $finder->prependLocation("{$this->root}/views");
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
});

/**
 * Store a file and return its asset.
 *
 * @param  string  $name  The file name.
 * @param  int  $width  The photo's width.
 * @return Asset The asset.
 */
function bioBlockAsset(string $name, int $width = 1): Asset
{
    // Write a real photo, or a plain drawing for any other type
    if (str_ends_with(strtolower($name), '.jpg')) {
        ob_start();
        imagejpeg(imagecreatetruecolor(max(1, $width), 20));
        $contents = (string) ob_get_clean();
    } else {
        $contents = '<svg xmlns="http://www.w3.org/2000/svg" width="900" height="900"></svg>';
    }

    Storage::disk('bio')->put($name, $contents);
    $asset = AssetContainer::find('bio')?->asset($name);
    if (! $asset instanceof Asset) {
        throw new RuntimeException("The asset {$name} is unavailable.");
    }

    $asset->set('alt', 'Pat "PJ" Example');
    $asset->save();

    return $asset;
}

/**
 * Render the Bio block with an image in one of its three places.
 *
 * @param  string  $place  `image`, `portrait` or `portrait_wide`.
 * @param  Asset  $asset  The image.
 * @return string The figure's `img` element.
 */
function renderBioBlockImage(string $place, Asset $asset): string
{
    $source = $place === 'image'
        ? ['image' => [$asset], 'body' => [['type' => 'text', 'text' => 'Biography.']]]
        : ['bio_person' => [['id' => 'a-person', $place => [$asset], 'bio' => 'Biography.']], 'bio_field' => 'bio'];

    $html = (string) Antlers::parse('{{ partial:page_builder/uamsweb_block_bio }}', ['block_heading' => 'Meet the director', ...$source], true);

    // Expect one image, inside the figure that floats it
    expect(preg_match_all('#<figure class="bio-image float-md-right ml-md-4 mb-3">\s*(<img [^>]+>)\s*</figure>#', $html, $images))->toBe(1);

    return $images[1][0];
}

dataset('places', ['image', 'portrait', 'portrait_wide']);

it('offers a photo in the widths the block shows it at, uncropped', function (string $place): void {
    $url = static fn (int $width): string => "/sized/bio::photo.JPG/{$width}-max";

    expect(renderBioBlockImage($place, bioBlockAsset('photo.JPG', 2000)))->toBe(
        "<img src=\"{$url(630)}\" srcset=\"{$url(315)} 315w, {$url(630)} 630w, {$url(945)} 945w, {$url(1260)} 1260w\""
        .' sizes="(min-width: 992px) 315px, (min-width: 679px) 630px, calc(100vw - 49px)" alt="Pat &quot;PJ&quot; Example">'
    );
})->with('places');

it('offers no copy wider than the stored photo', function (int $width, int $fallback, array $offered): void {
    $image = renderBioBlockImage('image', bioBlockAsset('small.jpg', $width));
    preg_match_all('/ (\d+)w/', $image, $widths);

    expect($widths[1])->toBe($offered)
        ->and($image)->toContain("src=\"/sized/bio::small.jpg/{$fallback}-max\"");
})->with([
    'narrower than any' => [250, 250, ['250']],
    'one of the widths' => [630, 630, ['315', '630']],
    'between two' => [800, 630, ['315', '630', '800']],
    'the widest' => [1260, 630, ['315', '630', '945', '1260']],
]);

it('prints a file that is not a photo as it is stored', function (string $place, string $name): void {
    $asset = bioBlockAsset($name);

    expect(renderBioBlockImage($place, $asset))->toBe("<img src=\"{$asset->url()}\" alt=\"Pat &quot;PJ&quot; Example\">");
})->with('places')->with(['drawing.svg', 'moving.GIF']);

it('resizes through the real glide tag', function (): void {
    Glide::register();
    $image = html_entity_decode(renderBioBlockImage('image', bioBlockAsset('photo.jpg', 800)));
    preg_match_all('#[?&]w=(\d+)#', $image, $widths);

    // Expect the fallback, then each offered width, none of them cropped
    expect($widths[1])->toBe(['630', '315', '630', '800'])
        ->and(substr_count($image, 'fit=max'))->toBe(4);
});
