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

/**
 * The handles of the fields a fieldset holds, failing loudly when the fieldset does not resolve.
 *
 * @param  string  $handle  The fieldset handle, namespaced for an add-on fieldset.
 * @return list<string> The field handles, in the fieldset's order.
 */
function fieldHandlesOf(string $handle): array
{
    $fieldset = Fieldset::find($handle);
    if ($fieldset === null) {
        throw new RuntimeException("The fieldset '{$handle}' does not resolve.");
    }

    return array_values($fieldset->fields()->all()->keys()->all());
}

beforeEach(function (): void {
    // Serve the shared fieldsets from the stub copies, as the host application serves its own
    Fieldset::setDirectory(__DIR__.'/../fixtures/host-fieldsets');
});

/**
 * The 10 fields only page builder content uses, by the shared fieldset the host served them from.
 *
 * @var array<string, list<string>>
 */
const MOVED_SHARED_FIELDS = [
    'uamsweb_common' => ['align_image', 'form', 'files', 'import_wordpress_notes'],
    'uamsweb_common_contact' => ['sms_phone_type_group_required'],
    'uamsweb_common_images' => ['portrait', 'portrait_wide', 'image_1920x1080', 'image_1920x960', 'image_455x256'],
];

it('ships the page builder fieldsets: 25 moved, article_with_sets, 3 holding the moved shared fields, 2 embedded form blocks and the timeline block', function (): void {
    // Expect the page builder, the common block, article_with_sets, 18 blocks, 8 sets and the 3 shared-field fieldsets
    $handles = fieldsetHandlesIn('resources/fieldsets');
    expect($handles)->toHaveCount(32)
        ->and($handles)->toContain('page_builder', 'uamsweb_common_block', 'article_with_sets', ...array_keys(MOVED_SHARED_FIELDS))
        ->and(array_filter($handles, fn (string $h): bool => str_starts_with($h, 'uamsweb_block_')))->toHaveCount(18)
        ->and(array_filter($handles, fn (string $h): bool => str_starts_with($h, 'uamsweb_set_')))->toHaveCount(8);
});

it('ships only the 10 moved fields of the shared library, under their unchanged handles', function (): void {
    // Expect the three same-named fieldsets to hold exactly the listed fields, and none of the other 14 stubs to exist here
    $shared = fieldsetHandlesIn('tests/fixtures/host-fieldsets');
    expect($shared)->toHaveCount(17)
        ->and(array_values(array_intersect($shared, fieldsetHandlesIn('resources/fieldsets'))))->toBe(array_keys(MOVED_SHARED_FIELDS));

    foreach (MOVED_SHARED_FIELDS as $handle => $fields) {
        expect(fieldHandlesOf("aether-page-builder::{$handle}"))->toBe($fields);
    }
});

