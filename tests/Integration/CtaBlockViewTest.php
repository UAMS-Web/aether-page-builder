<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;
use Statamic\Fields\LabeledValue;

/**
 * The Call-to-Action Bar partial renders when its background image toggle is off, only asks for an image when it is on, and prints without a body.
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

it('prints a bar without a body as WordPress does, with its heading, its button and an empty text container', function (mixed $body): void {
    $out = renderCtaBar(['body' => $body, 'action_type' => 'url', 'button_text' => 'Call us', 'button_url' => '/contact']);

    expect($out)->toContain('Welcome')
        ->and($out)->toContain('btn-container')
        ->and($out)->toMatch('/<div class="text-container">\s*<\/div>/');
})->with([
    'an empty list' => [[]],
    'null' => [null],
]);

it('prints the body of a bar inside its text container', function (): void {
    expect(renderCtaBar([]))->toMatch('/<div class="text-container">\s*<p>Hello<\/p>\s*<\/div>/');
});

it('prints nothing for a bar that lacks another required value', function (string $heading, string $action): void {
    expect(renderCtaBar(['body' => [], 'block_heading' => $heading, 'action_type' => $action, 'button_text' => 'Call us', 'phone_prepend' => 'Call']))->toBe('');
})->with([
    'no heading' => ['', 'none'],
    'a URL action without an address' => ['Welcome', 'url'],
    'a phone action without a phone' => ['Welcome', 'phone'],
]);

it('prints a text message link to the value of the chosen type', function (string $type, string $number): void {
    $out = renderCtaBar([
        'action_type' => 'sms',
        'sms_prepend' => 'Text',
        'sms_phone_type_group' => ['type' => $type, 'phone' => '501-555-0100', 'sms_short_code' => '12345'],
    ]);

    expect($out)->toContain('href="sms:'.$number.'"')
        ->and($out)->toMatch('/>Text <span class="no-break">'.$number.'<\/span><\/a>/');
})->with([
    'an SMS short code' => ['sms_short_code', '12345'],
    'a standard phone number' => ['phone', '501-555-0100'],
]);

it('puts the pre-defined text of a text message in the link, encoded, and in its text', function (): void {
    $out = renderCtaBar([
        'action_type' => 'sms',
        'sms_prepend' => 'Text',
        'sms_message' => 'JOIN us',
        'sms_phone_type_group' => ['type' => 'sms_short_code', 'sms_short_code' => '12345'],
    ]);

    expect($out)->toContain('href="sms:12345?body=JOIN%20us"')
        ->and($out)->toMatch('/Text &quot;JOIN us&quot; to <span class="no-break">12345</');
});

it('prints nothing for a text message bar whose chosen type has no value', function (array $group): void {
    expect(renderCtaBar(['action_type' => 'sms', 'sms_prepend' => 'Text', 'sms_phone_type_group' => $group]))->toBe('');
})->with([
    'a short code type with only a phone number' => [['type' => 'sms_short_code', 'phone' => '501-555-0100']],
    'a phone type with only a short code' => [['type' => 'phone', 'sms_short_code' => '12345']],
    'no type' => [['phone' => '501-555-0100', 'sms_short_code' => '12345']],
]);

it('reads the chosen type of a text message as the radio field augments it', function (): void {
    $out = renderCtaBar([
        'action_type' => 'sms',
        'sms_prepend' => 'Text',
        'sms_phone_type_group' => ['type' => new LabeledValue('sms_short_code', 'SMS Short Code'), 'sms_short_code' => '12345'],
    ]);

    expect($out)->toContain('href="sms:12345"');
});
