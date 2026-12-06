<?php

declare(strict_types=1);

use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\PageBuilder\DefaultRegistrations;
use UAMSWeb\Aether\PageBuilder\ServiceProvider;
use UAMSWeb\Aether\PageBuilder\SideBySideAlignmentComputedsRegistrar;
use UAMSWeb\Aether\PageBuilder\SideBySideAlignmentResolver;

/**
 * Structural rules for `src/`, each paired with a control that must see a known violation,
 * so a rule that matches nothing cannot pass silently. `arch()` reads direct references only:
 * a class name built in a string or reached by dynamic dispatch is not seen.
 *
 * @command  vendor/bin/pest tests/Unit/ArchitectureTest.php
 */
arch('the block registry and the alignment resolver use no framework class')
    ->expect([BlockRegistry::class, SideBySideAlignmentResolver::class])
    ->not->toUse(['Illuminate', 'Statamic']);

// Controls for the rule above: it sees an Illuminate class and a Statamic class where one is used
arch('the framework check sees an Illuminate class where one is used')
    ->expect(ServiceProvider::class)
    ->toUse('Illuminate');

arch('the framework check sees a Statamic class where one is used')
    ->expect(ServiceProvider::class)
    ->toUse('Statamic');

arch('no class in the add-on calls a debugging function')
    ->expect([
        'UAMSWeb\Aether\PageBuilder\Fieldtypes',
        'UAMSWeb\Aether\PageBuilder\Tags',
        BlockRegistry::class,
        DefaultRegistrations::class,
        ServiceProvider::class,
        SideBySideAlignmentResolver::class,
        SideBySideAlignmentComputedsRegistrar::class,
    ])
    ->not->toUse(['dd', 'dump', 'var_dump', 'print_r']);

// Control for the rule above: it sees a plain function call where one is made
arch('the debugging function check sees a function call where one is made')
    ->expect(DefaultRegistrations::class)
    ->toUse('file_get_contents');

it('lists every top-level class of src in the rule above', function (): void {
    // A new class directly under src/ must be added to the list above, or the rule would not see it
    $files = glob(__DIR__.'/../../src/*.php') ?: [];
    $names = array_map(static fn (string $file): string => basename($file, '.php'), $files);
    sort($names);

    expect($names)->toBe([
        'BlockRegistry',
        'DefaultRegistrations',
        'ServiceProvider',
        'SideBySideAlignmentComputedsRegistrar',
        'SideBySideAlignmentResolver',
    ]);
});
