<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\EmbeddedForms;

/**
 * Adds a form's origin and the resizer script to a content security policy that
 * somebody else wrote.
 */
final class ContentSecurityPolicy
{
    /**
     * The policy with the frame and script sources added.
     *
     * A header value may hold several policies separated by commas, and the browser
     * enforces every one, so each is widened. A directive the policy does not set
     * starts from the sources of its fallback, and a policy that restricts neither
     * the directive nor a fallback is left as it is, so nothing gets narrower.
     *
     * @param  string  $policy  The header value.
     * @param  list<string>  $frames  Origins to allow in a frame.
     * @param  ?string  $script  The script address to allow, if any.
     * @return string The widened header value.
     */
    public static function widen(string $policy, array $frames, ?string $script): string
    {
        return implode(', ', array_map(
            static fn (string $one): string => self::widenOne($one, $frames, $script),
            explode(',', $policy),
        ));
    }

    /**
     * One policy with the sources added.
     *
     * @param  string  $policy  The policy.
     * @param  list<string>  $frames  Origins to allow in a frame.
     * @param  ?string  $script  The script address to allow, if any.
     * @return string The widened policy.
     */
    private static function widenOne(string $policy, array $frames, ?string $script): string
    {
        // Read the directives by name, keeping the first of a repeated one as browsers do
        $directives = [];
        foreach (explode(';', $policy) as $part) {
            $words = preg_split('/\s+/', $part, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if ($words !== []) {
                $directives[strtolower($words[0])] ??= $words;
            }
        }

        // Widen what governs a frame
        $directives = self::allow($directives, 'frame-src', ['child-src', 'default-src'], $frames);

        // Widen what governs a script element, which `script-src-elem` does ahead of `script-src`
        if ($script !== null) {
            $name = isset($directives['script-src-elem']) ? 'script-src-elem' : 'script-src';
            $directives = self::allow($directives, $name, ['default-src'], [$script]);
        }

        // Write the policy back in its own order
        return implode('; ', array_map(static fn (array $words): string => implode(' ', $words), $directives));
    }

    /**
     * The directives with sources added to one of them.
     *
     * @param  array<string, non-empty-list<string>>  $directives  Each directive's name and sources.
     * @param  string  $name  The directive to widen.
     * @param  list<string>  $fallbacks  The directives that govern when it is not set, nearest first.
     * @param  list<string>  $sources  The sources to add.
     * @return array<string, non-empty-list<string>> The directives.
     */
    private static function allow(array $directives, string $name, array $fallbacks, array $sources): array
    {
        // Find the directive that governs the resource now
        $governing = null;
        foreach ([$name, ...$fallbacks] as $candidate) {
            if (isset($directives[$candidate])) {
                $governing = $directives[$candidate];
                break;
            }
        }

        if ($governing === null) {
            return $directives;
        }

        // 'none' only counts alone, so it goes when a source arrives
        $kept = array_filter(array_slice($governing, 1), static fn (string $word): bool => strtolower($word) !== "'none'");

        $directives[$name] = [$name, ...array_values(array_unique([...$kept, ...$sources]))];

        return $directives;
    }
}
