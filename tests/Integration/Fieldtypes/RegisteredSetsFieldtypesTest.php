<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Blueprint;
use Statamic\Fields\Field;
use Statamic\Fields\Fieldtype;
use Statamic\Fields\Value;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\PageBuilder\Fieldtypes\ArticleWithSets;
use UAMSWeb\Aether\PageBuilder\Fieldtypes\PageBuilder;

covers(PageBuilder::class, ArticleWithSets::class);

/**
 * The two fieldtypes serve the registry's sets to the Control Panel, validation and augmentation.
 *
 * @command  vendor/bin/pest tests/Integration/Fieldtypes/RegisteredSetsFieldtypesTest.php
 */

/**
 * The handles of the sets a field's publish array offers, by group.
 *
 * @param  Field  $field  The field to read.
 * @return list<list<string>> Each group's set handles.
 */
function publishedSetHandles(Field $field): array
{
    /** @var array{sets: list<array{sets: list<array{handle: string}>}>} $publish */
    $publish = $field->toPublishArray();

    return array_map(
        fn (array $group): array => array_column($group['sets'], 'handle'),
        $publish['sets'],
    );
}

/**
 * One key of a field's meta, as an array.
 *
 * @param  Field  $field  The field to read.
 * @param  string  $key  The meta key.
 * @return array<string, mixed> The meta under the key.
 */
function metaOf(Field $field, string $key): array
{
    /** @var array<string, array<string, mixed>> $meta */
    $meta = $field->meta();

    return $meta[$key];
}

/**
 * The whole config of a fieldtype.
 *
 * @param  PageBuilder|ArticleWithSets  $fieldtype  The fieldtype to read.
 * @return array<string, mixed> Its config.
 */
function configOf(PageBuilder|ArticleWithSets $fieldtype): array
{
    /** @var array<string, mixed> $config */
    $config = $fieldtype->config();

    return $config;
}

/**
 * The `sets` config of a fieldtype, by group.
 *
 * @param  PageBuilder|ArticleWithSets  $fieldtype  The fieldtype to read.
 * @return array<string, array{sets: array<string, mixed>}> Its groups.
 */
function configSets(PageBuilder|ArticleWithSets $fieldtype): array
{
    /** @var array<string, array{sets: array<string, mixed>}> $sets */
    $sets = configOf($fieldtype)['sets'];

    return $sets;
}

/**
 * The fieldtype of a field, typed as the page builder fieldtypes.
 *
 * @param  Field  $field  The field to read.
 * @return PageBuilder|ArticleWithSets The field's fieldtype.
 */
function fieldtypeOf(Field $field): PageBuilder|ArticleWithSets
{
    $fieldtype = $field->fieldtype();
    if (! $fieldtype instanceof PageBuilder && ! $fieldtype instanceof ArticleWithSets) {
        throw new RuntimeException('The field did not resolve to a page builder fieldtype.');
    }

    return $fieldtype;
}

beforeEach(function (): void {
    // Register the two kinds' sets as an add-on's provider would, on the registry the container shares
    $registry = new BlockRegistry;
    app()->instance(BlockRegistry::class, $registry);
    $registry->registerBlock('hero', 'x::hero', ['display' => 'Hero']);
    $registry->registerBlock('cta', 'x::cta', ['display' => 'Call to action']);
    $registry->registerSet('quote', 'x::quote', ['display' => 'Quote']);

    // Serve the fieldsets those registrations import, as an add-on's own `resources/fieldsets` would be
    Fieldset::addNamespace('x', __DIR__.'/../../fixtures/fieldsets');
    config(['aether-page-builder.blocks.disabled' => [], 'aether-page-builder.sets.disabled' => []]);
});

it('registers both fieldtypes under their handles', function (): void {
    // Expect Statamic to resolve each handle to its class
    expect(new Field('b', ['type' => 'aether_page_builder'])->fieldtype())->toBeInstanceOf(PageBuilder::class)
        ->and(new Field('a', ['type' => 'aether_article_with_sets'])->fieldtype())->toBeInstanceOf(ArticleWithSets::class);
});

it('offers the registered blocks in the replicator publish array and meta', function (): void {
    // Build a field whose config carries no sets
    $field = new Field('page_builder', ['type' => 'aether_page_builder']);

    // Expect the publish array, the new-set meta and the defaults meta to hold the registered blocks
    expect(publishedSetHandles($field))->toBe([['cta', 'hero']])
        ->and(array_keys(metaOf($field, 'new')))->toBe(['cta', 'hero'])
        ->and(array_keys(metaOf($field, 'defaults')))->toBe(['cta', 'hero']);
});

