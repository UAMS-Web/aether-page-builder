<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\View\FileViewFinder;
use Statamic\Entries\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Blink;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Path;
use Statamic\Forms\JsDrivers\Alpine;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\PageBuilder\Modifiers\AetherFormExists;

uses(PreventsSavingStacheItemsToDisk::class);

if (! class_exists(AlpineCsp::class)) {
    /** Stands in for the `alpine_csp` driver the host's add-on provides. */
    class AlpineCsp extends Alpine {}
}

/**
 * Both templates that print a form render it for each visitor under half-measure static
 * caching, so a visitor sees their own errors and messages on a cached page.
 *
 * @command  vendor/bin/pest tests/Integration/FormStaticCachingTest.php
 */
beforeEach(function (): void {
    AlpineCsp::register();

    // Keep Stache writes out of the folder other tests use and delete, as they run in parallel
    $this->fakeStacheDirectory = Path::resolve(__DIR__.'/../__fixtures__/dev-null-forms');
    $this->preventSavingStacheItemsToDisk();

    // Serve the partials the host owns, and a page that prints both forms
    $this->host = sys_get_temp_dir().'/aether-form-host-'.uniqid('', true);
    mkdir("{$this->host}/page_builder/components", 0777, true);
    mkdir("{$this->host}/components", 0777, true);
    file_put_contents("{$this->host}/page_builder/_uamsweb_block.antlers.html", '<section>{{ slot }}</section>');
    file_put_contents("{$this->host}/page_builder/components/_container_row.antlers.html", '{{ slot }}');
    file_put_contents("{$this->host}/page_builder/components/_block_header.antlers.html", '');
    file_put_contents("{$this->host}/components/_form.antlers.html", <<<'HTML'
        <div class="{{ form_id }}">{{ errors }}<p class="error">{{ value }}</p>{{ /errors }}{{ if success }}<p class="success">{{ success }}</p>{{ /if }}{{ fields }}<input name="{{ handle }}" value="{{ old | sanitize }}">{{ /fields }}</div>
        HTML);
    file_put_contents("{$this->host}/layout.antlers.html", '{{ template_content }}');
    file_put_contents("{$this->host}/contact_page.antlers.html", <<<'HTML'
        <main>BLOCK[{{ partial:page_builder/uamsweb_block_form }}]SET[{{ partial:sets/form }}]LOOP[{{ inline_forms }}{{ partial:sets/form }}{{ /inline_forms }}]</main>
        HTML);

    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder is not a file view finder.');
    }

    $finder->prependLocation($this->host);

    // Keep cached pages serialized, as a site's file store does, so what `nocache` saves has to serialize.
    // They stay in memory, because rewriting the files is slow where disk writes are slow (#266).
    config(['cache.stores.static_cache' => ['driver' => 'array', 'serialize' => true]]);

    // Forms that keep no submission, saved under the host folder
    Blueprint::setDirectory("{$this->host}/blueprints");
    config(['statamic.forms.forms' => "{$this->host}/forms"]);
    saveForm($this->host, 'contact', 'email', ['required', 'email']);

    // The page that prints both forms, and a loop of forms as rich text does
    $pages = new Collection;
    $pages->handle('pages');
    $pages->routes('{slug}');
    $pages->template('contact_page');
    $pages->save();
    savePage([]);
});

/**
 * Save a form with one text field.
 *
 * @param  string  $host  The folder the test writes under.
 * @param  string  $handle  The form's handle.
 * @param  string  $field  The field's handle.
 * @param  array<int, string>  $rules  The field's validation rules.
 */
function saveForm(string $host, string $handle, string $field, array $rules): void
{
    File::ensureDirectoryExists("{$host}/forms");
    File::ensureDirectoryExists("{$host}/blueprints/forms");
    File::put("{$host}/forms/{$handle}.yaml", "title: {$handle}\nstore: false\n");
    File::put("{$host}/blueprints/forms/{$handle}.yaml", "fields:\n  -\n    handle: {$field}\n    field:\n      type: text\n      validate: [".implode(', ', $rules)."]\n");
}

/**
 * Save the page at `/form-page`, replacing any saved before.
 *
 * @param  array<int, array{form: array{handle: string}}>  $inlineForms  The forms the loop prints.
 */
