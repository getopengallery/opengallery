<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\UiInventoryTestCase;

require_once __DIR__.'/UiInventoryTestCase.php';

pest()->extend(UiInventoryTestCase::class)
    ->use(RefreshDatabase::class)
    ->in(__DIR__);
