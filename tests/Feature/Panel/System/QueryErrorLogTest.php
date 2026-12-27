<?php

namespace Tests\Feature\Panel\System;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\ViewException;
use Tests\Feature\Panel\PanelTestCase;

class QueryErrorLogTest extends PanelTestCase
{
    private const EMAIL = 'geheim@example.test';

    private function failedQuery(): QueryException
    {
        try {
            DB::select('select * from nowhere where email = ?', [self::EMAIL]);
        } catch (QueryException $exception) {
            return $exception;
        }

        $this->fail('The query did not fail.');
    }

    private function assertLoggedWithoutData(\Throwable $exception): void
    {
        $log = Log::spy();

        report($exception);

        $log->shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) {
            $line = $message.json_encode($context);

            return str_contains($line, 'nowhere') && ! str_contains($line, self::EMAIL);
        });
    }

    public function test_a_failed_query_is_logged_without_its_values(): void
    {
        $exception = $this->failedQuery();
        $this->assertStringContainsString(self::EMAIL, $exception->getMessage());

        $this->assertLoggedWithoutData($exception);
    }

    public function test_also_when_a_view_wraps_it(): void
    {
        $exception = $this->failedQuery();

        $this->assertLoggedWithoutData(new ViewException($exception->getMessage(), 0, 1, __FILE__, __LINE__, $exception));
    }
}
