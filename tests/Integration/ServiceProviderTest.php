<?php

declare(strict_types=1);

use Statamic\Facades\Addon;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\PageBuilder\ServiceProvider;

/**
 * The add-on boots inside a minimal Statamic.
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderTest.php
 */
it('is discovered by Statamic as an add-on', function (): void {
    // Expect the add-on among those Statamic booted
    expect(Addon::all()->map->package()->all())->toContain('uams-web/aether-page-builder');
});

it('publishes its config file under the tag the README names', function (): void {
    // Read the paths published under the config tag
    $paths = ServiceProvider::pathsToPublish(null, 'aether-page-builder-config');

    // Expect the package config to publish to the app's config directory
    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/aether-page-builder.php')])
        ->and(array_values($paths))->toBe([config_path('aether-page-builder.php')]);
});

it('binds the block registry as one shared instance', function (): void {
    // Expect the container to hand back the same registry each time
    expect(app(BlockRegistry::class))->toBe(app(BlockRegistry::class));
});

it('fills the shared registry with the shipped blocks and sets at boot', function (): void {
    // Expect the registry the container holds to list the shipped blocks and sets
    $registry = app(BlockRegistry::class);
    expect($registry->handles(BlockRegistry::BLOCK))->toContain('uamsweb_block_cta')
        ->and($registry->handles(BlockRegistry::SET))->toContain('pull_quote');
});

it('registers the side-by-side alignment computed on the configured collections at boot', function (): void {
    // Expect the computed the Side-by-Side block reads on a default collection
    expect(Collection::getComputedCallbacks('pages')->has('side_by_side_alignments'))->toBeTrue();
});
