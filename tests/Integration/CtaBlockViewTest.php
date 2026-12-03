<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;

/**
 * The Call-to-Action Bar partial renders when its background image toggle is off, and only asks for an image when it is on.
 *
 * @command  vendor/bin/pest tests/Integration/CtaBlockViewTest.php
 */
beforeEach(function (): void {
    // Serve the block wrapper and the text set the host owns, so the partial renders into plain markup
    $this->host = sys_get_temp_dir().'/aether-cta-host-'.uniqid('', true);
    mkdir("{$this->host}/page_builder", 0777, true);
    mkdir("{$this->host}/sets", 0777, true);
    file_put_contents("{$this->host}/page_builder/_uamsweb_block.antlers.html", '<section id="cta">{{ slot }}</section>');
    file_put_contents("{$this->host}/sets/_text.antlers.html", '{{ text }}');
    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder is not a file view finder.');
    }

    $finder->prependLocation($this->host);
});

afterEach(function (): void {
    // Remove the host view folder this test wrote
    @unlink("{$this->host}/page_builder/_uamsweb_block.antlers.html");
    @unlink("{$this->host}/sets/_text.antlers.html");
    @rmdir("{$this->host}/page_builder");
    @rmdir("{$this->host}/sets");
    @rmdir($this->host);
});

/**
 * Render the partial for a bar whose required fields are all set.
 *
 * @param  array<string, mixed>  $overrides  Fields that replace the defaults, such as the toggle and the image.
 * @return string The rendered markup, trimmed.
 */
function renderCtaBar(array $overrides): string
{
    $scope = array_merge([
        'block_heading' => 'Welcome',
        'body' => [['type' => 'text', 'text' => '<p>Hello</p>']],
        'action_type' => 'none',
        'layout' => 'cta-bar-centered',
        'size' => 'normal',
        'background_color' => 'bg-auto',
        'background_image_query' => false,
    ], $overrides);

    return trim((string) Antlers::parse('{{ partial:page_builder/uamsweb_block_cta }}', $scope, true));
}

it('renders a bar whose background image toggle is off, without a background style block', function (): void {
    // Render the bar with the toggle off and no image
    $out = renderCtaBar(['background_image_query' => false]);

    // Expect the heading, and no style block that sets a background image
    expect($out)->toContain('Welcome')
        ->and($out)->not->toContain('--bg-xxs');
});

it('renders nothing when the toggle is on and no image is set', function (): void {
    // Expect an empty render, because the toggle asks for an image
    expect(renderCtaBar(['background_image_query' => true]))->toBe('');
});

it('renders the bar and its background style when the toggle is on and an image is set', function (): void {
    // Render the bar with the toggle on and an image
    $out = renderCtaBar(['background_image_query' => true, 'background_image' => ['url' => '/x.jpg']]);

    // Expect the heading and the background style block
    expect($out)->toContain('Welcome')
        ->and($out)->toContain('--bg-xxs');
});
