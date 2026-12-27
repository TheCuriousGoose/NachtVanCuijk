<?php

namespace Tests\Feature\Panel\System;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Panel\PanelTestCase;

class TrustedProxyTest extends PanelTestCase
{
    private function address(): TestResponse
    {
        Route::get('_test/address', fn (Request $request) => $request->ip());

        return $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->get('_test/address', ['X-Forwarded-For' => '203.0.113.9']);
    }

    public function test_no_proxy_is_trusted_by_default(): void
    {
        $this->assertNull(config('trustedproxy.proxies'));
        $this->address()->assertContent('10.0.0.1');
    }

    public function test_a_configured_proxy_is_believed(): void
    {
        $_SERVER['TRUSTED_PROXIES'] = '10.0.0.1';
        config(['trustedproxy' => require config_path('trustedproxy.php')]);
        unset($_SERVER['TRUSTED_PROXIES']);

        $this->address()->assertContent('203.0.113.9');
    }
}
