<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Statamic\Facades\Antlers;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Fields;

/**
 * The Timeline block lists its items in the editor's order, and prints nothing when it has none (UAMS-Web/uams-statamic#69).
 *
 * @command  vendor/bin/pest tests/Integration/TimelineBlockViewTest.php
 */
beforeEach(function (): void {
    // Serve the shared fieldsets from the stub copies, as the host application serves its own
    Fieldset::setDirectory(__DIR__.'/../fixtures/host-fieldsets');
});

/**
 * One timeline item.
 *
 * @param  string|null  $label  The date or label.
 * @param  string|null  $heading  The heading.
 * @param  string|null  $body  The description, as the HTML Bard gives.
 * @return array{type: string, label: string|null, heading: string|null, body: string|null} The item.
 */
function timelineItem(?string $label, ?string $heading, ?string $body = null): array
{
    return ['type' => 'item', 'label' => $label, 'heading' => $heading, 'body' => $body];
}

/**
 * Render the block.
 *
 * @param  array<string, mixed>  $overrides  Fields that replace the defaults, such as the items.
 * @return string The rendered markup, trimmed, with each run of white space as one space.
 */
function renderTimeline(array $overrides): string
{
    $scope = array_merge([
        'id' => 'history',
        'block_heading' => 'Our History',
        'background_color' => 'bg-auto',
        'items' => [],
    ], $overrides);

    // The host names the current block `block`, which the shared header reads the heading from
    $scope['block'] = $scope;
    $markup = (string) Antlers::parse('{{ partial:page_builder/uamsweb_block_timeline }}', $scope, true);

    return trim((string) preg_replace('/\s+/', ' ', $markup));
}

/**
 * The fields a save of the block is refused for.
 *
 * @param  array<string, mixed>  $values  The block's values.
 * @return list<int|string> The paths of the fields.
 */
function timelineRefused(array $values): array
{
    /** @var Fields $fields */
    $fields = (new Fields([['import' => 'aether-page-builder::uamsweb_block_timeline']]))->addValues($values);

    try {
        $fields->validate();
    } catch (ValidationException $validationException) {
        return array_keys($validationException->errors());
    }

    return [];
}

it('lists each item with its label, heading and body, in the order given', function (): void {
    // Give the items out of date order, so a sort would show
    $out = renderTimeline(['items' => [
        timelineItem('1945', 'Second milestone', '<p>What <em>happened</em> next.</p>'),
        timelineItem('1879', 'First milestone'),
    ]]);

    // The heading's last space is a non-breaking one, which the shared header adds
    expect($out)->toContain('Our&nbsp;History')
        ->and($out)->toContain('<ol class="list-unstyled" role="list"> '
            .'<li> <h3>Second milestone</h3> <p><strong>1945</strong></p> <p>What <em>happened</em> next.</p> </li> '
            .'<li> <h3>First milestone</h3> <p><strong>1879</strong></p> </li> </ol>');
});

it('prints nothing when there is nothing to list', function (array $overrides): void {
    /** @var array<string, mixed> $overrides */
    expect(renderTimeline($overrides))->toBe('');
})->with([
    'no items' => [['items' => []]],
    'an unset list' => [['items' => null]],
    'only an incomplete item' => [['items' => [timelineItem('1879', null, '<p>Text</p>')]]],
    'no block heading' => [['block_heading' => null, 'items' => [timelineItem('1879', 'First milestone')]]],
]);

it('leaves out an item with no label or no heading, and keeps the rest', function (): void {
    // Put an incomplete item on each side of the complete one
    $out = renderTimeline(['items' => [
        timelineItem(null, 'No label'),
        timelineItem('1879', 'First milestone'),
        timelineItem('1945', null, '<p>No heading</p>'),
    ]]);

    expect(substr_count($out, '<li>'))->toBe(1)
        ->and($out)->toContain('First milestone')
        ->and($out)->not->toContain('No label')
        ->and($out)->not->toContain('No heading');
});

it('escapes markup typed in the description, a label or an item heading', function (): void {
    $out = renderTimeline([
        'block_description' => '<b>From</b> 1879',
        'items' => [timelineItem('<svg/onload=x>', '<img src=x>')],
    ]);

    expect($out)->toContain('<h3>&lt;img src=x&gt;</h3>')
        ->and($out)->toContain('<strong>&lt;svg/onload=x&gt;</strong>')
        ->and($out)->toContain('<p>&lt;b&gt;From&lt;/b&gt;')
        ->and($out)->not->toContain('<b>');
});

it('refuses to save a block with no items, or an item with no label or heading', function (): void {
    $block = ['block_heading' => 'Our History', 'hide_block_heading' => false, 'background_color' => 'bg-auto'];

    expect(timelineRefused($block + ['items' => []]))->toBe(['items'])
        ->and(timelineRefused($block + ['items' => [['id' => 'a', 'type' => 'item', 'enabled' => true]]]))->toBe(['items.0.label', 'items.0.heading'])
        ->and(timelineRefused($block + ['items' => [['id' => 'a', 'type' => 'item', 'enabled' => true, 'label' => '1879', 'heading' => 'First milestone']]]))->toBe([]);
});
