<?php

namespace Tests\Feature\Public;

use PHPUnit\Framework\Attributes\DataProvider;

class RedirectTest extends PublicTestCase
{
    /** @return array<string, array{string, string}> */
    public static function oldUrls(): array
    {
        return [
            'index' => ['/index.php', '/'],
            'old index' => ['/index_old.php', '/'],
            'about' => ['/overons.php', '/over-ons'],
            'signup' => ['/inschrijven.php', '/inschrijven'],
            'signup confirmation' => ['/inschrijven-conformatie.php', '/inschrijven'],
            'signup processor' => ['/signup-processor.php', '/'],
            'competitions' => ['/competities.php', '/competities'],
            'make a wish' => ['/make-a-wish.php', '/make-a-wish'],
            'contact' => ['/contact.php', '/contact'],
            'terms' => ['/algemene%20voorwaarden.php', '/algemene-voorwaarden'],
            'hot laps' => ['/f1-hotlaps.php', '/'],
            'the hot laps page that is gone' => ['/f1-hotlaps', '/'],
        ];
    }

    #[DataProvider('oldUrls')]
    public function test_old_urls_redirect_permanently(string $old, string $new): void
    {
        $response = $this->get($old)->assertStatus(301);

        $this->assertSame(url($new), url($response->headers->get('Location')));
    }

    public function test_index_php_redirects_when_the_web_server_runs_it_directly(): void
    {
        // Here the script name is the base url, so the request reaches the home route.
        $response = $this->call('GET', '/index.php', server: [
            'SCRIPT_NAME' => '/index.php',
            'SCRIPT_FILENAME' => public_path('index.php'),
        ]);

        $response->assertStatus(301);
        $this->assertSame(config('app.url').'/', $response->headers->get('Location'));
    }

    public function test_every_sitemap_url_exists(): void
    {
        $sitemap = simplexml_load_file(public_path('sitemap.xml'));
        $paths = [];

        foreach ($sitemap->url as $url) {
            $this->assertStringStartsWith('https://nachtvancuijk.nl/', (string) $url->loc);
            $paths[] = parse_url((string) $url->loc, PHP_URL_PATH);
        }

        $this->assertSame(['/', '/over-ons', '/inschrijven', '/competities', '/make-a-wish', '/contact', '/algemene-voorwaarden'], $paths);

        foreach ($paths as $path) {
            $this->get($path)->assertOk();
        }
    }
}
