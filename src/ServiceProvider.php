<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Routing\Events\ResponsePrepared;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Statamic\Providers\AddonServiceProvider;
use UAMSWeb\Aether\PageBuilder\EmbeddedForms\ResponseAllowances;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. It binds the {@see BlockRegistry} that add-ons fill from their
 * own providers' `boot()`. The two fieldtypes that read it and the block id tag are
 * found by Statamic in `src/Fieldtypes` and `src/Tags`, so none is listed here.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default holds no executable line, so coverage reports each item as uncovered
    // although tests/Unit/ViteBuildTest.php pins the whole array against vite.config.js.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * Bind the block registry as one shared instance, so every add-on fills the same one.
     */
    public function register(): void
    {
        // Share one registry across the application
        $this->app->singleton(BlockRegistry::class);
    }

    /**
     * Register the blocks and sets the page builder ships with, and the views that render them.
     */
    public function bootAddon(): void
    {
        // Widen the content security policy of responses that show an embedded form. This
        // listens at boot, so it runs before the static cacher's own listener stores the response.
        Event::listen(ResponsePrepared::class, [ResponseAllowances::class, 'stamp']);
        Event::listen(RequestHandled::class, [ResponseAllowances::class, 'apply']);

        // Add the views as the last place a view is looked for, so a host copy of any of them wins
        View::addLocation(__DIR__.'/../resources/views');

        // Fill the shared registry with the shipped blocks and sets
        DefaultRegistrations::register($this->app->make(BlockRegistry::class));

        // Give each collection that hosts the replicator the map the Side-by-Side block reads
        /** @var list<string> $collections */
        $collections = config('aether-page-builder.side_by_side.collections', []);
        $this->app->make(SideBySideAlignmentComputedsRegistrar::class)->register($collections);
    }

    /**
     * Publish the front-end script of the Embedded Form blocks to
     * `public/vendor/aether-page-builder/frontend` (`php please install` does).
     *
     * The origin starts at this package's directory, because a relative one resolves against
     * the host's. It is set here rather than in the property's default, so that a test covers it.
     *
     * @return $this
     */
    #[\Override]
    protected function bootPublishables()
    {
        $this->publishables = [__DIR__.'/../resources/frontend' => 'frontend'];

        parent::bootPublishables();

        return $this;
    }
}
