<?php

declare(strict_types=1);

use UAMSWeb\Aether\PageBuilder\EmbeddedForms\Origins;

/**
 * The origin rules of the Embedded Form blocks, carried over from the WordPress plugin.
 *
 * @command  vendor/bin/pest tests/Unit/OriginsTest.php
 */
it('reads the origin of an https address or a bare host', function (string $url, string $origin): void {
    expect(Origins::originOf($url))->toBe($origin);
})->with([
    'bare host' => ['forms.example.org', 'https://forms.example.org'],
    'path, query and fragment dropped' => ['https://forms.example.org/a?b=1#c', 'https://forms.example.org'],
    'upper case and spaces' => ['  HTTPS://Forms.Example.ORG/X  ', 'https://forms.example.org'],
    'default port dropped' => ['https://forms.example.org:443/a', 'https://forms.example.org'],
    'other port kept' => ['https://forms.example.org:8443', 'https://forms.example.org:8443'],
]);

it('refuses an address that is not a plain https one', function (string $url): void {
    expect(Origins::originOf($url))->toBeNull();
})->with([
    'empty' => [''],
    'http' => ['http://forms.example.org'],
    'script' => ['javascript://forms.example.org/'],
    'user' => ['https://someone@forms.example.org'],
    'password only' => ['https://:secret@forms.example.org'],
    'backslash before an at sign' => ['https://evil.example\\@forms.example.org'],
    'backslash in the host' => ['https://forms.example.org\\.evil.example'],
    'tab in the host' => ["https://forms.example.org\t.evil.example"],
    'encoded host' => ['https://forms%2eexample.org'],
    'unparseable' => ['https://:80'],
]);

it('keeps the distinct https origins of a saved list', function (): void {
    expect(Origins::parseList(['forms.example.org', 'https://forms.example.org/x', 'http://no.example', 7, "a.example, b.example\nc.example", '']))
        ->toBe(['https://forms.example.org', 'https://a.example', 'https://b.example', 'https://c.example']);
});

it('allows only an absolute address on a listed origin', function (string $url, ?string $expected): void {
    expect(Origins::allowedOrigin($url, ['https://forms.example.org']))->toBe($expected);
})->with([
    'listed' => ['https://forms.example.org/one', 'https://forms.example.org'],
    'bare host' => ['forms.example.org/one', null],
    'other host' => ['https://forms.example.org.evil.example/one', null],
    'subdomain' => ['https://a.forms.example.org/one', null],
    'other port' => ['https://forms.example.org:8443/one', null],
    'http' => ['http://forms.example.org/one', null],
]);

it('adds the embedded flag and keeps the query string and fragment', function (string $url, string $expected): void {
    expect(Origins::embedUrl($url))->toBe($expected);
})->with([
    'no query' => ['https://f.example/a', 'https://f.example/a?embedded'],
    'query' => [' https://f.example/a?x=1 ', 'https://f.example/a?x=1&embedded'],
    'ends with a question mark' => ['https://f.example/a?', 'https://f.example/a?embedded'],
    'ends with an ampersand' => ['https://f.example/a?x=1&', 'https://f.example/a?x=1&embedded'],
    'fragment' => ['https://f.example/a?x=1#top', 'https://f.example/a?x=1&embedded#top'],
    'already embedded' => ['https://f.example/a?embedded=0#top', 'https://f.example/a?embedded=0#top'],
]);
