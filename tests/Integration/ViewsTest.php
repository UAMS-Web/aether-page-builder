<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * The views the add-on ships resolve by the names the host's templates use, and a host copy wins.
 *
 * @command  vendor/bin/pest tests/Integration/ViewsTest.php
 */

/**
 * The names of the shipped views under a folder, as templates refer to them.
 *
 * @param  string  $folder  `page_builder` or `sets`.
 * @return list<string> Names such as `page_builder.components._card_body`, sorted.
 */
function shippedViewNames(string $folder): array
{
    $root = __DIR__.'/../../resources/views';
    $names = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$folder}", FilesystemIterator::SKIP_DOTS)) as $file) {
        if (! $file instanceof SplFileInfo || ! str_ends_with($file->getFilename(), '.antlers.html')) {
            continue;
        }

        $relative = substr($file->getPathname(), strlen($root) + 1, -strlen('.antlers.html'));
        $names[] = str_replace(['\\', '/'], '.', $relative);
    }

    sort($names);

    return $names;
}

/**
 * The application's file view finder.
 *
 * @return FileViewFinder The finder the view factory looks views up with.
 */
function viewFinder(): FileViewFinder
{
    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder is not a file view finder.');
    }

    return $finder;
}

it('ships the page builder and set views: those the host held at the move, the embedded form blocks and the timeline block', function (): void {
    // Expect the counts the host held at the move, plus two embedded form blocks, their frame component, the timeline block, the link name component, the Bio image component and the contact link style
    $pageBuilder = shippedViewNames('page_builder');
    expect($pageBuilder)->toHaveCount(39)
        ->and(shippedViewNames('sets'))->toHaveCount(10)
        ->and(array_filter($pageBuilder, fn (string $name): bool => str_contains($name, '.components.')))->toHaveCount(20);
});

it('resolves every shipped view through the view finder', function (string $name): void {
    // Expect the view to exist under the name a template would use
    expect(View::exists($name))->toBeTrue();
})->with(fn (): array => [...shippedViewNames('page_builder'), ...shippedViewNames('sets')]);

it('has a view for every registered block and set', function (): void {
    // Compare each registered handle with the shipped views
    $registry = app(BlockRegistry::class);
    $missing = [];
    foreach ($registry->handles(BlockRegistry::BLOCK) as $handle) {
        if (! View::exists("page_builder._{$handle}")) {
            $missing[] = $handle;
        }
    }

    foreach ($registry->handles(BlockRegistry::SET) as $handle) {
        if (! View::exists("sets._{$handle}")) {
            $missing[] = "sets._{$handle}";
        }
    }

    // Expect none, because the three Find-a-Doc blocks are registered by the clinical add-on
    expect($missing)->toBe([]);
});

it('looks in the add-on views last, so a host view of the same name wins', function (): void {
    // Expect the add-on's folder to be the final place the finder looks
    $paths = viewFinder()->getPaths();
    expect(realpath((string) end($paths)))->toBe(realpath(__DIR__.'/../../resources/views'));

    // Put a host view for a shipped name first in the lookup
    $host = sys_get_temp_dir().'/aether-host-views-'.uniqid('', true);
    mkdir("{$host}/sets", 0777, true);
    file_put_contents("{$host}/sets/_pull_quote.antlers.html", 'HOST');
    viewFinder()->prependLocation($host);

    // Expect the host file to be the one found, and a name the host lacks to fall through to the add-on
    $found = viewFinder()->find('sets._pull_quote');
    expect(realpath($found))->toBe(realpath("{$host}/sets/_pull_quote.antlers.html"))
        ->and(View::exists('sets._text'))->toBeTrue();
});
