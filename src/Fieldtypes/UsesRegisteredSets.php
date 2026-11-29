<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Fieldtypes;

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
}
