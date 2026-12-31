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
            $found = $value->get();
            $value = $found instanceof Collection ? $found->first() : null;
        }

        // Without a picture there is nothing to show
        if (in_array($value, [null, '', [], false], true)) {
            return false;
        }

        // Read the size out of the values a template was given in place of an asset
        if (is_array($value)) {
            return $this->isLargeEnough($value['width'] ?? null, $value['height'] ?? null, $params);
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

        return $this->isLargeEnough($width, $height, $params);
    }

    /**
     * Whether a size reaches the least one, or cannot be read.
     *
     * @param  mixed  $width  The width in pixels, or anything else when it is not known.
     * @param  mixed  $height  The height in pixels, or anything else when it is not known.
     * @param  array<int, mixed>  $least  The least width and the least height.
     */
    private function isLargeEnough(mixed $width, mixed $height, array $least): bool
    {
        // A size of zero is one that could not be read
        if (! is_numeric($width) || ! is_numeric($height) || $width <= 0 || $height <= 0) {
            return true;
        }

        return $width >= ($least[0] ?? 0) && $height >= ($least[1] ?? 0);
    }
}
