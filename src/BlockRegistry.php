<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder;

use InvalidArgumentException;

/**
 * The blocks and Bard sets the page builder offers, filled by add-ons at boot.
 *
 * An add-on that owns a block calls {@see self::registerBlock()} (or
 * {@see self::registerSet()} for a Bard set) from its provider's `boot()`, naming
 * the block's handle and the namespaced fieldset that defines its fields, such as
 * `aether-knowledge-base::uamsweb_block_kb_topics`. The page builder then requires
 * none of the add-ons that register blocks: a block whose add-on is not installed
 * is never registered, so it is absent from the replicator.
 *
 * The `aether-page-builder.blocks.disabled` and `aether-page-builder.sets.disabled`
 * config lists turn an entry off by handle, and the config wins over registration.
 *
 * The registry must be filled before the first read of a field's config in a
 * request. Provider `boot()` satisfies that, because Statamic reads field config
 * only while serving a Control Panel or front-end request.
 */
final class BlockRegistry
{
    /**
     * The kind of entry that fills the page builder replicator.
     */
    public const string BLOCK = 'blocks';

    /**
     * The kind of entry that fills the Bard field.
     */
    public const string SET = 'sets';

    /**
     * Default order within a group, for an entry that gives none.
     */
    private const int DEFAULT_ORDER = 100;

    /**
     * Groups that exist without being declared, in the order they are listed.
     *
     * @var array<string, array<string, array{display: string, instructions?: string, icon?: string}>>
     */
    private const array GROUPS = [
        self::BLOCK => [
            'interactive' => ['display' => 'Interactive', 'instructions' => 'Interactive blocks.', 'icon' => 'programming-script-code'],
            'text' => ['display' => 'Text', 'instructions' => 'Text based blocks.', 'icon' => 'text-formatting-initial-letter'],
            'uams_health' => ['display' => 'UAMS Health', 'icon' => 'labs-idea-experimental-flask'],
            'reusable_content' => ['display' => 'Reusable Content', 'icon' => 'content-book-open'],
        ],
        self::SET => [
            'interactive' => ['display' => 'Interactive', 'instructions' => 'Interactive sets.', 'icon' => 'programming-script-code'],
            'text' => ['display' => 'Text', 'instructions' => 'Text based sets.', 'icon' => 'text-formatting-initial-letter'],
            'image_video' => ['display' => 'Image and Video', 'instructions' => 'Sets with images or embeddable videos (YouTube, Vimeo, or Box.com direct links for HTML5 video).', 'icon' => 'media-image-camera'],
            'reusable_content' => ['display' => 'Reusable Content', 'instructions' => 'Sets with reusable content.', 'icon' => 'content-book-open'],
        ],
    ];

    /**
     * The registered entries, by kind and handle.
     *
     * @var array<string, array<string, array{fieldset: string, display: string, instructions: ?string, icon: ?string, group: string, order: int}>>
     */
    private array $entries = [];

    /**
     * Register a block for the page builder replicator.
     *
     * @param  string  $handle  The block's set handle, such as `uamsweb_block_kb_topics`.
     * @param  string  $fieldset  The namespaced fieldset that defines its fields.
     * @param  array{display?: string, instructions?: string, icon?: string, group?: string, order?: int}  $options  How the block is listed in the picker.
     *
     * @throws InvalidArgumentException When the handle or fieldset is malformed, or the handle is already registered with another fieldset.
     */
    public function registerBlock(string $handle, string $fieldset, array $options = []): void
    {
        // Register the entry under the block kind
        $this->register(self::BLOCK, $handle, $fieldset, $options);
    }

    /**
     * Register a set for the Bard field.
     *
     * @param  string  $handle  The set's handle, such as `pull_quote`.
     * @param  string  $fieldset  The namespaced fieldset that defines its fields.
     * @param  array{display?: string, instructions?: string, icon?: string, group?: string, order?: int}  $options  How the set is listed in the picker.
     *
     * @throws InvalidArgumentException When the handle or fieldset is malformed, or the handle is already registered with another fieldset.
     */
    public function registerSet(string $handle, string $fieldset, array $options = []): void
    {
        // Register the entry under the set kind
        $this->register(self::SET, $handle, $fieldset, $options);
    }

    /**
     * The registered handles of a kind, before the config's disabled list is applied.
     *
     * @param  string  $kind  {@see self::BLOCK} or {@see self::SET}.
     * @return list<string> The handles in registration order.
     */
    public function handles(string $kind): array
    {
        // List the registered handles
        return array_keys($this->entries[$kind] ?? []);
    }

