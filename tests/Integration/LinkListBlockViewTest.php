<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Statamic\Assets\AssetContainer as FileAssetContainer;
use Statamic\Entries\Entry as FileEntry;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use Statamic\Fields\Field;
use Statamic\Fields\Value;
use Statamic\Modifiers\Modifier;
use Statamic\Stache\Stores\Store;

final class LinkListViewSafeCount extends Modifier
{
    public function index(mixed $value): int
    {
        return is_countable($value) ? count($value) : 1;
    }
}

it('renders the destinations from Statamic link and asset fields', function (int|string $maxFiles): void {
    app('statamic.modifiers')->put('safe_count', LinkListViewSafeCount::class);

    $root = storage_path('framework/testing/link-list-'.uniqid('', true));
    $this->beforeApplicationDestroyed(static function () use ($root): void {
        File::deleteDirectory($root);
    });
    foreach (['collections' => 'collections', 'entries' => 'collections', 'asset-containers' => 'asset-containers'] as $handle => $directory) {
        $store = Stache::store($handle);
        if (! $store instanceof Store) {
            throw new RuntimeException("The {$handle} store is unavailable.");
        }

        $store->directory($root.'/'.$directory);
    }

    config()->set('filesystems.disks.link-list-files', [
        'driver' => 'local',
        'root' => $root.'/files',
        'url' => '/documents',
        'visibility' => 'public',
    ]);

    $collection = Collection::make('link_list_destinations');
    $collection->routes('/{slug}');
    $collection->save();

    $entry = Entry::make();
    if (! $entry instanceof FileEntry) {
        throw new RuntimeException('The test needs a file-backed entry.');
    }

    $entry->id('staff-resources');
    $entry->collection($collection);
    $entry->slug('staff-resources');
    $entry->data(['title' => 'Staff Resources']);
    $entry->save();

    Storage::disk('link-list-files')->put('handbook.pdf', 'Handbook');
    $container = AssetContainer::make('link_list_files');
    if (! $container instanceof FileAssetContainer) {
        throw new RuntimeException('The test needs a file-backed asset container.');
    }

    $container->disk('link-list-files');
    $container->save();

    $link = new Field('url', ['type' => 'link']);
    $file = new Field('url', ['type' => 'assets', 'container' => 'link_list_files', 'max_files' => $maxFiles]);
    $markup = (string) Antlers::parse('{{ partial:page_builder/uamsweb_block_link_list }}', [
        // A link without a description does not carry the block's heading in its name
        'block' => ['block_heading' => 'Links'],
        'block_heading' => 'Resources',
        'background_color' => 'bg-auto',
        'items' => [
            [
                'type' => 'url',
                'heading' => 'Training',
                'url' => new Value('https://example.com/training?mode=full&region=central', 'url', $link->fieldtype()),
                'target' => true,
                'link_description' => 'Open Training',
            ],
            [
                'type' => 'url',
                'heading' => 'Staff Resources',
                'url' => new Value('entry::staff-resources', 'url', $link->fieldtype()),
                'target' => false,
            ],
            [
                'type' => 'asset_file',
                'heading' => 'Handbook',
                'url' => new Value(['handbook.pdf'], 'url', $file->fieldtype()),
                'target' => false,
            ],
        ],
    ], true);

    preg_match_all('/\bhref="([^"]*)"/', $markup, $destinations);

    expect($destinations[1])->toBe([
        'https://example.com/training?mode=full&amp;region=central',
        '/staff-resources',
        '/documents/handbook.pdf',
    ])
        ->and($markup)->toContain('target="_blank"')
        ->toContain('rel="noopener noreferrer"')
        ->toContain('aria-label="Open Training"')
        ->toContain('aria-label="Staff Resources"');
})->with([
    'single asset' => 1,
    'asset list' => '1',
]);

it('renders a plain destination passed to the shared subpage link item', function (): void {
    $markup = (string) Antlers::parse('{{ partial:page_builder/components/block_link_list_item }}', [
        'url' => '/about/leadership',
        'text' => 'Leadership',
    ], true);

    expect($markup)->toContain('href="/about/leadership"');
});

it('prints no id on a link list that is given none, even after a block that set one', function (): void {
    $markup = (string) Antlers::parse(
        '{{ block_id = "module-previous" }}'
        .'{{ partial:page_builder/components/block_link_list extra_class="subpages" block_heading="Subpages" }}<li>One</li>{{ /partial:page_builder/components/block_link_list }}',
        [],
        true,
    );

    expect($markup)->toContain('<section')
        ->and($markup)->not->toContain('module-previous')
        ->and($markup)->not->toContain('id="')
        ->and($markup)->not->toContain('aria-labelledby')
        ->and($markup)->toContain('aria-label="Subpages"');
});

it('names a link list with no id by its heading, and an automatic one by its heading id', function (): void {
    $plain = (string) Antlers::parse(
        '{{ block_id = "module-previous" }}{{ partial:page_builder/components/block_link_list extra_class="subpages" block_heading="Subpages" }}<li>One</li>{{ /partial:page_builder/components/block_link_list }}',
        [],
        true,
    );
    $auto = (string) Antlers::parse(
        '{{ block_id = "module-previous" }}{{ partial:page_builder/components/block_link_list extra_class="x" auto_block_id="true" block_heading="Resources" }}<li>One</li>{{ /partial:page_builder/components/block_link_list }}',
        [],
        true,
    );

    preg_match('/<section[^>]*\bid="([^"]+)"[^>]*\baria-labelledby="([^"]+)"/', $auto, $ids);
    $sectionId = $ids[1] ?? '';
    $labelledBy = $ids[2] ?? '';

    expect($plain)->toContain('aria-label="Subpages"')
        ->and($auto)->not->toContain('module-previous')->and($auto)->not->toContain('aria-label=')
        ->and($sectionId)->not->toBe('')
        ->and($labelledBy)->toBe($sectionId.'-title')
        ->and($auto)->toContain('id="'.$labelledBy.'"');
});
