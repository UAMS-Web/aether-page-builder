<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Fieldtypes;

use UAMSWeb\Aether\Fieldtypes\Fieldtypes\Replicator;
use UAMSWeb\Aether\PageBuilder\BlockAnchor;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * The page builder replicator: a replicator whose blocks come from the {@see BlockRegistry}.
 *
 * It extends the replicator of `aether-fieldtypes`, which is what the `replicator` handle
 * resolves to in a host that has that add-on, so the page builder keeps its validation
 * (at least one enabled block when required, and the minimum block count).
 *
 * Blueprints use the fieldtype handle `aether_page_builder`, never the stock `replicator`.
 */
class PageBuilder extends Replicator
{
    use UsesRegisteredSets;

    /**
     * The fieldtype handle blueprints reference.
     *
     * @var string
     */
    protected static $handle = 'aether_page_builder';

    /**
     * The name shown in the blueprint builder's fieldtype list.
     *
     * @var string
     */
    protected static $title = 'Page Builder';

    /**
     * The Control Panel component: the replicator editor, since no component is registered for the handle.
     *
     * @var string
     */
    protected $component = 'replicator';

    /**
     * Fill this fieldtype from the registered blocks.
     *
     * @return string The block kind.
     */
    protected function registryKind(): string
    {
        // Use the registered blocks
        return BlockRegistry::BLOCK;
    }

    /**
     * The registered blocks, each with the anchor field after its own fields.
     *
     * The field is added here and not in the registry, so a block of any add-on gets it without
     * changing its fieldset, and the registry still answers with what was registered.
     *
     * @return array<string, array<string, mixed>> The grouped sets config.
     */
    protected function registeredSets(): array
    {
        /** @var array<string, array{sets: array<string, array{fields: list<array<string, mixed>>}>}> $groups */
        $groups = app(BlockRegistry::class)->grouped($this->registryKind());

        foreach ($groups as $group => $config) {
            foreach (array_keys($config['sets']) as $handle) {
                $groups[$group]['sets'][$handle]['fields'][] = [
                    'handle' => BlockAnchor::FIELD,
                    'field' => 'aether-page-builder::uamsweb_common_block.'.BlockAnchor::FIELD,
                ];
            }
        }

        return $groups;
    }
}
