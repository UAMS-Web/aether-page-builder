<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Fieldtypes;

use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\Fieldtype;
use Statamic\Fieldtypes\Bard;
use Statamic\Fieldtypes\Replicator;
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
     * The registry's grouped sets, which a fieldtype can add its own fields to.
     *
     * @return array<string, array<string, mixed>> The grouped sets config.
     */
    protected function registeredSets(): array
    {
        return app(BlockRegistry::class)->grouped($this->registryKind());
    }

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
        $config['sets'] = $this->registeredSets();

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

        return $this->fillNestedMeta($meta, $this);
    }

    /**
     * Fills `new` and `defaults` for the replicator and Bard fields nested in the saved rows.
     *
     * A nested field is preloaded with the entry as its parent, so Statamic leaves both keys
     * null there for the same reason as at the top, and the editor then posts to
     * `fieldtypes/replicator/set` with a field path the endpoint cannot resolve. Each nested
     * field gets them from a copy with no parent, and the rows it holds are filled the same way.
     *
     * @param  array<string, mixed>  $meta  The meta of the field that holds the rows.
     * @param  Replicator  $fieldtype  The fieldtype that built the meta.
     * @return array<string, mixed> The meta, with each nested field's `new` and `defaults` filled.
     */
    private function fillNestedMeta(array $meta, Replicator $fieldtype): array
    {
        /** @var Field $field The fieldtype's own field, which the stock preload has already read. */
        $field = $fieldtype->field();

        /** @var list<array<string, mixed>> $rows */
        $rows = (array) $field->value();

        /** @var array<string, array<string, array<string, mixed>>> $existing */
        $existing = $meta['existing'];

        foreach ($rows as $index => $row) {
            // Read a Bard set node as Bard preloads it, and a replicator row as the replicator does
            if ($fieldtype instanceof Bard) {
                if (($row['type'] ?? null) !== 'set') {
                    continue;
                }

                /** @var array<string, mixed> $attrs */
                $attrs = $row['attrs'];

                /** @var string $rowId */
                $rowId = $attrs['id'];

                /** @var array<string, mixed> $values */
                $values = $attrs['values'];
            } else {
                /** @var string $rowId */
                $rowId = $row['_id'];
                $values = $row;
            }

            /** @var string $type */
            $type = $values['type'];

            /** @var Fields $setFields */
            $setFields = $fieldtype->fields($type, $index);

            /** @var Fields $filled */
            $filled = $setFields->addValues($values);

            /** @var array<string, Field> $nestedFields */
            $nestedFields = $filled->all()->all();

            foreach ($nestedFields as $handle => $nested) {
                $nestedFieldtype = $nested->fieldtype();

                // Leave a nested field that holds no sets as it is
                if (! $nestedFieldtype instanceof Replicator) {
                    continue;
                }

                $existing[$rowId][$handle] = $this->fillNestedField($existing[$rowId][$handle], $nested, $nestedFieldtype);
            }
        }

        $meta['existing'] = $existing;

        return $meta;
    }

    /**
     * Fills one nested field's `new` and `defaults` when Statamic left them null, then its own rows.
     *
     * @param  array<string, mixed>  $meta  The nested field's meta.
     * @param  Field  $field  The nested field.
     * @param  Replicator  $fieldtype  The nested field's fieldtype.
     * @return array<string, mixed> The meta, filled.
     */
    private function fillNestedField(array $meta, Field $field, Replicator $fieldtype): array
    {
        if ($meta['new'] === null) {
            /** @var Field $standalone */
            $standalone = $field->newInstance();
            $standalone->setParent(null);

            /** @var Fieldtype $standaloneFieldtype */
            $standaloneFieldtype = $standalone->fieldtype();

            /** @var array<string, mixed> $standaloneMeta */
            $standaloneMeta = $standaloneFieldtype->preload();

            $meta['new'] = $standaloneMeta['new'];
            $meta['defaults'] = $standaloneMeta['defaults'];
        }

        return $this->fillNestedMeta($meta, $fieldtype);
    }
}
