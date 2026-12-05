<?php

use App\Support\SpamFormResponder;

/*
 * The spam trap on sign-up and "Forgot password?". Everything else comes from
 * the package's defaults; a request without the trap's fields passes, so a
 * theme that replaces one of those forms keeps working.
 */
return [
    'respond_to_spam_with' => SpamFormResponder::class,
];
