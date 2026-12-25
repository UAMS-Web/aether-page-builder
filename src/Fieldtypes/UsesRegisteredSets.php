<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Fieldtypes;

use Statamic\Fields\Field;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * Makes a replicator or Bard fieldtype take its `sets` from the {@see BlockRegistry}.
 *
 * Statamic's stock `replicator` and `bard` fieldtypes read only the sets stored in
 * the blueprint file. A fieldtype that returns the registry's sets from `config()`
 * serves them to the Control Panel (through the publish array and meta), to
 * validation and to augmentation, while the blueprint file keeps no `sets` key.
 * The blueprint builder shows an empty Sets panel for such a field: the sets are
 * owned by the add-ons that register them.
 */
trait UsesRegisteredSets
{
    /**
     * The registry kind whose entries fill this fieldtype, {@see BlockRegistry::BLOCK} or {@see BlockRegistry::SET}.
     *
     * @return string The registry kind.
     */
    abstract protected function registryKind(): string;

    /**
     * The field's config with `sets` taken from the registry.
     *
     * @param  string|null  $key  One config key, or null for the whole config.
     * @param  mixed  $fallback  The value to return when the key is absent.
     * @return mixed The config value, the whole config, or the fallback.
     */
    public function config(?string $key = null, $fallback = null)
    {
        // Leave a fieldtype without a field as the parent answers it
        if ($this->field === null) {
            return parent::config($key, $fallback);
        }

        // Replace any sets stored in the blueprint with the registry's
        /** @var array<string, mixed> $config */
        $config = parent::config();
        $config['sets'] = app(BlockRegistry::class)->grouped($this->registryKind());

        return $key === null ? $config : ($config[$key] ?? $fallback);
    }

    /**
     * The stock fieldtype's meta, without the fill {@see self::preload()} adds.
     *
     * A separate method so the copy built in `preload()` asks the stock fieldtype for its meta
     * and never re-enters `preload()`.
     *
     * @return array<string, mixed> The meta as the stock fieldtype builds it.
     */
    protected function stockPreload()
    {
        /** @var array<string, mixed> $meta */
        $meta = parent::preload();

        return $meta;
    }

    /**
     * The meta the editor reads, with `new` and `defaults` filled for every registered set.
     *
     * Statamic leaves both out when the field's parent has a blueprint with a fully qualified
     * handle, which covers an entry, because it expects the editor to fetch a set over
     * `fieldtypes/replicator/set`. That endpoint builds its field from the raw blueprint config,
     * which holds no `sets` for a registry field, so it fails. When the parent's call leaves them
     * out, they are built here from a copy of the field with no parent, so the editor
     * finds them in the meta and never calls the endpoint.
     *
     * @return array<string, mixed> The meta, as the stock fieldtype builds it, plus `new` and `defaults`.
     */
    public function preload()
    {
        $meta = $this->stockPreload();

        // Fill the keys when the stock fieldtype left them out, which it does for both together
        if (! isset($meta['new'])) {
            // Build them from a copy that no blueprint handle can keep from filling them
            /** @var Field $field The stock call has already read it, so it is set. */
            $field = $this->field();
            /** @var Field $standalone */
            $standalone = $field->newInstance();
            $standalone->setParent(null);

            /** @var self $standaloneFieldtype */
            $standaloneFieldtype = $standalone->fieldtype();
            $standaloneMeta = $standaloneFieldtype->stockPreload();

            $meta['new'] = $standaloneMeta['new'] ?? null;
            $meta['defaults'] = $standaloneMeta['defaults'] ?? null;
        }

        return $meta;
    }
}
