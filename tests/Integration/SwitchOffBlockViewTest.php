<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;
use Statamic\Modifiers\Modifier;
use Statamic\Tags\Tags;

/**
 * Stands in for the host's `safe_count` modifier, which the side-by-side template uses and this package does not ship.
 */
class SwitchOffSafeCount extends Modifier
{
    /**
     * The handle templates use.
     *
     * @var list<string>|string
     */
    protected static $handle = 'safe_count';

    /**
     * Count what can be counted.
     *
     * @param  mixed  $value  The value to count.
     * @param  array<int, mixed>  $params  Unused.
     * @param  array<string, mixed>  $context  Unused.
     * @return int The number of items, or 0 when the value is not countable.
     */
    public function index($value, $params, $context): int
    {
        return is_countable($value) ? count($value) : 0;
    }
}

/**
 * Stands in for the host's `glide` tag.
 */
class SwitchOffGlide extends Tags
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
 * A block's own "include a link" switch decides only whether the link prints: off or unset, the block still renders.
 *
 * @command  vendor/bin/pest tests/Integration/SwitchOffBlockViewTest.php
 *
 * @see https://github.com/UAMS-Web/aether-page-builder/issues/166
 */
beforeEach(function (): void {
    // Serve the pieces the host owns, so the blocks render into plain markup
    $this->host = sys_get_temp_dir().'/aether-switch-host-'.uniqid('', true);
    mkdir("{$this->host}/page_builder", 0777, true);
    mkdir("{$this->host}/components", 0777, true);
    file_put_contents("{$this->host}/page_builder/_uamsweb_block.antlers.html", '<section>{{ slot }}</section>');
    file_put_contents("{$this->host}/components/_new_window_indicator.antlers.html", '');
    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder is not a file view finder.');
    }

    $finder->prependLocation($this->host);

    // Register the stand-ins for the host's tags and modifiers
    app('statamic.tags')->put('glide', SwitchOffGlide::class);
    SwitchOffSafeCount::register();
});

afterEach(function (): void {
    // Remove the host view folder this test wrote
    @unlink("{$this->host}/page_builder/_uamsweb_block.antlers.html");
    @unlink("{$this->host}/components/_new_window_indicator.antlers.html");
    @rmdir("{$this->host}/page_builder");
    @rmdir("{$this->host}/components");
    @rmdir($this->host);
});

it('renders the side-by-side block with its "include more" switch off, unset or null', function (array $fields): void {
    $block = array_merge([
        'text_layout' => 'link-list',
        'block_heading' => 'Resources',
        'body_link_list' => 'Find the help you need.',
        'link_list' => [['text' => 'One', 'url' => '/one', 'description' => 'Item one'], ['text' => 'Two', 'url' => '/two', 'description' => 'Item two']],
        'image' => ['id' => 'images::photo.jpg', 'url' => '/images/photo.jpg'],
        'image_crop' => 'top',
        'image_anchor' => 'right',
        'image_position' => 'left',
        'background_color' => 'bg-auto',
    ], $fields);

    $out = trim((string) Antlers::parse('{{ partial:page_builder/uamsweb_block_image_side_by_side }}', array_merge($block, ['block' => $block]), true));

    // Expect the link list printed
    expect($out)->toContain('href="/one"')->toContain('href="/two"');
})->with([
    'off' => [['include_more' => false]],
    'unset' => [[]],
    'null' => [['include_more' => null]],
]);
