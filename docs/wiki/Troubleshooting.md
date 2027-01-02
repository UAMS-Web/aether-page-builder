One entry per symptom, as you meet it: the message or behavior, its cause, and the fix.

- [The Control Panel says a component does not exist](#the-control-panel-says-a-component-does-not-exist)
- [A block is missing from the picker](#a-block-is-missing-from-the-picker)
- [The Sets panel of the blueprint builder is empty](#the-sets-panel-of-the-blueprint-builder-is-empty)
- [A fieldset or view of a removed block is not found](#a-fieldset-or-view-of-a-removed-block-is-not-found)
- [A Side-by-Side Image and Text block does not show](#a-side-by-side-image-and-text-block-does-not-show)
- [Fixed](#fixed)

## The Control Panel says a component does not exist

A page builder or article field shows an error that its component does not exist, in place of the editor.

**Cause:** the add-on is older than v0.1.1, which registered the fieldtypes without naming the editor each one uses.

**Fix:** update to v0.1.1 or later.

## A block is missing from the picker

The Add block button does not list a block the site expects.

**Cause:** one of three. The add-on that registers the block is not installed. The block's handle is in `blocks.disabled`. The blueprint uses the stock `replicator` instead of `aether_page_builder`, which reads only the sets written in the blueprint file.

**Fix:** install the add-on, remove the handle from the list, or change the field's type to `aether_page_builder`.

## The Sets panel of the blueprint builder is empty

The page builder field's Sets panel in the blueprint builder lists nothing.

**Cause:** this is expected. The code that registers the blocks and sets owns them, so the blueprint file holds none.

**Fix:** none. Register or turn off a block as described in [Register a block from your add-on](Register-a-block-from-your-add-on.md) and [Turn off a block or set](Turn-off-a-block-or-set.md).

## A fieldset or view of a removed block is not found

A page or an article fails with "Fieldset not found" for a handle such as `uamsweb_set_reusable_content_basic_page`, or a block that rendered before renders nothing.

**Cause:** v0.2.0 no longer ships the fieldsets and views of the logo list, news, knowledge base topics and reusable content landing page blocks, or of the `reusable_content` Bard set. Each is registered by the add-on that owns it (`aether-logo-list`, `aether-posts`, `aether-knowledge-base`, `aether-reusable-content`). A site import that still names the page builder's copy no longer resolves.

v0.4.0 also stops shipping the three Find-a-Doc blocks (`uamsweb_block_fad_expertise`, `uamsweb_block_fad_clinical_resources` and `uamsweb_block_fad_locations`), which `aether-clinical` v0.4.0 or later registers. A host that does not install it loses those blocks from the picker.

v0.5.0 also stops shipping the `table` Bard set, which `aether-tables` v0.4.0 or later registers. A host that does not install it loses the set from the picker.

v0.10.0 also stops shipping the `uamsweb_block_map` block and the `map` Bard set, which `aether-map-embeds` registers. A host that does not install it loses both from the picker.

v0.11.0 also stops shipping the `uamsweb_block_rss` block and the `youtube`, `vimeo`, `box` and `audio` Bard sets, which `aether-media-embeds` registers. A host that does not install it loses them from the picker. Handles are unchanged, so stored content is unaffected.

**Fix:** install the owning add-on, and change the import to its namespace, for example `aether-reusable-content::uamsweb_set_reusable_content_basic_page`.

## A Side-by-Side Image and Text block does not show

The block is on the page in the Control Panel, and the page shows nothing in its place.

**Cause:** from v0.13.0, the block shows only when every field its text layout requires holds a valid value. Its picture must exist and be at least 1920 by 1080 pixels; an SVG may be any size. Imported content can miss one of these, because it never passed the Control Panel's rules.

**Fix:** open the page in the Control Panel and save it. The save reports a picture that is missing from the field or too small, and a required field that is empty. If it reports nothing, check that the picture's file still exists, and that the button's address is a web, email or phone address.

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted.

- **The Control Panel said the component for a page builder or article field does not exist.** Fixed in v0.1.1.
- **A form showed no error or success message on a statically cached page.** Fixed in v0.12.1.
- **A page naming a deleted or renamed form failed to load.** Fixed in v0.12.1: the page loads, and the block inside text shows a notice.
- **A call to action or stacked block was missing from the page because a body was empty.** Fixed in v0.12.2: the block prints without the text. The Control Panel still asks for it.
- **A gallery was missing from the page because its description was empty.** Fixed in v0.13.0: the gallery prints its heading and pictures without it.
- **A Call-to-Action Bar whose action is a text message printed nothing.** Fixed in v0.14.0. The content does not need to be saved again.
- **A block's button or link was missing, or the whole block was, although its link field was filled in.** This affects v0.11.1 and v0.11.2, for typed addresses, entries and files alike. The content is correct and does not need to be saved again. Fixed in v0.12.0.
