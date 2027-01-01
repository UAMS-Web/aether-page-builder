<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;
use Statamic\Modifiers\Modifier;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\PageBuilder\Modifiers\SafeButtonUrl;

final class StackedMarkupGlide extends Tags
{
    public function index(): string
    {
        return '/test-image';
    }
}

/**
 * Stands in for the host's `safe_count` modifier, which these templates use and this package does not ship.
 */
final class StackedMarkupSafeCount extends Modifier
{
    public function index(mixed $value): int
    {
        // An image is given as one array of its own fields, where a site gives an asset
        if (is_array($value) && $value !== [] && ! array_is_list($value)) {
            return 1;
        }

        return is_countable($value) ? count($value) : 0;
    }
}

/**
 * Renders a partial with the stand-ins the stacked block needs.
 *
 * @command  vendor/bin/pest tests/Integration/StackedMarkupTest.php
 *
 * @param  array<string, mixed>  $scope
 */
function stackedMarkup(string $partial, array $scope): string
{
    // Serve the host's block wrapper, so the block renders into plain markup
    $host = sys_get_temp_dir().'/aether-stacked-host-'.getmypid();
    File::ensureDirectoryExists("{$host}/page_builder");
    File::ensureDirectoryExists("{$host}/components");
    File::put("{$host}/page_builder/_uamsweb_block.antlers.html", '<section>{{ slot }}</section>');
    File::put("{$host}/components/_new_window_indicator.antlers.html", '');

    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder is not a file view finder.');
    }

    $finder->prependLocation($host);

    foreach (['statamic.tags' => ['glide', StackedMarkupGlide::class], 'statamic.modifiers' => ['safe_count', StackedMarkupSafeCount::class]] as $binding => [$handle, $class]) {
        /** @var Collection<string, string> $registry */
        $registry = app($binding);
        $registry->put($handle, $class);
    }

    SafeButtonUrl::register();

    $html = (string) Antlers::parse('{{ partial:page_builder/'.$partial.' }}', [...$scope, 'block' => $scope], true);

    // Collapse the whitespace the templates print around attributes, so assertions read the tags
    return str_replace(' >', '>', trim((string) preg_replace('/\s+/', ' ', $html)));
}

/**
 * A valid stacked block with made-up content.
 *
 * @return array{block_heading: string, background_color: string, items: list<array<string, mixed>>}
 */
function stackedBlock(): array
{
    return [
        'block_heading' => 'Resources',
        'background_color' => 'bg-auto',
        'items' => [[
            'heading' => 'Guides',
            'body' => 'Plain guides for patients.',
            'image' => ['id' => 'images::guides.jpg', 'url' => '/images/guides.jpg', 'alt' => 'A stack of guides'],
            'button_text' => 'Read',
            'button_url' => '/guides',
        ]],
    ];
}

afterEach(function (): void {
    // Remove the host view folder this file wrote
    File::deleteDirectory(sys_get_temp_dir().'/aether-stacked-host-'.getmypid());
});

it('prints a stacked block with the WordPress markup: no microdata, a left list, plain card and title', function (): void {
    $html = stackedMarkup('uamsweb_block_stacked', stackedBlock());

    expect($html)->toContain('<div class="card-list card-list-left"')
        ->and($html)->toContain('<div class="card"')
        ->and($html)->not->toContain('card-align-left')
        ->and($html)->not->toContain('itemscope')
        ->and($html)->not->toContain('itemprop')
        ->and($html)->not->toContain('itemtype')
        ->and($html)->not->toContain('<meta')
        ->and($html)->not->toContain('<link')
        ->and($html)->toMatch('/<h3 class="card-title h5">\s*Guides\s*<\/h3>/')
        ->and($html)->not->toContain('<span itemprop');
});

it('prints the card image with async decoding, as WordPress does', function (): void {
    $html = stackedMarkup('uamsweb_block_stacked', stackedBlock());

    expect($html)->toMatch('/<img\b[^>]*\bdecoding="async"/')
        ->and($html)->toContain('alt="A stack of guides"');
});

it('still prints microdata for the card components when a caller does not turn it off, after a stacked block rendered first', function (): void {
    stackedMarkup('uamsweb_block_stacked', stackedBlock());

    $list = stackedMarkup('components/card_list', []);
    $item = stackedMarkup('components/card_item', []);
    $title = stackedMarkup('components/card_title', ['heading' => 'Guides']);

    expect($list)->toContain('itemtype="https://schema.org/ItemList"')
        ->and($list)->not->toContain('card-list-left')
        ->and($item)->toContain('itemtype="https://schema.org/ListItem"')
        ->and($item)->toContain('itemprop="http://schema.org/position"')
        ->and($title)->toContain('<span itemprop="https://schema.org/name"');
});

it('prints every item of a stacked block when one has no body, as WordPress does', function (mixed $body): void {
    $block = stackedBlock();
    $first = $block['items'][0];
    $block['items'][] = [...$first, 'heading' => 'Forms', 'body' => $body];

    $html = stackedMarkup('uamsweb_block_stacked', $block);

    expect($html)->toContain('Guides')
        ->and($html)->toContain('Forms')
        ->and($html)->toContain('Plain guides for')
        ->and(substr_count($html, '<p class="card-text"></p>'))->toBe(1)
        ->and(substr_count($html, 'href="/guides"'))->toBe(2);
})->with([
    'an empty string' => [''],
    'null' => [null],
]);

it('prints a stacked block in which no item has a body', function (): void {
    $block = stackedBlock();
    $block['items'][0]['body'] = '';

    $html = stackedMarkup('uamsweb_block_stacked', $block);

    expect($html)->toContain('Guides')
        ->and($html)->toContain('<p class="card-text"></p>');
});

it('prints nothing when an item without a body also lacks another required value', function (string $field): void {
    $block = stackedBlock();
    $block['items'][0]['body'] = '';
    $block['items'][0][$field] = '';

    expect(stackedMarkup('uamsweb_block_stacked', $block))->toBe('');
})->with(['heading', 'image', 'button_url']);
