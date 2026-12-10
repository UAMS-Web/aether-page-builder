<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\EmbeddedForms;

use Statamic\Facades\Addon;

/**
 * The origins a form may be embedded from, as the site owner saved them in the
 * add-on's settings in the Control Panel.
 */
final class AllowedList
{
    /**
     * The allowed origins, cleaned on the way out because the settings file can be
     * edited by hand. Empty until somebody saves one, so nothing embeds by default.
     *
     * @return list<string>
     */
    public static function origins(): array
    {
        $saved = Addon::get('uams-web/aether-page-builder')->setting('allowed_origins');

        return is_array($saved) ? Origins::parseList($saved) : [];
    }
}
