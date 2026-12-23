<?php

return [
    /*
     * Admins and moderators confirm each new sign-in with a 6-digit code sent to their email (step 6.4).
     * Keep this on. Tests switch it off in phpunit.xml and turn it on where they check it.
     */
    'staff_two_step' => (bool) env('STAFF_TWO_STEP', true),

    // How long a browser marked "trust this browser" skips the code.
    'staff_trust_days' => 30,

    /*
     * Email when something breaks on the site: on by itself on the live server. It goes to ERROR_NOTIFY_EMAIL,
     * or to every admin when that is empty.
     */
    'error_alerts' => (bool) env('ERROR_ALERTS', env('APP_ENV') === 'production'),
    'error_email' => env('ERROR_NOTIFY_EMAIL'),
];