it('offers the registered sets in the Bard publish array and meta', function (): void {
    // Build a Bard field whose config carries no sets
    $field = new Field('body', ['type' => 'aether_article_with_sets', 'buttons' => ['bold']]);

    // Expect the registered set, and not a registered block
    expect(publishedSetHandles($field))->toBe([['quote']])
        ->and(array_keys(metaOf($field, 'new')))->toBe(['quote']);
});

it('replaces sets stored in the blueprint with the registry', function (): void {
    // Build a field whose blueprint entry still carries a stale set
    $field = new Field('page_builder', ['type' => 'aether_page_builder', 'sets' => ['main' => ['sets' => ['stale' => ['display' => 'Stale', 'fields' => []]]]]]);

    // Expect only the registered blocks
    expect(publishedSetHandles($field))->toBe([['cta', 'hero']]);
});

it('picks up a block registered after the field was built', function (): void {
    // Build the field, then register another block, as a later provider would
    $field = new Field('page_builder', ['type' => 'aether_page_builder']);
    app(BlockRegistry::class)->registerBlock('late', 'x::late', ['display' => 'Zzz late']);

    // Expect the new block offered
    expect(publishedSetHandles($field))->toBe([['cta', 'hero', 'late']]);
});

it('leaves out a block the config turns off', function (): void {
    // Disable one block
    config(['aether-page-builder.blocks.disabled' => ['hero']]);

    // Expect it absent from the field
    expect(publishedSetHandles(new Field('page_builder', ['type' => 'aether_page_builder'])))->toBe([['cta']]);
});

it('reads one config key, a fallback for a missing key, and the whole config', function (): void {
    // Build the replicator fieldtype with a field carrying a display
    $fieldtype = fieldtypeOf(new Field('page_builder', ['type' => 'aether_page_builder', 'display' => 'Blocks']));

    // Expect the registry's sets under the key and in the whole config, and a stored key unchanged
    expect(array_keys(configSets($fieldtype)['interactive']['sets']))->toBe(['cta', 'hero'])
        ->and($fieldtype->config('display'))->toBe('Blocks')
        ->and($fieldtype->config('no_such_key', 'fallback'))->toBe('fallback')
        ->and(configOf($fieldtype)['display'])->toBe('Blocks')
        ->and(array_keys(configSets($fieldtype)))->toBe(['interactive']);
});

it('answers as the parent does for a fieldtype with no field', function (): void {
    // Expect the fallback, and no registry sets, without a field
    expect((new PageBuilder)->config('sets', 'fallback'))->toBe('fallback')
        ->and((new ArticleWithSets)->config())->toBeNull();
});

it('keeps replicator rows through preProcess and process, and augments them by block type', function (): void {
    // Take a row for each registered block through the fieldtype
    $fieldtype = fieldtypeOf(new Field('page_builder', ['type' => 'aether_page_builder']));
    $rows = [['id' => 'a1', 'type' => 'hero', 'enabled' => true], ['id' => 'a2', 'type' => 'cta', 'enabled' => true]];

    /** @var list<array<string, mixed>> $processed */
    $processed = $fieldtype->process($fieldtype->preProcess($rows));

    /** @var list<ArrayAccess<string, mixed>> $augmented */
    $augmented = $fieldtype->augment($processed);

    // Expect both rows kept in order, and augmentation to keep each type
    expect(array_column($processed, 'type'))->toBe(['hero', 'cta'])
        ->and(array_map(fn (ArrayAccess $row): mixed => $row['type'] instanceof Value ? $row['type']->value() : $row['type'], $augmented))->toBe(['hero', 'cta']);
});

it('keeps a Bard set node through process', function (): void {
    // Take a document with a registered set through the fieldtype
    $fieldtype = fieldtypeOf(new Field('body', ['type' => 'aether_article_with_sets', 'buttons' => ['bold']]));
    $doc = [['type' => 'set', 'attrs' => ['id' => 'b1', 'values' => ['type' => 'quote']]]];

    /** @var list<array{attrs: array{values: array{type: string}}}> $processed */
    $processed = $fieldtype->process($doc);

    // Expect the set node and its type kept
    expect($processed[0]['attrs']['values']['type'])->toBe('quote');
});

