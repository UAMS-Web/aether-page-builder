<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;
use UAMSWeb\Aether\PageBuilder\Modifiers\SafeButtonUrl;

/**
 * One button's classes never print on a later button.
 *
 * @command  vendor/bin/pest tests/Integration/ItemButtonClassTest.php
 *
 * @see https://github.com/UAMS-Web/aether-page-builder/issues/276
 */
beforeEach(function (): void {
    // Serve the block wrapper the host owns, so the call-to-action block renders into plain markup
    $this->host = sys_get_temp_dir().'/aether-button-class-host-'.uniqid('', true);
    mkdir("{$this->host}/page_builder", 0777, true);
    file_put_contents("{$this->host}/page_builder/_uamsweb_block.antlers.html", '<section>{{ slot }}</section>');
    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder is not a file view finder.');
    }

    $finder->prependLocation($this->host);
    SafeButtonUrl::register();
});

afterEach(function (): void {
    // Remove the host view folder this test wrote
    @unlink("{$this->host}/page_builder/_uamsweb_block.antlers.html");
    @rmdir("{$this->host}/page_builder");
    @rmdir($this->host);
});

/**
 * Render a call-to-action block and then two plain buttons on a white background, as one page does.
 *
 * @param  string  $size  The size of the call-to-action block.
 * @return list<string> The class attribute of each button, in order.
 */
function renderCtaThenButtons(string $size): array
{
    $scope = [
        'block_heading' => 'Welcome',
        'action_type' => 'url',
        'layout' => 'cta-bar-centered',
        'size' => $size,
        'background_color' => 'bg-red',
        'background_image_query' => false,
        'button_text' => 'Go',
        'button_url' => 'https://example.com',
    ];
    $button = '{{ partial:page_builder/components/item_button background_color="bg-white" }}';

    $html = (string) Antlers::parse('{{ partial:page_builder/uamsweb_block_cta }}'.$button.$button, $scope, true);
    preg_match_all('/<a\s[^>]*?class="([^"]*)"/', $html, $matches);

    return $matches[1];
}

it('does not carry the classes of one button to the next', function (): void {
    expect(renderCtaThenButtons('normal'))->toBe(['btn btn-white', 'btn btn-primary', 'btn btn-primary']);
});

it('prints the large size on the call-to-action button only', function (): void {
    expect(renderCtaThenButtons('large'))->toBe(['btn btn-white btn-lg', 'btn btn-primary', 'btn btn-primary']);
});
