An add-on that owns a block offers it in the page builder by registering it from its service provider. The page builder requires none of the add-ons that register blocks, so a block whose add-on is not installed is never registered and is absent from the picker. An add-on that registers blocks requires this add-on in its `composer.json`.

Registering a block makes it appear in the picker. The add-on's own fieldset supplies its fields, and the add-on's own view renders it. The sections below give each piece in the order a new add-on needs it, and the last section is a complete example.

## Steps

1. Put the block's fields in a fieldset of your add-on, such as `resources/fieldsets/uamsweb_block_kb_topics.yaml`. Statamic serves an add-on's `resources/fieldsets/` as `<your-addon-handle>::<fieldset>`.
2. In your provider's `boot()` method, register the block on the registry with the namespaced fieldset:

   ```php
   use UAMSWeb\Aether\PageBuilder\BlockRegistry;

   public function boot(): void
   {
       app(BlockRegistry::class)->registerBlock(
           'uamsweb_block_kb_topics',
           'aether-knowledge-base::uamsweb_block_kb_topics',
           ['display' => 'Knowledge Base Topics', 'group' => 'interactive', 'order' => 50],
       );
   }
   ```

3. For a Bard set, call `registerSet()` with the same arguments.
4. Add the block's view, serve it after the host's views, and add its stylesheet to the host layout (see below).

**Note:** register in `boot()`. Statamic reads a field's configuration only while serving a Control Panel or front-end request, which happens after every provider has booted.

## The handle

A block's handle is lowercase letters, digits and underscores, starting with a letter. The host's templates name blocks `uamsweb_block_<name>`, such as `uamsweb_block_logo_list` and `uamsweb_block_kb_topics`, and the view, the fieldset file and the registered handle all share that name. The registry refuses a malformed handle, an empty fieldset handle, and a handle already registered with a different fieldset. Registering the same handle with the same fieldset twice is harmless.

## The picker options

The third argument of `registerBlock()` and `registerSet()` is how the entry is listed. Every option is optional.

| Option | Default | What it does |
| --- | --- | --- |
| `display` | the handle, with underscores as spaces and each word capitalized | The name in the picker |
| `instructions` | none | The line shown under the name |
| `icon` | none | A Statamic icon name, which must exist in `statamic/cms` (`resources/svg/icons`) |
| `group` | `interactive` | The picker group the entry sits in |
| `order` | `100` | Position within the group, lowest first, then by display name, then by handle |

The groups that exist without being declared, in the order they are listed:

- **Blocks:** `interactive` (Interactive), `text` (Text), `uams_health` (UAMS Health) and `reusable_content` (Reusable Content).
- **Bard sets:** `interactive`, `text`, `image_video` (Image and Video) and `reusable_content`.

A group name outside those is accepted and listed after them, labeled with its handle as a headline (`knowledge_base` is shown as Knowledge Base). A group with no entry left, because every entry was turned off, is left out.

## The view

The host calls a block as `partial:page_builder/<handle>`, so the add-on ships the view at `resources/views/page_builder/_<handle>.antlers.html`, for example `resources/views/page_builder/_uamsweb_block_logo_list.antlers.html`. A Bard set is `partial:sets/<handle>`, at `resources/views/sets/_<handle>.antlers.html`.

Take the block's HTML id from the block id tag. From v0.12.0, the tag also returns the [anchor an editor types](Reference.md#block-anchors), so the anchor reaches the page: `{{ block_id = {page_builder_block_auto_id} }}` before the wrapper, and `auto_block_id="true"` on it.

Serve the folder from the provider, after the host's own views:

```php
use Illuminate\Support\Facades\View;

View::addLocation(__DIR__.'/../resources/views');
```

`addLocation()` appends, so the add-on's folder is the last place a view is looked for and a view of the same name in the host's `resources/views` wins. A host that carries its own copy keeps it.

**What the view receives:** the block's own field values, by the handle each field has in the fieldset, such as `block_heading` and `background_color`. The view decides for itself whether the values it needs are present and renders nothing when they are not.

**The wrapper.** A block renders inside the shared wrapper `page_builder/uamsweb_block`, which prints the `section` element, the `uams-module alignfull` classes, the background class and the block ID:

```antlers
{{ block_id = {page_builder_block_auto_id} }}
{{ partial:page_builder/uamsweb_block
    auto_block_id="true"
    :block_class="'my-block'"
    :block_aria_label="block_heading"
}}
    ...the block's markup...
{{ /partial:page_builder/uamsweb_block }}
```

The wrapper reads `background_color`, `block_no_padding`, `block_extra_padding`, `block_class`, `html_tag` (default `section`), `auto_block_id`, `block_unlabeled` and `block_aria_label` from its scope. The block's markup goes in its slot.

**The section's name.** A screen reader announces the section by its heading, which the wrapper finds by the id `<block id>-title`. A block names its section in one of two ways:

- **It prints a heading.** The shared block header (`page_builder/components/block_header`) prints the id. A block with its own heading element prints it itself: `<h2 id="{{ block_id }}-title">`.
- **It prints no heading.** Pass `block_unlabeled="true"` to the wrapper, which then points at no heading. The section is named by `block_aria_label` when that has a value, and has no name when it does not. `block_aria_label` is read only together with `block_unlabeled`.

Antlers prints a value as markup. Print a `text` or `textarea` field through `sanitize`, as in `{{ body | sanitize }}`, and leave a rich text field as it is. The shared block header prints the block's own `block_description` as plain text. A description passed to it as `:description` prints as markup, so pass a rich text description that way (`:description="block:block_description"`), and sanitize a plain text one before passing it.

