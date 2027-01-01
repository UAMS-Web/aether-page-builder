<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Statamic\Addons\FileSettingsRepository;
use Statamic\Contracts\Addons\Settings;
use Statamic\Contracts\Addons\SettingsRepository;
use Statamic\Facades\Addon;
use Statamic\Facades\Antlers;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Blueprint;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\Validator as FieldValidator;
use UAMSWeb\Aether\PageBuilder\Modifiers\LinkContactDetails;
use UAMSWeb\Aether\PageBuilder\Rules\FormOrigin;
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
        ->toContain('vendor/aether-page-builder/frontend/uams-iframe-resizer.js')
        ->toContain('vendor/aether-page-builder/frontend/embedded-forms.js')
        ->not->toContain('integrity=')
        ->not->toContain('jsdelivr')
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

it('loads the resizer from this site, ahead of the script that starts it', function (): void {
    $out = renderEmbeddedForm('uamsweb_block_embedded_form', ['form_url' => 'https://forms.example.org/f']);

    expect($out)->toMatch('~frontend/uams-iframe-resizer\.js.*frontend/embedded-forms\.js~s');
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

it('gives the section and its heading the anchor typed for the block', function (): void {
    $out = renderEmbeddedForm('uamsweb_block_embedded_form_module', [
        'form_url' => 'https://forms.example.org/f',
        'block_heading' => 'Apply',
        'block_anchor' => 'Apply Here',
    ]);

    expect($out)->toContain('id="apply-here"')
        ->toContain('id="apply-here-title"')
        ->toContain('aria-labelledby="apply-here-title"')
        ->not->toContain('module-abc');
});

it('gives a module without a heading the anchor, and no label that names nothing', function (): void {
    $out = renderEmbeddedForm('uamsweb_block_embedded_form_module', [
        'form_url' => 'https://forms.example.org/f',
        'block_anchor' => 'Apply Here',
    ]);

    expect($out)->toContain('id="apply-here"')
        ->not->toContain('aria-labelledby');
});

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

it('links the contact details in the description of a module with no heading', function (): void {
    LinkContactDetails::register();
    $out = renderEmbeddedForm('uamsweb_block_embedded_form_module', [
        'form_url' => 'https://forms.example.org/f',
        'block_description' => '<b>Ask</b> info@uams.edu',
    ]);

    expect($out)->toContain('&lt;b&gt;Ask&lt;/b&gt; <a class="contact-link" href="mailto:info@uams.edu">info@uams.edu</a></p>');
});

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

it('offers the allowed list as a Control Panel setting', function (): void {
    $blueprint = Addon::get('uams-web/aether-page-builder')->settingsBlueprint();
    if (! $blueprint instanceof Blueprint) {
        throw new RuntimeException('The add-on offers no settings blueprint.');
    }

    $field = $blueprint->field('allowed_origins');
    if (! $field instanceof Field) {
        throw new RuntimeException('The settings blueprint holds no allowed list.');
    }

    expect($field->type())->toBe('list');
});

it('publishes the start script from the package, wherever the host runs from', function (): void {
    $paths = ServiceProvider::pathsToPublish(ServiceProvider::class, 'aether-page-builder');
    $origin = array_search(public_path('vendor/aether-page-builder/frontend'), $paths, true);

    // A relative origin would resolve against the host's directory, where no such folder is
    $source = dirname((string) new ReflectionClass(ServiceProvider::class)->getFileName());
    expect($origin)->toStartWith("{$source}/..")
        ->and(is_file("{$origin}/embedded-forms.js"))->toBeTrue();
});

/**
 * The validator Statamic builds when these values are saved.
 *
 * @param  mixed  $fields  The fields of a blueprint or a fieldset.
 * @param  array<string, mixed>  $values  The values being saved.
 */
function fieldValidator(mixed $fields, array $values): FieldValidator
{
    if (! $fields instanceof Fields) {
        throw new RuntimeException('There are no fields to validate.');
    }

    $filled = $fields->addValues($values);
    if (! $filled instanceof Fields) {
        throw new RuntimeException('The values could not be added to the fields.');
    }

    $validator = $filled->validator();
    if (! $validator instanceof FieldValidator) {
        throw new RuntimeException('The fields offer no validator.');
    }

    return $validator;
}

it('refuses on save an allowed list line that nothing could embed from', function (string $line, bool $passes): void {
    $blueprint = Addon::get('uams-web/aether-page-builder')->settingsBlueprint();
    if (! $blueprint instanceof Blueprint) {
        throw new RuntimeException('The add-on offers no settings blueprint.');
    }

    $validator = fieldValidator($blueprint->fields(), ['allowed_origins' => ['forms.example.org', $line]]);
    $validate = fn () => $validator->validate();

    if ($passes) {
        expect($validate)->not->toThrow(ValidationException::class);
    } else {
        expect($validate)->toThrow(ValidationException::class, 'is not an https origin');
    }
})->with([
    'a second host' => ['https://a.example:8443/path', true],
    'wildcard' => ['*.example.org', false],
    'comment after a host' => ['forms.example.org # intake', false],
    'http' => ['http://a.example', false],
]);

it('limits the module description to 290 characters on save', function (int $length, bool $passes): void {
    $description = Fieldset::find('aether-page-builder::uamsweb_block_embedded_form_module')?->fields()->only('block_description');
    if ($description === null) {
        throw new RuntimeException('The module fieldset does not resolve.');
    }

    $validator = fieldValidator($description, ['block_description' => str_repeat('a', $length)]);
    $validate = fn () => $validator->validate();

    if ($passes) {
        expect($validate)->not->toThrow(ValidationException::class);
    } else {
        expect($validate)->toThrow(ValidationException::class, '290');
    }
})->with([[290, true], [291, false]]);

it('prints the addresses without the spaces an editor pasted around them', function (): void {
    expect(renderEmbeddedForm('uamsweb_block_embedded_form', ['form_url' => '  https://forms.example.org/f  ', 'show_fallback_link' => true]))
        ->toContain('src="https://forms.example.org/f?embedded"')
        ->toContain('href="https://forms.example.org/f"');
});

it('hands a view no address for a refused form', function (): void {
    $out = Antlers::parse(
        '{{ aether_embedded_form url="https://evil.example/f" }}[{{ embed_src }}|{{ embed_url }}|{{ embed_origin }}]{{ /aether_embedded_form }}',
        [],
        true,
    );

    expect((string) $out)->toBe('[||]');
});

it('names the refused line, or its type, in the allowed list message', function (mixed $value, string $named): void {
    $validator = Validator::make(['allowed_origins' => $value], ['allowed_origins' => [new FormOrigin]]);

    expect($validator->errors()->first('allowed_origins'))->toContain("'{$named}' is not an https origin");
})->with([
    'a line in a list' => [['*.example.org'], '*.example.org'],
    'a single value' => ['*.example.org', '*.example.org'],
    'not text' => [[7], 'int'],
]);
