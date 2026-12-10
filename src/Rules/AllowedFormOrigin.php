<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use UAMSWeb\Aether\PageBuilder\EmbeddedForms\AllowedList;
use UAMSWeb\Aether\PageBuilder\EmbeddedForms\Origins;

/**
 * Tells an editor, on save, that a form address will not render because its origin
 * is not on the allowed list.
 */
final class AllowedFormOrigin implements ValidationRule
{
    /**
     * Fail an address that is not an https URL on an allowed origin.
     *
     * @param  string  $attribute  The field's name.
     * @param  mixed  $value  The address typed.
     * @param  Closure  $fail  Reports the message.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && Origins::allowedOrigin(trim($value), AllowedList::origins()) !== null) {
            return;
        }

        $fail('This form will not be shown: its address must be an https address on the allowed list. A site administrator edits the list in the settings of the Aether Page Builder add-on.');
    }
}
