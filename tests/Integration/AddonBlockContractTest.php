<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;
use Statamic\Facades\Fieldset;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * A stub add-on registers a block the way the wiki page "Register a block from your add-on" says, and the page
 * builder lists it, resolves its fieldset import and view, lets a host view win, and turns it off by config.
 *
 * Already covered elsewhere and not repeated here: the grouped config of a registered block, option defaults,
 * group order and ordering within a group (`BlockRegistryTest`), the `blocks.disabled` list on a registry built by
 * hand (`BlockRegistryTest`), and the shipped views resolving with a host view of the same name winning
 * (`ViewsTest`). What this file adds is the whole path through a provider that is not this add-on.
 *
 * @command  vendor/bin/pest tests/Integration/AddonBlockContractTest.php
 */

/**
 * The provider of a stub add-on: what a real add-on's `boot()` does to offer one block.
 */
final class StubAddonBlockProvider extends ServiceProvider
{
    /**
     * The block this stub add-on offers.
     */
    public const string BLOCK = 'uamsweb_block_stub_notice';

    /**
     * Serve the add-on's fieldsets and views, then register the block.
     */
    public function boot(): void
    {
        // Read the folder this test built for the add-on
        $directory = config('stub-addon.directory');
        if (! is_string($directory)) {
            throw new RuntimeException('The stub add-on folder is not set.');
        }

        // Serve the fieldsets as `stub-addon::<handle>`, and the views after the host's
        Fieldset::addNamespace('stub-addon', "{$directory}/fieldsets");
        View::addLocation("{$directory}/views");

        // Offer the block in the page builder
        $this->app->make(BlockRegistry::class)->registerBlock(self::BLOCK, 'stub-addon::'.self::BLOCK, [
            'display' => 'Stub Notice',
            'instructions' => 'A notice from a stub add-on',
            'icon' => 'link',
            'group' => 'text',
            'order' => -1,
        ]);
    }
}

/**
 * The application's file view finder.
 *
 * @return FileViewFinder The finder the view factory looks views up with.
 */
function stubAddonViewFinder(): FileViewFinder
{
    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder is not a file view finder.');
    }

    return $finder;
}

/**
 * Render the stub block through the name a host template calls.
 *
 * @param  array<string, mixed>  $scope  The block's values.
 * @return string The rendered markup, trimmed.
 */
function renderStubBlock(array $scope = []): string
{
    return trim((string) Antlers::parse('{{ partial:page_builder/uamsweb_block_stub_notice }}', array_merge([
        'block_heading' => 'Heading from the block',
    ], $scope), true));
}

beforeEach(function (): void {
    // Build the add-on's folder: a fieldset that imports a shared block field, and a view that uses the wrapper
    $this->addon = sys_get_temp_dir().'/stub-addon-'.uniqid('', true);
    mkdir("{$this->addon}/fieldsets", 0777, true);
    mkdir("{$this->addon}/views/page_builder", 0777, true);
    file_put_contents("{$this->addon}/fieldsets/uamsweb_block_stub_notice.yaml", <<<'YAML'
title: 'UAMSWeb Block, Stub Notice'
fields:
  -
    handle: block_heading
    field: aether-page-builder::uamsweb_common_block.block_heading
    config:
      display: 'Block Heading'
  -
    handle: notice_text
    field:
      type: text
      display: 'Notice'
YAML);
    file_put_contents("{$this->addon}/views/page_builder/_uamsweb_block_stub_notice.antlers.html", <<<'HTML'
{{ partial:page_builder/uamsweb_block block_class="stub-notice" }}<p>Add-on: {{ block_heading }}</p>{{ /partial:page_builder/uamsweb_block }}
HTML);

    // Serve a plain wrapper from the host, so the block renders into plain markup
    $this->host = sys_get_temp_dir().'/stub-host-'.uniqid('', true);
    mkdir("{$this->host}/page_builder", 0777, true);
    file_put_contents("{$this->host}/page_builder/_uamsweb_block.antlers.html", '<section class="wrapper">{{ slot }}</section>');
    stubAddonViewFinder()->prependLocation($this->host);

    // Register the provider after the application has booted, as it would from a package
    config()->set('stub-addon.directory', $this->addon);
    app()->register(StubAddonBlockProvider::class);
});

afterEach(function (): void {
    // Remove everything this test wrote
    File::deleteDirectory($this->addon);
    File::deleteDirectory($this->host);
});

it('lists the block in the picker with the group, order and display it asked for', function (): void {
    /** @var array<string, array{sets: array<string, array<string, mixed>>}> $grouped */
    $grouped = app(BlockRegistry::class)->grouped(BlockRegistry::BLOCK);

    // Expect the block in the `text` group, first because its order is lowest, with its display, instructions and icon
    expect($grouped['text']['sets'])->toHaveKey(StubAddonBlockProvider::BLOCK)
        ->and(array_key_first($grouped['text']['sets']))->toBe(StubAddonBlockProvider::BLOCK)
        ->and($grouped['text']['sets'][StubAddonBlockProvider::BLOCK])->toBe([
            'display' => 'Stub Notice',
            'instructions' => 'A notice from a stub add-on',
            'icon' => 'link',
            'fields' => [['import' => 'stub-addon::uamsweb_block_stub_notice']],
        ]);
});

it('resolves the fieldset import, and the shared block field it imports', function (): void {
    // Expect the add-on's fieldset to be found by its namespaced handle
    $fieldset = Fieldset::find('stub-addon::uamsweb_block_stub_notice');
    expect($fieldset)->not->toBeNull();

    // Expect its own field and the one it imports from the shared block fields
    $handles = $fieldset?->fields()->all()->keys()->all();
    expect($handles)->toBe(['block_heading', 'notice_text']);
});

it('refuses to find a fieldset the add-on does not have', function (): void {
    // Expect the control to fail, so the two lookups above prove something
    expect(Fieldset::find('stub-addon::uamsweb_block_no_such_block'))->toBeNull();
});

it('renders the block by the documented view name inside the wrapper', function (): void {
    // Expect the add-on's view, wrapped, with the block's value
    expect(renderStubBlock())->toBe('<section class="wrapper"><p>Add-on: Heading from the block</p></section>');
});

it('lets a host view of the same name win over the add-on view', function (): void {
    // Put a host copy of the block's view first in the lookup
    file_put_contents("{$this->host}/page_builder/_uamsweb_block_stub_notice.antlers.html", '<p>Host copy</p>');

    // Expect the host copy to render, and the add-on's folder to be the last place looked
    $paths = stubAddonViewFinder()->getPaths();
    expect(renderStubBlock())->toBe('<p>Host copy</p>')
        ->and(realpath((string) end($paths)))->toBe(realpath("{$this->addon}/views"));
});

it('leaves the block out of the picker when the config turns it off', function (): void {
    config()->set('aether-page-builder.blocks.disabled', [StubAddonBlockProvider::BLOCK]);

    // Expect it in no group, and the shipped blocks of the same group still listed
    /** @var array<string, array{sets: array<string, array<string, mixed>>}> $grouped */
    $grouped = app(BlockRegistry::class)->grouped(BlockRegistry::BLOCK);
    expect($grouped['text']['sets'])->not->toHaveKey(StubAddonBlockProvider::BLOCK)
        ->and($grouped['text']['sets'])->not->toBeEmpty();
});
