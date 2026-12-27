<?php

namespace Tests;

/** The app with the UI inventory plugin switched on, as GALLERY_PLUGINS would. */
abstract class UiInventoryTestCase extends TestCase
{
    private string|false $pluginsBefore = false;

    public function createApplication()
    {
        $this->pluginsBefore = getenv('GALLERY_PLUGINS');
        self::enable('identity-providers,ui-inventory');

        return parent::createApplication();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        self::enable((string) $this->pluginsBefore);
    }

    private static function enable(string $plugins): void
    {
        putenv("GALLERY_PLUGINS={$plugins}");
        $_ENV['GALLERY_PLUGINS'] = $_SERVER['GALLERY_PLUGINS'] = $plugins;
    }
}
