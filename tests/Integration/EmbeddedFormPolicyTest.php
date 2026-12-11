<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Http\Response as LaravelResponse;
use Illuminate\Support\Facades\Route;
use Statamic\Addons\FileSettingsRepository;
use Statamic\Contracts\Addons\Settings;
use Statamic\Contracts\Addons\SettingsRepository;
use Statamic\Facades\Addon;
use Statamic\Facades\Antlers;
use Statamic\StaticCaching\Middleware\Cache;
use Symfony\Component\HttpFoundation\Response;
use UAMSWeb\Aether\PageBuilder\EmbeddedForms\ResponseAllowances;

/**
 * Only a response that shows an allowed form has its content security policy widened.
 *
 * @command  vendor/bin/pest tests/Integration/EmbeddedFormPolicyTest.php
 */

/**
 * Stands in for the application's own middleware, which writes the policy after the page is made.
 */
final class WritesSitePolicy
{
    public static string $header = 'Content-Security-Policy';

    public static int $renders = 0;

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set(self::$header, "default-src 'self'; frame-src 'self'; script-src 'self'");

        return $response;
    }
}

const SITE_POLICY = "default-src 'self'; frame-src 'self'; script-src 'self'";

const FORM_POLICY = "default-src 'self'; frame-src 'self' https://forms.example.org; script-src 'self' https://cdn.jsdelivr.net/npm/@iframe-resizer/parent@5.5.9/index.umd.js";

beforeEach(function (): void {
    // Serve the saved list from memory, so parallel workers share no settings file
    app()->instance(SettingsRepository::class, new class extends FileSettingsRepository
    {
        /** @var list<string> */
        public array $origins = ['forms.example.org', 'two.example.org'];

        public function find(string $addon): Settings
        {
            return $this->make(Addon::get($addon), ['allowed_origins' => $this->origins]);
        }
    });

    config()->set('aether-page-builder.embedded_forms.csp_allowances', true);
    WritesSitePolicy::$header = 'Content-Security-Policy';
    WritesSitePolicy::$renders = 0;
    app(Kernel::class)->pushMiddleware(WritesSitePolicy::class);

    // A page that renders a form for each address in its `forms` query. It takes the place of
    // Statamic's catch-all route, which would answer first, and passes through the static
    // cache, which does nothing until a test names a strategy.
    Route::get('/{segments?}', static function (Request $request): string {
        WritesSitePolicy::$renders++;

        $live = $request->query('live')
            ? (string) Antlers::parse('{{ nocache }}{{ aether_embedded_form url="https://two.example.org/b" }}{{ embed_src }}{{ /aether_embedded_form }}{{ /nocache }}', [], true)
            : '';

        return $live.implode('', array_map(
            static fn (mixed $url): string => (string) Antlers::parse('{{ aether_embedded_form :url="url" }}{{ embed_src }}{{ /aether_embedded_form }}', ['url' => $url], true),
            (array) $request->query('forms', []),
        ));
    })->where('segments', '.*')->middleware(Cache::class);
});

/**
 * The address of the test page with these forms on it.
 */
function formPage(string ...$forms): string
{
    return '/page?'.http_build_query(['forms' => $forms]);
}

it('widens the policy of a response that shows a form, in either header', function (string $header): void {
    WritesSitePolicy::$header = $header;

    $this->get(formPage('https://forms.example.org/a', 'https://forms.example.org/b'))
        ->assertHeader($header, FORM_POLICY)
        ->assertHeaderMissing(ResponseAllowances::HEADER);
})->with(['Content-Security-Policy', 'Content-Security-Policy-Report-Only']);

it('allows each origin a page frames', function (): void {
    $policy = (string) $this->get(formPage('https://forms.example.org/a', 'https://two.example.org/b'))
        ->headers->get('Content-Security-Policy');

    expect($policy)->toContain("frame-src 'self' https://forms.example.org https://two.example.org;");
});

it('leaves the policy alone without an allowed form or with the option off', function (bool $on, array $forms): void {
    config()->set('aether-page-builder.embedded_forms.csp_allowances', $on);

    $this->get(formPage(...array_filter($forms, is_string(...))))
        ->assertHeader('Content-Security-Policy', SITE_POLICY)
        ->assertHeaderMissing(ResponseAllowances::HEADER);
})->with([
    'no form' => [true, []],
    'a refused address' => [true, ['https://evil.example/a']],
    'the option off' => [false, ['https://forms.example.org/a']],
]);

it('keeps the sources on a page served from the half static cache', function (): void {
    config()->set('statamic.static_caching.strategy', 'half');
    $url = formPage('https://forms.example.org/a');

    $this->get($url)->assertHeader('Content-Security-Policy', FORM_POLICY);
    $this->get($url)
        ->assertHeader('Content-Security-Policy', FORM_POLICY)
        ->assertHeaderMissing(ResponseAllowances::HEADER);

    expect(WritesSitePolicy::$renders)->toBe(1);
});

