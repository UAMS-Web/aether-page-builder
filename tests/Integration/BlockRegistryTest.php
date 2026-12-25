<?php

declare(strict_types=1);

use UAMSWeb\Aether\PageBuilder\BlockRegistry;

covers(BlockRegistry::class);

/**
 * The sets of one group of a kind, as the registry builds them.
 *
 * @param  BlockRegistry  $registry  The registry under test.
 * @param  string  $kind  {@see BlockRegistry::BLOCK} or {@see BlockRegistry::SET}.
 * @param  string  $group  The group's handle.
 * @return array<string, array<string, mixed>> The group's sets by handle.
 */
function groupSets(BlockRegistry $registry, string $kind, string $group = 'interactive'): array
{
    /** @var array<string, array<string, mixed>> $sets */
    $sets = $registry->grouped($kind)[$group]['sets'] ?? [];

    return $sets;
}

/**
 * The fieldset a registered entry imports.
 *
 * @param  BlockRegistry  $registry  The registry under test.
 * @param  string  $kind  {@see BlockRegistry::BLOCK} or {@see BlockRegistry::SET}.
 * @param  string  $handle  The entry's handle.
 * @return mixed The imported fieldset handle.
 */
function importOf(BlockRegistry $registry, string $kind, string $handle): mixed
{
    /** @var list<array{import: string}> $fields */
    $fields = groupSets($registry, $kind)[$handle]['fields'];

    return $fields[0]['import'];
}

/**
 * The registry's registration rules, grouping, ordering and the config's veto.
 *
 * @command  vendor/bin/pest tests/Integration/BlockRegistryTest.php
 */
beforeEach(function (): void {
    // Start each test from an empty registry and no disabled entries
    $this->registry = new BlockRegistry;
    config(['aether-page-builder.blocks.disabled' => [], 'aether-page-builder.sets.disabled' => []]);
});

it('lists a registered block in a replicator set that imports its fieldset', function (): void {
    // Register a block with its picker options
    $this->registry->registerBlock('uamsweb_block_kb_topics', 'aether-knowledge-base::uamsweb_block_kb_topics', [
        'display' => 'Knowledge Base Topics',
        'instructions' => 'List of knowledge base topics',
        'icon' => 'hierarchy-vertical-nav-flow',
        'group' => 'interactive',
    ]);

    // Expect the group's config, with the set importing the fieldset
    expect($this->registry->grouped(BlockRegistry::BLOCK))->toBe([
        'interactive' => [
            'display' => 'Interactive',
            'instructions' => 'Interactive blocks.',
            'icon' => 'programming-script-code',
            'sets' => [
                'uamsweb_block_kb_topics' => [
                    'display' => 'Knowledge Base Topics',
                    'instructions' => 'List of knowledge base topics',
                    'icon' => 'hierarchy-vertical-nav-flow',
                    'fields' => [['import' => 'aether-knowledge-base::uamsweb_block_kb_topics']],
                ],
            ],
        ],
    ]);
});

it('leaves out the options a block does not give', function (): void {
    // Register a block with no options
    $this->registry->registerBlock('uamsweb_block_sample', 'aether-page-builder::uamsweb_block_sample');

    // Expect a headline display, no instructions or icon key, and the default group
    expect(groupSets($this->registry, BlockRegistry::BLOCK)['uamsweb_block_sample'])->toBe([
        'display' => 'Uamsweb Block Sample',
        'fields' => [['import' => 'aether-page-builder::uamsweb_block_sample']],
    ]);
});

it('keeps blocks and sets apart', function (): void {
    // Register one of each under the same handle
    $this->registry->registerBlock('map', 'a::map');
    $this->registry->registerSet('map', 'b::map');

    // Expect each kind to import its own fieldset
    expect(importOf($this->registry, BlockRegistry::BLOCK, 'map'))->toBe('a::map')
        ->and(importOf($this->registry, BlockRegistry::SET, 'map'))->toBe('b::map')
        ->and($this->registry->handles(BlockRegistry::BLOCK))->toBe(['map'])
        ->and($this->registry->handles(BlockRegistry::SET))->toBe(['map']);
});

it('returns nothing when nothing is registered', function (): void {
    // Expect no groups for either kind
    expect($this->registry->grouped(BlockRegistry::BLOCK))->toBe([])
        ->and($this->registry->grouped(BlockRegistry::SET))->toBe([]);
});

