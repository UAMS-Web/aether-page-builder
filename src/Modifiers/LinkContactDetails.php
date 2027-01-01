<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Modifiers;

use Statamic\Fields\Value;
use Statamic\Modifiers\Modifier;

/**
 * Escapes plain text and links the email addresses and phone numbers in it.
 *
 * A plain-text field cannot hold a link, so the link is made when the page is rendered and the stored text
 * stays as typed (UAMS-Web/aether-page-builder#269). The WordPress theme prints the same links from the same
 * text (UAMS-Web/uams-2020#925), so a change to a rule here belongs there too. The rules are in the wiki's
 * `Reference` page.
 *
 * It takes text that `sanitize` or `widont` already handled, and encodes nothing twice. Run `widont` before it,
 * because `widont` replaces spaces, and would replace the one between `<a` and its attributes. Do not run it on
 * markup: it escapes every tag.
 */
class LinkContactDetails extends Modifier
{
    /**
     * A space as it stands in escaped text, where `widont` writes an entity.
     */
    private const string SPACE = '(?:\s|\x{00A0}|&nbsp;)';

    /**
     * A web address, which is passed over whole, so nothing inside it is linked.
     */
    private const string WEB_ADDRESS = '(?:https?:\/\/|www\.)(?:(?!&nbsp;|&lt;|&gt;|&quot;|\x{00A0})\S)+';

    /**
     * One part of an email address before the `@`. An ampersand and an apostrophe are entities in escaped text.
     * It never gives back what it matched, so a very long word cannot exhaust the pattern engine.
     */
    private const string EMAIL_PART = '(?:[a-z0-9_%+\-]++|&amp;|&\#0?39;)++';

    /**
     * The words that say which kind of number follows. The nearest one before a number decides.
     */
    private const string LABEL = '(?<!\p{L})(?:(?<fax>(?:e-?)?fax(?:es|ed|ing)?|facsimile)|call|phone|telephone|tel|cell|mobile|voice|text)(?!\p{L})';

    /**
     * The handle templates use: `{{ body | sanitize | widont | link_contact_details }}`.
     *
     * @var list<string>|string
     */
    protected static $handle = 'link_contact_details';

