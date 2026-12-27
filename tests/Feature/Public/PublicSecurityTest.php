<?php

namespace Tests\Feature\Public;

use App\Models\ContactMessage;
use App\Models\Signup;
use App\Providers\AppServiceProvider;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;

class PublicSecurityTest extends PublicTestCase
{
    /** @return array<string, array{string}> */
    public static function addresses(): array
    {
        return [
            'scheme' => ['Jan http://example.test'],
            'www' => ['Jan www.example'],
            'domain' => ['Klik win-nu.com'],
            'dutch domain' => ['gratisprijs.nl Jan'],
            'short link' => ['bit.ly/abc'],
            'path on a .de' => ['voorbeeld.de/win'],
            'line separator' => ["Jan\u{2028}Klik hier"],
        ];
    }

    #[DataProvider('addresses')]
    public function test_a_name_takes_no_web_address_or_line_break(string $name): void
    {
        $this->currentEvent();

        $this->post('/signup', $this->signupInput(overrides: ['first_name' => $name]))->assertSessionHasErrors('first_name');
        $this->post('/signup', $this->signupInput(overrides: ['last_name' => $name]))->assertSessionHasErrors('last_name');
        $this->post('/contact', ['name' => $name, 'email' => 'jan@example.com', 'message' => 'Hallo'])->assertSessionHasErrors('name');

        $this->assertSame(0, Signup::query()->count());
        $this->assertSame(0, ContactMessage::query()->count());
    }

    /** @return array<string, array{string}> */
    public static function names(): array
    {
        return [
            'initial' => ['J.de Vries'],
            'title' => ['Dr.de Jong'],
            'saint' => ['St.Nicolaas'],
            'apostrophes and hyphens' => ["Anne-Marie van 't Hof"],
            'other letters' => ['Łukasz Şahin'],
        ];
    }

    #[DataProvider('names')]
    public function test_ordinary_names_are_accepted(string $name): void
    {
        $this->currentEvent();

        $this->post('/signup', $this->signupInput(overrides: ['first_name' => $name]))->assertSessionHasNoErrors();
    }

    public function test_a_school_behind_one_address_can_sign_up(): void
    {
        $this->currentEvent();

        for ($number = 1; $number <= 40; $number++) {
            $this->post('/signup', $this->signupInput(overrides: ['email' => "leerling{$number}@example.com", 'visitor' => '1']))
                ->assertRedirect(route('signup.confirmation'));
        }

        $this->assertSame(40, Signup::query()->count());
    }

    public function test_a_list_where_text_is_asked_gives_the_form_back(): void
    {
        $this->currentEvent();

        $this->followingRedirects()->from('/contact')
            ->post('/contact', ['name' => ['a'], 'email' => ['b'], 'message' => ['c']])
            ->assertOk()->assertSee('Je bericht is niet verstuurd');

        $this->followingRedirects()->from('/signup')
            ->post('/signup', ['first_name' => ['a'], 'visitor' => ['1'], 'snack_car' => ['1'], 'classroom_id' => [['x']]])
            ->assertOk()->assertSee('Je inschrijving is niet verstuurd');
    }

    public function test_every_record_id_in_an_address_must_be_a_number(): void
    {
        // The parameters that are not a record id.
        $other = ['page', 'slug', 'path'];
        $checked = 0;

        collect(Route::getRoutes()->getRoutes())->each(function (RouteDefinition $route) use ($other, &$checked): void {
            foreach (array_diff($route->parameterNames(), $other) as $name) {
                $this->assertSame('[0-9]+', $route->wheres[$name] ?? null, "{$route->uri()}: {$name}");
                $checked++;
            }
        });

        $this->assertGreaterThan(20, $checked);
        $this->get('/unsubscribe/abc')->assertNotFound();
    }

    public function test_production_answers_and_links_only_at_its_own_address(): void
    {
        $this->inProductionAt('https://nachtvancuijk.example');

        $this->assertSame('https://nachtvancuijk.example/signup', route('signup.create'));

        $this->get('http://nachtvancuijk.example/signup')->assertOk()
            ->assertSee('action="https://nachtvancuijk.example/signup"', false);
        $this->get('http://evil.example/signup')->assertStatus(400);
    }

