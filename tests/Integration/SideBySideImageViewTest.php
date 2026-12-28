<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Tags\Tags;

final class SideBySideImageViewGlide extends Tags
{
    /** @var list<array{source: mixed, crop: mixed}> */
    public static array $calls = [];

    public function index(): string
    {
        self::$calls[] = [
            'source' => $this->params->get('src'),
            'crop' => $this->params->get('fit'),
        ];

        return '/test-image';
    }
}

/** @param  array{id?: string, url: string}  $image */
it('passes the asset ID or legacy URL to every responsive crop', function (array $image, string $expectedSource): void {
    SideBySideImageViewGlide::$calls = [];
    app('statamic.tags')->put('glide', SideBySideImageViewGlide::class);

    Antlers::parse('{{ partial:page_builder/uamsweb_block_image_side_by_side }}', [
        'text_layout' => 'body-only',
        'block_heading' => 'Resources',
        'body_body_only' => 'Find the help you need.',
        'image' => $image,
        'image_crop' => 'top',
        'image_anchor' => 'right',
        'image_position' => 'left',
        'background_color' => 'bg-auto',
    ], true);

    expect(SideBySideImageViewGlide::$calls)->toBe(array_fill(0, 14, [
        'source' => $expectedSource,
        'crop' => 'crop-100-0',
    ]));
})->with([
    'asset ID' => [['id' => 'images::photo.jpg', 'url' => '/images/photo.jpg'], 'images::photo.jpg'],
    'legacy URL' => [['url' => '/images/legacy.jpg'], '/images/legacy.jpg'],
]);

it('announces the picture by its alternative text, and not at all without one', function (?string $alt, string $attributes): void {
    app('statamic.tags')->put('glide', SideBySideImageViewGlide::class);

    $out = (string) Antlers::parse('{{ partial:page_builder/uamsweb_block_image_side_by_side }}', [
        'text_layout' => 'body-only',
        'block_heading' => 'Resources',
        'body_body_only' => 'Find the help you need.',
        'image' => ['url' => '/images/photo.jpg', 'alt' => $alt],
        'image_crop' => 'top',
        'image_anchor' => 'right',
        'image_position' => 'left',
        'background_color' => 'bg-auto',
    ], true);

    expect($out)->toContain('<div class="col-12 col-md-6 image-container"'.$attributes.'>');
})->with([
    'alternative text' => ['A "healing" garden', ' aria-label="A &quot;healing&quot; garden" role="img"'],
    'empty' => ['', ''],
    'none' => [null, ''],
]);
