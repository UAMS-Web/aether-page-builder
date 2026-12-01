Written against v0.1.1.

One entry per symptom, as you meet it: the message or behavior, its cause, and the fix.

- [The Control Panel says a component does not exist](#the-control-panel-says-a-component-does-not-exist)
- [A block is missing from the picker](#a-block-is-missing-from-the-picker)
- [The Sets panel of the blueprint builder is empty](#the-sets-panel-of-the-blueprint-builder-is-empty)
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

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted.

- **The Control Panel said the component for a page builder or article field does not exist.** Fixed in v0.1.1.
