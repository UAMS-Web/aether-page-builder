<?php

declare(strict_types=1);

/**
 * Structural rule for `src/`. `arch()` reads direct references only: a class name built in a
 * string or reached by dynamic dispatch is not seen. Each `arch()` expectation has its own file
 * because paratest distributes by class, and a file holding several exceeded the slowest-class
 * share ceiling. A rule is paired with a control file that must see a known violation, so a
 * rule that matches nothing cannot pass silently.
 *
 * @command  vendor/bin/pest tests/Unit/Architecture/SourceClassListTest.php
 */
it('lists every top-level class of src in the debugging function rule', function (): void {
    // A new class directly under src/ must be added to that rule's list, or the rule would not see it
    $files = glob(__DIR__.'/../../../src/*.php') ?: [];
    $names = array_map(static fn (string $file): string => basename($file, '.php'), $files);
    sort($names);

    expect($names)->toBe([
        'BlockAnchor',
        'BlockRegistry',
        'DefaultRegistrations',
        'ServiceProvider',
        'SideBySideAlignmentComputedsRegistrar',
        'SideBySideAlignmentResolver',
    ]);
});
