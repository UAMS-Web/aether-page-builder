<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Modifiers;

use Statamic\Facades\Form;
use Statamic\Modifiers\Modifier;

/**
 * Whether a form with the given handle exists now: `{{ if $form_handle | aether_form_exists }}`.
 *
 * Statamic has no tag for this. `{form:exists}` is read as a form named `exists` or, with a
 * `handle`, renders that form, and throws when there is none.
 */
class AetherFormExists extends Modifier
{
    public function index(mixed $value): bool
    {
        // `find` reads the one form asked for, so a broken file of another form does not break the page
        return is_string($value) && $value !== '' && filled(Form::find($value));
    }
}
