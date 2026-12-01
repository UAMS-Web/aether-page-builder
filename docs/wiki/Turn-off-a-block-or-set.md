Written against v0.1.1.

A site does not want one of the registered blocks, or one of the Bard sets, in its pickers. The configuration turns it off by handle, and the configuration wins over a registration.

## Steps

1. Publish the configuration file if the host does not have it yet:

   ```bash
   php artisan vendor:publish --tag=aether-page-builder-config
   ```

2. Add the handle to the matching list in `config/aether-page-builder.php`:

   ```php
   'blocks' => [
       'disabled' => ['uamsweb_block_rss'],
   ],
   'sets' => [
       'disabled' => ['calculator'],
   ],
   ```

3. Reload the Control Panel. The block or set is gone from the picker.

**Note:** the setting changes the picker only. An entry that already holds the block keeps its data.

## Reference

- [Reference](Reference.md#configuration): every setting of the file.