it('serves the replicator and Bard editors to the Control Panel under its own handles', function (string $handle, string $component): void {
    // Take each fieldtype as a blueprint field resolves it
    $fieldtype = fieldtypeOf(new Field('content', ['type' => $handle]));

    // Expect the stock editor component, since the add-on registers none under its handle
    expect($fieldtype->component())->toBe($component)
        ->and($fieldtype::handle())->toBe($handle);
})->with([
    'page builder' => ['aether_page_builder', 'replicator'],
    'article with sets' => ['aether_article_with_sets', 'bard'],
]);

/**
 * A stand-in for an entry: a parent whose blueprint has a fully qualified handle.
 *
 * @return object A parent with a `blueprint()` method.
 */
function entryParent(): object
{
    return new class
    {
        /**
         * The blueprint Statamic reads the fully qualified handle from.
         *
         * @return Blueprint The blueprint, handle `collections.pages.page`.
         */
        public function blueprint(): Blueprint
        {
            /** @var Blueprint $blueprint */
            $blueprint = new Blueprint;
            $blueprint->setHandle('page');
            $blueprint->setNamespace('collections.pages');

            return $blueprint;
        }
    };
}

/**
 * A field on an entry: its parent holds a blueprint with a fully qualified handle.
 *
 * @param  array<string, mixed>  $config  The field config.
 * @param  mixed  $value  The saved value.
 * @return Field The field.
 */
function entryField(array $config, mixed $value = null): Field
{
    $field = new Field('content', $config);
    $field->setParent(entryParent());
    $field->setValue($value);

    return $field;
}

/**
 * One key of a field's preload, which is the meta the editor reads.
 *
 * @param  Field  $field  The field to preload.
 * @param  string  $key  The meta key.
 * @return mixed The meta under the key.
 */
function preloadOf(Field $field, string $key): mixed
{
    /** @var Fieldtype $fieldtype */
    $fieldtype = $field->fieldtype();

    /** @var array<string, mixed> $meta */
    $meta = $fieldtype->preload();

    return $meta[$key];
}

/**
 * A field's whole preload, which is the meta the editor reads.
 *
 * @param  Field  $field  The field to preload.
 * @return array<string, mixed> The meta.
 */
function wholePreloadOf(Field $field): array
{
    /** @var Fieldtype $fieldtype */
    $fieldtype = $field->fieldtype();

    /** @var array<string, mixed> $meta */
    $meta = $fieldtype->preload();

    return $meta;
}

it('preloads new and defaults for every registered entry on a parent with a saved blueprint', function (string $type, array $config, array $handles): void {
    // Build the field on an entry's parent
    $field = entryField(['type' => $type] + $config);

    // Expect both keys filled for each registered entry, which is what stops the editor calling the set endpoint
    /** @var array<string, mixed> $new */
    $new = preloadOf($field, 'new');

    /** @var array<string, mixed> $defaults */
    $defaults = preloadOf($field, 'defaults');

    expect(array_keys($new))->toBe($handles)
        ->and(array_keys($defaults))->toBe($handles);
})->with([
    'page builder' => ['aether_page_builder', [], ['cta', 'hero']],
    'article with sets' => ['aether_article_with_sets', ['buttons' => ['bold']], ['quote']],
]);

it('leaves new and defaults out for the stock fieldtype on the same parent', function (string $type, array $config): void {
    // Build the stock field on the same entry parent, with its sets in the blueprint as stock fields hold them
    $sets = ['main' => ['sets' => ['one' => ['display' => 'One', 'fields' => []]]]];
    $field = entryField(['type' => $type, 'sets' => $sets] + $config);

    // Expect the control to show the gap the registry fieldtypes fill
    expect(preloadOf($field, 'new'))->toBeNull()
        ->and(preloadOf($field, 'defaults'))->toBeNull();
})->with([
    'replicator' => ['replicator', []],
    'bard' => ['bard', ['buttons' => ['bold']]],
]);

it('preloads the same new and defaults with no parent as with an entry parent', function (): void {
    // Preload the page builder with no parent and on an entry
    $bare = new Field('content', ['type' => 'aether_page_builder']);
    $onEntry = entryField(['type' => 'aether_page_builder']);

    // Expect the entry's meta to match what a field with no parent builds
    expect(preloadOf($onEntry, 'new'))->toEqual(preloadOf($bare, 'new'))
        ->and(preloadOf($onEntry, 'defaults'))->toEqual(preloadOf($bare, 'defaults'));
});

