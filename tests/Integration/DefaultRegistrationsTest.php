<?php

declare(strict_types=1);

use Statamic\Facades\Fieldset;
use Statamic\Statamic;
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
    expect($registry->handles(BlockRegistry::BLOCK))->toHaveCount(18)
        ->and($registry->handles(BlockRegistry::SET))->toHaveCount(12);
});

it('registers the blocks in the order the replicator listed them', function (): void {
    // Register on a fresh registry
    $registry = new BlockRegistry;
    DefaultRegistrations::register($registry);

    // Expect each group to list its blocks as the page_builder fieldset did, by handle
    expect(groupedHandles($registry, BlockRegistry::BLOCK))->toBe([
        'interactive' => [
            'uamsweb_block_action_bar', 'uamsweb_block_button', 'uamsweb_block_cta', 'uamsweb_block_embedded_form',
            'uamsweb_block_embedded_form_module', 'uamsweb_block_form',
            'uamsweb_block_gallery', 'uamsweb_block_link_list', 'uamsweb_block_livewhale',
            'uamsweb_block_rss',
            'uamsweb_block_image_side_by_side', 'uamsweb_block_stacked', 'uamsweb_block_overlay',
        ],
        'text' => [
            'uamsweb_block_call_out', 'uamsweb_block_content', 'uamsweb_block_bio', 'uamsweb_block_counter',
            'uamsweb_block_table_of_contents',
        ],
    ]);
});

it('registers the sets in the order the Bard field listed them', function (): void {
    // Register on a fresh registry
    $registry = new BlockRegistry;
    DefaultRegistrations::register($registry);

    // Expect each group to list its sets as the article_with_sets field did, by handle
    expect(groupedHandles($registry, BlockRegistry::SET))->toBe([
        'interactive' => ['audio', 'calculator', 'file', 'form'],
        'text' => ['pull_quote'],
        'image_video' => ['image', 'portrait', 'portrait_wide', 'gallery', 'youtube', 'vimeo', 'box'],
    ]);
});

it('leaves the people and Find-a-Doc blocks and the people set to the add-ons that own them', function (): void {
    // Register on a fresh registry
    $registry = new BlockRegistry;
    DefaultRegistrations::register($registry);

    // Expect neither the people block, the four Find-a-Doc blocks nor the people set
    expect($registry->handles(BlockRegistry::BLOCK))->not->toContain('uamsweb_block_people', 'uamsweb_block_fad_providers', 'uamsweb_block_fad_expertise', 'uamsweb_block_fad_clinical_resources', 'uamsweb_block_fad_locations')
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

it('names a namespaced fieldset in every registry file entry', function (string $file): void {
    // Read the shipped registry file
    /** @var array<string, array{fieldset: string}> $entries */
    $entries = json_decode((string) file_get_contents(__DIR__."/../../resources/registry/{$file}"), true, 512, JSON_THROW_ON_ERROR);

    // Collect each entry whose fieldset has no namespace, which would resolve only from a host copy
    $bare = [];
    foreach ($entries as $handle => $entry) {
        if (! str_contains($entry['fieldset'], '::')) {
            $bare[] = "{$handle} => {$entry['fieldset']}";
        }
    }

    // Expect none
    expect($bare)->toBe([]);
})->with(['blocks.json', 'sets.json']);

it('leaves the Map block and the Map set to the add-on that owns them', function (): void {
    // Register the defaults on a fresh registry
    $registry = new BlockRegistry;
    DefaultRegistrations::register($registry);

    // Expect neither handle, so an add-on can register them
    expect($registry->handles(BlockRegistry::BLOCK))->not->toContain('uamsweb_block_map')
        ->and($registry->handles(BlockRegistry::SET))->not->toContain('map');
});

it('lets an add-on register the Map block and the Map set after the defaults', function (): void {
    // Register the defaults, then the Map add-on's own entries with its own fieldset
    $registry = new BlockRegistry;
    DefaultRegistrations::register($registry);
    $registry->registerBlock('uamsweb_block_map', 'aether-map-embeds::uamsweb_block_map');
    $registry->registerSet('map', 'aether-map-embeds::uamsweb_set_map');

    // Expect both registered with that fieldset and no error
    expect(importedFieldsets($registry, BlockRegistry::BLOCK)['uamsweb_block_map'])->toBe('aether-map-embeds::uamsweb_block_map')
        ->and(importedFieldsets($registry, BlockRegistry::SET)['map'])->toBe('aether-map-embeds::uamsweb_set_map');
});

/**
 * Whether Statamic ships an icon of this name.
 *
 * @param  string  $name  The icon name a registration carries.
 * @return bool True when `resources/svg/icons/<name>.svg` exists in the installed `statamic/cms`.
 */
function statamicHasIcon(string $name): bool
{
    // Refuse anything that is not a plain icon name, so a path cannot reach another file
    if (preg_match('/\A[a-z0-9-]+\z/', $name) !== 1) {
        return false;
    }

    $root = dirname((string) new ReflectionClass(Statamic::class)->getFileName(), 2);

    return is_file("{$root}/resources/svg/icons/{$name}.svg");
}

it('tells a Statamic icon from a name Statamic does not have', function (): void {
    // Expect a name Statamic ships to be found and an invented one, an empty one and a path to be refused
    expect(statamicHasIcon('user-avatar'))->toBeTrue()
        ->and(statamicHasIcon('no-such-icon-name'))->toBeFalse()
        ->and(statamicHasIcon(''))->toBeFalse()
        ->and(statamicHasIcon('../icons/user-avatar'))->toBeFalse();
});

it('registers only icons that Statamic has, for every entry and group', function (string $kind): void {
    // Register on a fresh registry
    $registry = new BlockRegistry;
    DefaultRegistrations::register($registry);

    // Collect each group's icon and each entry's icon, by where it is registered
    /** @var array<string, array{icon?: string, sets: array<string, array{icon?: string}>}> $grouped */
    $grouped = $registry->grouped($kind);
    $icons = [];
    foreach ($grouped as $group => $config) {
        $icons["{$kind} group '{$group}'"] = $config['icon'] ?? '';
        foreach ($config['sets'] as $handle => $set) {
            $icons["{$kind} '{$handle}'"] = $set['icon'] ?? '';
        }
    }

    // Expect every one found in Statamic's icon files, and a registration to have been read for each entry
    expect($icons)->not->toBeEmpty();
    foreach ($icons as $where => $icon) {
        expect(statamicHasIcon($icon))->toBeTrue("{$where} registers the icon '{$icon}', which Statamic does not have");
    }
})->with([BlockRegistry::BLOCK, BlockRegistry::SET]);
