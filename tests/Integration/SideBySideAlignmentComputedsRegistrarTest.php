<?php

declare(strict_types=1);

use Mockery\MockInterface;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\PageBuilder\SideBySideAlignmentComputedsRegistrar;
use UAMSWeb\Aether\PageBuilder\SideBySideAlignmentResolver;

covers(SideBySideAlignmentComputedsRegistrar::class);

/**
 * The `side_by_side_alignments` computed is registered on the configured collections and feeds
 * the entry's raw `page_builder` through the resolver.
 *
 * @command  vendor/bin/pest tests/Integration/SideBySideAlignmentComputedsRegistrarTest.php
 */

/**
 * The registered alignment callback of a collection.
 *
 * @param  string  $collection  The collection handle.
 * @return Closure The callback, or a failure when none is registered.
 */
function alignmentCallback(string $collection): Closure
{
    $callback = Collection::getComputedCallbacks($collection)->get(SideBySideAlignmentComputedsRegistrar::HANDLE);
    if (! $callback instanceof Closure) {
        throw new RuntimeException("The collection '{$collection}' has no alignment computed.");
    }

    return $callback;
}

/**
 * An entry whose resolved `page_builder` value is the given one.
 *
 * @param  mixed  $pageBuilder  What `value('page_builder')` returns.
 * @return Entry The mock entry, which fails when `get()` is used.
 */
function entryWithPageBuilder(mixed $pageBuilder): Entry
{
    /** @var Entry&MockInterface $entry */
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('value')->with('page_builder')->andReturn($pageBuilder);
    $entry->shouldReceive('get')->never();

    return $entry;
}

it('registers the alignment computed on the four default collections at boot', function (string $collection): void {
    // Expect the add-on's own boot to have registered it
    expect(Collection::getComputedCallbacks($collection)->has(SideBySideAlignmentComputedsRegistrar::HANDLE))->toBeTrue();
})->with(['pages', 'reusable_content', 'clinical_locations', 'clinical_expertise']);

it('does not register it on a collection outside the list', function (string $collection): void {
    // Expect the Bard page_builder collections to be left alone
    expect(Collection::getComputedCallbacks($collection)->has(SideBySideAlignmentComputedsRegistrar::HANDLE))->toBeFalse();
})->with(['people', 'posts', 'clinical_providers']);

it('registers it on exactly the collections it is given', function (): void {
    // Register on two collections of its own
    app(SideBySideAlignmentComputedsRegistrar::class)->register(['sxs_one', 'sxs_two']);

    // Expect both to have it, and a third to lack it
    expect(Collection::getComputedCallbacks('sxs_one')->has(SideBySideAlignmentComputedsRegistrar::HANDLE))->toBeTrue()
        ->and(Collection::getComputedCallbacks('sxs_two')->has(SideBySideAlignmentComputedsRegistrar::HANDLE))->toBeTrue()
        ->and(Collection::getComputedCallbacks('sxs_three')->has(SideBySideAlignmentComputedsRegistrar::HANDLE))->toBeFalse();
});

it('feeds the entry page_builder through the resolver into a render-order map', function (): void {
    // Two alternating auto blocks, a run-breaking block, then another auto block
    $blocks = [
        ['id' => 'a', 'type' => SideBySideAlignmentResolver::SET_TYPE, 'enabled' => true, 'image_position' => 'auto_default_left'],
        ['id' => 'b', 'type' => SideBySideAlignmentResolver::SET_TYPE, 'enabled' => true, 'image_position' => 'auto_default_left'],
        ['id' => 'c', 'type' => 'uamsweb_block_content', 'enabled' => true],
        ['id' => 'd', 'type' => SideBySideAlignmentResolver::SET_TYPE, 'enabled' => true, 'image_position' => 'auto_default_left'],
    ];

    // Expect a and b to alternate, and d to fall back to its default after the break
    expect(alignmentCallback('pages')(entryWithPageBuilder($blocks), null))
        ->toBe(['a' => 'left', 'b' => 'right', 'd' => 'left']);
});

it('returns an empty map when the entry has no usable page_builder', function (mixed $value): void {
    // Expect an absent or non-iterable value to resolve to no alignments
    expect(alignmentCallback('pages')(entryWithPageBuilder($value), null))->toBe([]);
})->with([null, 'not-iterable', 5]);
