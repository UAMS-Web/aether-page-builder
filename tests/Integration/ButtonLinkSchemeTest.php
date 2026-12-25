<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;
use Statamic\Fields\Value;
use Statamic\Modifiers\Modifier;
use UAMSWeb\Aether\PageBuilder\Modifiers\SafeButtonUrl;

/**
 * Stands in for the host's `safe_count` modifier, which the action bar template uses and this package does not ship.
 */
class StubSafeCountModifier extends Modifier
{
    /**
     * The handle templates use.
     *
     * @var list<string>|string
     */
    protected static $handle = 'safe_count';

    /**
     * Count what can be counted.
     *
     * @param  mixed  $value  The value to count.
     * @param  array<int, mixed>  $params  Unused.
     * @param  array<string, mixed>  $context  Unused.
     * @return int The number of items, or 0 when the value is not countable.
     */
    public function index($value, $params, $context): int
    {
        return is_countable($value) ? count($value) : 0;
    }
}

/**
 * A button link renders only when its scheme is one a visitor may follow, in the shared button partial and in the action bar's own button.
 *
 * @command  vendor/bin/pest tests/Integration/ButtonLinkSchemeTest.php
 *
 * @see https://github.com/UAMS-Web/aether-page-builder/issues/179
 */
beforeEach(function (): void {
    // Serve the block wrapper the host owns, so the action bar renders into plain markup
    $this->host = sys_get_temp_dir().'/aether-button-host-'.uniqid('', true);
    mkdir("{$this->host}/page_builder", 0777, true);
    file_put_contents("{$this->host}/page_builder/_uamsweb_block.antlers.html", '<section>{{ slot }}</section>');
    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder is not a file view finder.');
    }

    $finder->prependLocation($this->host);

    // Register the stand-in for the host's `safe_count` modifier
    StubSafeCountModifier::register();
});

afterEach(function (): void {
    // Remove the host view folder this test wrote
    @unlink("{$this->host}/page_builder/_uamsweb_block.antlers.html");
    @rmdir("{$this->host}/page_builder");
    @rmdir($this->host);
});

/**
 * Render the shared button partial for one link.
 *
 * @param  mixed  $url  The stored link.
 * @return string The rendered markup, trimmed.
 */
function renderButton(mixed $url): string
{
    $scope = ['button_text' => 'Go', 'button_url' => $url, 'background_color' => 'bg-white'];

    return trim((string) Antlers::parse('{{ partial:page_builder/components/item_button }}', $scope, true));
}

/**
 * Render an action bar of three items, the first carrying the given link.
 *
 * @param  string  $url  The first item's link.
 * @return string The rendered markup, trimmed.
 */
function renderActionBar(string $url): string
{
    $item = fn (string $link): array => ['heading' => 'Item', 'body' => 'Body', 'button_text' => 'Go', 'button_url' => $link];
    $scope = [
        'block_heading' => 'Bar',
        'background_color' => 'bg-white',
        'items' => [$item($url), $item('https://example.com/2'), $item('https://example.com/3')],
    ];

    return trim((string) Antlers::parse('{{ partial:page_builder/uamsweb_block_action_bar }}', $scope, true));
}

dataset('allowed links', [
    'https' => ['https://example.com/a?b=1', 'https://example.com/a?b=1'],
    'http' => ['http://example.com', 'http://example.com'],
    'mixed-case scheme' => ['HTTPS://EXAMPLE.COM', 'HTTPS://EXAMPLE.COM'],
    'mailto' => ['mailto:someone@example.com', 'mailto:someone@example.com'],
    'tel' => ['tel:+15015550100', 'tel:+15015550100'],
    'root-relative path' => ['/about/team', '/about/team'],
    'relative path' => ['about/team', 'about/team'],
    'in-page anchor' => ['#details', '#details'],
    'query only' => ['?page=2', '?page=2'],
    'protocol-relative' => ['//cdn.example.com/x', '//cdn.example.com/x'],
    'colon after the first slash' => ['/a:b', '/a:b'],
    'surrounding whitespace' => ['  https://example.com  ', 'https://example.com'],
]);

