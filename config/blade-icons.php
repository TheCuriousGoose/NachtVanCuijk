<?php

return [

    /*
    | Views draw icons only through <x-icon> (resources/views/components/icon.blade.php),
    | so the package registers no components of its own. Without them it never scans the
    | whole pack and "php artisan icons:cache" has nothing to speed up.
    */
    'components' => [
        'disabled' => true,
        'default' => null,
    ],

];