it('keeps the existing rows of a field on an entry', function (): void {
    // Build the page builder on an entry with one saved block
    $field = entryField(['type' => 'aether_page_builder'], [['_id' => 'row1', 'type' => 'hero', 'enabled' => true]]);

    /** @var array<string, mixed> $existing */
    $existing = preloadOf($field, 'existing');

    // Expect that row's meta kept, and not replaced by the empty copy the new meta is built from
    expect(array_keys($existing))->toBe(['row1']);
});

/**
 * The saved value of one block that holds a replicator of rows, each holding a replicator of cells.
 *
 * @return list<array<string, mixed>> The page builder's value.
 */
function nestedDeepValue(): array
{
    return [[
        '_id' => 'row1',
        'type' => 'uamsweb_block_nested_deep',
        'rows' => [[
            '_id' => 'r1',
            'type' => 'row',
            'title' => 'Title',
            'cells' => [['_id' => 'c1', 'type' => 'cell', 'label' => 'Label']],
        ]],
    ]];
}

/**
 * Registers a block whose fieldset nests replicators two deep, served from a folder this test removes.
 *
 * @param  string  $directory  An empty folder for the fieldset.
 */
function registerNestedDeepBlock(string $directory): void
{
    // Write a fieldset with a replicator of rows, and in each row a replicator of cells
    File::makeDirectory($directory, 0777, true);
    File::put("{$directory}/nested_deep.yaml", <<<'YAML'
title: Nested deep
fields:
  -
    handle: rows
    field:
      type: replicator
      sets:
        row_group:
          sets:
            row:
              fields:
                -
                  handle: title
                  field:
                    type: text
                -
                  handle: cells
                  field:
                    type: replicator
                    sets:
                      cell_group:
                        sets:
                          cell:
                            fields:
                              -
                                handle: label
                                field:
                                  type: text
YAML);

    // Serve it and offer it as a block
    Fieldset::addNamespace('nested-test', $directory);
    app(BlockRegistry::class)->registerBlock('uamsweb_block_nested_deep', 'nested-test::nested_deep', [
        'display' => 'Nested deep',
        'icon' => 'link',
        'group' => 'text',
        'order' => 0,
    ]);
}

/**
 * The meta of a block's nested replicator field, from the page builder's `existing` meta.
 *
 * @param  array<string, mixed>  $meta  The meta of the field that holds the block.
 * @param  list<string>  $path  The row ids and field handles from the block down, such as `['row1', 'rows']`.
 * @return array<string, mixed> The nested field's meta.
 */
function nestedMetaAt(array $meta, array $path): array
{
    $at = $meta;
    foreach ($path as $step) {
        /** @var array<string, mixed> $at */
        $at = $at['existing'] ?? $at;

        /** @var array<string, mixed> $next */
        $next = $at[$step];
        $at = $next;
    }

    return $at;
}

it('preloads new and defaults for a replicator nested in a saved block on an entry', function (): void {
    $directory = sys_get_temp_dir().'/aether-nested-'.uniqid('', true);

    try {
        registerNestedDeepBlock($directory);

        // Preload the page builder on an entry that holds the saved block
        $field = entryField(['type' => 'aether_page_builder'], nestedDeepValue());

        /** @var array<string, mixed> $meta */
        $meta = wholePreloadOf($field);

        // Expect the rows field of the saved block to carry both keys, for the set it offers
        $rows = nestedMetaAt($meta, ['row1', 'rows']);
        expect($rows['new'])->toBeArray()->and(array_keys((array) $rows['new']))->toBe(['row'])
            ->and($rows['defaults'])->toBeArray()->and(array_keys((array) $rows['defaults']))->toBe(['row']);

        // Expect the cells field inside a saved row to carry both keys too
        $cells = nestedMetaAt($meta, ['row1', 'rows', 'r1', 'cells']);
        expect(array_keys((array) $cells['new']))->toBe(['cell'])
            ->and(array_keys((array) $cells['defaults']))->toBe(['cell']);
    } finally {
        File::deleteDirectory($directory);
    }
});

