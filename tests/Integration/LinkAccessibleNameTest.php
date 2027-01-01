<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;

/**
 * The accessible name of a link with a description (UAMS-Web/aether-page-builder#252): it starts with the text a
 * visitor sees (WCAG 2.5.3), and WordPress prints the text, a colon, then the description.
 *
 * @command  vendor/bin/pest tests/Integration/LinkAccessibleNameTest.php
 *
 * @param  array<string, mixed>  $scope
 */
function linkAccessibleName(array $scope): string
{
    return trim((string) Antlers::parse(
        '{{ partial:page_builder/components/link_accessible_name :name_text="text" :name_description="description" :name_fallback="fallback" }}',
        ['text' => null, 'description' => null, 'fallback' => null, ...$scope],
        true,
    ));
}

it('prints the text, a colon and the description', function (): void {
    expect(linkAccessibleName(['text' => 'Watch the Video', 'description' => 'Learn more about a rhinoplasty surgery']))
        ->toBe('Watch the Video: Learn more about a rhinoplasty surgery');
});

it('does not repeat the text when the description already starts with it', function (string $text, string $description): void {
    expect(linkAccessibleName(['text' => $text, 'description' => $description]))->toBe($description);
})->with([
    'the same case' => ['Watch the Video', 'Watch the Video about rhinoplasty'],
    'another case' => ['Watch the Video', 'watch the video about rhinoplasty'],
]);

it('keeps the name a link has without a description', function (?string $description): void {
    expect(linkAccessibleName(['text' => 'Watch the Video', 'description' => $description]))->toBe('Watch the Video')
        ->and(linkAccessibleName(['text' => 'Watch the Video', 'description' => $description, 'fallback' => 'Watch the Video, Surgery']))->toBe('Watch the Video, Surgery');
})->with([
    'none' => [null],
    'empty' => [''],
    'blank' => ['   '],
]);

it('prints the description alone for a link with no visible text', function (): void {
    expect(linkAccessibleName(['text' => '', 'description' => 'Learn more']))->toBe('Learn more');
});
