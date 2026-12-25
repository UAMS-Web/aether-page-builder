# Aether Page Builder

The page builder shared by the UAMS Aether Statamic add-ons. It lives in its own add-on so that each Aether add-on that offers pages builds them from one set of blocks instead of carrying a copy. The decision is recorded in [the decision log](docs/DECISIONS.md).

The add-on ships the `page_builder` replicator and `article_with_sets` Bard fieldsets, the common block fieldset and the generic block and set fieldsets, all served as `aether-page-builder::<handle>`. Blocks and sets come from a registry: this add-on registers its own at boot, and any other add-on registers its blocks from its provider with `BlockRegistry::registerBlock()` and `registerSet()` (the view name, wrapper, field imports and picker options are in [Register a block from your add-on](https://github.com/UAMS-Web/aether-page-builder/wiki/Register-a-block-from-your-add-on)). The page builder requires none of the add-ons that register blocks. Blueprints use the fieldtype handles `aether_page_builder` and `aether_article_with_sets`, never the stock `replicator` or `bard`, because the stock fieldtypes read only the sets stored in the blueprint file. Turn a block or set off by handle in the `blocks.disabled` and `sets.disabled` config lists; the config wins over registration. The Sets panel of the blueprint builder is empty for these fields, because the sets are owned by the code that registers them.

The add-on also ships the views that render them: 35 under `page_builder` (17 blocks, the common block and 17 shared components) and 10 under `sets`, named as templates already call them (`partial:page_builder/uamsweb_block_cta`, `partial:sets/image`). The add-on's view folder is the last place a view is looked for, so a view of the same name in the host's `resources/views` wins. The shipped views call partials the host owns: `typography/media_credit`, `typography/caption`, `layout/page-header/entry-meta/creator_roles`, `map`, `components/new_window_indicator`, `components/form` and `partials/calculator`.

The blocks and sets that another add-on owns are not shipped here: `uamsweb_block_logo_list` (`aether-logo-list`), `uamsweb_block_news` (`aether-posts`), `uamsweb_block_kb_topics` (`aether-knowledge-base`), the three Find-a-Doc blocks `uamsweb_block_fad_expertise`, `uamsweb_block_fad_clinical_resources` and `uamsweb_block_fad_locations` (`aether-clinical` v0.4.0 or later), and `uamsweb_block_reusable_content_landing_page` with the `reusable_content` Bard set (`aether-reusable-content`), the `table` Bard set (`aether-tables` v0.4.0 or later), `uamsweb_block_map` with the `map` Bard set (`aether-map-embeds`), and `uamsweb_block_rss` with the `youtube`, `vimeo`, `box` and `audio` Bard sets (`aether-media-embeds`). Each add-on registers its own, so the picker lists one only when its add-on is installed.

The Side-by-Side Image & Text block's auto-alternating alignment options read a `side_by_side_alignments` computed value, which the add-on registers on each collection listed in `side_by_side.collections` of the config (`pages`, `reusable_content`, `clinical_locations` and `clinical_expertise` by default). List only collections whose `page_builder` field is the replicator, because a Bard `page_builder` cannot hold the block.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later
- [`uams-web/aether-fieldtypes`](https://github.com/UAMS-Web/aether-fieldtypes) `>=0.3 <1.0`, which provides fieldtypes the shipped fieldsets use, such as `subsection`
- [`uams-web/aether-shared`](https://github.com/UAMS-Web/aether-shared) `>=0.3 <1.0`, which serves the shared fieldsets that the blocks and sets read as `aether-shared::<fieldset>.<handle>`, such as `aether-shared::uamsweb_common.true_false`
- The add-on serves 10 fields of three shared fieldsets itself, under the same handles in its own namespace (such as `aether-page-builder::uamsweb_common.form`): `align_image`, `form`, `files` and `import_wordpress_notes` of `uamsweb_common`, `sms_phone_type_group_required` of `uamsweb_common_contact`, and `portrait`, `portrait_wide`, `image_1920x1080`, `image_1920x960` and `image_455x256` of `uamsweb_common_images`. The add-on's tests use stub copies of the host fieldsets under `tests/fixtures/host-fieldsets`, without those 10 fields.

## Installation

```bash
composer require uams-web/aether-page-builder
```

The add-on registers itself through Statamic's add-on discovery. To change its settings, publish the configuration file:

```bash
php artisan vendor:publish --tag=aether-page-builder-config
```

## What the host needs before the field opens

An `aether_page_builder` field resolves every block and set fieldset when its form is built, and those fieldsets name asset containers and collections that the host owns. In a host without one, the create screen of an entry whose blueprint has the field answers `500` on the first one missing, such as `Asset Container [audio] not found` or `Collection [calculators] not found`. Add each of these, empty if need be, before the field is used:

| Kind | Handle | Named by |
| --- | --- | --- |
| Asset container | `logos` | fieldsets of `aether-shared` |
| Asset container | `files`, `images` | fieldsets of this add-on and `aether-shared` |
| Asset container | `portraits`, `portraits_wide` | fieldsets of this add-on |
| Collection | `calculators` | `uamsweb_set_calculator`, of this add-on |
| Collection | `people` | `uamsweb_block_bio`, of this add-on, and `uamsweb_post_settings` of `aether-shared` |
| Collection | `geographic_locations` | `uamsweb_creativework_location` of `aether-geography` |

The test `tests/Unit/HostContentModelDocsTest.php` fails when a fieldset of this add-on names a container or collection this table leaves out. The rows for `aether-shared` and `aether-geography` come from a measurement in a host that has only those add-ons (`UAMS-Web/aether-page-builder#178`), which the test does not read. A host that already carries the UAMS content model has all of them. Whether the field should open without them is a separate question, not settled here.

## Embedded forms

The **Embedded Form** and **UAMS Embedded Form** blocks show a form from another site in a frame sized to the form. Nothing embeds until a site administrator adds the form's origin in the Control Panel, in the settings of the add-on (**Addons**, then **Aether Page Builder**, then **Settings**). A site that sends a content security policy can set `embedded_forms.csp_allowances` to `true`, and the add-on adds the form's origin to the policy of the pages that show a form, and of no others. The [reference](docs/wiki/Reference.md#embedded-forms) covers the settings, the published script, and what the form's own site has to provide.

## Development

[The development guide](docs/DEVELOPMENT.md) covers developing against a host application and the commands to run. [The submission checklist](docs/SUBMISSION.md) covers the Packagist and Marketplace steps.

The add-on's gate is `composer ci`.

## License

MIT. See [`LICENSE`](LICENSE).

The Embedded Form blocks size their frames with a copy of [`uams-iframe-resizer`](https://github.com/UAMS-Web/uams-iframe-resizer), also MIT, kept in `resources/frontend/` with its license.
