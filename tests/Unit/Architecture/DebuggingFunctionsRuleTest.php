<?php

declare(strict_types=1);

use UAMSWeb\Aether\PageBuilder\BlockAnchor;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\PageBuilder\DefaultRegistrations;
use UAMSWeb\Aether\PageBuilder\ServiceProvider;
use UAMSWeb\Aether\PageBuilder\SideBySideAlignmentComputedsRegistrar;
use UAMSWeb\Aether\PageBuilder\SideBySideAlignmentResolver;

/**
 * Structural rule for `src/`. `arch()` reads direct references only: a class name built in a
 * string or reached by dynamic dispatch is not seen. Each `arch()` expectation has its own file
 * because paratest distributes by class, and a file holding several exceeded the slowest-class
 * share ceiling. A rule is paired with a control file that must see a known violation, so a
 * rule that matches nothing cannot pass silently.
 *
 * @command  vendor/bin/pest tests/Unit/Architecture/DebuggingFunctionsRuleTest.php
 */
arch('no class in the add-on calls a debugging function')
    ->expect([
        'UAMSWeb\Aether\PageBuilder\Fieldtypes',
        'UAMSWeb\Aether\PageBuilder\Tags',
        BlockAnchor::class,
        BlockRegistry::class,
        DefaultRegistrations::class,
        ServiceProvider::class,
        SideBySideAlignmentResolver::class,
        SideBySideAlignmentComputedsRegistrar::class,
    ])
    ->not->toUse(['dd', 'dump', 'var_dump', 'print_r']);
