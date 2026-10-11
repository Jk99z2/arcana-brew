<?php

namespace Tests;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Laravel\Dusk\Browser;
use Laravel\Dusk\TestCase as BaseTestCase;
use RuntimeException;

/**
 * Browser tests run in the app-dusk container (compose profile "dusk") and drive the
 * Chromium in the selenium container. No local ChromeDriver is started.
 */
abstract class DuskTestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // tests/ is bind-mounted from the host and not writable by www-data; keep failure artifacts in storage
        Browser::$storeScreenshotsAt = storage_path('dusk/screenshots');
        Browser::$storeConsoleLogAt = storage_path('dusk/console');
        Browser::$storeSourceAt = storage_path('dusk/source');
        foreach ([Browser::$storeScreenshotsAt, Browser::$storeConsoleLogAt, Browser::$storeSourceAt] as $dir) {
            is_dir($dir) || mkdir($dir, 0775, true);
        }
    }

    /**
     * Safety guard, like tests/TestCase.php: runs before DatabaseMigrations wipes the database.
     * Browser tests only ever run on the throwaway storage/dusk.sqlite of the app-dusk container.
     */
    protected function setUpTraits()
    {
        $connection = config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' || basename($database) !== 'dusk.sqlite') {
            throw new RuntimeException(sprintf(
                'Refusing to run browser tests on %s (%s). Run them in the app-dusk container: '
                .'docker compose --profile dusk up -d && docker compose exec -u www-data -e HOME=/tmp app-dusk php artisan dusk',
                $connection, $database,
            ));
        }

        return parent::setUpTraits();
    }

    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments([
            '--headless=new',
            '--disable-gpu',
            '--no-sandbox',
            '--disable-dev-shm-usage',
            '--window-size=1280,900',
            '--lang=es-MX',
        ]);

        return RemoteWebDriver::create(
            env('DUSK_DRIVER_URL', 'http://selenium:4444/wd/hub'),
            DesiredCapabilities::chrome()->setCapability(ChromeOptions::CAPABILITY, $options),
        );
    }
}
