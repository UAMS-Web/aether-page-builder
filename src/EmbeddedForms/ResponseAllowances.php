<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\EmbeddedForms;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\ResponsePrepared;

/**
 * Widens the content security policy of the responses that show an embedded form,
 * and of no others, when the site turns `embedded_forms.csp_allowances` on.
 *
 * It works in three steps, because the policy is written by the application after
 * the page is rendered, and a page served from the static cache is not rendered at
 * all. The tag records the origin on the request. When the response is prepared,
 * the record moves to a header, which the static cache keeps with the page. When
 * the request is handled, after every middleware has run, the header is taken off
 * and the policy headers are widened.
 */
final class ResponseAllowances
{
    /**
     * The request attribute holding the origins of the forms the request rendered.
     */
    public const string ATTRIBUTE = 'aether-page-builder.embed-origins';

    /**
     * The header that carries the origins into the static cache. Never sent to a visitor.
     */
    public const string HEADER = 'X-Aether-Embed-Origins';

    /**
     * The headers that hold a content security policy.
     */
    private const array POLICY_HEADERS = ['Content-Security-Policy', 'Content-Security-Policy-Report-Only'];

    /**
     * Note that the current request shows a form from this origin.
     *
     * @param  string  $origin  An allowed origin.
     */
    public function record(string $origin): void
    {
        // Recorded with the option off too, so a page cached then is ready when it is turned on
        $request = app(Request::class);
        // Equivalent mutant: the order of the record never shows, as the allowed list orders what is added
        // @pest-mutate-ignore: ConcatSwitchSides
        $request->attributes->set(self::ATTRIBUTE, $request->attributes->getString(self::ATTRIBUTE)." {$origin}");
    }

    /**
     * Put the recorded origins on the response, before the static cache stores it.
     *
     * @param  ResponsePrepared  $event  The response and its request.
     */
    public function stamp(ResponsePrepared $event): void
    {
        $origins = $event->request->attributes->getString(self::ATTRIBUTE);

        if ($origins !== '') {
            // Keep what a cached page already carries: a hit renders only its `nocache` regions
            $event->response->headers->set(self::HEADER, implode(' ', [...$event->response->headers->all(self::HEADER), $origins]));
        }
    }

    /**
     * Take the origins off the finished response and allow them in its policy.
     *
     * @param  RequestHandled  $event  The response and its request.
     */
    public function apply(RequestHandled $event): void
    {
        $headers = $event->response->headers;

        // Collect what the response carries and what this request rendered, which an error
        // page holds on the request alone
        $recorded = $event->request->attributes->getString(self::ATTRIBUTE);

        if (! $headers->has(self::HEADER) && $recorded === '') {
            return;
        }

        $found = implode(' ', [...$headers->all(self::HEADER), $recorded]);
        $headers->remove(self::HEADER);

        if (config('aether-page-builder.embedded_forms.csp_allowances') !== true) {
            return;
        }

        // Keep only what is still on the allowed list, which a cached page may predate
        $frames = array_intersect(AllowedList::origins(), explode(' ', $found));

        if ($frames === []) {
            return;
        }

        foreach (self::POLICY_HEADERS as $name) {
            // Several headers of one name mean what one header with commas means
            if ($headers->has($name)) {
                $headers->set($name, ContentSecurityPolicy::widen(implode(', ', $headers->all($name)), $frames));
            }
        }
    }
}
