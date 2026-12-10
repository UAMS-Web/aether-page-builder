<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Tags\Tags;

final class CardImageViewGlide extends Tags
{
    /** @var list<array{source: mixed, width: int, height: int, fit: mixed}> */
    public static array $calls = [];

    public function index(): string
    {
        $width = $this->params->int('w');
        $height = $this->params->int('h');

        if (! is_int($width) || ! is_int($height) || $width <= 0 || $height <= 0) {
            throw new RuntimeException('The image crop needs a positive width and height.');
        }

        self::$calls[] = [
            'source' => $this->params->get('src'),
            'width' => $width,
            'height' => $height,
            'fit' => $this->params->get('fit'),
        ];

        return "/test-image/{$width}x{$height}";
    }
}

/** @param  array{id?: string, url: string, alt?: string}  $image */
function renderCardImageView(array $image, ?string $altOverride = null): string
{
    CardImageViewGlide::$calls = [];
    app('statamic.tags')->put('glide', CardImageViewGlide::class);

    return (string) Antlers::parse('{{ partial:page_builder/components/card_image }}', [
        'image' => $image,
        'alt_override' => $altOverride,
    ], true);
}

it('preserves all responsive sources, the fallback image, and alt text', function (): void {
    $image = ['id' => 'images::photo.jpg', 'url' => '/images/photo.jpg', 'alt' => 'Asset description'];
    $html = renderCardImageView($image);

    preg_match_all('/<source srcset="([^"]+)" media="([^"]+)">/', $html, $sources);

    expect($sources[1])->toBe([
        '/test-image/455x256 1x, /test-image/910x512 2x',
        '/test-image/433x244 1x, /test-image/866x487 2x',
        '/test-image/455x256 1x, /test-image/910x512 2x',
        '/test-image/433x244 1x, /test-image/866x487 2x',
        '/test-image/455x256 1x, /test-image/910x512 2x',
    ])->and($sources[2])->toBe([
        '(min-width: 1921px)',
        '(min-width: 1500px)',
        '(min-width: 992px)',
        '(min-width: 768px)',
        '(min-width: 1px)',
    ])->and($html)->toMatch('/<img\s+src="\/test-image\/455x256"\s+alt="Asset description"/')
        ->and(renderCardImageView($image, 'Card description'))->toContain('alt="Card description"');
});

it('builds each focal crop once from the asset ID or URL fallback', function (string $url, ?string $id, string $expectedSource): void {
    renderCardImageView($id === null ? ['url' => $url] : ['id' => $id, 'url' => $url]);

    expect(CardImageViewGlide::$calls)->toBe(array_map(
        static fn (array $size): array => [
            'source' => $expectedSource,
            'width' => $size[0],
            'height' => $size[1],
            'fit' => 'crop_focal',
        ],
        [[455, 256], [910, 512], [433, 244], [866, 487]],
    ));
})->with([
    'asset ID' => ['/images/photo.jpg', 'images::photo.jpg', 'images::photo.jpg'],
    'URL fallback' => ['/images/legacy.jpg', null, '/images/legacy.jpg'],
]);
