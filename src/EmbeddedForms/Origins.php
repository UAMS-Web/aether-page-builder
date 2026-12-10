<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\EmbeddedForms;

/**
 * Form URLs and the origins they are allowed to come from.
 *
 * Pure string handling, carried over from the `uamswp-embedded-forms` WordPress plugin.
 * An origin here is always `https://host` or `https://host:port`, lower case, with no
 * path: the shape iframe-resizer's `checkOrigin` list and the browser's
 * `MessageEvent.origin` use.
 */
final class Origins
{
    /**
     * The query parameter that tells a form it is embedded.
     */
    public const string EMBED_PARAMETER = 'embedded';

    /**
     * The origin of an https URL, or null when it is not one.
     *
     * A bare host (`forms.example.org`) is read as https, so the allowed list takes
     * either a host or a full URL.
     *
     * @param  string  $url  A URL or a host.
     */
    public static function originOf(string $url): ?string
    {
        // Read a bare host as https
        $url = trim($url);
        if (! str_contains($url, '://')) {
            $url = "https://{$url}";
        }

        // Accept only an https URL with a host and no credentials
        $parts = parse_url($url);
        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        if (strtolower($parts['scheme']) !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        // Refuse a host with any character a browser could read differently than PHP does
        $host = strtolower($parts['host']);
        if (preg_match('/^[a-z0-9.-]+\z/', $host) !== 1) {
            return null;
        }

        // Keep a port only when it is not the https default
        $port = isset($parts['port']) && $parts['port'] !== 443 ? ":{$parts['port']}" : '';

        return "https://{$host}{$port}";
    }

    /**
     * The typed list as clean, distinct origins. Entries that are not https are dropped.
     *
     * @param  array<array-key, mixed>  $entries  The list as saved; anything that is not text is dropped.
     * @return list<string>
     */
    public static function parseList(array $entries): array
    {
        $origins = [];
        $text = implode("\n", array_filter($entries, is_string(...)));
        foreach (preg_split('/[\s,]+/', $text, flags: PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
            $origin = self::originOf($line);
            if ($origin !== null && ! in_array($origin, $origins, true)) {
                $origins[] = $origin;
            }
        }

        return $origins;
    }

    /**
     * The URL's origin when it is on the allowed list, otherwise null.
     *
     * @param  string  $url  The form's address, which must be absolute.
     * @param  list<string>  $allowed  The allowed origins.
     */
    public static function allowedOrigin(string $url, array $allowed): ?string
    {
        // A bare host is accepted only in the allowed list, never as a form address
        if (! str_contains($url, '://')) {
            return null;
        }

        $origin = self::originOf($url);

        return $origin !== null && in_array($origin, $allowed, true) ? $origin : null;
    }

    /**
     * The URL with the `embedded` flag added, keeping its query string and fragment.
     * A URL that already carries `embedded` is left alone.
     *
     * @param  string  $url  The form's address.
     */
    public static function embedUrl(string $url): string
    {
        // Set the fragment aside so the flag lands in the query string
        $url = trim($url);
        $fragment = '';
        $hash = strpos($url, '#');
        if ($hash !== false) {
            $fragment = substr($url, $hash);
            $url = substr($url, 0, $hash);
        }

        // Leave a URL that already says it is embedded
        $query = parse_url($url, PHP_URL_QUERY);
        $parameters = [];
        if (is_string($query)) {
            parse_str($query, $parameters);
        }

        if (array_key_exists(self::EMBED_PARAMETER, $parameters)) {
            return $url.$fragment;
        }

        // Join the flag to whatever the URL already ends with
        $separator = match (true) {
            ! str_contains($url, '?') => '?',
            str_ends_with($url, '?'), str_ends_with($url, '&') => '',
            default => '&',
        };

        return $url.$separator.self::EMBED_PARAMETER.$fragment;
    }
}
