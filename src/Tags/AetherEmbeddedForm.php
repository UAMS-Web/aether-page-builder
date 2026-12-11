<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Tags;

use Statamic\Tags\Tags;
use UAMSWeb\Aether\PageBuilder\EmbeddedForms\AllowedList;
use UAMSWeb\Aether\PageBuilder\EmbeddedForms\Origins;
use UAMSWeb\Aether\PageBuilder\EmbeddedForms\ResponseAllowances;

/**
 * Decides whether an Embedded Form block's address may be framed, and gives its
 * views the addresses they print.
 */
class AetherEmbeddedForm extends Tags
{
    /**
     * The values for the address in the `url` parameter.
     *
     * @return array{embed_allowed: bool, embed_src: string, embed_url: string, embed_origin: string, embed_resizer_src: string, embed_resizer_integrity: string, embed_script_src: string}
     */
    public function index(): array
    {
        // Check the address against the saved list
        $url = $this->params->get('url');
        // Equivalent mutant: anything put in place of the empty string is no https address, so it is refused the same way
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        $url = is_string($url) ? trim($url) : '';

        $origin = Origins::allowedOrigin($url, AllowedList::origins());

        // Let the response's content security policy admit the frame and its script
        if ($origin !== null) {
            app(ResponseAllowances::class)->record($origin);
        }

        $src = config('aether-page-builder.embedded_forms.resizer_src');
        $integrity = config('aether-page-builder.embedded_forms.resizer_integrity');

        return [
            'embed_allowed' => $origin !== null,
            'embed_src' => $origin === null ? '' : Origins::embedUrl($url),
            'embed_url' => $origin === null ? '' : $url,
            'embed_origin' => $origin ?? '',
            'embed_resizer_src' => is_string($src) ? $src : '',
            'embed_resizer_integrity' => is_string($integrity) ? $integrity : '',
            'embed_script_src' => asset('vendor/aether-page-builder/frontend/embedded-forms.js'),
        ];
    }
}
