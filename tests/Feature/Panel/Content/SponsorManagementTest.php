<?php

namespace Tests\Feature\Panel\Content;

use App\Models\Sponsor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Panel\PanelTestCase;

class SponsorManagementTest extends PanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs($this->panelUser());
    }

    public function test_overview_and_its_empty_state(): void
    {
        $this->get(route('panel.sponsors.index'))->assertOk()->assertSee('Er zijn nog geen sponsors.');

        $sponsor = Sponsor::factory()->create(['name' => 'Bakkerij', 'website_url' => 'https://example.com']);

        $this->get(route('panel.sponsors.index'))
            ->assertOk()
            ->assertSee('Bakkerij')
            ->assertSee('https://example.com')
            ->assertSee(route('panel.sponsors.edit', $sponsor));
    }

    /** @return array<string, array{string, ?string}> */
    public static function websites(): array
    {
        return [
            'https' => ['https://example.com/pagina?a=1', 'https://example.com/pagina?a=1'],
            'http' => ['http://example.com', 'http://example.com'],
            'none' => ['', null],
        ];
    }

    #[DataProvider('websites')]
    public function test_a_web_address_is_accepted(string $input, ?string $stored): void
    {
        $this->post(route('panel.sponsors.store'), $this->input(['website_url' => $input]))->assertSessionHasNoErrors();

        $this->assertSame($stored, Sponsor::query()->sole()->website_url);
    }

    /** @return array<string, array{string}> */
    public static function unsafeWebsites(): array
    {
        return [
            'script' => ['javascript:alert(1)'],
            'script with slashes' => ['javascript://example.com/%0Aalert(1)'],
            'data' => ['data:text/html,<script>alert(1)</script>'],
            'ftp' => ['ftp://example.com'],
            'file' => ['file://server/share'],
            'no scheme' => ['www.example.com'],
            'too long' => ['https://example.com/'.str_repeat('a', 250)],
        ];
    }

    #[DataProvider('unsafeWebsites')]
    public function test_other_addresses_are_refused(string $url): void
    {
        $this->post(route('panel.sponsors.store'), $this->input(['website_url' => $url]))
            ->assertSessionHasErrors('website_url');

        $this->assertSame(0, Sponsor::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_name_and_a_logo_are_required_for_a_new_sponsor(): void
    {
        $this->post(route('panel.sponsors.store'), [])->assertSessionHasErrors(['name', 'logo']);
    }

    public function test_a_failed_submit_keeps_the_input(): void
    {
        $this->followingRedirects()
            ->from(route('panel.sponsors.create'))
            ->post(route('panel.sponsors.store'), ['name' => 'Bakkerij', 'website_url' => 'nergens'])
            ->assertSee('value="Bakkerij"', false)
            ->assertSee('value="nergens"', false)
            ->assertSee('Vul een webadres in dat begint met http:// of https://.');
    }

    public function test_names_are_escaped(): void
    {
        $sponsor = Sponsor::factory()->create(['name' => '<b>Vet</b>']);

        foreach ([route('panel.sponsors.index'), route('panel.sponsors.edit', $sponsor)] as $url) {
            $this->get($url)->assertDontSee('<b>Vet</b>', false)->assertSee('&lt;b&gt;Vet&lt;/b&gt;', false);
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return $overrides + ['name' => 'Bakkerij', 'logo' => UploadedFile::fake()->image('logo.png')];
    }
}
