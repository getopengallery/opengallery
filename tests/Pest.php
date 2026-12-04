<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
|
| Named helper functions are global, so they live here once, grouped by theme in
| tests/Helpers, and never inside a test file.
|
*/

foreach (glob(__DIR__.'/Helpers/*.php') as $helper) {
    require_once $helper;
}

/*
|--------------------------------------------------------------------------
| Plugin tests
|--------------------------------------------------------------------------
|
| A plugin may keep its tests in plugins/{slug}/tests. Its own Pest.php there
| binds the test case and loads the plugin's helpers.
|
*/

foreach (glob(__DIR__.'/../plugins/*/tests/Pest.php') as $pluginTests) {
    require_once $pluginTests;
}
