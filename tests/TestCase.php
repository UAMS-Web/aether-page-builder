<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\PageBuilder\Tests;

use Illuminate\Foundation\Application;
use ReflectionClass;
use RuntimeException;
use Statamic\Fields\Fieldtype;
use Statamic\Testing\AddonTestCase;
use UAMSWeb\Aether\Fieldtypes\Fieldtypes\Subsection;
use UAMSWeb\Aether\PageBuilder\ServiceProvider;
use UAMSWeb\Aether\Shared\ServiceProvider as SharedServiceProvider;

/**
 * Base class for the Integration suite: boots a minimal Statamic through
 * Orchestra Testbench with this add-on's provider registered.
 */
abstract class TestCase extends AddonTestCase
{
    /**
     * The add-on provider Statamic's test case registers before each test.
     *
     * @var string Class name of this add-on's service provider.
     */
    protected string $addonServiceProvider = ServiceProvider::class;

    /**
     * Register `aether-shared` beside this add-on, because the shipped fieldsets read the shared fields as
     * `aether-shared::<fieldset>.<handle>` and Statamic serves that namespace from the package's provider.
     *
     * @param  Application  $app  The application being configured.
     * @return list<class-string> The providers Statamic's test case registers, plus the shared add-on's.
     */
    #[\Override]
    protected function getPackageProviders($app): array
    {
        /** @var list<class-string> $providers */
        $providers = parent::getPackageProviders($app);

        return [...$providers, SharedServiceProvider::class];
    }

    /**
     * Give each parallel worker its own license-check cache, after Statamic's
     * test case sets the shared one.
     *
     * Every authenticated Control Panel page asks Statamic's license check, which
     * takes a file lock in the `outpost` cache store. Statamic's `AddonTestCase`
     * points that store at one directory for every worker, so on Windows a worker
     * opening the lock file while another holds it fails with "Permission denied",
     * failing whichever test was rendering a page (#126). A directory per worker
     * keeps the lock and the cached response apart, and still keeps the response
     * between tests, so the check does not reach the network on every test.
     *
     * Statamic sets the store here rather than in `defineEnvironment()`, which runs
     * first, so the override must follow the parent call.
     *
     * @param  Application  $app  The application being configured.
     */
    #[\Override]
    protected function getEnvironmentSetUp($app): void
    {
        // Let Statamic's test case configure the environment first
        parent::getEnvironmentSetUp($app);

        // Point the license-check cache at this worker's directory, if any
        $path = self::outpostCachePath($_SERVER['TEST_TOKEN'] ?? null);
        if ($path !== null) {
            $app['config']->set('cache.stores.outpost.path', $path);
        }
    }

    /**
     * Register the fieldtypes of the add-ons this one requires, after Statamic has booted.
     *
     * The shipped fieldsets use fieldtypes such as `subsection` that `aether-fieldtypes`
     * provides. A host registers them through Statamic's add-on discovery, which Testbench
     * does not extend to the dependencies of the package under test, so they are registered
     * here from the dependency's own `Fieldtypes` folder.
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // Register each concrete fieldtype class the dependency ships
        $folder = dirname((string) new ReflectionClass(Subsection::class)->getFileName());
        foreach (glob("{$folder}/*.php") ?: [] as $file) {
            $class = 'UAMSWeb\\Aether\\Fieldtypes\\Fieldtypes\\'.basename($file, '.php');
            if (is_subclass_of($class, Fieldtype::class) && ! new ReflectionClass($class)->isAbstract()) {
                $class::register();
            }
        }
    }

    /**
     * The license-check cache directory for a parallel worker token, or null
     * outside a parallel run.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's cache directory, or null without a usable token.
     */
    public static function outpostCachePath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? storage_path("framework/cache/outpost-data-{$token}") : null;
    }

    /**
     * Give the application an encryption key, which a Control Panel request
     * needs for its session, and register the REST and GraphQL routes.
     *
     * @param  Application  $app  The application being configured.
     */
    protected function defineEnvironment($app): void
    {
        // Make the git-ignored fixtures directory, which a test that prevents saving
        // Stache items to disk creates its scratch directory inside, absent in a fresh checkout
        $fixtures = __DIR__.'/__fixtures__';
        // (a parallel worker may create it first, so the warning is silenced and the result checked)
        if (! is_dir($fixtures) && ! @mkdir($fixtures, 0777, true) && ! is_dir($fixtures)) {
            throw new RuntimeException("The fixtures directory '{$fixtures}' cannot be created.");
        }

        // Set an encryption key for the session
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));

        // Statamic registers the REST and GraphQL routes while booting, and only when
        // enabled, so they are enabled here; which resources they expose, and the Pro
        // edition they require, are read per request and left to each test.
        $app['config']->set('statamic.api.enabled', true);
        $app['config']->set('statamic.graphql.enabled', true);
    }
}
