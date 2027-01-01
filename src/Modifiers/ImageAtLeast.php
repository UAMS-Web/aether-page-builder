<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Modifiers;

use Illuminate\Support\Collection;
use Statamic\Assets\Asset;
use Statamic\Fields\Value;
use Statamic\Modifiers\Modifier;
use Statamic\Query\OrderedQueryBuilder;

/**
 * Tells a template whether a picture is there and is not smaller than a given size.
 *
 * It answers as the `dimensions` rule of an image field does in the Control Panel, for values that
 * were stored without passing that rule, such as imported ones (UAMS-Web/aether-page-builder#239):
 * a picture whose file is gone fails, and an SVG passes at any size. Unlike that rule it passes a
 * picture whose size cannot be read, such as one stored as a web address, because an unknown size
 * is not a small one.
 */
class ImageAtLeast extends Modifier
{
    /**
     * The handle templates use: `{{ image | image_at_least(1920, 1080) }}`.
     *
     * @var list<string>|string
     */
    protected static $handle = 'image_at_least';

    /**
     * Whether the picture is there and at least the given size, or of a size that cannot be read.
     *
     * @param  mixed  $value  The picture: an asset, its values as an array, a web address, or a field value or query wrapping one.
     * @param  array<int, mixed>  $params  The least width and the least height, in pixels.
     * @param  array<string, mixed>  $context  Unused.
     * @return bool False when there is no picture, its file is gone, or it is known to be too small.
     */
    public function index($value, $params, $context): bool
    {
        // Unwrap a field value to what it carries
        if ($value instanceof Value) {
            $value = $value->value();
        }

        // Take the picture out of a query, which a site gives with `always_augment_to_query` on
        if ($value instanceof OrderedQueryBuilder) {
            /** @var Collection<int, mixed> $found */
            $found = $value->get();
            $value = $found->first();
        }

        [$leastWidth, $leastHeight] = $params;

        // Without a picture there is nothing to show
        if (in_array($value, [null, '', [], false], true)) {
            return false;
        }

        // Read the size out of the values a template was given in place of an asset
        if (is_array($value)) {
            return ! $this->isBelow($value['width'] ?? null, $leastWidth) && ! $this->isBelow($value['height'] ?? null, $leastHeight);
        }

        // Anything else that is not an asset, such as a web address, has no size to read
        if (! $value instanceof Asset) {
            return true;
        }

        // Ask the disk, because a site can list its assets from a table that still names a deleted file
        if (! $value->disk()->exists($value->path())) {
            return false;
        }

        // An SVG has no smallest size
        if ($value->isSvg()) {
            return true;
        }

        [$width, $height] = $value->dimensions();

        return ! $this->isBelow($width, $leastWidth) && ! $this->isBelow($height, $leastHeight);
    }

    /**
     * Whether a width or a height is known and less than the least one.
     *
     * @param  mixed  $size  The size in pixels, or anything else when it is not known.
     * @param  mixed  $least  The least size in pixels.
     */
    private function isBelow(mixed $size, mixed $least): bool
    {
        // A size of zero is one that could not be read
        return is_numeric($size) && $size > 0 && $size < $least;
    }
}