it('fills a nested replicator the same on an entry as on a field with no parent', function (): void {
    $directory = sys_get_temp_dir().'/aether-nested-'.uniqid('', true);

    try {
        registerNestedDeepBlock($directory);

        // Preload the same saved value with no parent and on an entry
        $bare = new Field('content', ['type' => 'aether_page_builder']);
        $bare->setValue(nestedDeepValue());
        $onEntry = entryField(['type' => 'aether_page_builder'], nestedDeepValue());

        /** @var array<string, mixed> $bareMeta */
        $bareMeta = wholePreloadOf($bare);

        /** @var array<string, mixed> $entryMeta */
        $entryMeta = wholePreloadOf($onEntry);

        // Expect the entry's nested meta to match what a field with no parent builds
        expect(nestedMetaAt($entryMeta, ['row1', 'rows'])['new'])->toEqual(nestedMetaAt($bareMeta, ['row1', 'rows'])['new'])
            ->and(nestedMetaAt($entryMeta, ['row1', 'rows', 'r1', 'cells'])['defaults'])->toEqual(nestedMetaAt($bareMeta, ['row1', 'rows', 'r1', 'cells'])['defaults']);
    } finally {
        File::deleteDirectory($directory);
    }
});

it('leaves a nested replicator without new and defaults on a stock replicator, as the control', function (): void {
    // Build a stock replicator on an entry, with a set that holds a replicator, and one saved row
    $inner = ['type' => 'replicator', 'sets' => ['group' => ['sets' => ['cell' => ['fields' => []]]]]];
    $field = entryField([
        'type' => 'replicator',
        'sets' => ['group' => ['sets' => ['block' => ['fields' => [['handle' => 'rows', 'field' => $inner]]]]]],
    ], [['_id' => 'row1', 'type' => 'block', 'rows' => []]]);

    /** @var array<string, mixed> $meta */
    $meta = wholePreloadOf($field);

    // Expect the gap the page builder fills
    expect(nestedMetaAt($meta, ['row1', 'rows'])['new'])->toBeNull();
});

/**
 * The saved value of a Bard field: text around one set node that holds nested replicators.
 *
 * @param  string  $type  The handle of the registered Bard set.
 * @return list<array<string, mixed>> The Bard document.
 */
function bardWithNestedSet(string $type): array
{
    return [
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Before']]],
        ['type' => 'set', 'attrs' => ['id' => 'b1', 'values' => [
            'type' => $type,
            'rows' => [[
                '_id' => 'r1',
                'type' => 'row',
                'title' => 'Title',
                'cells' => [['_id' => 'c1', 'type' => 'cell', 'label' => 'Label']],
            ]],
        ]]],
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'After']]],
    ];
}

it('preloads a Bard field on an entry that holds a saved set between text nodes', function (): void {
    // Build the Bard field on an entry with a saved calculator set, which is a node with its id under `attrs`
    $field = entryField(['type' => 'aether_article_with_sets'], bardWithNestedSet('calculator'));

    /** @var array<string, mixed> $existing */
    $existing = preloadOf($field, 'existing');

    // Expect the set's meta keyed by the node's id, and the text nodes left out
    expect(array_keys($existing))->toBe(['b1']);
});

it('preloads new and defaults for a replicator nested in a saved Bard set on an entry', function (): void {
    $directory = sys_get_temp_dir().'/aether-nested-'.uniqid('', true);

    try {
        registerNestedDeepBlock($directory);
        app(BlockRegistry::class)->registerSet('nested_deep', 'nested-test::nested_deep', ['display' => 'Nested deep', 'icon' => 'link', 'group' => 'text', 'order' => 0]);

        // Preload the Bard field on an entry that holds the saved set
        $field = entryField(['type' => 'aether_article_with_sets'], bardWithNestedSet('nested_deep'));
        $meta = wholePreloadOf($field);

        // Expect the saved set's rows field and the cells inside its row to carry both keys
        $rows = nestedMetaAt($meta, ['b1', 'rows']);
        $cells = nestedMetaAt($meta, ['b1', 'rows', 'r1', 'cells']);
        expect(array_keys((array) $rows['new']))->toBe(['row'])
            ->and(array_keys((array) $rows['defaults']))->toBe(['row'])
            ->and(array_keys((array) $cells['new']))->toBe(['cell'])
            ->and(array_keys((array) $cells['defaults']))->toBe(['cell']);
    } finally {
        File::deleteDirectory($directory);
    }
});
