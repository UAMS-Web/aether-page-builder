<?php

declare(strict_types=1);

use UAMSWeb\Aether\PageBuilder\DefaultRegistrations;

/**
 * Structural rule for `src/`. `arch()` reads direct references only: a class name built in a
 * string or reached by dynamic dispatch is not seen. Each `arch()` expectation has its own file
 * because paratest distributes by class, and a file holding several exceeded the slowest-class
 * share ceiling. A rule is paired with a control file that must see a known violation, so a
 * rule that matches nothing cannot pass silently.
 *
 * @command  vendor/bin/pest tests/Unit/Architecture/DebuggingFunctionsControlTest.php
 */
// Control for DebuggingFunctionsRuleTest: it sees a plain function call where one is made
arch('the debugging function check sees a function call where one is made')
    ->expect(DefaultRegistrations::class)
    ->toUse('file_get_contents');
