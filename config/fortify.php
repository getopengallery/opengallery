<?php

use Laravel\Fortify\Features;

// Only Fortify's two-factor sign-in is used, through its actions. Its routes are
// off (AppServiceProvider::register()); sign-in goes through App\Support\SignIn.
return [

    'features' => [
        Features::twoFactorAuthentication(['confirm' => true]),
    ],

];
