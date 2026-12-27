<?php

namespace Tests\Feature\Public;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class ErrorPageTest extends PublicTestCase
{
    public function test_unknown_page_is_a_dutch_404(): void
    {
        $this->get('/bestaat-niet')->assertNotFound()->assertSee('Pagina niet gevonden');
    }

    /** @return array<string, array{int, string}> */
    public static function errorPages(): array
    {
        return [
            '419' => [419, 'Pagina verlopen'],
            '429' => [429, 'Te veel verzoeken'],
        ];
    }

    #[DataProvider('errorPages')]
    public function test_error_page_is_dutch(int $status, string $title): void
    {
        Route::get('/_abort', fn () => abort($status));

        $this->get('/_abort')->assertStatus($status)->assertSee($title);
    }

    /** @return array<string, array{int, string}> */
    public static function standalonePages(): array
    {
        return [
            '500' => [500, 'Er ging iets mis'],
            '503' => [503, 'We zijn zo terug'],
        ];
    }

    #[DataProvider('standalonePages')]
    public function test_server_error_page_needs_no_database_or_vite_manifest(int $status, string $title): void
    {
        config(['app.debug' => false]);
        $this->withVite();
        Vite::useBuildDirectory('no-such-build');
        Route::get('/_abort', fn () => $status === 500 ? throw new RuntimeException('geheim detail') : abort($status));
        DB::enableQueryLog();

        $this->get('/_abort')
            ->assertStatus($status)
            ->assertSee($title)
            ->assertDontSee('geheim detail');

        $this->assertSame([], DB::getQueryLog());
    }
}
