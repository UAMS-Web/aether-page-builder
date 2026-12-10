<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use UAMSWeb\Aether\PageBuilder\EmbeddedForms\Origins;

/**
 * Tells a site administrator, on save, which lines of the allowed list would be
 * ignored, so the list never shows an origin nothing can embed from.
 */
final class FormOrigin implements ValidationRule
{
    /**
     * Fail a list holding a line that is not one https origin or host.
     *
     * @param  string  $attribute  The field's name.
     * @param  mixed  $value  The saved lines.
     * @param  Closure  $fail  Reports the message.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        foreach (is_array($value) ? $value : [$value] as $line) {
            if (is_string($line) && Origins::originOf($line) !== null) {
                continue;
            }

            $shown = is_string($line) ? $line : get_debug_type($line);
            $fail("'{$shown}' is not an https origin or host name. Enter one per line, such as forms.example.org. Wildcards and non-ASCII host names are not supported.");
        }
    }
}
