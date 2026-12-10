<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Statamic\Addons\FileSettingsRepository;
use Statamic\Contracts\Addons\Settings;
use Statamic\Contracts\Addons\SettingsRepository;
use Statamic\Facades\Addon;
use Statamic\Facades\Antlers;
use Statamic\Fields\Blueprint;
use Statamic\Fields\Field;
use Statamic\Fields\Validator as FieldValidator;
use UAMSWeb\Aether\PageBuilder\ServiceProvider;

/**
 * The Embedded Form blocks frame an address on the allowed list and print nothing for any other.
 *
 * @command  vendor/bin/pest tests/Integration/EmbeddedFormViewTest.php
 */
beforeEach(function (): void {
    // Serve the saved list from memory, so parallel workers share no settings file
    app()->instance(SettingsRepository::class, new class extends FileSettingsRepository
    {
        public function find(string $addon): Settings
        {
            return $this->make(Addon::get($addon), ['allowed_origins' => ['forms.example.org']]);
        }
    });
});

/**
 * Render a block's partial as the host's page builder loop does.
 *
 * @param  string  $view  The block's handle.
 * @param  array<string, mixed>  $fields  The block's field values.
 * @return string The rendered markup, trimmed.
 */
function renderEmbeddedForm(string $view, array $fields): string
{
    $block = array_merge(['id' => 'abc', 'type' => $view], $fields);

    return trim((string) Antlers::parse("{{ partial:page_builder/{$view} }}", array_merge($block, ['block' => $block]), true));
}

it('frames an allowed address in either block', function (string $view): void {
    $out = renderEmbeddedForm($view, ['form_url' => 'https://forms.example.org/intake?a=1&b="x"']);

    expect($out)->toContain('<iframe')
        ->toContain('id="module-abc-frame"')
        ->toContain('src="https://forms.example.org/intake?a=1&amp;b=&quot;x&quot;&amp;embedded"')
        ->toContain('data-origin="https://forms.example.org"')
        ->toContain('title="Embedded form"')
        ->toContain('integrity="sha384-')
        ->toContain('vendor/aether-page-builder/frontend/embedded-forms.js')
        ->not->toContain('Trouble with the form?');
})->with(['uamsweb_block_embedded_form', 'uamsweb_block_embedded_form_module']);

it('renders nothing for an address that is off the list or missing', function (string $view, ?string $url): void {
    expect(renderEmbeddedForm($view, ['form_url' => $url, 'block_heading' => 'Apply', 'show_fallback_link' => true]))->toBe('');
})->with(['uamsweb_block_embedded_form', 'uamsweb_block_embedded_form_module'])
    ->with(['off the list' => 'https://evil.example/f', 'http' => 'http://forms.example.org/f', 'missing' => null]);

it('prints the fallback link under the frame when it is turned on', function (string $view): void {
    $out = renderEmbeddedForm($view, ['form_url' => 'https://forms.example.org/f', 'show_fallback_link' => true]);

    expect($out)->toContain('<a href="https://forms.example.org/f" target="_blank" rel="noopener">Trouble with the form? Open it in a new tab.</a>')
        ->and(strstr($out, '</iframe>'))->toContain('Trouble with the form?');
})->with(['uamsweb_block_embedded_form', 'uamsweb_block_embedded_form_module']);

it('leaves out the script integrity attribute when none is configured', function (): void {
    config()->set('aether-page-builder.embedded_forms.resizer_src', '/js/resizer.js');
    config()->set('aether-page-builder.embedded_forms.resizer_integrity');

    expect(renderEmbeddedForm('uamsweb_block_embedded_form', ['form_url' => 'https://forms.example.org/f']))
        ->toContain('src="/js/resizer.js"')
        ->not->toContain('integrity=');
});

it('renders the module heading, description and background', function (string $background): void {
    $out = renderEmbeddedForm('uamsweb_block_embedded_form_module', [
        'form_url' => 'https://forms.example.org/f',
        'block_heading' => 'Apply now',
        'block_description' => '<b>Bold</b> text',
        'background_color' => $background,
    ]);

    expect($out)->toContain($background)
        ->toContain('class="module-title"')
        ->toContain('id="module-abc-title"')
        ->toContain('aria-labelledby="module-abc-title"')
        ->toContain('&lt;b&gt;Bold&lt;/b&gt;')
        ->toContain('title="Apply now"')
        ->not->toContain('<b>Bold')
        ->not->toContain('sr-only');
})->with(['bg-auto', 'bg-white', 'bg-gray']);

it('hides the module heading from view only', function (string $description): void {
    $out = renderEmbeddedForm('uamsweb_block_embedded_form_module', [
        'form_url' => 'https://forms.example.org/f',
        'block_heading' => 'Apply',
        'hide_block_heading' => true,
        'block_description' => $description,
    ]);

    expect($out)->toContain('class="sr-only"')
        ->toContain('Apply</span></h2>')
        ->not->toContain('module-title');
})->with(['without a description' => '', 'with a description' => 'Read this.']);

it('renders a module without a heading as a form, with any description and no empty heading', function (string $description): void {
    $out = renderEmbeddedForm('uamsweb_block_embedded_form_module', [
        'form_url' => 'https://forms.example.org/f',
        'block_description' => $description,
    ]);

    expect($out)->toContain('<iframe')
        ->toContain('bg-auto')
        ->not->toContain('<h2')
        ->not->toContain('aria-labelledby')
        ->and(str_contains($out, 'module-description'))->toBe($description !== '');
})->with(['without a description' => '', 'with a description' => 'Read this.']);

it('tells the editor on save when an address will not be shown', function (string $url, bool $passes): void {
    // Build the rule from the string the fieldset declares, as Statamic does
    $rule = (new FieldValidator)->parse('new UAMSWeb\Aether\PageBuilder\Rules\AllowedFormOrigin');
    $validator = Validator::make(['form_url' => $url], ['form_url' => [$rule]]);

    expect($validator->passes())->toBe($passes);
    if (! $passes) {
        expect($validator->errors()->first('form_url'))->toContain('allowed list');
    }
})->with([
    'allowed' => ['https://forms.example.org/f', true],
    'off the list' => ['https://evil.example/f', false],
]);

it('offers the allowed list as a Control Panel setting and publishes the start script', function (): void {
    $blueprint = Addon::get('uams-web/aether-page-builder')->settingsBlueprint();
    if (! $blueprint instanceof Blueprint) {
        throw new RuntimeException('The add-on offers no settings blueprint.');
    }

    $field = $blueprint->field('allowed_origins');
    if (! $field instanceof Field) {
        throw new RuntimeException('The settings blueprint holds no allowed list.');
    }

    expect($field->type())->toBe('list')
        ->and(array_map(basename(...), array_keys(ServiceProvider::pathsToPublish(ServiceProvider::class, 'aether-page-builder'))))->toContain('frontend');
});
