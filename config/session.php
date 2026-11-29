<?php

/*
 * Sessions, as Laravel's defaults (the driver is SESSION_DRIVER in .env), with the site's own cookie
 * name, and session data stored as JSON rather than PHP serialisation.
 */
return [

    'cookie' => env('SESSION_COOKIE', 'lychee-php-session'),

    'serialization' => 'json',

];
