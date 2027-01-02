The settings, registry methods, fieldtypes, views and tag the add-on provides.

## Configuration

The file is `config/aether-page-builder.php` after `php artisan vendor:publish --tag=aether-page-builder-config`.

| Key | Values | Default | Effect |
| --- | --- | --- | --- |
| `blocks.disabled` | a list of block handles | `[]` | Blocks left out of the page builder even when an add-on registers them. The list wins over registration. |
| `sets.disabled` | a list of Bard set handles | `[]` | Bard sets left out of the article-with-sets field, with the same precedence. |
| `side_by_side.collections` | a list of collection handles | `['pages', 'reusable_content', 'clinical_locations', 'clinical_expertise']` | Collections that get the `side_by_side_alignments` computed value the Side-by-Side Image & Text block's auto-alternating options read. List only collections whose `page_builder` field is the replicator, because a Bard `page_builder` cannot hold the block. |
| `embedded_forms.csp_allowances` | `true` or `false` | `false` | Whether a response that shows a form has the form's origin added to the `frame-src` of its content security policy. |

## Forms

The **Form** block (`uamsweb_block_form`) and the form set inside text (`sets/_form`) print a form of this site with the host's `components/form` partial. From v0.12.1, both work with static caching: the form is rendered inside `{{ nocache }}`, so on a cached page each visitor sees their own errors, earlier answers and success message, and the rest of the page stays cached. A view of the same name in the host replaces the shipped one, and then has to do the same. A form that does not exist, or no longer does, prints nothing in the block and a short notice in text, and the page still loads.

## Embedded forms

The **Embedded Form** block (`uamsweb_block_embedded_form`) is a form alone. The **UAMS Embedded Form** block (`uamsweb_block_embedded_form_module`) is a module with a heading, which can be hidden from view, a description of up to 290 characters and a background of auto, white or gray. Both have a form address and a fallback link, off by default, that opens the form in a new tab.

