<?php

declare(strict_types=1);

use UAMSWeb\Aether\PageBuilder\Tests\TestCase;

require __DIR__.'/../vendor/autoload.php';

$t = microtime(true);
try {
    new class('warmUp') extends TestCase
    {
        public function warmUp(): void
        {
            $this->setUp();
            $this->tearDown();
        }
    }->warmUp();
} catch (Throwable $e) {
    fwrite(STDERR, 'warm-up failed: '.$e->getMessage()."\n");
}
file_put_contents(getenv('M_LOG').'-'.($_SERVER['TEST_TOKEN'] ?? 'x'), json_encode(['W', $t, microtime(true), 'warm-up', '']) . "\n", FILE_APPEND);
