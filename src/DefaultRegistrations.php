<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder;

use JsonException;
use RuntimeException;

/**
 * Registers the blocks and Bard sets that ship with the page builder.
 *
 * The data lives in `resources/registry/blocks.json` and `resources/registry/sets.json`,
 * one entry per handle with the namespaced fieldset it imports and its picker options.
 * Entries whose fieldset belongs to another add-on (`aether-people` registers its own
 * `uamsweb_block_people` and `uamsweb_set_people`) are not listed. A block or set that
 * moves to its own add-on later is removed from the JSON in the same change that makes
 * that add-on register it.
 */
final class DefaultRegistrations
{
    /**
     * Register every shipped block and set on a registry.
     *
     * @param  BlockRegistry  $registry  The registry to fill.
     * @param  string|null  $directory  The directory holding `blocks.json` and `sets.json`; the add-on's own by default.
     *
     * @throws RuntimeException When a data file is missing or is not a JSON object.
     */
    public static function register(BlockRegistry $registry, ?string $directory = null): void
    {
        // Register the blocks, then the Bard sets
        $directory ??= __DIR__.'/../resources/registry';
        foreach (self::read($directory, 'blocks') as $handle => $entry) {
            $registry->registerBlock($handle, $entry['fieldset'], $entry['options']);
        }

        foreach (self::read($directory, 'sets') as $handle => $entry) {
            $registry->registerSet($handle, $entry['fieldset'], $entry['options']);
        }
    }

    /**
     * Read one data file.
     *
     * @param  string  $directory  The directory holding the file.
     * @param  string  $name  The file name without its extension.
     * @return array<string, array{fieldset: string, options: array{display?: string, instructions?: string, icon?: string, group?: string, order?: int}}> The entries by handle.
     *
     * @throws RuntimeException When the file is missing or is not a JSON object.
     */
    private static function read(string $directory, string $name): array
    {
        // Read the file, failing loudly rather than registering nothing
        $path = "{$directory}/{$name}.json";
        $json = is_file($path) ? file_get_contents($path) : false;
        if ($json === false) {
            throw new RuntimeException("The page builder registry file '{$path}' cannot be read.");
        }

        // Decode it, naming the file when it is malformed
        try {
            $data = json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new RuntimeException("The page builder registry file '{$path}' is not valid JSON: {$jsonException->getMessage()}", $jsonException->getCode(), previous: $jsonException);
        }

        if (! is_array($data)) {
            throw new RuntimeException("The page builder registry file '{$path}' must hold a JSON object.");
        }

        /** @var array<string, array{fieldset: string, options: array{display?: string, instructions?: string, icon?: string, group?: string, order?: int}}> $data */
        return $data;
    }
}
