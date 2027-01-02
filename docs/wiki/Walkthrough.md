By the end of this page a collection has a page builder field, and an entry of that collection holds a Button block that renders on the front end.

It assumes the add-on is installed (see [Installation (README)](https://github.com/UAMS-Web/aether-page-builder#installation)) in a Statamic 6 site that has the asset containers and collections listed under [What the host needs before the field opens](https://github.com/UAMS-Web/aether-page-builder#what-the-host-needs-before-the-field-opens).

## 1. Add the field to a blueprint

Import the page builder fieldset in the collection's blueprint:

```yaml
sections:
  main:
    display: Main
    fields:
      -
        import: aether-page-builder::page_builder
```

The fieldset holds one field, `page_builder`, of type `aether_page_builder`. Blueprints use that handle and never the stock `replicator`, because the stock fieldtype reads only the sets written in the blueprint file.

## 2. Add a block to an entry

Open an entry of the collection in the Control Panel. The Page Builder field shows an **Add block** button. Choose **Button** from the Interactive group, fill in its fields and save.

**Note:** the picker lists the blocks that add-ons registered. A block whose add-on is not installed is absent, and a block listed in the `blocks.disabled` configuration is absent too.

## 3. Render the blocks

The add-on ships the views that render its blocks. Render the field with the partial the host's templates already use for it, for example `partial:page_builder/uamsweb_block_button`. The add-on's views are the last place a view is looked for, so a view of the same name in the host's `resources/views` wins.

## Go further

- [Register a block from your add-on](Register-a-block-from-your-add-on.md): offer a block of your own in the picker.
- [Turn off a block or set](Turn-off-a-block-or-set.md): leave a block out of the picker without removing its add-on.
- [Reference](Reference.md): every setting and registry method.
