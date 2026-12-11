The settings, registry methods, fieldtypes, views and tag the add-on provides.

## Configuration

The file is `config/aether-page-builder.php` after `php artisan vendor:publish --tag=aether-page-builder-config`.

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `blocks.disabled` | a list of block handles | `[]` | Blocks left out of the page builder even when an add-on registers them. The list wins over registration. |
| `sets.disabled` | a list of Bard set handles | `[]` | Bard sets left out of the article-with-sets field, with the same precedence. |
| `side_by_side.collections` | a list of collection handles | `['pages', 'reusable_content', 'clinical_locations', 'clinical_expertise']` | Collections that get the `side_by_side_alignments` computed value the Side-by-Side Image & Text block's auto-alternating options read. List only collections whose `page_builder` field is the replicator, because a Bard `page_builder` cannot hold the block. |
| `embedded_forms.resizer_src` | a script URL | the pinned `@iframe-resizer/parent` 5.5.9 build on jsDelivr | The library that sizes an embedded form's frame. |
| `embedded_forms.csp_allowances` | `true` or `false` | `false` | Whether a response that shows a form has the form's origin and `resizer_src` added to its content security policy. |
| `embedded_forms.resizer_integrity` | an integrity hash, or `null` | the hash of the default script | The `integrity` attribute of that script. Change it with `resizer_src`, or set `null` for none. |

## Embedded forms

The **Embedded Form** block (`uamsweb_block_embedded_form`) is a form alone. The **UAMS Embedded Form** block (`uamsweb_block_embedded_form_module`) is a module with a heading, which can be hidden from view, a description of up to 290 characters and a background of auto, white or gray. Both have a form address and a fallback link, off by default, that opens the form in a new tab.

- **Allowed origins.** The list is a setting of the add-on in the Control Panel, one host or URL per line. Only https is accepted. It is empty after installation, so no form shows. A block whose address is off the list prints nothing on the page, and the entry does not save until the address is allowed.
- **Published script.** The frames are started by a script the host publishes to `public/vendor/aether-page-builder/frontend` with `php artisan vendor:publish --tag=aether-page-builder --force`, which `php please install` also runs.
- **The form's site** supplies the [iframe-resizer child script](https://iframe-resizer.com) and a `frame-ancestors` policy that allows this site. The add-on adds `embedded` to the form address so the form can tell it is framed.
- **Content security policy.** A site that sends one has to allow the resizer script in `script-src` and the form's origin in `frame-src`. With `embedded_forms.csp_allowances` set to `true`, the add-on does this for the responses that show an allowed form and leaves every other response as it was. It changes the `Content-Security-Policy` and `Content-Security-Policy-Report-Only` headers after the application's middleware has written them, and a `half` static cache hit gets the same sources. It does not reach a policy the web server adds, or pages under `full` static caching, which are served as files. A policy using `'strict-dynamic'` ignores source addresses, so the script stays blocked there, and a `<meta>` policy is not changed. A script address on the site itself is left to the policy's `'self'`. A form inside a `{{ cache }}` tag is not seen after the first render, because the stored markup is reused without running the form's tag, so its page is not widened. A form that a `{{ nocache }}` region shows only to some visitors is cached with the page's sources when the first of them renders it. Clear the static cache after updating the add-on, so that cached pages are rendered again.
- **License.** iframe-resizer is not part of this add-on. It is GPL-3.0 or commercially licensed, and the frames are started with the `GPLv3` key.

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

The add-on ships 37 views under `page_builder` and 17 under `sets`, named as templates already call them, such as `partial:page_builder/uamsweb_block_cta` and `partial:sets/image`. A view of the same name in the host's `resources/views` wins over the add-on's. The three Find-a-Doc blocks (`uamsweb_block_fad_expertise`, `uamsweb_block_fad_clinical_resources` and `uamsweb_block_fad_locations`) are registered here, but their views stay with the clinical templates.

## Tag

The block id tag returns the stable `module-...` id of the current block. It uses the block's `id` when set, then the context's `id`, then the block's position plus one.
