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
            'about' => ['/overons.php', '/about'],
            'signup' => ['/inschrijven.php', '/signup'],
            'signup confirmation' => ['/inschrijven-conformatie.php', '/signup'],
            'signup processor' => ['/signup-processor.php', '/'],
            'competitions' => ['/competities.php', '/competitions'],
            'make a wish' => ['/make-a-wish.php', '/make-a-wish'],
            'contact' => ['/contact.php', '/contact'],
            'terms' => ['/algemene%20voorwaarden.php', '/terms'],
            'Dutch about' => ['/over-ons', '/about'],
            'Dutch signup' => ['/inschrijven', '/signup'],
            'Dutch confirmation' => ['/inschrijven/bevestiging', '/signup/confirmation'],
            'Dutch competitions' => ['/competities', '/competitions'],
            'Dutch terms' => ['/algemene-voorwaarden', '/terms'],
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

    #[DataProvider('oldUrls')]
    public function test_old_urls_keep_their_query_string(string $old, string $new): void
    {
        $location = $this->get($old.'?utm_source=poster&id=2')->assertStatus(301)->headers->get('Location');

        $this->assertSame(url($new).'?utm_source=poster&id=2', str_replace('/?', '?', url(strtok($location, '?')).'?'.parse_url($location, PHP_URL_QUERY)));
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
        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $paths = [];

        foreach (simplexml_load_string($response->getContent())->url as $url) {
            $this->assertStringStartsWith(config('app.url').'/', (string) $url->loc);
            $paths[] = parse_url((string) $url->loc, PHP_URL_PATH);
        }

        $this->assertSame(['/', '/about', '/signup', '/competitions', '/make-a-wish', '/contact', '/terms'], $paths);

        foreach ($paths as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_the_robots_file_names_the_sitemap(): void
    {
        $this->get('/robots.txt')->assertOk()
            ->assertSee('Sitemap: '.config('app.url')."/sitemap.xml\n", false)
            ->assertSee("User-agent: *\n", false);
    }
}
