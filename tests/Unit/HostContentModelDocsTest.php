<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

/**
 * The README lists every asset container and collection a shipped fieldset names, so a host knows what to add
 * before an `aether_page_builder` field opens (UAMS-Web/aether-page-builder#178).
 *
 * @command  vendor/bin/pest tests/Unit/HostContentModelDocsTest.php
 */

/**
 * The asset containers and collections a parsed fieldset names, at any depth.
 *
 * @param  mixed  $node  A parsed YAML value.
 * @return array{containers: list<string>, collections: list<string>} The handles found, each once and sorted.
 */
function namedHostHandles(mixed $node): array
{
    $containers = [];
    $collections = [];
    $walk = function (mixed $value) use (&$walk, &$containers, &$collections): void {
        // Visit only arrays, which is where a key can name a container or collections
        if (! is_array($value)) {
            return;
        }

        foreach ($value as $key => $child) {
            // Take a container handle, and each collection handle of a list
            if ($key === 'container' && is_string($child)) {
                $containers[] = $child;
            }

            if ($key === 'collections' && is_array($child)) {
                foreach ($child as $handle) {
                    if (is_string($handle)) {
                        $collections[] = $handle;
                    }
                }
            }

            $walk($child);
        }
    };
    $walk($node);

    $containers = array_values(array_unique($containers));
    $collections = array_values(array_unique($collections));
    sort($containers);
    sort($collections);

    return ['containers' => $containers, 'collections' => $collections];
}

/**
 * The handles of a list that a text does not show in backticks.
 *
 * @param  list<string>  $handles  The handles to look for.
 * @param  string  $text  The text to read.
 * @return list<string> The handles with no backticked mention.
 */
function handlesMissingFrom(array $handles, string $text): array
{
    return array_values(array_filter($handles, fn (string $handle): bool => ! str_contains($text, "`{$handle}`")));
}

/**
 * The README section on what the host needs.
 *
 * @return string The section's text.
 */
function hostNeedsSection(): string
{
    $readme = (string) file_get_contents(__DIR__.'/../../README.md');
    $start = strpos($readme, '## What the host needs before the field opens');
    if ($start === false) {
        throw new RuntimeException('The README has no section on what the host needs.');
    }

    $end = strpos($readme, "\n## ", $start + 1);

    return substr($readme, $start, $end === false ? null : $end - $start);
}

/**
 * The handles every shipped fieldset names.
 *
 * @return array{containers: list<string>, collections: list<string>} The handles found.
 */
function shippedFieldsetHandles(): array
{
    $files = glob(__DIR__.'/../../resources/fieldsets/*.yaml');
    if ($files === false || $files === []) {
        throw new RuntimeException('No shipped fieldsets were found.');
    }

    $parsed = [];
    foreach ($files as $file) {
        $parsed[] = Yaml::parseFile($file);
    }

    return namedHostHandles($parsed);
}

it('finds the containers and collections a fieldset names, at any depth', function (): void {
    // Expect a nested container and a collections list to be found, and a plain string key to be ignored
    $found = namedHostHandles([
        ['fields' => [['field' => ['type' => 'assets', 'container' => 'images']]]],
        ['field' => ['type' => 'entries', 'collections' => ['people', 'calculators']]],
        ['field' => ['display' => 'container', 'instructions' => 'collections']],
    ]);

    expect($found)->toBe(['containers' => ['images'], 'collections' => ['calculators', 'people']]);
});

it('finds a handle missing from a text, and none in a text that lists them', function (): void {
    // Expect the control to report a handle the text lacks, so a clean answer below means something
    expect(handlesMissingFrom(['images', 'files'], 'Needs `images` only.'))->toBe(['files'])
        ->and(handlesMissingFrom(['images'], 'Needs `images`.'))->toBe([]);
});

it('reads containers and collections out of the shipped fieldsets', function (): void {
    // Expect the handles the add-on is known to name, so the next test cannot pass over an empty read
    $found = shippedFieldsetHandles();

    expect($found['containers'])->toContain('files', 'images', 'portraits', 'portraits_wide')
        ->and($found['collections'])->toContain('calculators', 'people');
});

it('lists in the README every container and collection a shipped fieldset names', function (): void {
    $found = shippedFieldsetHandles();
    $section = hostNeedsSection();

    // Expect nothing the fieldsets name to be left out of the section
    expect(handlesMissingFrom($found['containers'], $section))->toBe([])
        ->and(handlesMissingFrom($found['collections'], $section))->toBe([]);
});
