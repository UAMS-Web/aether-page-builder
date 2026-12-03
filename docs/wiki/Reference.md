Written against v0.3.0.

The settings, registry methods, fieldtypes, views and tag the add-on provides.

## Configuration

The file is `config/aether-page-builder.php` after `php artisan vendor:publish --tag=aether-page-builder-config`.

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `blocks.disabled` | a list of block handles | `[]` | Blocks left out of the page builder even when an add-on registers them. The list wins over registration. |
| `sets.disabled` | a list of Bard set handles | `[]` | Bard sets left out of the article-with-sets field, with the same precedence. |
| `side_by_side.collections` | a list of collection handles | `['pages', 'reusable_content', 'clinical_locations', 'clinical_expertise']` | Collections that get the `side_by_side_alignments` computed value the Side-by-Side Image & Text block's auto-alternating options read. List only collections whose `page_builder` field is the replicator, because a Bard `page_builder` cannot hold the block. |

## Registry

`UAMSWeb\Aether\PageBuilder\BlockRegistry` is bound as a singleton. Add-ons fill it from their providers' `boot()` methods.

| Method | Effect |
| --- | --- |
| `registerBlock(string $handle, string $fieldset, array $options = [])` | Offers a block in the page builder replicator. |
| `registerSet(string $handle, string $fieldset, array $options = [])` | Offers a set in the Bard field of article-with-sets. |
| `handles(string $kind)` | The registered handles of `BlockRegistry::BLOCK` or `BlockRegistry::SET`, before the disabled lists apply. |
| `grouped(string $kind)` | The grouped `sets` configuration the replicator or Bard field reads, with disabled entries and empty groups left out. |

The handle is lowercase letters, digits and underscores, starting with a letter. The fieldset is a namespaced handle such as `aether-knowledge-base::uamsweb_block_kb_topics`.

| Option | Default | Effect |
| --- | --- | --- |
| `display` | the handle with underscores as spaces and each word capitalized | The label in the picker. |
| `instructions` | none | The text under the label. |
| `icon` | none | The picker icon. |
| `group` | `interactive` | The picker group: `interactive`, `text` or `reusable_content` for blocks, and also `image_video` for sets. Any other name creates a group. |
| `order` | `100` | The position within the group, ascending. |

A malformed handle, an empty fieldset, or a handle already registered with another fieldset throws `InvalidArgumentException`. Registering the same handle with the same fieldset again is harmless.

## Fieldtypes

| Handle | Edits with | Use |
| --- | --- | --- |
| `aether_page_builder` | the replicator editor | The page builder field. Its sets are the registered blocks. |
| `aether_article_with_sets` | the Bard editor | The article field. Its sets are the registered Bard sets. |

The Sets panel of the blueprint builder is empty for both, because the code that registers the sets owns them.

## Views

The add-on ships 34 views under `page_builder` and 17 under `sets`, named as templates already call them, such as `partial:page_builder/uamsweb_block_cta` and `partial:sets/image`. A view of the same name in the host's `resources/views` wins over the add-on's. The three Find-a-Doc blocks (`uamsweb_block_fad_expertise`, `uamsweb_block_fad_clinical_resources` and `uamsweb_block_fad_locations`) are registered here, but their views stay with the clinical templates.

## Tag

The block id tag returns the stable `module-...` id of the current block. It uses the block's `id` when set, then the context's `id`, then the block's position plus one.
