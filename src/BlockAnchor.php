<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder;

use Illuminate\Support\Str;

/**
 * Turns the anchor an editor types for a block into the HTML id the block gets.
 */
final class BlockAnchor
{
    /**
     * The handle of the anchor field every page builder block has.
     */
    public const string FIELD = 'block_anchor';

    /**
     * How every automatic block id starts, which a typed anchor must not.
     */
    public const string AUTOMATIC_PREFIX = 'module-';

    /**
     * The id a typed anchor gives a block.
     *
     * An id that starts with a digit is refused because blocks print rules for `#<id>` in a
     * `<style>` element, and CSS does not read such a selector.
     *
     * @param  mixed  $value  The anchor as typed.
     * @return string|null The id, or null when the value gives no usable one.
     */
    public static function id(mixed $value): ?string
    {
        // Refuse a value that is not text
        if (! is_string($value)) {
            return null;
        }

        // Reduce the text to lowercase letters, digits and hyphens
        $slug = Str::slug($value);

        // Refuse an id that is empty, starts with a digit, or could be another block's automatic id
        if (preg_match('/\A[a-z]/', $slug) !== 1 || str_starts_with($slug, self::AUTOMATIC_PREFIX)) {
            return null;
        }

        return $slug;
    }
}
