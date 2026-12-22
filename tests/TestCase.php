<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\CallArguments;
use AbeTwoThree\LaravelTsPublish\Ast\Docblocks\TypeAliases;
use AbeTwoThree\LaravelTsPublish\Ast\Enums\EnumNames;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\QueryForwarding;
use AbeTwoThree\LaravelTsPublish\Cache\DependencyRecorder;
use AbeTwoThree\LaravelTsPublish\Cache\OutputRecorder;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedModelRegistry;
use AbeTwoThree\LaravelTsPublish\Cache\PublishedResourceRegistry;
use AbeTwoThree\LaravelTsPublish\Collectors\CoreCollector;
use AbeTwoThree\LaravelTsPublish\LaravelTsPublishServiceProvider;
use AbeTwoThree\LaravelTsPublish\RelationMap;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\ClassTypeOverride;
use AbeTwoThree\LaravelTsPublish\Support\ComposedClassTypes;
use AbeTwoThree\LaravelTsPublish\Support\RoutedControllers;
use AbeTwoThree\LaravelTsPublish\TypeScriptMap;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Orchestra\Testbench\Attributes\WithEnv;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as Orchestra;

use function Orchestra\Testbench\workbench_path;

use ReflectionClass;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;
use Workbench\Accounting\Enums\InvoiceStatus;
use Workbench\Accounting\Enums\PaymentStatus;
use Workbench\Accounting\Models\Invoice;
use Workbench\App\Models\User as WorkbenchUser;
use Workbench\App\Providers\WorkbenchServiceProvider;
use Workbench\Shipping\Enums\Status;
use Workbench\Shipping\Models\Shipment;

#[WithEnv('DB_CONNECTION', 'testing')]
class TestCase extends Orchestra
{
    use LazilyRefreshDatabase;
    use WithWorkbench;

    private static bool $configSynced = false;

    /** @var list<string>|null */
    private static ?array $cachedModules = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Reset the TypeScriptMap static cache so custom_ts_mappings from
        // one test don't leak into subsequent tests across files.
        $prop = (new ReflectionClass(TypeScriptMap::class))->getProperty('map');
        $prop->setValue(null, null);

        // Reset the RelationMap static cache for the same reason.
        $prop = (new ReflectionClass(RelationMap::class))->getProperty('map');
        $prop->setValue(null, null);

        // Same reason again for the process-static side-channel registries: a populated
        // PublishedResourceRegistry or PublishedModelRegistry would gate resolution in unrelated tests.
        DependencyRecorder::reset();
        OutputRecorder::reset();
        PublishedResourceRegistry::reset();
        PublishedModelRegistry::reset();
        AnalysisWarnings::reset();
        DroppedUnionArms::reset();
        KeyMarks::reset();
        SealLedger::reset();
        // A seal minted or registered with no unit open is a logic error a publish shrugs off but a test must see.
        SealLedger::throwsOnMisuse(true);
        ClassTypeOverride::flush();
        ComposedClassTypes::flush();
        RoutedControllers::flush();
        TypeAliases::flush();
        CallArguments::reset();
        EnumNames::forget();
        QueryForwarding::forget();
        CoreCollector::flushClassMapCache();

        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'AbeTwoThree\\LaravelTsPublish\\Database\\Factories\\'.class_basename($modelName).'Factory'
        );
    }

    public function getEnvironmentSetUp($app)
    {
        if (! self::$configSynced) {
            // Sync package config to workbench once per process (atomic to avoid parallel race conditions)
            $packageConfigPath = __DIR__.'/../config/ts-publish.php';
            $workbenchConfigPath = workbench_path('config/ts-publish.php');
            $tmpPath = $workbenchConfigPath.'.'.getmypid().'.tmp';
            copy($packageConfigPath, $tmpPath);
            rename($tmpPath, $workbenchConfigPath);

            self::$cachedModules = collect(
                iterator_to_array(
                    (new Finder)->in(workbench_path('modules'))->directories()->depth('< 5')
                )
            )
                ->map(fn (SplFileInfo $file) => $file->getPathname())
                ->all();

            self::$configSynced = true;
        }

        $modules = self::$cachedModules;

        config()->set([
            'database.default' => 'testing',
            // Testbench defaults the auth provider to Illuminate's own User; point it at the
            // workbench model so AuthUserResolver sees what a real application would.
            'auth.providers.users.model' => WorkbenchUser::class,
            // Laravel13Connection is collected on every full model pass, so this must resolve
            // globally; only its dedicated test in ModelTransformerTest.php creates a table on it.
            'database.connections.laravel13_secondary' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
            'ts-publish.cache.enabled' => false,
            'ts-publish.output_directory' => workbench_path('resources/js/types/data/testing/'),
            'ts-publish.globals.enabled' => true,
            'ts-publish.json.enabled' => true,
            'ts-publish.watcher.enabled' => true,
            'ts-publish.vite_env.enabled' => true,
            'ts-publish.inertia.enabled' => true,
            'ts-publish.routes.enabled' => true,
            'ts-publish.form_requests.enabled' => true,
            'ts-publish.broadcast_channels.enabled' => true,
            'ts-publish.model_metadata.enabled' => true,
            'ts-publish.models.additional_directories' => [
                DatabaseNotification::class,
                Invoice::class,
                Shipment::class,
                "Workbench\Shipping\Models\FalseShipmentClass",
                ...$modules,
            ],
            'ts-publish.enums.additional_directories' => [
                InvoiceStatus::class,
                PaymentStatus::class,
                Status::class,
                "Workbench\Shipping\Enums\FalseStatusClass",
                ...$modules,
            ],
            'ts-publish.resources.additional_directories' => $modules,
            'ts-publish.form_requests.additional_directories' => $modules,
            'ts-publish.broadcast_events.additional_directories' => $modules,
            'ts-publish.class_types.additional_directories' => [workbench_path('app/Packages/Ui')],
        ]);
    }

    protected function getPackageProviders($app)
    {
        return [
            LaravelTsPublishServiceProvider::class,
            WorkbenchServiceProvider::class,
        ];
    }
}
