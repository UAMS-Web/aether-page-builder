Written against v0.1.1.

An add-on that owns a block offers it in the page builder by registering it from its service provider. The page builder requires none of the add-ons that register blocks, so a block whose add-on is not installed is never registered and is absent from the picker.

## Steps

1. Put the block's fields in a fieldset of your add-on, such as `resources/fieldsets/uamsweb_block_kb_topics.yaml`.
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
4. Add a view named after the block to your add-on, so the host's templates can render it.

**Note:** register in `boot()`. Statamic reads a field's configuration only while serving a Control Panel or front-end request, which happens after every provider has booted.

## Reference

- [Reference](Reference.md#registry): the options a registration takes and what a bad registration throws.