dataset('script links', [
    'javascript' => ['javascript:alert(1)'],
    'mixed-case javascript' => ['JaVaScRiPt:alert(1)'],
    'leading spaces' => ['   javascript:alert(1)'],
    'leading control character' => ["\x01javascript:alert(1)"],
    'tab inside the scheme' => ["java\tscript:alert(1)"],
    'newline inside the scheme' => ["java\nscript:alert(1)"],
    'leading no-break space' => ["\u{00A0}javascript:alert(1)"],
    'data' => ['data:text/html,<p>x</p>'],
    'vbscript' => ['vbscript:alert(1)'],
    'file' => ['file:///etc/passwd'],
]);

it('renders a link a visitor may follow, unchanged', function (string $stored, string $expected): void {
    // Expect the link in the href, escaped and trimmed
    expect(renderButton($stored))->toContain('href="'.$expected.'"');
})->with('allowed links');

it('renders no button for a link whose scheme is not on the allow-list', function (string $stored): void {
    // Expect nothing at all, so no anchor carries the script URL
    expect(renderButton($stored))->toBe('');
})->with('script links');

it('renders no button when the link is empty', function (): void {
    // Expect nothing for a missing link, as before
    expect(renderButton(''))->toBe('')
        ->and(renderButton(null))->toBe('');
});

it('reads the link out of a field value', function (): void {
    // Build field values the way an augmented entry carries them
    $safe = new Value('/about', 'button_url');
    $unsafe = new Value('javascript:alert(1)', 'button_url');

    // Expect the safe link rendered and the unsafe one dropped
    expect(renderButton($safe))->toContain('href="/about"')
        ->and(renderButton($unsafe))->toBe('');
});

it('keeps an action bar whose links all may be followed', function (): void {
    // Expect the bar and its first link
    expect(renderActionBar('https://example.com/1'))->toContain('href="https://example.com/1"');
});

it('renders no action bar when one of its links is a script URL', function (string $stored): void {
    // Expect an empty render, because a required link is unusable
    expect(renderActionBar($stored))->toBe('');
})->with('script links');

it('returns nothing from the modifier for a value that is not a string', function (): void {
    // Expect null for an array and for a number, which carry no link
    $modifier = new SafeButtonUrl;
    expect($modifier->index(['https://example.com'], [], []))->toBeNull()
        ->and($modifier->index(5, [], []))->toBeNull();
});

it('returns nothing from the modifier for a link that is not valid UTF-8', function (): void {
    // Expect null, because the scheme cannot be read from invalid bytes
    expect((new SafeButtonUrl)->index("\xC3\x28", [], []))->toBeNull();
});

it('returns the trimmed link from the modifier whether or not it has a scheme', function (string $stored, string $expected): void {
    // Expect the link without surrounding whitespace
    expect((new SafeButtonUrl)->index($stored, [], []))->toBe($expected);
})->with([
    'relative' => ['  /about  ', '/about'],
    'allowed scheme' => ["\t https://example.com/a \n", 'https://example.com/a'],
]);

it('returns nothing from the modifier for an empty link or one that is only whitespace', function (string $stored): void {
    // Expect null, since nothing is left to judge once whitespace is gone
    expect((new SafeButtonUrl)->index($stored, [], []))->toBeNull();
})->with(['empty' => [''], 'spaces' => ['   '], 'no-break space' => ["\u{00A0}"]]);

it('unwraps a field value in the modifier before judging the link', function (): void {
    // Expect the stored string from an allowed value and null from a script one
    expect((new SafeButtonUrl)->index(new Value('/about', 'button_url'), [], []))->toBe('/about')
        ->and((new SafeButtonUrl)->index(new Value('javascript:alert(1)', 'button_url'), [], []))->toBeNull();
});