it('no longer finds the 10 moved fields in the host copies of the shared fieldsets', function (): void {
    // Expect the host stubs to be as the host is after the fields are deleted, so every reference resolves through the add-on
    foreach (MOVED_SHARED_FIELDS as $handle => $fields) {
        expect(array_intersect($fields, fieldHandlesOf($handle)))->toBe([]);
    }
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

it('references each moved fieldset and each moved shared field by its namespaced handle', function (): void {
    // Collect every import and field reference that would resolve to a host copy of something this add-on ships
    $moved = array_diff(fieldsetHandlesIn('resources/fieldsets'), array_keys(MOVED_SHARED_FIELDS));
    $unprefixed = [];
    foreach (fieldsetHandlesIn('resources/fieldsets') as $handle) {
        $text = (string) file_get_contents(__DIR__."/../../resources/fieldsets/{$handle}.yaml");
        preg_match_all('/^\s*(?:-\s+)?(?:import|field):\s*["\']?([A-Za-z0-9_]+)(?:\.([A-Za-z0-9_]+))?["\']?\s*$/m', $text, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $target = $match[1];
            $field = $match[2] ?? null;
            $isMovedFieldset = in_array($target, $moved, true);
            $isMovedField = $field !== null && in_array($field, MOVED_SHARED_FIELDS[$target] ?? [], true);
            if ($isMovedFieldset || $isMovedField) {
                $unprefixed[] = "{$handle} -> {$target}".($field === null ? '' : ".{$field}");
            }
        }
    }

    // Expect none, because an unprefixed one would resolve to a host copy
    expect($unprefixed)->toBe([]);
});

/**
 * The shared fieldsets that `aether-shared` serves, which the add-on reads with the `aether-shared::` namespace.
 *
 * @var list<string>
 */
const SHARED_FIELDSETS = [
    'uamsweb_common', 'uamsweb_common_address', 'uamsweb_common_block_footer_link', 'uamsweb_common_contact',
    'uamsweb_common_fad', 'uamsweb_common_fad_hours', 'uamsweb_common_images', 'uamsweb_common_link',
    'uamsweb_common_map', 'uamsweb_common_video', 'uamsweb_post_creator', 'uamsweb_post_creator_roles_all',
    'uamsweb_post_creator_roles_video', 'uamsweb_post_creator_video', 'uamsweb_post_settings',
    'uamsweb_post_video_segment', 'uamsweb_video_caption', 'uamsweb_audio_segment_local_file',
];

/**
 * The expression that finds a reference to a shared fieldset with no namespace.
 */
function unprefixedSharedReference(): string
{
    return '/^\s*(?:-\s+)?(?:field|import):\s*[\'"]?('.implode('|', SHARED_FIELDSETS).')(?:\.[A-Za-z0-9_]+)?[\'"]?\s*$/m';
}

it('finds an unprefixed shared reference and not a namespaced one', function (): void {
    // Expect the expression to match the shapes it must find, and to pass over the namespaced form
    $pattern = unprefixedSharedReference();
    expect(preg_match($pattern, "    field: uamsweb_common.true_false\n"))->toBe(1)
        ->and(preg_match($pattern, "    import: uamsweb_video_caption\n"))->toBe(1)
        ->and(preg_match($pattern, "    field: aether-shared::uamsweb_common.true_false\n"))->toBe(0)
        ->and(preg_match($pattern, "    field: aether-page-builder::uamsweb_common.form\n"))->toBe(0);
});

it('leaves no reference to a shared fieldset with no namespace', function (): void {
    // Collect the references the shipped fieldsets make to a shared fieldset without the namespace
    $found = [];
    foreach (glob(__DIR__.'/../../resources/fieldsets/*.yaml') ?: [] as $file) {
        $text = (string) file_get_contents($file);
        preg_match_all(unprefixedSharedReference(), $text, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $found[] = basename($file).': '.trim($match[0]);
        }
    }
    sort($found);

    // Expect none, because the only two were in the Find-a-Doc fieldsets that `aether-clinical` now serves
    expect($found)->toBe([]);
});

it('reads each shared field through aether-shared, with the fieldset, the field and its type resolving', function (): void {
    // Collect every namespaced reference the shipped fieldsets make
    $references = [];
    foreach (glob(__DIR__.'/../../resources/fieldsets/*.yaml') ?: [] as $file) {
        $text = (string) file_get_contents($file);
        preg_match_all('/^\s*(?:-\s+)?(field|import):\s*aether-shared::([A-Za-z0-9_]+)(?:\.([A-Za-z0-9_]+))?\s*$/m', $text, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $references[] = [basename($file), $match[1], $match[2], $match[3] ?? ''];
        }
    }

    // Expect the 87 references that remain, all of them single fields
    expect($references)->toHaveCount(87)
        ->and(array_filter($references, fn (array $r): bool => $r[1] === 'import'))->toHaveCount(0);

    // Expect each one to resolve to a fieldset, and each single field to a field with a type
    foreach ($references as [$file, $kind, $handle, $field]) {
        $fieldset = Fieldset::find("aether-shared::{$handle}");
        if ($fieldset === null) {
            throw new RuntimeException("{$file} reads 'aether-shared::{$handle}', which does not resolve.");
        }

        $fields = $fieldset->fields()->all();
        expect($fields)->not->toBeEmpty();
        if ($kind === 'field') {
            $resolved = $fields->get($field);
            if (! $resolved instanceof Field) {
                throw new RuntimeException("{$file} reads {$handle}.{$field}, which the fieldset does not hold.");
            }

            expect($resolved->type())->toBeString()->not->toBeEmpty();
        }
    }
});

it('offers every registered block and set with every referenced field resolving', function (): void {
    // Create the collections the entries fields point at, which the host owns
    foreach (['calculators', 'clinical_conditions', 'clinical_expertise', 'clinical_locations', 'clinical_resources', 'clinical_services', 'clinical_specializations', 'people', 'subject_matter'] as $handle) {
        Collection::make($handle)->save();
    }

    // Create the asset containers the assets fields point at, which the host owns
    foreach (['audio', 'captions', 'files', 'images', 'logos', 'portraits', 'portraits_wide'] as $handle) {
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

it('asks an editor for the body of a call to action and of a stacked item, which both print without one', function (): void {
    $bar = Fieldset::find('aether-page-builder::uamsweb_block_cta')?->fields()->all()->get('body');
    $items = Fieldset::find('aether-page-builder::uamsweb_block_stacked')?->fields()->all()->get('items');
    expect($bar)->toBeInstanceOf(Field::class)
        ->and($items)->toBeInstanceOf(Field::class);
    if (! $bar instanceof Field || ! $items instanceof Field) {
        return;
    }

    $itemFields = data_get($items->config(), 'sets.new_set_group.sets.new_set.fields');
    $itemBody = collect(is_array($itemFields) ? $itemFields : [])->firstWhere('handle', 'body');

    expect($bar->isRequired())->toBeTrue()
        ->and(data_get($itemBody, 'field.validate'))->toContain('required');
});
