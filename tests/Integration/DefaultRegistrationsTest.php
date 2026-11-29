<?php

declare(strict_types=1);

use Statamic\Facades\Fieldset;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\PageBuilder\DefaultRegistrations;

covers(DefaultRegistrations::class);

/**
 * The blocks and sets the page builder registers for itself.
 *
 * @command  vendor/bin/pest tests/Integration/DefaultRegistrationsTest.php
 */

/**
 * A scratch directory for registry data files, unique to this test run.
 *
 * @return string The new directory's path.
 */
function scratchRegistryDirectory(): string
{
    $directory = sys_get_temp_dir().'/aether-registry-'.uniqid('', true);
    mkdir($directory);

    return $directory;
}

/**
 * The set handles of each group a registry builds for a kind.
 *
 * @param  BlockRegistry  $registry  The registry to read.
 * @param  string  $kind  {@see BlockRegistry::BLOCK} or {@see BlockRegistry::SET}.
 * @return array<string, list<string>> Each group's handles, in listing order.
 */
function groupedHandles(BlockRegistry $registry, string $kind): array
{
    /** @var array<string, array{sets: array<string, mixed>}> $grouped */
    $grouped = $registry->grouped($kind);

    return array_map(fn (array $group): array => array_keys($group['sets']), $grouped);
}

/**
 * The fieldset each entry of a kind imports, by handle.
 *
 * @param  BlockRegistry  $registry  The registry to read.
 * @param  string  $kind  {@see BlockRegistry::BLOCK} or {@see BlockRegistry::SET}.
 * @return array<string, string> The imported fieldset handle of each entry.
 */
function importedFieldsets(BlockRegistry $registry, string $kind): array
{
    /** @var array<string, array{sets: array<string, array{fields: list<array{import: string}>}>}> $grouped */
    $grouped = $registry->grouped($kind);

    $imports = [];
    foreach ($grouped as $group) {
        foreach ($group['sets'] as $handle => $set) {
            $imports[$handle] = $set['fields'][0]['import'];
        }
    }

    return $imports;
}

beforeEach(function (): void {
    // Serve the shared fieldsets from the stub copies, as the host application serves its own
    Fieldset::setDirectory(__DIR__.'/../fixtures/host-fieldsets');
    config(['aether-page-builder.blocks.disabled' => [], 'aether-page-builder.sets.disabled' => []]);
});

it('registers the shipped blocks and sets on the application registry at boot', function (): void {
    // Expect the add-on's own provider to have filled the shared registry
    $registry = app(BlockRegistry::class);
    expect($registry->handles(BlockRegistry::BLOCK))->toHaveCount(24)
        ->and($registry->handles(BlockRegistry::SET))->toHaveCount(15);
});

it('registers the blocks in the order the replicator listed them', function (): void {
    // Register on a fresh registry
    $registry = new BlockRegistry;
    DefaultRegistrations::register($registry);

    // Expect each group to list its blocks as the page_builder fieldset did, by handle
    expect(groupedHandles($registry, BlockRegistry::BLOCK))->toBe([
        'interactive' => [
            'uamsweb_block_action_bar', 'uamsweb_block_button', 'uamsweb_block_cta', 'uamsweb_block_form',
            'uamsweb_block_gallery', 'uamsweb_block_kb_topics', 'uamsweb_block_link_list', 'uamsweb_block_livewhale',
            'uamsweb_block_logo_list', 'uamsweb_block_map', 'uamsweb_block_news', 'uamsweb_block_rss',
            'uamsweb_block_image_side_by_side', 'uamsweb_block_stacked', 'uamsweb_block_overlay',
        ],
        'text' => [
            'uamsweb_block_call_out', 'uamsweb_block_content', 'uamsweb_block_bio', 'uamsweb_block_counter',
            'uamsweb_block_table_of_contents',
        ],
        'uams_health' => ['uamsweb_block_fad_expertise', 'uamsweb_block_fad_clinical_resources', 'uamsweb_block_fad_locations'],
        'reusable_content' => ['uamsweb_block_reusable_content_landing_page'],
    ]);
});

it('registers the sets in the order the Bard field listed them', function (): void {
    // Register on a fresh registry
    $registry = new BlockRegistry;
    DefaultRegistrations::register($registry);

    // Expect each group to list its sets as the article_with_sets field did, by handle
    expect(groupedHandles($registry, BlockRegistry::SET))->toBe([
        'interactive' => ['audio', 'calculator', 'file', 'form', 'map'],
        'text' => ['pull_quote', 'table'],
        'image_video' => ['image', 'portrait', 'portrait_wide', 'gallery', 'youtube', 'vimeo', 'box'],
        'reusable_content' => ['reusable_content'],
    ]);
});

it('leaves the people block and set to the add-on that owns them', function (): void {
    // Register on a fresh registry
    $registry = new BlockRegistry;
    DefaultRegistrations::register($registry);

    // Expect neither the people block nor the people set
    expect($registry->handles(BlockRegistry::BLOCK))->not->toContain('uamsweb_block_people', 'uamsweb_block_fad_providers')
        ->and($registry->handles(BlockRegistry::SET))->not->toContain('people');
});

it('points every registration at a fieldset that resolves', function (string $kind): void {
    // Register on a fresh registry
    $registry = new BlockRegistry;
    DefaultRegistrations::register($registry);

    // Resolve the fieldset each registered entry imports, namespaced ones from the add-on and the rest from the host stubs
    foreach (importedFieldsets($registry, $kind) as $handle => $fieldset) {
        expect(Fieldset::find($fieldset))->not->toBeNull("{$kind} '{$handle}' imports the unknown fieldset '{$fieldset}'");
    }
})->with([BlockRegistry::BLOCK, BlockRegistry::SET]);

it('reads the registry files from a given directory', function (): void {
    // Write one block and one set
    $directory = scratchRegistryDirectory();
    file_put_contents("{$directory}/blocks.json", json_encode(['b' => ['fieldset' => 'x::b', 'options' => ['group' => 'text']]]));
    file_put_contents("{$directory}/sets.json", json_encode(['s' => ['fieldset' => 'x::s', 'options' => []]]));

    // Register from it
    $registry = new BlockRegistry;
    DefaultRegistrations::register($registry, $directory);

    // Expect only those two
    expect($registry->handles(BlockRegistry::BLOCK))->toBe(['b'])
        ->and($registry->handles(BlockRegistry::SET))->toBe(['s']);
});

it('refuses a missing registry file, naming it', function (): void {
    // Expect the refusal to name the missing blocks file
    $directory = scratchRegistryDirectory();
    expect(fn () => DefaultRegistrations::register(new BlockRegistry, $directory))
        ->toThrow(RuntimeException::class, "registry file '{$directory}/blocks.json' cannot be read");
});

it('refuses a registry file that is not valid JSON, naming it', function (): void {
    // Write a broken blocks file
    $directory = scratchRegistryDirectory();
    file_put_contents("{$directory}/blocks.json", '{not json');

    // Expect the refusal to name the file and the parse error
    expect(fn () => DefaultRegistrations::register(new BlockRegistry, $directory))
        ->toThrow(RuntimeException::class, "registry file '{$directory}/blocks.json' is not valid JSON");
});

it('refuses a registry file that holds a scalar', function (): void {
    // Write a blocks file holding a number
    $directory = scratchRegistryDirectory();
    file_put_contents("{$directory}/blocks.json", '5');

    // Expect the refusal to name the file
    expect(fn () => DefaultRegistrations::register(new BlockRegistry, $directory))
        ->toThrow(RuntimeException::class, "registry file '{$directory}/blocks.json' must hold a JSON object");
});
