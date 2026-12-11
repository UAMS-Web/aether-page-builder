<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Add-on configuration
|--------------------------------------------------------------------------
|
| Statamic merges this file into the application's config under the add-on's
| handle (the package name without its vendor: `aether-page-builder`), so
| `config('aether-page-builder.some_key')` reads it. The host publishes it
| to its own `config/` directory with:
|
|     php artisan vendor:publish --tag=aether-page-builder-config
|
| Rename this file to `config/<handle>.php` when the package is renamed. Delete
| it, and the config test in `tests/Integration/ServiceProviderTest.php`, if the
| add-on has no settings.
|
| Give every setting a comment saying what it does and which values it takes,
| and a default that is safe to leave unset.
|
*/

return [

    'blocks' => [

        // Block handles to turn off, such as 'uamsweb_block_rss'. A handle listed here is
        // left out of the page builder even when an add-on registers it, so this list wins.
        'disabled' => [],

    ],

    'sets' => [

        // Bard set handles to turn off, such as 'calculator', with the same precedence.
        'disabled' => [],

    ],

    'embedded_forms' => [

        // The iframe-resizer parent script that sizes an embedded form's frame, and its
        // integrity hash, which the browser checks the file against. iframe-resizer is not part of this add-on: it is
        // GPL-3.0 or commercially licensed. To serve your own copy, change `resizer_src`
        // and set `resizer_integrity` to that file's hash, or to null for none.
        'resizer_src' => 'https://cdn.jsdelivr.net/npm/@iframe-resizer/parent@5.5.9/index.umd.js',
        'resizer_integrity' => 'sha384-V7Ws2OLvmVX9OHhKQE7gpeas2BOreYvhdNBge/zgsKG5JX1jm8dgoJ/l9kd9V/cB',

        // Whether a response that shows a form gets the form's origin added to `frame-src`,
        // and `resizer_src` to `script-src`, in the content security policy your application
        // sends. Other responses are left alone. Off, nothing touches your policy.
        'csp_allowances' => false,

    ],

    'side_by_side' => [

        // Handles of the collections whose `page_builder` field is the replicator, which
        // are the ones that can hold the Side-by-Side Image & Text block. Each gets the
        // `side_by_side_alignments` computed value the block's auto options read. Leave a
        // collection out when its `page_builder` is a Bard field, which cannot hold the block.
        'collections' => ['pages', 'reusable_content', 'clinical_locations', 'clinical_expertise'],

    ],

];
