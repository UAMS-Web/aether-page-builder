<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Fields\Value;
use UAMSWeb\Aether\PageBuilder\Tags\PageBuilderBlockAutoId;

covers(PageBuilderBlockAutoId::class);

/**
 * Feature tests for the `page_builder_block_auto_id` tag, rendered through Antlers.
 *
 * @command  vendor/bin/pest tests/Integration/Tags/PageBuilderBlockAutoIdTest.php
 */
it('resolves from block id', function (): void {
    $out = (string) Antlers::parse(
        '{{ block_id = {page_builder_block_auto_id} }}{{ block_id }}',
        ['block' => ['id' => 'abc123']],
        true
    );

    expect(trim($out))->toBe('module-abc123');
});

it('resolves from top level id when block id absent', function (): void {
    $out = (string) Antlers::parse(
        '{{ block_id = {page_builder_block_auto_id} }}{{ block_id }}',
        ['id' => 'fallback-id'],
        true
    );

    expect(trim($out))->toBe('module-fallback-id');
});

it('resolves from index when no ids', function (): void {
    $out = (string) Antlers::parse(
        '{{ block_id = {page_builder_block_auto_id} }}{{ block_id }}',
        ['uamsweb_block_i' => 2],
        true
    );

    expect(trim($out))->toBe('module-3');
});

it('defaults to module-1 when no ids or index are present', function (): void {
    $tag = new PageBuilderBlockAutoId;
    $tag->setContext([]);
    $tag->setParameters([]);

    expect($tag->index())->toBe('module-1');
});

it('ignores a non-numeric block index', function (): void {
    $tag = new PageBuilderBlockAutoId;
    $tag->setContext(['uamsweb_block_i' => 'nope']);
    $tag->setParameters([]);

    expect($tag->index())->toBe('module-1');
});

it('coerces a numeric string block index', function (): void {
    $tag = new PageBuilderBlockAutoId;
    $tag->setContext(['uamsweb_block_i' => '2']);
    $tag->setParameters([]);

    expect($tag->index())->toBe('module-3');
});

it('truncates a float block index before adding one', function (): void {
    $tag = new PageBuilderBlockAutoId;
    $tag->setContext(['uamsweb_block_i' => 2.5]);
    $tag->setParameters([]);

    expect($tag->index())->toBe('module-3');
});

it('unwraps a Statamic Value on block id', function (): void {
    $tag = new PageBuilderBlockAutoId;
    $tag->setContext([
        'block' => ['id' => new Value('wrapped-id')],
    ]);
    $tag->setParameters([]);

    expect($tag->index())->toBe('module-wrapped-id');
});

it('returns an empty suffix for a non-scalar id', function (): void {
    $tag = new PageBuilderBlockAutoId;
    $tag->setContext([
        'block' => ['id' => ['not', 'scalar']],
    ]);
    $tag->setParameters([]);

    expect($tag->index())->toBe('module-');
});
