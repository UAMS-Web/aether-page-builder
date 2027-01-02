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
        '{{ partial:page_builder/components/link_accessible_name :name_text="text" :name_description="description" }}',
        ['text' => null, 'description' => null, ...$scope],
        true,
    ));
}

it('prints the text, a colon and the description', function (): void {
    expect(linkAccessibleName(['text' => 'Watch the Video', 'description' => 'Learn more about a rhinoplasty surgery']))
        ->toBe('Watch the Video: Learn more about a rhinoplasty surgery');
});

it('does not repeat the text when the description already contains it', function (string $text, string $description): void {
    expect(linkAccessibleName(['text' => $text, 'description' => $description]))->toBe($description);
})->with([
    'the same case' => ['Watch the Video', 'Watch the Video about rhinoplasty'],
    'another case' => ['Watch the Video', 'watch the video about rhinoplasty'],
    'not at the start' => ['MyChart', 'Learn more about mychart'],
]);

it('names a link without a description by its text', function (?string $description): void {
    expect(linkAccessibleName(['text' => 'Watch the Video', 'description' => $description]))->toBe('Watch the Video');
})->with([
    'none' => [null],
    'empty' => [''],
    'blank' => ['   '],
]);

it('prints the description alone for a link with no visible text', function (): void {
    expect(linkAccessibleName(['text' => '', 'description' => 'Learn more']))->toBe('Learn more');
});

it('does not read a text that is also the name of a field as that field', function (): void {
    expect(linkAccessibleName(['text' => 'Title', 'description' => 'Open the surgery page', 'title' => 'surgery']))
        ->toBe('Title: Open the surgery page');
});