it('drops an origin from a cached page once it leaves the list or the option is turned off', function (Closure $withdraw): void {
    config()->set('statamic.static_caching.strategy', 'half');
    $url = formPage('https://forms.example.org/a');
    $this->get($url)->assertHeader('Content-Security-Policy', FORM_POLICY);

    $withdraw();

    $this->get($url)
        ->assertHeader('Content-Security-Policy', SITE_POLICY)
        ->assertHeaderMissing(ResponseAllowances::HEADER);
    expect(WritesSitePolicy::$renders)->toBe(1);
})->with([
    'off the list' => [function (): void {
        $settings = app(SettingsRepository::class);
        if (! property_exists($settings, 'origins')) {
            throw new RuntimeException('The in-memory settings repository is not bound.');
        }
        $settings->origins = [];
    }],
    'option off' => [function (): void {
        config()->set('aether-page-builder.embedded_forms.csp_allowances', false);
    }],
]);

it('adds a script source only for an https address that can stand in a policy', function (mixed $src, ?string $source): void {
    config()->set('aether-page-builder.embedded_forms.resizer_src', $src);

    $policy = (string) $this->get(formPage('https://forms.example.org/a'))->headers->get('Content-Security-Policy');

    expect($policy)->toEndWith($source === null ? "script-src 'self'" : "script-src 'self' {$source}");
})->with([
    'a query is left off' => ['https://cdn.example.net:8443/r.js?v=1', 'https://cdn.example.net:8443/r.js'],
    'no path' => ['https://cdn.example.net', 'https://cdn.example.net'],
    'a file on this site' => ['/js/resizer.js', null],
    'plain http' => ['http://cdn.example.net/r.js', null],
    'a path that would end the directive' => ['https://cdn.example.net/r.js;x', null],
    'no host' => ['https://', null],
    'not text' => [null, null],
]);

it('adds nothing to a response without a policy', function (): void {
    WritesSitePolicy::$header = 'X-Not-A-Policy';

    $this->get(formPage('https://forms.example.org/a'))
        ->assertHeaderMissing('Content-Security-Policy')
        ->assertHeaderMissing('Content-Security-Policy-Report-Only');
});

it('keeps the cached sources beside those of a nocache region on a half static cache hit', function (): void {
    config()->set('statamic.static_caching.strategy', 'half');
    $url = formPage('https://forms.example.org/a').'&live=1';
    $both = "frame-src 'self' https://forms.example.org https://two.example.org;";

    // The first render, then the hit
    expect((string) $this->get($url)->headers->get('Content-Security-Policy'))->toContain($both);
    expect((string) $this->get($url)->headers->get('Content-Security-Policy'))->toContain($both);

    expect(WritesSitePolicy::$renders)->toBe(1);
});

it('widens a page that was cached while the option was off, once it is on', function (): void {
    config()->set('statamic.static_caching.strategy', 'half');
    config()->set('aether-page-builder.embedded_forms.csp_allowances', false);

    $url = formPage('https://forms.example.org/a');
    $this->get($url)->assertHeader('Content-Security-Policy', SITE_POLICY);

    config()->set('aether-page-builder.embedded_forms.csp_allowances', true);

    $this->get($url)->assertHeader('Content-Security-Policy', FORM_POLICY);
    expect(WritesSitePolicy::$renders)->toBe(1);
});

it('widens a response that was never prepared by the router, from the request alone', function (): void {
    $request = Request::create('/missing');
    $request->attributes->set(ResponseAllowances::ATTRIBUTE, 'https://forms.example.org');

    $response = new LaravelResponse('', 404, ['Content-Security-Policy' => SITE_POLICY]);

    app(ResponseAllowances::class)->apply(new RequestHandled($request, $response));

    expect($response->headers->get('Content-Security-Policy'))->toBe(FORM_POLICY);
});

it('does not read the allowed list for a response that showed no form', function (): void {
    app()->instance(SettingsRepository::class, new class extends FileSettingsRepository
    {
        public function find(string $addon): Settings
        {
            throw new RuntimeException('The settings were read.');
        }
    });

    $this->get(formPage())->assertOk()->assertHeader('Content-Security-Policy', SITE_POLICY);
});

it('widens a policy sent as two headers', function (): void {
    $request = Request::create('/page');
    $request->attributes->set(ResponseAllowances::ATTRIBUTE, 'https://forms.example.org');

    $response = new LaravelResponse('');
    $response->headers->set('Content-Security-Policy', ["frame-src 'self'", "frame-src 'none'"]);

    app(ResponseAllowances::class)->apply(new RequestHandled($request, $response));

    expect($response->headers->all('content-security-policy'))
        ->toBe(["frame-src 'self' https://forms.example.org, frame-src https://forms.example.org"]);
});
