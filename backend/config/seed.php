<?php

return [

    /*
    | First super admin for non-local environments (staging, production).
    | `php artisan db:seed` creates it only if no super admin exists yet, and only
    | when ADMIN_EMAIL and ADMIN_PASSWORD (min 12 characters) are set. Otherwise it
    | does nothing. Local development uses the fixed demo accounts instead.
    */
    'first_admin' => [
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
        'name' => env('ADMIN_NAME', 'Super Admin'),
    ],

    'min_password_length' => 12,

];
