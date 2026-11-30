<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Fieldtypes;

use Statamic\Fieldtypes\Bard;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * The Bard field that offers the registered sets inside rich text.
 *
 * Blueprints use the fieldtype handle `aether_article_with_sets`, never the stock `bard`.
 */
class ArticleWithSets extends Bard
{
    use UsesRegisteredSets;

    /**
     * The fieldtype handle blueprints reference.
     *
     * @var string
     */
    protected static $handle = 'aether_article_with_sets';

    /**
     * The name shown in the blueprint builder's fieldtype list.
     *
     * @var string
     */
    protected static $title = 'Article with Sets';

    /**
     * The Control Panel component: the Bard editor, since no component is registered for the handle.
     *
     * @var string
     */
    protected $component = 'bard';

    /**
     * Fill this fieldtype from the registered sets.
     *
     * @return string The set kind.
     */
    protected function registryKind(): string
    {
        // Use the registered sets
        return BlockRegistry::SET;
    }
}