    /**
     * Escape the text, and wrap each email address and phone number in a link.
     *
     * @param  mixed  $value  The text, or a field value wrapping it.
     * @param  array<int, mixed>  $params  Unused.
     * @param  array<string, mixed>  $context  Unused.
     * @return string The escaped text with its links, or an empty string when the value is not text.
     */
    public function index($value, $params, $context): string
    {
        // Unwrap a field value to what it carries
        if ($value instanceof Value) {
            $value = $value->value();
        }

        if (! is_string($value)) {
            return '';
        }

        // Escape as `sanitize` does, which leaves an entity that is already there alone
        $text = htmlspecialchars($value, ENT_QUOTES, 'UTF-8', false);

        $found = preg_match_all(self::pattern(), $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        if ($found === false || $found === 0) {
            return $text;
        }

        // Copy the text up to each match, then the match as a link or as it is
        $out = '';
        $copied = 0;
        $labelsFrom = 0;
        foreach ($matches as $match) {
            [$matched, $start] = $match[0];
            $end = $start + strlen((string) $matched);
            $out .= substr($text, $copied, $start - $copied);
            $copied = $end;

            if (isset($match['email'][0])) {
                $out .= self::link(self::emailHref($match['email'][0]), (string) $matched);
            } elseif (isset($match['line'][0])) {
                // A label belongs to one number, so a later number does not read it again
                $labelAfter = self::faxLabelAfter(substr($text, $end));
                $isFax = $labelAfter > 0 || self::endsWithFaxLabel(substr($text, $labelsFrom, $start - $labelsFrom));
                $labelsFrom = $end + $labelAfter;

                $href = 'tel:+1'.$match['area'][0].$match['exchange'][0].$match['line'][0];
                $href .= isset($match['extension'][0]) ? ';ext='.$match['extension'][0] : '';
                $out .= $isFax ? $matched : self::link($href, (string) $matched);
            } else {
                $out .= $matched;
            }
        }

        return $out.substr($text, $copied);
    }

    /**
     * Build the pattern that finds a web address, an email address or a US phone number in escaped text.
     *
     * @return string The pattern, with a named group for each part a link needs.
     */
    private static function pattern(): string
    {
        $space = self::SPACE;
        $part = self::EMAIL_PART;
        $web = self::WEB_ADDRESS;

        return <<<REGEX
            /
            {$web}
            |
            # An email address: nothing that could belong to it may stand on either side
            (?<![\p{L}\p{N}_%+])
            (?<email>(?=[a-z0-9_]){$part}(?:\.{$part})*+@(?:[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.){1,10}[a-z]{2,})
            (?![\p{L}\p{N}_@]|-[\p{L}\p{N}])
            |
            # A phone number, not part of a longer number, an amount or an identifier
            (?<![\p{L}\p{N}_\$\#+])(?<![\p{L}\p{N}_][\-.])(?<!\p{L}\/)
            (?:\+1(?:[\-.]|{$space})?|1[\-.])?
            (?:
                \((?<area>[2-9]\d{2})\){$space}?(?<exchange>[2-9]\d{2})[\-.]
                |
                (?<area>[2-9]\d{2})(?<separator>[\-.])(?<exchange>[2-9]\d{2})\k<separator>
            )
            (?<line>\d{4})
            (?:{$space}{0,3},?{$space}{0,3}(?:extension|ext|x)[.:]?{$space}{0,3}(?<extension>\d{1,7}))?
            (?![\p{L}\p{N}_]|[\-.]\d|-\p{L})
            /uixJ
            REGEX;
    }

    /**
     * Wrap text in a link.
     *
     * The class lets a theme lift the link above a card's stretched link, which would otherwise take the click.
     *
     * @param  string  $href  The address, holding no character that needs escaping.
     * @param  string  $text  The escaped text, as typed.
     * @return string The link.
     */
    private static function link(string $href, string $text): string
    {
        return '<a class="contact-link" href="'.$href.'">'.$text.'</a>';
    }

    /**
     * Build the `mailto:` address of an email address in escaped text.
     *
     * @param  string  $email  The escaped address.
     * @return string The address, with what a link may not hold percent-encoded.
     */
    private static function emailHref(string $email): string
    {
        [$local, $domain] = explode('@', htmlspecialchars_decode($email, ENT_QUOTES), 2);

        // A plus sign is allowed as it is, and is common in an address
        return 'mailto:'.str_replace('%2B', '+', rawurlencode($local)).'@'.$domain;
    }

    /**
     * Say whether the last label in the text before a number names a fax.
     *
     * @param  string  $before  The escaped text between the number and the one before it.
     * @return bool Whether the number is a fax number.
     */
    private static function endsWithFaxLabel(string $before): bool
    {
        // Only the sentence the number is in can label it
        $sentences = preg_split('/[.!?;]'.self::SPACE.'+(?=\p{Lu})/u', str_replace('&nbsp;', ' ', $before));
        $sentence = $sentences === false ? $before : (string) end($sentences);

        if (in_array(preg_match_all('/'.self::LABEL.'/ui', $sentence, $labels, PREG_SET_ORDER), [0, false], true)) {
            return false;
        }

        return isset(end($labels)['fax']);
    }

    /**
     * Measure a fax label that follows a number, such as ` (fax)`.
     *
     * @param  string  $after  The escaped text after the number.
     * @return int The label's length in bytes, or 0 when there is none or it belongs to the next number.
     */
    private static function faxLabelAfter(string $after): int
    {
        $space = self::SPACE;
        $pattern = "/^{$space}*(?:\({$space}*(?:fax|facsimile)(?!\p{L})[^)]*\)|[,\-\x{2013}\x{2014}]?{$space}*(?:fax|facsimile)(?!\p{L})(?!(?:{$space}|[:.\#\-]|number|no|line|is)*\+?\(?\d))/ui";

        return preg_match($pattern, $after, $match) === 1 ? strlen($match[0]) : 0;
    }
}