it('lists the declared groups in their declared order, whatever order blocks registered in', function (): void {
    // Register in the reverse of the declared order
    $this->registry->registerBlock('c', 'x::c', ['group' => 'reusable_content']);
    $this->registry->registerBlock('b', 'x::b', ['group' => 'uams_health']);
    $this->registry->registerBlock('a', 'x::a', ['group' => 'text']);
    $this->registry->registerBlock('z', 'x::z', ['group' => 'interactive']);

    // Expect the declared order
    expect(array_keys($this->registry->grouped(BlockRegistry::BLOCK)))->toBe(['interactive', 'text', 'uams_health', 'reusable_content']);
});

it('puts an undeclared group after the declared ones, with a headline label', function (): void {
    // Register into two undeclared groups, then a declared one
    $this->registry->registerBlock('a', 'x::a', ['group' => 'zeta_things']);
    $this->registry->registerBlock('b', 'x::b', ['group' => 'alpha_things']);
    $this->registry->registerBlock('c', 'x::c', ['group' => 'text']);

    // Expect the declared group first, then the others in the order first seen
    $grouped = $this->registry->grouped(BlockRegistry::BLOCK);
    expect(array_keys($grouped))->toBe(['text', 'zeta_things', 'alpha_things'])
        ->and($grouped['zeta_things']['display'])->toBe('Zeta Things')
        ->and(array_keys($grouped['zeta_things']))->toBe(['display', 'sets']);
});

it('declares the set groups separately from the block groups', function (): void {
    // Register a set in a group only sets declare
    $this->registry->registerSet('youtube', 'x::youtube', ['group' => 'image_video']);

    // Expect the declared label and icon
    expect($this->registry->grouped(BlockRegistry::SET)['image_video']['display'])->toBe('Image and Video')
        ->and($this->registry->grouped(BlockRegistry::SET)['image_video']['icon'])->toBe('media-image-camera');
});

it('orders entries in a group by order, then display name ignoring case, then handle', function (): void {
    // Register entries that differ in order, display case and handle
    $this->registry->registerBlock('late', 'x::late', ['display' => 'Aardvark', 'order' => 200]);
    $this->registry->registerBlock('b_two', 'x::b2', ['display' => 'banana']);
    $this->registry->registerBlock('a_one', 'x::a1', ['display' => 'Banana']);
    $this->registry->registerBlock('first', 'x::first', ['display' => 'Zebra', 'order' => 1]);
    $this->registry->registerBlock('cherry', 'x::cherry', ['display' => 'Cherry']);
    $this->registry->registerBlock('z_apple', 'x::apple', ['display' => 'apple']);
    $this->registry->registerBlock('before', 'x::before', ['display' => 'Zulu', 'order' => 99]);
    $this->registry->registerBlock('after', 'x::after', ['display' => 'Aaa', 'order' => 101]);

    // Expect order first (the default sits between 99 and 101), then display case-insensitively, then the handle to break the tie
    expect(array_keys(groupSets($this->registry, BlockRegistry::BLOCK)))
        ->toBe(['first', 'before', 'z_apple', 'a_one', 'b_two', 'cherry', 'after', 'late']);
});

it('leaves a disabled block out, and drops the group it empties', function (): void {
    // Register two blocks in different groups and disable one by config
    $this->registry->registerBlock('uamsweb_block_sample', 'x::sample');
    $this->registry->registerBlock('uamsweb_block_bio', 'x::bio', ['group' => 'text']);
    config(['aether-page-builder.blocks.disabled' => ['uamsweb_block_sample']]);

    // Expect the disabled block and its emptied group gone, the other kept
    expect(array_keys($this->registry->grouped(BlockRegistry::BLOCK)))->toBe(['text']);
});

it('lets the config win over a registration made after it was set', function (): void {
    // Disable the handle first, then register it
    config(['aether-page-builder.blocks.disabled' => ['late_block']]);
    $this->registry->registerBlock('late_block', 'x::late');

    // Expect it absent, but still listed as registered
    expect($this->registry->grouped(BlockRegistry::BLOCK))->toBe([])
        ->and($this->registry->handles(BlockRegistry::BLOCK))->toBe(['late_block']);
});

it('applies the block disabled list to blocks only and the set list to sets only', function (): void {
    // Register the same handle as a block and as a set, and disable it for blocks only
    $this->registry->registerBlock('map', 'x::map');
    $this->registry->registerSet('map', 'x::map');
    config(['aether-page-builder.blocks.disabled' => ['map']]);

    // Expect the block gone and the set kept
    expect($this->registry->grouped(BlockRegistry::BLOCK))->toBe([])
        ->and(array_keys($this->registry->grouped(BlockRegistry::SET)))->toBe(['interactive']);
});