    public function test_the_other_spelling_of_the_address_redirects_to_it(): void
    {
        $this->inProductionAt('https://nachtvancuijk.example');

        $this->get('http://www.nachtvancuijk.example/signup?utm_source=a%20b&x[]=1')
            ->assertStatus(301)
            ->assertRedirect('https://nachtvancuijk.example/signup?utm_source=a%20b&x[]=1');
        $this->call('HEAD', 'https://WWW.nachtvancuijk.example/')
            ->assertStatus(301)
            ->assertRedirect('https://nachtvancuijk.example/');
        $this->get('https://www.nachtvancuijk.example//evil.example/x')
            ->assertStatus(301)
            ->assertHeader('Location', 'https://nachtvancuijk.example//evil.example/x');

        // Not a redirect: the request reaches the form check, which rejects it for its token.
        $this->post('https://www.nachtvancuijk.example/contact')->assertStatus(419);
    }

    public function test_an_address_with_www_takes_the_visitor_there(): void
    {
        $this->inProductionAt('https://www.nachtvancuijk.example');

        $this->get('https://nachtvancuijk.example/signup')
            ->assertStatus(301)
            ->assertRedirect('https://www.nachtvancuijk.example/signup');
        $this->get('https://www.nachtvancuijk.example/signup')->assertOk();
    }

    public function test_a_secure_visit_stays_secure(): void
    {
        $this->inProductionAt('http://nachtvancuijk.example');

        $this->get('https://www.nachtvancuijk.example/about')
            ->assertRedirect('https://nachtvancuijk.example/about');
    }

    #[DataProvider('forgedHosts')]
    public function test_every_other_host_is_refused(string $host): void
    {
        $this->inProductionAt('https://nachtvancuijk.example');

        $this->get("https://{$host}/signup")->assertStatus(400);
    }

    /** @return array<string, array{string}> */
    public static function forgedHosts(): array
    {
        return array_map(fn (string $host) => [$host], [
            'other' => 'evil.example',
            'other with www' => 'www.evil.example',
            'suffix' => 'nachtvancuijk.example.evil.example',
            'prefix' => 'evilnachtvancuijk.example',
            'subdomain' => 'mail.nachtvancuijk.example',
            'twice www' => 'www.www.nachtvancuijk.example',
            'dot as any character' => 'nachtvancuijkxexample',
        ]);
    }

    public function test_a_forwarded_host_from_an_unknown_proxy_is_not_believed(): void
    {
        $this->inProductionAt('https://nachtvancuijk.example');

        $this->get('https://nachtvancuijk.example/signup', ['X-Forwarded-Host' => 'www.nachtvancuijk.example'])->assertOk();
    }

    public function test_the_trailing_slash_rules_skip_a_second_slash(): void
    {
        $iis = simplexml_load_file(public_path('web.config'));
        $pattern = (string) $iis->xpath('//rule[action/@type="Redirect"]/match/@url')[0];

        // IIS matches without the first slash.
        $this->assertSame(1, preg_match('~'.$pattern.'~', 'about/'));
        $this->assertSame(0, preg_match('~'.$pattern.'~', '/elsewhere.test/'));
        $this->assertSame(0, preg_match('~'.$pattern.'~', '\\elsewhere.test/'));

        $apache = (string) file_get_contents(public_path('.htaccess'));
        $this->assertMatchesRegularExpression('~RewriteCond %\{REQUEST_URI\} !\^/\[/\\\\\\\\\]\s+RewriteCond %\{REQUEST_URI\} \(\.\+\)/\$~', $apache);
    }

    private function inProductionAt(string $address): void
    {
        $this->currentEvent();
        config(['app.url' => $address]);
        $this->app->detectEnvironment(fn () => 'production');
        (new AppServiceProvider($this->app))->boot();
    }
}