- **Allowed origins.** The list is a setting of the add-on in the Control Panel, one host or URL per line. Only https is accepted. It is empty after installation, so no form shows. A block whose address is off the list prints nothing on the page, and the entry does not save until the address is allowed.
- **Published script.** The frames are started by a script the host publishes to `public/vendor/aether-page-builder/frontend` with `php artisan vendor:publish --tag=aether-page-builder --force`, which `php please install` also runs.
- **The form's site** loads the resizer's child script, `uams-iframe-resizer-child.js` from [`uams-iframe-resizer`](https://github.com/UAMS-Web/uams-iframe-resizer), with `data-parent-origin` set to this site's origin, and sends a `frame-ancestors` policy that allows this site. Without the child script the frame keeps its starting height and scrolls. The add-on adds `embedded` to the form address so the form can tell it is framed.
- **Content security policy.** A site that sends one has to allow the form's origin in `frame-src`. The scripts that size the frame are published to this site, so `script-src` needs nothing more than `'self'`. With `embedded_forms.csp_allowances` set to `true`, the add-on does this for the responses that show an allowed form and leaves every other response as it was. It changes the `Content-Security-Policy` and `Content-Security-Policy-Report-Only` headers after the application's middleware has written them, and a `half` static cache hit gets the same sources. It does not reach a policy the web server adds, or pages under `full` static caching, which are served as files. A policy using `'strict-dynamic'` ignores `'self'`, so the published scripts need a nonce or a hash there. A `<meta>` policy is not changed. A form inside a `{{ cache }}` tag is not seen after the first render, because the stored markup is reused without running the form's tag, so its page is not widened. A form that a `{{ nocache }}` region shows only to some visitors is cached with the page's sources when the first of them renders it. Clear the static cache after updating the add-on, so that cached pages are rendered again.
- **The resizer.** `uams-iframe-resizer.js` is a copy of `uams-iframe-resizer` 0.4.0 (MIT), published beside the start script with its license. `uams-iframe-resizer.json` records the version and the file's SHA-256, which a test checks. The start script passes two options for each frame. `bringIntoView: true` lets the form's own page ask for its own frame to be shown: nothing moves until that page calls `uamsIframeResizeChild.bringIntoView()`, which a form with the child script (0.3.0 or later) can do after a step. `bringIntoViewOnLoad: true` brings the top of a frame back into view when the frame loads its next page, and needs no script or change on the form's page; the first load does not scroll. It does not cover a step that changes without loading a new page, a step that moves the frame to a page on this site's own origin, or a visitor who has left the frame (focus elsewhere or the frame off screen), and it can pull back a visitor who scrolled on while a slow step was loading, or act on a form that reloads itself; the resizer's README lists [every condition and case](https://github.com/UAMS-Web/uams-iframe-resizer#when-the-forms-page-cannot-be-changed). For both options, a site with a fixed or sticky header sets `scroll-margin-top` on the frame (`iframe[data-aether-embedded-form]`) to the header's height, so the frame lands below it. A frame whose form never answers keeps its starting height and scrolls, and the fallback link, when turned on, stays under it.

## Timeline

The Timeline block needs v0.12.0 or later.

The **Timeline** block (`uamsweb_block_timeline`) lists dated milestones from top to bottom, in the order the editor puts them. Each item has a label (the date or period, as free text, such as `1879` or `Spring 2024`), a heading and an optional description. The block has its own heading, which can be hidden from view, and a background of auto, white or gray. The page shows an ordered list, with no numbers. An item missing its label or heading is left out, and a block with no complete item shows nothing.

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
| `group` | `interactive` | The picker group: `interactive`, `text`, `uams_health` or `reusable_content` for blocks, and `interactive`, `text`, `image_video` or `reusable_content` for sets. Any other name creates a group. |
| `order` | `100` | The position within the group, ascending. |

A malformed handle, an empty fieldset, or a handle already registered with another fieldset throws `InvalidArgumentException`. Registering the same handle with the same fieldset again is harmless.

## Fieldtypes

| Handle | Edits with | Use |
| --- | --- | --- |
| `aether_page_builder` | the replicator editor | The page builder field. Its sets are the registered blocks. |
| `aether_article_with_sets` | the Bard editor | The article field. Its sets are the registered Bard sets. |

The Sets panel of the blueprint builder is empty for both, because the code that registers the sets owns them.

## Views

The add-on ships 39 views under `page_builder` and 10 under `sets` (v0.13.0), named as templates already call them, such as `partial:page_builder/uamsweb_block_cta` and `partial:sets/image`. A view of the same name in the host's `resources/views` wins over the add-on's. The three Find-a-Doc blocks (`uamsweb_block_fad_expertise`, `uamsweb_block_fad_clinical_resources` and `uamsweb_block_fad_locations`) are registered by `aether-clinical` v0.4.0 or later, not by this add-on, and their views stay with the clinical templates.

## Tag

The block id tag is `{{ page_builder_block_auto_id }}`. It returns the stable `module-...` id of the current block, made from the block's `id` when set, then the context's `id`, then the block's position plus one.

From v0.12.0, when an editor filled in the block's **Block Anchor** field, the tag returns that anchor instead (see [Block anchors](#block-anchors)).

## Modifiers

`safe_button_url` keeps a button link only when its scheme is one a visitor may follow: `http`, `https`, `mailto` or `tel`, or no scheme at all (a relative path, a query string, an in-page anchor or a protocol-relative link). Any other link, such as `javascript:`, yields nothing, so the template leaves the button out. Every button view passes its link through it as `{{ button_url | safe_button_url }}`, and the check runs at render time, so links stored earlier are covered. It takes a typed address as text, or the value of a `link` field, an entry or a file, and checks the address that value leads to. v0.11.1 and v0.11.2 accept text only, so a `link` field's value yields nothing there.

`image_at_least` (v0.13.0 or later) tells a template whether a picture is there and is not smaller than a given width and height in pixels: `{{ image | image_at_least(1920, 1080) }}`. It answers no when there is no picture, when its file is gone from the disk, and when it is too small. It answers yes for an SVG of any size, and for a picture whose size cannot be read. The Side-by-Side Image and Text block prints nothing when it answers no.

`aether_form_exists` is true when a form with the given handle exists, as in `{{ if $form_handle | aether_form_exists }}`. Both form views use it inside the `{{ nocache }}` region, and the form set inside text also uses it outside, because Statamic has no tag that asks this without printing the form.

Since v0.14.0, a button or link with a description is announced as its text, a colon and the description, or as the description alone when that already contains the text. Without a description it is announced as its text.

`link_contact_details` escapes plain text and links the email addresses and phone numbers in it (see [Email addresses and phone numbers in plain text](#email-addresses-and-phone-numbers-in-plain-text)). Put it last, as in `{{ body | sanitize | widont | link_contact_details }}`, because `widont` after it would break the links. Do not use it on rich text, whose markup it would escape. It needs v0.13.0 or later.

## Picture links

The Single Image set has an optional Picture Link, an "Open link in new window?" switch and a Link Accessibility Description (v0.14.0 or later; the fields are `link_url`, `link_target` and `link_description`). The picture prints inside the link, and the caption stays outside it. The picture's alternative text names the link; a description is added after it, or names the link alone when the picture has none. A picture with neither, or with an address that is not a web, email, phone or on-site address, prints without a link.

## Email addresses and phone numbers in plain text

This needs v0.13.0 or later.

**For editors:** type the address or number as plain text, such as `Write to info@uams.edu or call 501-686-6080, ext. 123`. It becomes a link on the page. Do not type HTML: it shows as text. The field keeps what was typed, and only that counts against its character limit.

It works in the body text of Image Side-by-Side, Action Bar, Call-Out and Stacked cards, in the item captions of Link List, and in the plain-text description of Link List, Counter, LiveWhale, Stacked, Timeline, Form and UAMS Embedded Form.

| Typed | Link |
| --- | --- |
| `info@uams.edu` | `mailto:info@uams.edu` |
| `501-686-6080`, `501.686.6080`, `(501) 686-6080` | `tel:+15016866080` |
| `1-800-942-8267`, `+1 800-942-8267` | `tel:+18009428267` |
| `501-686-6080, ext. 123`, `501-686-6080 x123` | `tel:+15016866080;ext=123` |

- **Not linked:** a number without separators (`5016866080`) or with spaces alone (`501 686 6080`), a number that is part of a longer one or follows `$` or `#`, and anything inside a web address. Years, dates, amounts, ZIP codes and grant numbers do not have the shape of a phone number.
- **Fax numbers are not linked.** A number is a fax number when `fax` or `facsimile` follows it, or when it is the nearest label before it in the same sentence. In `Phone: 501-686-6080 Fax: 501-686-6081`, only the first is linked.
- **An ID typed exactly like a phone number is linked.** Put `#` right before it to prevent that.
- **Covered cards.** In Stacked and Link List, where one link covers the whole card, the links in the text are placed above it, so they can be followed.

## Block anchors

The Block Anchor field needs v0.12.0 or later.

Every block in the `aether_page_builder` field has an optional **Block Anchor** field (`block_anchor`), including blocks other add-ons register. The add-on puts it after the block's own fields, so a block's fieldset must not define a field with that handle.

- **The id.** The text is changed to lowercase letters, digits and hyphens, so `Visiting Hours` gives `id="visiting-hours"` and a link that ends in `#visiting-hours`. The block's heading gets the same id with `-title` after it.
- **What does not save.** An anchor that does not start with a letter, one that starts with `module-`, and one that another enabled block of the same field uses, for itself or for its heading. A block that is turned off is not compared until it is turned on.
- **What is not checked.** Ids outside the field: the site's layout, and blocks shown through a reusable content entry.
- **Which blocks show it.** Any block whose view takes its id from the block id tag.
