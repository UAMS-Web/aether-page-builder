<?php

declare(strict_types=1);

use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection;
use Statamic\Facades\Fieldset;
use Statamic\Facades\User;
use Statamic\Fields\Field;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * The fieldsets the add-on ships resolve, with their references to the shared host fieldsets served from stubs.
 *
 * @command  vendor/bin/pest tests/Integration/FieldsetsTest.php
 */

/**
 * The handles of the fieldsets in a directory.
 *
 * @param  string  $directory  A path relative to the repository root.
 * @return list<string> The handles, sorted.
 */
function fieldsetHandlesIn(string $directory): array
{
    $files = glob(__DIR__.'/../../'.$directory.'/*.yaml') ?: [];
    $handles = array_map(fn (string $file): string => basename($file, '.yaml'), $files);
    sort($handles);

    return $handles;
}

beforeEach(function (): void {
    // Serve the shared fieldsets from the stub copies, as the host application serves its own
    Fieldset::setDirectory(__DIR__.'/../fixtures/host-fieldsets');
});

it('ships the page builder fieldsets: 39 moved plus article_with_sets', function (): void {
    // Expect the page builder, the common block, article_with_sets, 23 blocks and 14 sets
    $handles = fieldsetHandlesIn('resources/fieldsets');
    expect($handles)->toHaveCount(40)
        ->and($handles)->toContain('page_builder', 'uamsweb_common_block', 'article_with_sets')
        ->and(array_filter($handles, fn (string $h): bool => str_starts_with($h, 'uamsweb_block_')))->toHaveCount(23)
        ->and(array_filter($handles, fn (string $h): bool => str_starts_with($h, 'uamsweb_set_')))->toHaveCount(14);
});

it('does not ship any of the 22 shared fieldsets', function (): void {
    // Expect the add-on to hold none of the host's shared library
    $shared = fieldsetHandlesIn('tests/fixtures/host-fieldsets');
    expect($shared)->toHaveCount(22)
        ->and(array_intersect($shared, fieldsetHandlesIn('resources/fieldsets')))->toBe([]);
});

it('resolves every shipped fieldset with every field and import', function (string $handle): void {
    // Load the fieldset by its namespaced handle and resolve each field's fieldtype
    $fieldset = Fieldset::find("aether-page-builder::{$handle}");
    if ($fieldset === null) {
        throw new RuntimeException("The fieldset '{$handle}' does not resolve.");
    }

    /** @var Illuminate\Support\Collection<string, Field> $fields */
    $fields = $fieldset->fields()->all();
    expect($fields)->not->toBeEmpty();
    foreach ($fields as $field) {
        expect($field->fieldtype())->not->toBeNull("A field of {$handle} has no fieldtype");
    }
})->with(fn (): array => fieldsetHandlesIn('resources/fieldsets'));

it('references each moved fieldset by its namespaced handle', function (): void {
    // Collect every import and field reference that names a shipped fieldset without the namespace
    $moved = fieldsetHandlesIn('resources/fieldsets');
    $unprefixed = [];
    foreach ($moved as $handle) {
        $text = (string) file_get_contents(__DIR__."/../../resources/fieldsets/{$handle}.yaml");
        preg_match_all('/^\s*(?:-\s+)?(?:import|field):\s*["\']?([A-Za-z0-9_]+)(?:\.[A-Za-z0-9_]+)?["\']?\s*$/m', $text, $matches);
        foreach ($matches[1] as $target) {
            if (in_array($target, $moved, true)) {
                $unprefixed[] = "{$handle} -> {$target}";
            }
        }
    }

    // Expect none, because an unprefixed one would resolve to a host copy
    expect($unprefixed)->toBe([]);
});

it('offers every registered block and set with every referenced field resolving', function (): void {
    // Create the collections the entries fields point at, which the host owns
    foreach (['calculators', 'knowledge_bases', 'logos_item_categories', 'logos_item_labels', 'people', 'post_categories', 'posts', 'reusable_content', 'tables'] as $handle) {
        Collection::make($handle)->save();
    }

    // Create the asset containers the assets fields point at, which the host owns
    foreach (['files', 'images'] as $handle) {
        /** @var Statamic\Assets\AssetContainer $container */
        $container = AssetContainer::make($handle);
        $container->disk('local');
        $container->save();
    }

    // Act as a super user, because the entries fieldtype builds its meta for the signed-in user
    /** @var Statamic\Auth\File\User $user */
    $user = User::make();
    $user->id('page-builder-test');
    $user->makeSuper();
    $this->actingAs($user);

    // Build both registry fields on the application registry the provider filled
    $blocks = new Field('page_builder', ['type' => 'aether_page_builder']);
    $sets = new Field('body', ['type' => 'aether_article_with_sets', 'buttons' => ['bold']]);

    // Expect the new-set meta, which builds each set's fields, to cover all of them
    /** @var array{new: array<string, array<string, mixed>>} $blockMetaAll */
    $blockMetaAll = $blocks->meta();
    $blockMeta = $blockMetaAll['new'];
    /** @var array{new: array<string, array<string, mixed>>} $setMetaAll */
    $setMetaAll = $sets->meta();
    $setMeta = $setMetaAll['new'];
    expect(array_keys($blockMeta))->toEqualCanonicalizing(app(BlockRegistry::class)->handles(BlockRegistry::BLOCK))
        ->and(array_keys($setMeta))->toEqualCanonicalizing(app(BlockRegistry::class)->handles(BlockRegistry::SET));
});
