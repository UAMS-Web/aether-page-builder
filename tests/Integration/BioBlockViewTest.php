<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Entries\Entry as FileEntry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use Statamic\Fields\Field;
use Statamic\Fields\Value;
use Statamic\Stache\Stores\Store;

/**
 * The Bio partial prints nothing about a connected person who is Editors Only (UAMS-Web/aether-page-builder#138)
 * or who has a protection scheme (UAMS-Web/aether-page-builder#154).
 *
 * @command  vendor/bin/pest tests/Integration/BioBlockViewTest.php
 */
beforeEach(function (): void {
    // Keep the people this test saves in a folder of its own
    $this->root = storage_path('framework/testing/bio-'.uniqid('', true));
    foreach (['collections' => 'collections', 'entries' => 'collections'] as $handle => $directory) {
        $store = Stache::store($handle);
        if (! $store instanceof Store) {
            throw new RuntimeException("The {$handle} store is unavailable.");
        }

        $store->directory($this->root.'/'.$directory);
    }

    // Give people the toggle the host's blueprint has, so it augments as it does on a site
    Blueprint::setDirectory($this->root.'/blueprints');
    Collection::make('people')->save();
    $blueprint = Blueprint::makeFromFields(['editors_only' => ['type' => 'toggle', 'default' => false]]);
    $blueprint->setHandle('person');
    $blueprint->setNamespace('collections.people');
    $blueprint->save();

    // Serve the block wrapper and the text set the host owns, so the partial renders into plain markup
    mkdir("{$this->root}/views/page_builder", 0777, true);
    mkdir("{$this->root}/views/sets", 0777, true);
    file_put_contents("{$this->root}/views/page_builder/_uamsweb_block.antlers.html", '<section id="bio">{{ slot }}</section>');
    file_put_contents("{$this->root}/views/sets/_text.antlers.html", '{{ text }}');
    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder is not a file view finder.');
    }

    $finder->prependLocation("{$this->root}/views");
});

// A site can augment a single relationship to a query instead of an entry
dataset('augmentation', [
    'an entry' => [false],
    'a query' => [true],
]);

afterEach(function (): void {
    // Remove everything this test wrote
    File::deleteDirectory($this->root);
});

/**
 * Save a person and render a Bio block connected to them.
 *
 * @param  array<string, mixed>  $person  Fields that replace the person's defaults.
 * @param  array<string, mixed>  $block  Fields that replace the block's defaults.
 * @return string The rendered markup, trimmed.
 */
function renderBioBlock(array $person, array $block = []): string
{
    $entry = Entry::make();
    if (! $entry instanceof FileEntry) {
        throw new RuntimeException('The test needs a file-backed entry.');
    }

    $entry->id('a-person');
    $entry->collection('people');
    $entry->slug('a-person');
    $entry->data(array_merge([
        'title' => 'Pat Example',
        'bio' => 'Connected biography.',
        'portrait' => [['url' => '/connected-portrait.jpg', 'alt' => 'Pat Example']],
    ], $person));
    $entry->save();

    $field = new Field('bio_person', ['type' => 'entries', 'collections' => ['people'], 'max_items' => 1]);

    return trim((string) Antlers::parse('{{ partial:page_builder/uamsweb_block_bio }}', array_merge([
        'block_heading' => 'Meet the director',
        'background_color' => 'bg-auto',
        'bio_field' => 'bio',
        'bio_person' => new Value('a-person', 'bio_person', $field->fieldtype()),
    ], $block), true));
}

it('renders the portrait and biography of a connected person who is not Editors Only', function (?bool $editorsOnly, bool $asQuery): void {
    config()->set('statamic.system.always_augment_to_query', $asQuery);

    $out = renderBioBlock($editorsOnly === null ? [] : ['editors_only' => $editorsOnly]);

    expect($out)->toContain('<section id="bio">')
        ->toContain('Connected biography.')
        ->toContain('/connected-portrait.jpg');
})->with([
    'toggle off' => [false],
    'toggle never set' => [null],
])->with('augmentation');

it('renders nothing when the only source is an Editors Only person', function (bool $asQuery): void {
    config()->set('statamic.system.always_augment_to_query', $asQuery);

    expect(renderBioBlock(['editors_only' => true]))->toBe('');
})->with('augmentation');

it('renders a connected person whose protection scheme is empty', function (bool $asQuery): void {
    config()->set('statamic.system.always_augment_to_query', $asQuery);

    expect(renderBioBlock(['protect' => null]))->toContain('Connected biography.');
})->with('augmentation');

it('renders nothing when the only source is a protected person', function (bool $asQuery): void {
    config()->set('statamic.system.always_augment_to_query', $asQuery);

    expect(renderBioBlock(['protect' => 'password']))->toBe('');
})->with('augmentation');

it('renders the manual portrait and text, and nothing of a protected person', function (bool $asQuery): void {
    config()->set('statamic.system.always_augment_to_query', $asQuery);

    $out = renderBioBlock(['protect' => 'password'], [
        'image' => [['url' => '/manual-portrait.jpg', 'alt' => 'Manual portrait']],
        'body' => [['type' => 'text', 'text' => '<p>Manual biography.</p>']],
    ]);

    expect($out)->toContain('Manual biography.')
        ->toContain('/manual-portrait.jpg')
        ->not->toContain('Connected biography.')
        ->not->toContain('/connected-portrait.jpg')
        ->not->toContain('Pat Example');
})->with('augmentation');

it('renders the manual portrait and text, and nothing of an Editors Only person', function (bool $asQuery): void {
    config()->set('statamic.system.always_augment_to_query', $asQuery);

    $out = renderBioBlock(['editors_only' => true], [
        'image' => [['url' => '/manual-portrait.jpg', 'alt' => 'Manual portrait']],
        'body' => [['type' => 'text', 'text' => '<p>Manual biography.</p>']],
    ]);

    expect($out)->toContain('<section id="bio">')
        ->toContain('Manual biography.')
        ->toContain('/manual-portrait.jpg')
        ->not->toContain('Connected biography.')
        ->not->toContain('/connected-portrait.jpg')
        ->not->toContain('Pat Example');
})->with('augmentation');
