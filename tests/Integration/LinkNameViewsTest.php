<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Modifiers\Modifier;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\PageBuilder\Modifiers\SafeButtonUrl;

final class LinkNameViewsGlide extends Tags
{
    public function index(): string
    {
        return '/test-image';
    }
}

/**
 * Stands in for the host's `safe_count` modifier, which these templates use and this package does not ship.
 */
final class LinkNameViewsSafeCount extends Modifier
{
    public function index(mixed $value): int
    {
        return is_countable($value) ? count($value) : 0;
    }
}

/**
 * The accessible name of every block link that can carry a description starts with the text a visitor sees
 * (UAMS-Web/aether-page-builder#252, WCAG 2.5.3).
 *
 * @command  vendor/bin/pest tests/Integration/LinkNameViewsTest.php
 *
 * @param  array<string, mixed>  $scope
 */
function linkNameMarkup(string $partial, array $scope): string
{
    foreach (['statamic.tags' => ['glide', LinkNameViewsGlide::class], 'statamic.modifiers' => ['safe_count', LinkNameViewsSafeCount::class]] as $binding => [$handle, $class]) {
        app($binding)->put($handle, $class);
    }

    SafeButtonUrl::register();

    return (string) Antlers::parse('{{ partial:page_builder/'.$partial.' }}', $scope, true);
}

/**
 * The aria-label values in the markup, in order.
 *
 * @return list<string>
 */
function linkNameLabels(string $markup): array
{
    preg_match_all('/<a\b[^>]*\baria-label="([^"]*)"/', $markup, $matches);

    return $matches[1];
}

it('names a button by its text and description, and by its text without a description', function (): void {
    $described = linkNameMarkup('components/item_button', ['button_text' => 'Watch the Video', 'button_url' => '/video', 'button_link_description' => 'Learn more about a rhinoplasty surgery']);
    $plain = linkNameMarkup('components/item_button', ['button_text' => 'Watch the Video', 'button_url' => '/video', 'heading' => 'Rhinoplasty']);
    $repeated = linkNameMarkup('components/item_button', ['button_text' => 'Watch the Video', 'button_url' => '/video', 'button_link_description' => 'Watch the Video about surgery']);

    expect(linkNameLabels($described))->toBe(['Watch the Video: Learn more about a rhinoplasty surgery'])
        ->and(linkNameLabels($plain))->toBe(['Watch the Video'])
        ->and(linkNameLabels($repeated))->toBe(['Watch the Video about surgery']);
});

it('names the more button by its text and description', function (): void {
    $scope = ['block' => ['block_heading' => 'Surgery'], 'more_query' => true, 'more_heading' => 'More', 'more_button_text' => 'See all', 'more_button_url' => '/all'];

    expect(linkNameLabels(linkNameMarkup('components/block_more', [...$scope, 'more_button_link_description' => 'every surgery we offer'])))->toBe(['See all: every surgery we offer'])
        ->and(linkNameLabels(linkNameMarkup('components/block_more', $scope)))->toBe(['See all']);
});

it('names an action bar button by its text and description', function (): void {
    $item = static fn (string $n, ?string $description): array => [
        'heading' => 'Heading '.$n, 'body' => 'Body '.$n, 'button_text' => 'Button '.$n, 'button_url' => '/'.$n, 'button_link_description' => $description,
    ];
    $markup = linkNameMarkup('uamsweb_block_action_bar', [
        'block_heading' => 'Actions',
        'background_color' => 'bg-auto',
        'items' => [$item('1', 'Learn more'), $item('2', null), $item('3', 'Button 3 in full')],
    ]);

    expect(linkNameLabels($markup))->toContain('Button 1: Learn more')
        ->toContain('Button 2')
        ->toContain('Button 3 in full')
        ->not->toContain('Learn more');
});

it('names a side by side link by its text and description', function (): void {
    $markup = linkNameMarkup('uamsweb_block_image_side_by_side', [
        'text_layout' => 'link-list',
        'block' => ['block_heading' => 'Resources'],
        'block_heading' => 'Resources',
        'background_color' => 'bg-auto',
        'image' => ['url' => '/x.jpg'],
        'image_crop' => 'top',
        'image_anchor' => 'right',
        'image_position' => 'left',
        'body_link_list' => 'Start here.',
        'link_list' => [
            ['text' => 'Training', 'url' => '/training', 'description' => 'Open the training page'],
            ['text' => 'Handbook', 'url' => '/handbook'],
            ['text' => 'Benefits', 'url' => '/benefits', 'description' => 'What the plan covers'],
        ],
    ]);

    expect(linkNameLabels($markup))->toBe(['Open the training page', 'Handbook', 'Benefits: What the plan covers']);
});
