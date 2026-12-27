<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use UAMSWeb\Aether\PageBuilder\BlockAnchor;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\PageBuilder\Fieldtypes\PageBuilder;
use UAMSWeb\Aether\PageBuilder\Rules\UniqueBlockAnchor;

covers(BlockAnchor::class, UniqueBlockAnchor::class, PageBuilder::class);

/**
 * Every page builder block takes an optional anchor, which is refused on save when it is unusable or taken.
 *
 * @command  vendor/bin/pest tests/Integration/BlockAnchorTest.php
 */
beforeEach(function (): void {
    // Offer two blocks and a Bard set, as add-ons' providers would
    $registry = new BlockRegistry;
    app()->instance(BlockRegistry::class, $registry);
    $registry->registerBlock('hero', 'x::hero', ['group' => 'text']);
    $registry->registerBlock('cta', 'x::cta');
    $registry->registerSet('quote', 'x::quote');
    Fieldset::addNamespace('x', __DIR__.'/../fixtures/fieldsets');
    config(['aether-page-builder.blocks.disabled' => [], 'aether-page-builder.sets.disabled' => []]);
});

/**
 * The messages saving a page builder gives, by the path of the field that failed.
 *
 * @param  list<array<string, mixed>>  $blocks  The blocks' values.
 * @return array<string, list<string>> The messages.
 */
function anchorErrors(array $blocks): array
{
    $rows = [];
    foreach ($blocks as $index => $block) {
        $rows[] = $block + ['id' => "row-{$index}", 'type' => 'hero', 'enabled' => true];
    }

    /** @var Fields $fields */
    $fields = new Fields([['handle' => 'page_builder', 'field' => ['type' => 'aether_page_builder']]])->addValues(['page_builder' => $rows]);

    try {
        $fields->validate();
    } catch (ValidationException $validationException) {
        /** @var array<string, list<string>> $errors */
        $errors = $validationException->errors();

        return $errors;
    }

    return [];
}

it('turns the text an editor types into an id, or refuses it', function (mixed $typed, ?string $id): void {
    expect(BlockAnchor::id($typed))->toBe($id);
})->with([
    'words' => ['Visiting Hours', 'visiting-hours'],
    'an id already' => ['visiting-hours', 'visiting-hours'],
    'a number after a letter' => ['level-2', 'level-2'],
    'markup' => ['"><script>', 'script'],
    'a digit first' => ['2026 events', null],
    'an automatic id' => ['Module-abc', null],
    'the word module alone' => ['module', 'module'],
    'punctuation only' => ['!!!', null],
    'nothing' => [null, null],
    'not text' => [['a'], null],
]);

it('gives every block the anchor field after its own fields, in every group', function (): void {
    /** @var PageBuilder $fieldtype */
    $fieldtype = new Field('page_builder', ['type' => 'aether_page_builder'])->fieldtype();

    foreach (['hero', 'cta'] as $handle) {
        /** @var Fields $fields */
        $fields = $fieldtype->fields($handle);
        expect($fields->all()->keys()->all())->toBe(['text', 'block_anchor']);
    }
});

it('leaves the registry answering with what was registered', function (): void {
    expect(app(BlockRegistry::class)->grouped(BlockRegistry::BLOCK)['text'])
        ->toHaveKey('sets.hero.fields', [['import' => 'x::hero']]);
});

it('saves blocks with no anchor, or with different ones', function (): void {
    expect(anchorErrors([[], [], ['block_anchor' => null], ['block_anchor' => 'one'], ['block_anchor' => 'two']]))->toBe([]);
});

it('refuses an anchor that gives no usable id, saying why', function (): void {
    $errors = anchorErrors([['block_anchor' => '2026']]);

    expect($errors)->toBe(['page_builder.0.block_anchor' => ['This anchor cannot be used: it must start with a letter and must not start with "module-".']]);
});

it('refuses the same anchor on two blocks, naming it on both', function (): void {
    $errors = anchorErrors([['block_anchor' => 'Visiting Hours'], [], ['block_anchor' => 'visiting-hours', 'type' => 'cta']]);

    expect(array_keys($errors))->toBe(['page_builder.0.block_anchor', 'page_builder.2.block_anchor'])
        ->and($errors['page_builder.2.block_anchor'][0])->toContain('"visiting-hours" is already used');
});

it("refuses an anchor equal to the id of another block's heading", function (): void {
    expect(array_keys(anchorErrors([['block_anchor' => 'hours'], ['block_anchor' => 'hours-title']])))
        ->toBe(['page_builder.1.block_anchor']);
});

it('compares blocks that do not say whether they are on', function (): void {
    // Call the rule itself, because the helper above turns every block on
    $messages = [];
    new UniqueBlockAnchor()
        ->setData(['page_builder' => [['block_anchor' => 'hours'], ['block_anchor' => 'hours']]])
        ->validate('page_builder.1.block_anchor', 'hours', function (string $message) use (&$messages): void {
            $messages[] = $message;
        });

    expect($messages)->toBe(['The anchor "hours" is already used by another block on this page. Each anchor can be used once.']);
});

it('does not compare a block that is turned off, and still compares the ones after it', function (): void {
    // Save the replacement of a block that is off, on either side of it
    expect(anchorErrors([['block_anchor' => 'hours', 'enabled' => false], ['block_anchor' => 'hours']]))->toBe([])
        ->and(anchorErrors([['block_anchor' => 'hours'], ['block_anchor' => 'hours', 'enabled' => false]]))->toBe([])
        ->and(array_keys(anchorErrors([['block_anchor' => 'x', 'enabled' => false], ['block_anchor' => 'hours'], ['block_anchor' => 'hours']])))
        ->toBe(['page_builder.1.block_anchor', 'page_builder.2.block_anchor']);
});
