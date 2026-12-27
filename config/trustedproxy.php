<?php

return [

    // Only behind a proxy: its address(es), comma separated. Empty: no forwarded header is believed.
    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
