<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Modifiers;

use Statamic\Fields\Value;
use Statamic\Modifiers\Modifier;

/**
 * Keeps a button link only when its scheme is one a visitor may follow.
 *
 * Escaping an `href` stops markup injection but not a `javascript:` URL, so every button passes its link
 * through this modifier before rendering it (UAMS-Web/aether-page-builder#179). A link with no scheme
 * (a relative path, a query string, an in-page anchor, a protocol-relative link) is kept, and so is one
 * whose scheme is `http`, `https`, `mailto` or `tel`; any other link yields `null`, so the template
 * leaves the button out. The check runs at render time, so values stored before it existed are covered.
 */
class SafeButtonUrl extends Modifier
{
    /**
     * Schemes a button link may use, lowercase.
     *
     * @var list<string>
     */
    private const array ALLOWED_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /**
     * The handle templates use: `{{ button_url | safe_button_url }}`.
     *
     * @var list<string>|string
     */
    protected static $handle = 'safe_button_url';

    /**
     * Return the link when its scheme is allowed, and `null` otherwise.
     *
     * @param  mixed  $value  The link as stored: a string, or a field value wrapping one.
     * @param  array<int, mixed>  $params  Unused.
     * @param  array<string, mixed>  $context  Unused.
     * @return string|null The link with surrounding whitespace removed, or `null` when it is empty or its scheme is not allowed.
     */
    public function index($value, $params, $context): ?string
    {
        // Unwrap a field value to the string it carries
        if ($value instanceof Value) {
            $value = $value->value();
        }

        // Anything that is not a string has no link to keep
        if (! is_string($value)) {
            return null;
        }

        // Browsers ignore whitespace and control characters before and inside a scheme, so judge the link without them
        $stripped = preg_replace('/[\p{Z}\p{C}]+/u', '', $value);

        // Refuse a link that is not valid UTF-8, because the scheme cannot be read from it
        if ($stripped === null || $stripped === '') {
            return null;
        }

        // Keep a link with no scheme: a relative path, a query string, an anchor or a protocol-relative link
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $stripped, $match) !== 1) {
            return trim($value);
        }

        // Keep a link whose scheme is allowed, and drop any other
        return in_array(strtolower($match[1]), self::ALLOWED_SCHEMES, true) ? trim($value) : null;
    }
}
