<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Statamic\Facades\YAML;
use Statamic\Fields\Fields;

/**
 * One field of the Bio fieldset, as the fieldset declares it.
 *
 * @param  string  $handle  The field handle.
 * @return array<string, mixed> The fieldset item.
 */
function bioFieldsetItem(string $handle): array
{
    /** @var array{fields: list<array<string, mixed>>} $fieldset */
    $fieldset = YAML::file(__DIR__.'/../../resources/fieldsets/uamsweb_block_bio.yaml')->parse();

    foreach ($fieldset['fields'] as $item) {
        if ($item['handle'] === $handle) {
            return $item;
        }
    }

    throw new RuntimeException("The Bio fieldset has no {$handle} field.");
}

/**
 * Validate one Bio row inside a replicator, the way the entry editor does, and return the failing keys.
 *
 * The `body` field takes its rules and visibility condition from the shipped fieldset; its imported
 * field type is replaced with a plain text field so no host fieldset is needed.
 *
 * @param  array<string, mixed>  $row  The row's values beyond its id and type.
 * @return list<string> The keys that failed validation.
 */
function bioRowValidationErrors(array $row): array
{
    $person = bioFieldsetItem('bio_person');
    $body = bioFieldsetItem('body');

    /** @var array{validate: list<string>, if: array<string, string>} $bodyConfig */
    $bodyConfig = $body['config'];

    $fields = new Fields([[
        'handle' => 'page_builder',
        'field' => [
            'type' => 'replicator',
            'sets' => ['main' => ['display' => 'Main', 'sets' => ['bio' => [
                'display' => 'Bio',
                'fields' => [
                    ['handle' => 'bio_person', 'field' => $person['field']],
                    ['handle' => 'body', 'field' => ['type' => 'text', 'validate' => $bodyConfig['validate'], 'if' => $bodyConfig['if']]],
                ],
            ]]]],
        ],
    ]]);

    /** @var Fields $filled */
    $filled = $fields->addValues(['page_builder' => [['id' => 'row-1', 'type' => 'bio'] + $row]]);

    try {
        $filled->validate();
    } catch (ValidationException $validationException) {
        return array_keys($validationException->errors());
    }

    return [];
}

it('does not require the body of a Bio row that has a connected person', function (): void {
    expect(bioRowValidationErrors(['bio_person' => ['a-person']]))->not->toContain('page_builder.0.body');
});

it('requires the body of a Bio row that has no connected person', function (): void {
    expect(bioRowValidationErrors(['bio_person' => []]))->toContain('page_builder.0.body');
});

it('accepts a Bio row with no connected person once its body is filled in', function (): void {
    expect(bioRowValidationErrors(['bio_person' => [], 'body' => 'A written biography.']))->toBe([]);
});