function savePage(array $inlineForms): void
{
    $page = new Entry;
    $page->id('form-page');
    $page->collection('pages');
    $page->slug('form-page');
    $page->data([
        'form' => ['handle' => 'contact'],
        'block_heading' => 'Write to us',
        'block_description' => 'A description',
        'background_color' => 'bg-auto',
        'inline_forms' => $inlineForms,
    ]);
    $page->save();
}

afterEach(function (): void {
    // Remove everything this test wrote
    File::deleteDirectory($this->host);
});

it('shows a visitor their own errors, and a later visitor an empty form', function (bool $cachedBefore): void {
    config(['statamic.static_caching.strategy' => 'half']);
    if ($cachedBefore) {
        $this->get('/form-page')->assertOk();
    }

    // Submit an address that does not validate, then follow the redirect back
    $this->from('/form-page')->post('/!/forms/contact', ['email' => 'visitor-one'])->assertRedirect('/form-page');
    $own = (string) $this->get('/form-page')->assertOk()->getContent();

    $this->flushSession();
    $later = (string) $this->get('/form-page')->assertOk()->getContent();

    // Both forms show the error and the answer to the visitor who sent it, and to nobody else
    expect(substr_count($own, 'class="error"'))->toBe(2)
        ->and(substr_count($own, 'value="visitor-one"'))->toBe(2)
        ->and($later)->not->toContain('class="error"')
        ->and($later)->not->toContain('visitor-one')
        ->and(substr_count($later, 'name="email"'))->toBe(2)
        ->and($later)->not->toContain('NOCACHE_PLACEHOLDER');
})->with(['a page cached before' => true, 'a page not cached yet' => false]);

it('shows the message after a valid submission to the visitor who submitted only', function (): void {
    config(['statamic.static_caching.strategy' => 'half']);
    $this->get('/form-page')->assertOk();

    $this->from('/form-page')->post('/!/forms/contact', ['email' => 'one@example.com'])->assertRedirect('/form-page');
    $own = (string) $this->get('/form-page')->assertOk()->getContent();

    $this->flushSession();
    $later = (string) $this->get('/form-page')->assertOk()->getContent();

    expect($own)->toContain('class="success"')
        ->and($later)->not->toContain('class="success"');
});

it('prints the same form with caching off as on a first cached render', function (): void {
    $off = (string) $this->get('/form-page')->assertOk()->getContent();
    config(['statamic.static_caching.strategy' => 'half']);
    $half = (string) $this->get('/form-page')->assertOk()->getContent();

    expect($off)->toContain('BLOCK[')->toContain('name="email"')
        ->and($half)->toBe($off);
});

it('gives each of two forms on a cached page its own fields and errors', function (): void {
    saveForm($this->host, 'signup', 'code', ['required']);
    savePage([
        ['form' => ['handle' => 'contact']],
        ['form' => ['handle' => 'signup']],
    ]);
    config(['statamic.static_caching.strategy' => 'half']);
    $this->get('/form-page')->assertOk();

    $this->from('/form-page')->post('/!/forms/signup', ['code' => ''])->assertRedirect('/form-page');
    $loop = Str::between((string) $this->get('/form-page')->assertOk()->getContent(), 'LOOP[', ']</main>');

    // Each form keeps its own action and field, and only the form sent shows an error
    [$contact, $signup] = explode('</form>', $loop);
    expect($contact)->toContain('/!/forms/contact')->toContain('name="email"')->not->toContain('class="error"')
        ->and($signup)->toContain('/!/forms/signup')->toContain('name="code"')->toContain('class="error"');
});

it('serves a cached page after its form is deleted', function (): void {
    config(['statamic.static_caching.strategy' => 'half']);
    $this->get('/form-page')->assertOk();

    File::delete("{$this->host}/forms/contact.yaml");
    Blink::flush();

    expect((string) $this->get('/form-page')->assertOk()->getContent())
        ->toContain('the form for this page')
        ->not->toContain('<form ');
});

it('shows the fallback text instead of failing when a form does not exist', function (): void {
    File::delete("{$this->host}/forms/contact.yaml");

    $this->get('/form-page')->assertOk()->assertSee('the form for this page');
});

it('says whether a form exists for a handle, and no for anything that is not one', function (mixed $handle, bool $exists): void {
    expect((new AetherFormExists)->index($handle))->toBe($exists);
})->with([
    'a form' => ['contact', true],
    'no such form' => ['missing', false],
    'empty text' => ['', false],
    'nothing' => [null, false],
    'a list' => [['contact'], false],
]);
