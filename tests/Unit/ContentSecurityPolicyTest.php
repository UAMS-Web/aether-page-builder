<?php

declare(strict_types=1);

use UAMSWeb\Aether\PageBuilder\EmbeddedForms\ContentSecurityPolicy;

/**
 * Widening a policy adds the form's frame sources and takes nothing away.
 *
 * @command  vendor/bin/pest tests/Unit/ContentSecurityPolicyTest.php
 */
$frame = 'https://forms.example.org';

it('adds the frame source to the directive that governs it, and leaves scripts alone', function (string $policy, string $expected) use ($frame): void {
    expect(ContentSecurityPolicy::widen($policy, [$frame]))->toBe($expected);
})->with([
    'set' => [
        "default-src 'self'; frame-src 'self'; script-src 'self' 'nonce-x'",
        "default-src 'self'; frame-src 'self' {$frame}; script-src 'self' 'nonce-x'",
    ],
    'from the default' => [
        "default-src 'self' data:",
        "default-src 'self' data:; frame-src 'self' data: {$frame}",
    ],
    'from child-src ahead of the default' => [
        "default-src 'self'; child-src blob:",
        "default-src 'self'; child-src blob:; frame-src blob: {$frame}",
    ],
    "'none' replaced" => [
        "frame-src 'NONE'; script-src 'none'",
        "frame-src {$frame}; script-src 'none'",
    ],
    'source already there' => [
        "frame-src {$frame}",
        "frame-src {$frame}",
    ],
    'directive names in capitals, repeats, empty parts and stray spaces' => [
        "  Frame-Src   'self' ;; frame-src https://ignored.example ;",
        "frame-src 'self' {$frame}",
    ],
    'nothing restricted' => ["img-src 'self'", "img-src 'self'"],
]);

it('widens every policy of a header that holds two', function () use ($frame): void {
    expect(ContentSecurityPolicy::widen("frame-src 'self', frame-src 'none'", [$frame]))
        ->toBe("frame-src 'self' {$frame}, frame-src {$frame}");
});
