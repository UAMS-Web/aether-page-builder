<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Modifiers;

use Statamic\Contracts\Forms\Form as FormContract;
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
        return Form::all()->contains(fn (FormContract $form): bool => $form->handle() === $value);
    }
}
