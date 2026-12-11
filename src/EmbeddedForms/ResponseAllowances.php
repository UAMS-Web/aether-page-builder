<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\EmbeddedForms;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\ResponsePrepared;
use Symfony\Component\HttpFoundation\Request as BaseRequest;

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
        $request->attributes->set(self::ATTRIBUTE, [...self::recorded($request), $origin]);
    }

    /**
     * Put the recorded origins on the response, before the static cache stores it.
     *
     * @param  ResponsePrepared  $event  The response and its request.
     */
    public function stamp(ResponsePrepared $event): void
    {
        $origins = self::recorded($event->request);

        if ($origins !== []) {
            // Keep what a cached page already carries: a hit renders only its `nocache` regions
            $event->response->headers->set(self::HEADER, implode(' ', [...$event->response->headers->all(self::HEADER), ...$origins]));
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
        $found = [...$headers->all(self::HEADER), ...self::recorded($event->request)];

        if ($found === []) {
            return;
        }

        $headers->remove(self::HEADER);

        if (config('aether-page-builder.embedded_forms.csp_allowances') !== true) {
            return;
        }

        // Keep only what is still on the allowed list, which a cached page may predate
        $frames = array_values(array_intersect(AllowedList::origins(), explode(' ', implode(' ', $found))));

        if ($frames === []) {
            return;
        }

        $script = self::scriptSource(config('aether-page-builder.embedded_forms.resizer_src'));

        foreach (self::POLICY_HEADERS as $name) {
            $policies = array_values(array_filter($headers->all($name), is_string(...)));

            if ($policies !== []) {
                $headers->set($name, array_map(
                    static fn (string $policy): string => ContentSecurityPolicy::widen($policy, $frames, $script),
                    $policies,
                ));
            }
        }
    }

    /**
     * The origins recorded on a request.
     *
     * @param  BaseRequest  $request  The request.
     * @return list<string> The origins.
     */
    private static function recorded(BaseRequest $request): array
    {
        $origins = $request->attributes->get(self::ATTRIBUTE);

        return is_array($origins) ? array_values(array_filter($origins, is_string(...))) : [];
    }

    /**
     * The policy source for the resizer script: its address without a query. Null for
     * an address on this site, which the policy's own `'self'` covers, and for one
     * that cannot stand in a policy.
     *
     * @param  mixed  $src  The configured script address.
     * @return ?string The source.
     */
    private static function scriptSource(mixed $src): ?string
    {
        if (! is_string($src) || ! str_starts_with($src, 'https://')) {
            return null;
        }

        $origin = Origins::originOf($src);
        $path = (string) parse_url($src, PHP_URL_PATH);

        return $origin === null || preg_match('/[;,\s\'"]/', $path) === 1 ? null : $origin.$path;
    }
}