it('reads a disabled list that holds other things beside handles', function (mixed $configured, bool $expectedPresent): void {
    // Register a block and set a malformed disabled value
    $this->registry->registerBlock('keep', 'x::keep');
    config(['aether-page-builder.blocks.disabled' => $configured]);

    // Expect the block kept unless the value names it as a string
    expect(isset(groupSets($this->registry, BlockRegistry::BLOCK)['keep']))->toBe($expectedPresent);
})->with([
    'a string' => ['keep', true],
    'null' => [null, true],
    'non-string entries only' => [[1, null, ['keep']], true],
    'a string among non-strings' => [[1, 'keep'], false],
]);

it('accepts the same fieldset registered twice', function (): void {
    // Register one handle twice with one fieldset
    $this->registry->registerBlock('dup', 'x::dup', ['display' => 'First']);
    $this->registry->registerBlock('dup', 'x::dup', ['display' => 'Second']);

    // Expect one entry, with the later options
    expect($this->registry->handles(BlockRegistry::BLOCK))->toBe(['dup'])
        ->and(groupSets($this->registry, BlockRegistry::BLOCK)['dup']['display'])->toBe('Second');
});

it('refuses a handle registered with a second fieldset, and keeps the first', function (): void {
    // Register one handle with two fieldsets
    $this->registry->registerBlock('clash', 'one::clash');

    // Expect the second registration refused, naming both fieldsets
    expect(fn () => $this->registry->registerBlock('clash', 'two::clash'))
        ->toThrow(InvalidArgumentException::class, "already registered with the fieldset 'one::clash', so 'two::clash' cannot take it");
    expect(importOf($this->registry, BlockRegistry::BLOCK, 'clash'))->toBe('one::clash');
});

it('refuses a malformed handle', function (string $handle): void {
    // Expect the handle refused, naming the kind and the handle
    expect(fn () => $this->registry->registerSet($handle, 'x::y'))
        ->toThrow(InvalidArgumentException::class, "page builder sets handle is lowercase letters, digits and underscores, starting with a letter; got '{$handle}'");
})->with(['empty' => [''], 'leading digit' => ['1map'], 'capital' => ['Map'], 'dash' => ['my-map'], 'trailing newline' => ["map\n"]]);

it('refuses an empty fieldset handle', function (string $fieldset): void {
    // Expect the fieldset refused, naming the block
    expect(fn () => $this->registry->registerBlock('blk', $fieldset))
        ->toThrow(InvalidArgumentException::class, "The page builder blocks 'blk' needs a fieldset handle.");
})->with(['empty' => [''], 'spaces' => ['   ']]);

it('declares each group with its label, instructions and icon', function (): void {
    // Register one entry in every group each kind declares
    foreach (['interactive', 'text', 'uams_health', 'reusable_content'] as $group) {
        $this->registry->registerBlock("b_{$group}", 'x::b', ['group' => $group]);
    }

    foreach (['interactive', 'text', 'image_video', 'reusable_content'] as $group) {
        $this->registry->registerSet("s_{$group}", 'x::s', ['group' => $group]);
    }

    // Expect each group's declared fields, without its sets
    $strip = fn (array $groups): array => array_map(fn (array $group): array => array_diff_key($group, ['sets' => 0]), $groups);
    expect($strip($this->registry->grouped(BlockRegistry::BLOCK)))->toBe([
        'interactive' => ['display' => 'Interactive', 'instructions' => 'Interactive blocks.', 'icon' => 'programming-script-code'],
        'text' => ['display' => 'Text', 'instructions' => 'Text based blocks.', 'icon' => 'text-formatting-initial-letter'],
        'uams_health' => ['display' => 'UAMS Health', 'icon' => 'labs-idea-experimental-flask'],
        'reusable_content' => ['display' => 'Reusable Content', 'icon' => 'content-book-open'],
    ])->and($strip($this->registry->grouped(BlockRegistry::SET)))->toBe([
        'interactive' => ['display' => 'Interactive', 'instructions' => 'Interactive sets.', 'icon' => 'programming-script-code'],
        'text' => ['display' => 'Text', 'instructions' => 'Text based sets.', 'icon' => 'text-formatting-initial-letter'],
        'image_video' => ['display' => 'Image and Video', 'instructions' => 'Sets with images or embeddable videos (YouTube, Vimeo, or Box.com direct links for HTML5 video).', 'icon' => 'media-image-camera'],
        'reusable_content' => ['display' => 'Reusable Content', 'instructions' => 'Sets with reusable content.', 'icon' => 'content-book-open'],
    ]);
});