## The fieldset

Import the shared block fields rather than redefining them, as `aether-page-builder::uamsweb_common_block.<handle>`. The handles available:

| Handle | What it is |
| --- | --- |
| `block_heading` | The block heading |
| `hide_block_heading` | A switch to hide the heading |
| `description_bard`, `description_textarea_centered`, `description_textarea_weighted` | Three forms of the block description |
| `body`, `link_list_body` | Body fields |
| `background_color_simple`, `background_color_vivid`, `background_color_vivid_auto`, `background_color_full` | Background color pickers with the choices of increasing range |
| `background_image_query` | The switch that offers a background image |
| `more_query` | The switch that offers a "more" link |

An import looks like this, and `config` changes only what it names:

```yaml
-
  handle: block_heading
  field: aether-page-builder::uamsweb_common_block.block_heading
  config:
    display: 'Block Heading'
    validate:
      - required
```

## Turning a block off

A site turns any registered block off by handle in the config, and the config wins over registration:

```php
// config/aether-page-builder.php
'blocks' => ['disabled' => ['uamsweb_block_kb_topics']],
'sets' => ['disabled' => ['calculator']],
```

See [Turn off a block or set](Turn-off-a-block-or-set.md).

## A collection that hosts the replicator

The Side-by-Side Image and Text block reads a `side_by_side_alignments` computed value that this add-on registers on each collection listed in `side_by_side.collections` of the config (`pages`, `reusable_content`, `clinical_locations` and `clinical_expertise` by default). An add-on that adds a collection whose `page_builder` field is the replicator must add that collection's handle to the list. A collection whose `page_builder` is a Bard field must stay off it, because a Bard field cannot hold the block.

## The block's styles and scripts

Registering a block does not give it front-end styles or scripts. The host layout decides which feature stylesheets to load by checking the block types on the page, so an add-on author adds the block's stylesheet, and its script where it has one, to the host application's layout template (`resources/views/layout.antlers.html` in `uams-statamic`) alongside the entries for the blocks already there. Ask for that change in the host repository when the add-on ships. The decision and the reasoning are recorded on the page builder's issue tracker.

## Check that it works

1. Install the add-on in a host that has this add-on. The block appears in the picker of a page builder field, in the group and position you gave it, with its display name, instructions and icon.
2. Add the block to a page and fill in its fields. The Control Panel shows the shared fields you imported.
3. View the page. The block renders inside the wrapper, using your view, or the host's copy when it has one.
4. List the registrations from a console to see what the registry holds:

   ```php
   app(\UAMSWeb\Aether\PageBuilder\BlockRegistry::class)->grouped('blocks');
   ```

This repository's own tests pin the same path with a stub add-on, in `tests/Integration/AddonBlockContractTest.php`.

## A complete example

A small add-on registering one block. It follows `aether-logo-list`, which registers its block the same way.

**`composer.json`**

```json
{
    "name": "uams-web/aether-notice",
    "type": "statamic-addon",
    "autoload": {
        "psr-4": { "UAMSWeb\\Aether\\Notice\\": "src/" }
    },
    "extra": {
        "statamic": { "name": "Aether Notice", "description": "A notice block." },
        "laravel": { "providers": ["UAMSWeb\\Aether\\Notice\\ServiceProvider"] }
    },
    "require": {
        "php": "^8.4",
        "statamic/cms": "^6.43.2",
        "uams-web/aether-page-builder": ">=0.2 <1.0"
    }
}
```

**`src/ServiceProvider.php`**

```php
<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Notice;

use Illuminate\Support\Facades\View;
use Statamic\Providers\AddonServiceProvider;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

class ServiceProvider extends AddonServiceProvider
{
    public const string BLOCK = 'uamsweb_block_notice';

    public function bootAddon(): void
    {
        // Serve the view after the host's views, so a host copy wins
        View::addLocation(__DIR__.'/../resources/views');

        // Offer the block in the page builder
        $this->app->make(BlockRegistry::class)->registerBlock(self::BLOCK, 'aether-notice::'.self::BLOCK, [
            'display' => 'Notice',
            'instructions' => 'A short notice with a heading',
            'icon' => 'mail-chat-bubble-text',
            'group' => 'text',
            'order' => 60,
        ]);
    }
}
```

**`resources/fieldsets/uamsweb_block_notice.yaml`**

```yaml
title: 'UAMSWeb Block, Notice'
fields:
  -
    handle: block_heading
    field: aether-page-builder::uamsweb_common_block.block_heading
    config:
      display: 'Block Heading'
      validate:
        - required
  -
    handle: notice_text
    field:
      type: textarea
      display: Notice
      validate:
        - required
  -
    handle: background_color
    field: aether-page-builder::uamsweb_common_block.background_color_simple
    config:
      display: 'Background Color'
      validate:
        - required
```

**`resources/views/page_builder/_uamsweb_block_notice.antlers.html`**

```antlers
{{ if block_heading && notice_text }}
    {{ block_id = {page_builder_block_auto_id} }}
    {{ partial:page_builder/uamsweb_block auto_block_id="true" :block_class="'notice'" }}
        <div class="container">
            <h2 id="{{ block_id }}-title">{{ block_heading | sanitize }}</h2>
            <p>{{ notice_text | sanitize }}</p>
        </div>
    {{ /partial:page_builder/uamsweb_block }}
{{ /if }}
```

Copied into a new add-on with `aether-page-builder` installed, these files register a block that shows in the picker's Text group. The host layout still needs the block's stylesheet, if it has one.

## Reference

- [Reference](Reference.md#registry): the options a registration takes and what a bad registration throws.