    /**
     * The replicator `sets` config for the blocks, or the Bard `sets` config for the sets.
     *
     * Entries named by the matching `disabled` config list are left out, groups
     * with no entry left are left out, and entries within a group are ordered by
     * `order` and then by display name.
     *
     * @param  string  $kind  {@see self::BLOCK} or {@see self::SET}.
     * @return array<string, array<string, mixed>> The grouped sets config Statamic's replicator and Bard read.
     */
    public function grouped(string $kind): array
    {
        // Read the handles the config turns off
        $disabled = $this->disabled($kind);

        // Keep the entries the config leaves on, grouped
        $byGroup = [];
        foreach ($this->entries[$kind] ?? [] as $handle => $entry) {
            // Skip an entry the config turned off
            if (in_array($handle, $disabled, true)) {
                continue;
            }

            $byGroup[$entry['group']][$handle] = $entry;
        }

        // Build each group in the declared order, then any other group in the order first seen
        $result = [];
        foreach ($this->groupOrder($kind, array_keys($byGroup)) as $group) {
            // Skip a declared group with no entry left
            if (! isset($byGroup[$group])) {
                continue;
            }

            $result[$group] = $this->groupConfig($kind, $group, $byGroup[$group]);
        }

        return $result;
    }

    /**
     * Register an entry of a kind.
     *
     * @param  string  $kind  {@see self::BLOCK} or {@see self::SET}.
     * @param  string  $handle  The entry's handle.
     * @param  string  $fieldset  The namespaced fieldset that defines its fields.
     * @param  array{display?: string, instructions?: string, icon?: string, group?: string, order?: int}  $options  How the entry is listed in the picker.
     */
    private function register(string $kind, string $handle, string $fieldset, array $options): void
    {
        // Refuse a handle that is not a valid set handle
        if (preg_match('/\A[a-z][a-z0-9_]*\z/', $handle) !== 1) {
            throw new InvalidArgumentException("A page builder {$kind} handle is lowercase letters, digits and underscores, starting with a letter; got '{$handle}'.");
        }

        // Refuse a fieldset handle that is empty
        if (trim($fieldset) === '') {
            throw new InvalidArgumentException("The page builder {$kind} '{$handle}' needs a fieldset handle.");
        }

        // Refuse a second fieldset for a handle that is already registered
        $existing = $this->entries[$kind][$handle] ?? null;
        if ($existing !== null && $existing['fieldset'] !== $fieldset) {
            throw new InvalidArgumentException("The page builder {$kind} '{$handle}' is already registered with the fieldset '{$existing['fieldset']}', so '{$fieldset}' cannot take it.");
        }

        // Store the entry, which makes a repeated registration of the same fieldset harmless
        $this->entries[$kind][$handle] = [
            'fieldset' => $fieldset,
            'display' => $options['display'] ?? ucwords(str_replace('_', ' ', $handle)),
            'instructions' => $options['instructions'] ?? null,
            'icon' => $options['icon'] ?? null,
            'group' => $options['group'] ?? 'interactive',
            'order' => $options['order'] ?? self::DEFAULT_ORDER,
        ];
    }

    /**
     * The handles the config turns off for a kind.
     *
     * @param  string  $kind  {@see self::BLOCK} or {@see self::SET}.
     * @return array<mixed> The configured handles, empty when the config holds no list. A non-string entry matches no handle, because the lookup is strict.
     */
    private function disabled(string $kind): array
    {
        // Read the configured list
        $configured = config("aether-page-builder.{$kind}.disabled", []);

        // Use the list, or nothing when the config holds something else
        return is_array($configured) ? $configured : [];
    }

    /**
     * The groups of a kind in listing order.
     *
     * @param  string  $kind  {@see self::BLOCK} or {@see self::SET}.
     * @param  list<string>  $used  The groups that have an entry, in the order first seen.
     * @return list<string> The declared groups first, then the used ones. A group can repeat, which the caller's keyed result absorbs.
     */
    private function groupOrder(string $kind, array $used): array
    {
        // List the declared groups first, then the others
        $declared = array_keys(self::GROUPS[$kind]);

        return [...$declared, ...$used];
    }

    /**
     * The `sets` config of one group.
     *
     * @param  string  $kind  {@see self::BLOCK} or {@see self::SET}.
     * @param  string  $group  The group's handle.
     * @param  array<string, array{fieldset: string, display: string, instructions: ?string, icon: ?string, group: string, order: int}>  $entries  The group's entries by handle.
     * @return array<string, mixed> The group's config with its sets.
     */
    private function groupConfig(string $kind, string $group, array $entries): array
    {
        // Order the entries by their order option, then by display name, then by handle
        uksort($entries, fn (string $a, string $b): int => [$entries[$a]['order'], strtolower($entries[$a]['display']), $a]
            <=> [$entries[$b]['order'], strtolower($entries[$b]['display']), $b]);

        // Describe each entry as a replicator set that imports its fieldset
        $sets = [];
        foreach ($entries as $handle => $entry) {
            $sets[$handle] = array_filter([
                'display' => $entry['display'],
                'instructions' => $entry['instructions'],
                'icon' => $entry['icon'],
                'fields' => [['import' => $entry['fieldset']]],
            ], fn (mixed $value): bool => $value !== null);
        }

        // Describe the group, taking declared groups' labels and a headline for any other
        $declared = self::GROUPS[$kind][$group] ?? ['display' => ucwords(str_replace('_', ' ', $group))];

        return [...$declared, 'sets' => $sets];
    }
}
