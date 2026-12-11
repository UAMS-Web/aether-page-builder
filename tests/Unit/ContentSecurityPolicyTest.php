<?php

declare(strict_types=1);

use UAMSWeb\Aether\PageBuilder\EmbeddedForms\ContentSecurityPolicy;

/**
 * Widening a policy adds the form's sources and takes nothing away.
 *
 * @command  vendor/bin/pest tests/Unit/ContentSecurityPolicyTest.php
 */
$frame = 'https://forms.example.org';
$script = 'https://cdn.example.net/resizer.js';

it('adds the sources to the directives that govern them', function (string $policy, string $expected) use ($frame, $script): void {
    expect(ContentSecurityPolicy::widen($policy, [$frame], $script))->toBe($expected);
})->with([
    'both set' => [
        "default-src 'self'; frame-src 'self'; script-src 'self' 'nonce-x'",
        "default-src 'self'; frame-src 'self' {$frame}; script-src 'self' 'nonce-x' {$script}",
    ],
    'both from the default' => [
        "default-src 'self' data:",
        "default-src 'self' data:; frame-src 'self' data: {$frame}; script-src 'self' data: {$script}",
    ],
    'a frame from child-src ahead of the default' => [
        "default-src 'self'; child-src blob:",
        "default-src 'self'; child-src blob:; frame-src blob: {$frame}; script-src 'self' {$script}",
    ],
    'a script element directive ahead of script-src' => [
        "script-src 'self'; script-src-elem 'self'",
        "script-src 'self'; script-src-elem 'self' {$script}",
    ],
    "'none' replaced" => [
        "frame-src 'NONE'; script-src 'none'",
        "frame-src {$frame}; script-src {$script}",
    ],
    'sources already there' => [
        "frame-src {$frame}; script-src {$script}",
        "frame-src {$frame}; script-src {$script}",
    ],
    'directive names in capitals, repeats, empty parts and stray spaces' => [
        "  Frame-Src   'self' ;; frame-src https://ignored.example ;",
        "frame-src 'self' {$frame}",
    ],
    'nothing restricted' => ["img-src 'self'", "img-src 'self'"],
]);

it('widens every policy of a header that holds two', function () use ($frame): void {
    expect(ContentSecurityPolicy::widen("frame-src 'self', frame-src 'none'", [$frame], null))
        ->toBe("frame-src 'self' {$frame}, frame-src {$frame}");
});

it('leaves scripts alone without a script to add', function () use ($frame): void {
    expect(ContentSecurityPolicy::widen("script-src 'self'; frame-src 'self'", [$frame], null))
        ->toBe("script-src 'self'; frame-src 'self' {$frame}");
});
