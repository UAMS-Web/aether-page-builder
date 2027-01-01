<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use UAMSWeb\Aether\PageBuilder\Modifiers\SafeButtonUrl;

/**
 * The block links print the data attributes WordPress prints (UAMS-Web/aether-page-builder#253).
 *
 * @command  vendor/bin/pest tests/Integration/BlockDataAttributesTest.php
 *
 * @param  array<string, mixed>  $scope
 */
function dataAttributeMarkup(string $partial, array $scope): string
{
    SafeButtonUrl::register();

    return trim((string) preg_replace('/\s+/', ' ', (string) Antlers::parse('{{ partial:page_builder/components/'.$partial.' }}', $scope, true)));
}

it('prints the block heading as data-moduletitle on a link, from the block context or from the block fields', function (string $partial, array $fields): void {
    /** @var array<string, mixed> $fields */
    $fromContext = dataAttributeMarkup($partial, [...$fields, 'block' => ['block_heading' => 'Neurofibromatosis Clinic']]);
    $fromFields = dataAttributeMarkup($partial, [...$fields, 'block_heading' => 'Neurofibromatosis Clinic']);

    expect($fromContext)->toContain('data-moduletitle="Neurofibromatosis Clinic"')
        ->and($fromFields)->toContain('data-moduletitle="Neurofibromatosis Clinic"');
})->with([
    'button' => ['item_button', ['button_text' => 'Learn more', 'button_url' => '/more']],
    'phone' => ['item_tel', ['phone' => '501-555-0100']],
    'email' => ['item_email', ['email_address' => 'hello@example.com']],
]);

it('prints no data-moduletitle on the more link, and keeps it on the same button elsewhere', function (): void {
    $scope = ['more_query' => true, 'more_heading' => 'More', 'more_button_text' => 'See all', 'more_button_url' => '/all', 'block' => ['block_heading' => 'Resources']];

    expect(dataAttributeMarkup('block_more', $scope))->not->toContain('data-moduletitle')
        ->and(dataAttributeMarkup('item_button', ['button_text' => 'See all', 'button_url' => '/all', 'block' => ['block_heading' => 'Resources']]))->toContain('data-moduletitle="Resources"');
});
