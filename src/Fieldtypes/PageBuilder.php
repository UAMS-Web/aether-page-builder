<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Fieldtypes;

use Statamic\Fieldtypes\Replicator;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * The page builder replicator: a replicator whose blocks come from the {@see BlockRegistry}.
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
     * Fill this fieldtype from the registered blocks.
     *
     * @return string The block kind.
     */
    protected function registryKind(): string
    {
        // Use the registered blocks
        return BlockRegistry::BLOCK;
    }
}
