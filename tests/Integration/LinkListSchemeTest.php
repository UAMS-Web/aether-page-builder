<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;
use Statamic\Modifiers\Modifier;
use Statamic\Tags\Tags;

/**
 * Stands in for the host's `safe_count` modifier, which the side-by-side template uses and this package does not ship.
 */
class LinkSchemeSafeCount extends Modifier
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
 * Stands in for the host's `glide` tag.
 */
class LinkSchemeGlide extends Tags
{
    /**
     * An image path.
     *
     * @return string A fixed path.
     */
    public function index(): string
    {
        return '/test-image';
    }
}

/**
 * A link in a link list, a side-by-side link list or a card title renders only when its scheme is one a visitor may follow.
 *
 * @command  vendor/bin/pest tests/Integration/LinkListSchemeTest.php
 *
 * @see https://github.com/UAMS-Web/aether-page-builder/issues/185
 */
beforeEach(function (): void {
    // Serve the block wrapper the host owns, so the block renders into plain markup
    $this->host = sys_get_temp_dir().'/aether-link-scheme-host-'.uniqid('', true);
    mkdir("{$this->host}/page_builder", 0777, true);
    file_put_contents("{$this->host}/page_builder/_uamsweb_block.antlers.html", '<section>{{ slot }}</section>');
    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder is not a file view finder.');
    }

    $finder->prependLocation($this->host);

    // Register the stand-ins for the host's tag and modifier
    app('statamic.tags')->put('glide', LinkSchemeGlide::class);
    LinkSchemeSafeCount::register();
});

afterEach(function (): void {
    // Remove the host view folder this test wrote
    @unlink("{$this->host}/page_builder/_uamsweb_block.antlers.html");
    @rmdir("{$this->host}/page_builder");
    @rmdir($this->host);
});

/**
 * Render a link list item for one link.
 *
 * @param  string  $url  The stored link.
 * @return string The rendered markup, trimmed.
 */
function renderLinkListItem(string $url): string
{
    return trim((string) Antlers::parse('{{ partial:page_builder/components/block_link_list_item }}', ['text' => 'Item text', 'url' => $url], true));
}

/**
 * Render a card title for one link.
 *
 * @param  string  $url  The stored link.
 * @param  bool  $hasLink  Whether the title is meant to link.
 * @return string The rendered markup, trimmed.
 */
function renderCardTitle(string $url, bool $hasLink = true): string
{
    return trim((string) Antlers::parse('{{ partial:page_builder/components/card_title }}', ['heading' => 'Card heading', 'has_link' => $hasLink, 'url' => $url], true));
}

/**
 * Render a side-by-side block whose link list holds the given links.
 *
 * @param  list<string>  $urls  The links, one item each.
 * @return string The rendered markup, trimmed.
 */
function renderSideBySideLinks(array $urls): string
{
    $block = [
        'text_layout' => 'link-list',
        'block_heading' => 'Resources',
        'body_link_list' => 'Find the help you need.',
        'link_list' => array_map(fn (string $url): array => ['text' => 'Item', 'url' => $url, 'description' => 'An item'], $urls),
        'include_more' => false,
        'image' => ['id' => 'images::photo.jpg', 'url' => '/images/photo.jpg'],
        'image_crop' => 'top',
        'image_anchor' => 'right',
        'image_position' => 'left',
        'background_color' => 'bg-auto',
    ];

    return trim((string) Antlers::parse('{{ partial:page_builder/uamsweb_block_image_side_by_side }}', array_merge($block, ['block' => $block]), true));
}

dataset('followable links', [
    'https' => ['https://example.com/a'],
    'mixed-case scheme' => ['HTTPS://EXAMPLE.COM/A'],
    'mailto' => ['mailto:someone@example.com'],
    'tel' => ['tel:+15015550100'],
    'root-relative path' => ['/about/team'],
    'relative path' => ['about/team'],
    'in-page anchor' => ['#details'],
    'query only' => ['?page=2'],
    'protocol-relative' => ['//cdn.example.com/x'],
]);

dataset('unfollowable links', [
    'lower case' => ['javascript:alert(1)'],
    'mixed case' => ['JaVaScRiPt:alert(1)'],
    'leading whitespace' => ['  javascript:alert(1)'],
    'leading control character' => ["\x01javascript:alert(1)"],
    'tab inside the scheme' => ["java\tscript:alert(1)"],
    'newline inside the scheme' => ["java\nscript:alert(1)"],
    'data' => ['data:text/html,x'],
    'vbscript' => ['vbscript:msgbox(1)'],
]);

it('links a link list item whose scheme a visitor may follow', function (string $url): void {
    // Expect the link, unchanged
    expect(renderLinkListItem($url))->toContain('href="'.$url.'"')->toContain('Item text');
})->with('followable links');

it('renders a link list item with a script link as plain text, with no anchor', function (string $url): void {
    $out = renderLinkListItem($url);

    // Expect the text kept and nothing clickable
    expect($out)->toContain('Item text')
        ->not->toContain('<a')
        ->not->toContain('href')
        ->not->toContain('script');
})->with('unfollowable links');

it('links a card title whose scheme a visitor may follow', function (string $url): void {
    // Expect the link, unchanged, in both the href and the content attribute
    expect(renderCardTitle($url))->toContain('href="'.$url.'"')
        ->toContain('content="'.$url.'"')
        ->toContain('Card heading');
})->with('followable links');

it('renders a card title with a script link as plain text, with no anchor', function (string $url): void {
    $out = renderCardTitle($url);

    // Expect the heading kept and nothing clickable
    expect($out)->toContain('Card heading')
        ->not->toContain('<a')
        ->not->toContain('href')
        ->not->toContain('script');
})->with('unfollowable links');

it('renders a card title with no link when it is not meant to link, even for a followable link', function (): void {
    // Expect the heading and no anchor
    expect(renderCardTitle('/about/team', false))->toContain('Card heading')->not->toContain('<a');
});

it('prints a side-by-side link list whose links a visitor may follow', function (): void {
    // Expect every link printed
    expect(renderSideBySideLinks(['/one', 'https://example.com/two', 'mailto:someone@example.com']))
        ->toContain('href="/one"')
        ->toContain('href="https://example.com/two"')
        ->toContain('href="mailto:someone@example.com"');
});

it('prints nothing of a side-by-side link list that holds a script link', function (string $url): void {
    $out = renderSideBySideLinks(['/one', $url, '/three']);

    // Expect the block hidden, as it is for an item with no link, and no script URL anywhere
    expect($out)->toBe('')->not->toContain('script');
})->with('unfollowable links');
