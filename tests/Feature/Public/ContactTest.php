<?php

namespace Tests\Feature\Public;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Models\Event;
use App\Models\EventBlock;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class ContactTest extends PublicTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.contact.address' => 'organisatie@example.com']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Jan Jansen',
            'email' => 'jan@example.com',
            'message' => "Mag ik een pc meenemen?\nGroet, Jan",
            'website' => '',
        ], $overrides);
    }

    private function formBlock(Event $event): EventBlock
    {
        return $event->blocks()->forPage(BlockPage::Contact)->where('type', BlockType::ContactForm->value)->sole();
    }

    public function test_the_page_shows_the_form_and_the_facts_with_one_main_heading(): void
    {
        $this->currentEvent(['location_name' => 'Sporthal', 'location_address' => 'Sportlaan 1']);

        $response = $this->get('/contact')->assertOk()
            ->assertSee('Heb je een vraag over de Nacht van Cuijk? Stuur ons een bericht.')
            ->assertSee('action="'.route('contact.store').'"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('We gebruiken je naam, e-mailadres en bericht alleen om je vraag te beantwoorden.')
            ->assertSee('https://discord.gg/3zhYPS3gZM', false)
            ->assertSee('https://www.instagram.com/nachtvancuijk/', false)
            ->assertSee('https://www.facebook.com/NachtvanCuijk/', false)
            ->assertSeeInOrder(['Locatie', 'Sporthal', 'Sportlaan 1'])
            ->assertDontSee('Coming soon');

        $this->assertSame(1, substr_count($response->getContent(), '<h1'));
        $this->assertStringContainsString('>Contact</h1>', $response->getContent());
    }

    public function test_without_an_edition_the_standard_page_takes_messages(): void
    {
        $this->get('/contact')->assertOk()->assertSee('action="'.route('contact.store').'"', false);
        $this->post('/contact', $this->input())->assertRedirect(route('contact').'#formulier');

        $this->assertNull(ContactMessage::query()->sole()->event_id);
    }

    public function test_a_message_is_stored_and_the_organisation_is_told(): void
    {
        $event = $this->currentEvent();

        $this->post('/contact', $this->input(['message' => "  Regel 1\r\nRegel 2  "]))
            ->assertRedirect(route('contact').'#formulier')
            ->assertSessionHas('contact_status');

        $message = ContactMessage::query()->sole();
        $this->assertSame([$event->id, 'Jan Jansen', 'jan@example.com', "Regel 1\nRegel 2", null],
            [(int) $message->event_id, $message->name, $message->email, $message->message, $message->read_at]);
        Mail::assertSent(ContactMessageReceived::class, fn (ContactMessageReceived $mail) => $mail->hasTo('organisatie@example.com'));

        $this->get('/contact')->assertSee('Bedankt, je bericht is verstuurd.')->assertSee('role="status"', false)->assertSee('autofocus', false);
    }

    public function test_without_an_address_the_message_is_only_stored(): void
    {
        config(['mail.contact.address' => null]);
        $this->currentEvent();

        $this->post('/contact', $this->input())->assertSessionHas('contact_status');

        $this->assertSame(1, ContactMessage::query()->count());
        Mail::assertNothingSent();
    }

    public function test_a_mail_problem_keeps_the_message_and_shows_nothing_to_the_visitor(): void
    {
        $this->currentEvent();
        Log::spy();
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('550 jan@example.com refused'));

        $this->post('/contact', $this->input())
            ->assertRedirect(route('contact').'#formulier')
            ->assertSessionHas('contact_status')
            ->assertSessionDoesntHaveErrors();

        $message = ContactMessage::query()->sole();
        Log::shouldHaveReceived('error')->once()->withArgs(
            fn (string $text, array $context): bool => $context['contact_message_id'] === $message->id
                && ! preg_match('/jan|pc meenemen/i', $text.json_encode($context)),
        );
    }

    public function test_mistakes_show_next_to_the_fields_and_the_input_stays(): void
    {
        $this->currentEvent();

        $this->from('/contact')->post('/contact', ['name' => '', 'email' => 'geen-adres', 'message' => ''])
            ->assertRedirect(route('contact').'#formulier');

        $this->get('/contact')
            ->assertSee('Je bericht is niet verstuurd.')
            ->assertSee('Vul je naam in.')
            ->assertSee('Vul een geldig e-mailadres in.')
            ->assertSee('Schrijf je bericht.')
            ->assertSee('value="geen-adres"', false)
            ->assertSee('aria-invalid="true"', false);

        $this->post('/contact', $this->input(['name' => str_repeat('a', 101)]))->assertSessionHasErrors('name');
        $this->post('/contact', $this->input(['message' => str_repeat('a', 5001)]))->assertSessionHasErrors('message');
        $this->post('/contact', $this->input(['name' => ['a'], 'message' => ['b']]))->assertSessionHasErrors(['name', 'message']);
        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_line_breaks_cannot_get_into_the_mail_headers(): void
    {
        $this->currentEvent();

        $this->post('/contact', $this->input(['name' => "Jan\r\nBcc: ander@example.com"]))->assertSessionHasErrors('name');
        $this->post('/contact', $this->input(['email' => "jan@example.com\r\nBcc: ander@example.com"]))->assertSessionHasErrors('email');

        $this->assertSame(0, ContactMessage::query()->count());
        Mail::assertNothingSent();
    }

    public function test_html_in_a_message_is_never_run(): void
    {
        $this->currentEvent();
        $script = '<script>alert(1)</script>';

        $this->post('/contact', $this->input(['name' => $script, 'message' => ''.$script]));
        $this->from('/contact')->post('/contact', $this->input(['name' => '"><img src=x onerror=alert(1)>', 'email' => 'x', 'message' => '</textarea>'.$script]));

        $this->get('/contact')->assertDontSee($script, false)->assertDontSee('<img src=x', false)->assertSee('&lt;/textarea&gt;', false);
        $this->assertSame($script, ContactMessage::query()->sole()->message);
    }

    public function test_a_filled_trap_field_is_answered_but_not_stored(): void
    {
        $this->currentEvent();

        $this->post('/contact', $this->input(['website' => 'https://spam.example']))
            ->assertRedirect(route('contact').'#formulier')
            ->assertSessionHas('contact_status');

        $this->assertSame(0, ContactMessage::query()->count());
        Mail::assertNothingSent();
    }

    public function test_recaptcha_is_checked_when_it_is_set_up(): void
    {
        config(['services.recaptcha.site_key' => 'site', 'services.recaptcha.secret_key' => 'secret']);
        Http::fake(['www.google.com/recaptcha/*' => Http::response(['success' => false])]);
        $this->currentEvent();

        $this->get('/contact')->assertSee('data-sitekey="site"', false);
        $this->post('/contact', $this->input())->assertSessionHasErrors('g-recaptcha-response');
        $this->post('/contact', $this->input(['g-recaptcha-response' => 'fout']))->assertSessionHasErrors('g-recaptcha-response');

        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_posting_the_form_is_throttled(): void
    {
        $this->currentEvent();

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->post('/contact', [])->assertSessionHasErrors('name');
        }

        $this->post('/contact', $this->input())
            ->assertRedirect(route('contact'))
            ->assertSessionHas('error')
            ->assertSessionHasInput('name', 'Jan Jansen');

        $this->assertSame(0, ContactMessage::query()->count());
        $this->get('/contact')->assertSee('Je hebt dit formulier te vaak verstuurd.');
    }

    public function test_a_hidden_or_removed_form_takes_no_messages(): void
    {
        $event = $this->currentEvent();
        $block = $this->formBlock($event);
        $block->update(['is_visible' => false]);

        $this->get('/contact')->assertOk()->assertDontSee('<form', false)->assertSee('<h1 class="visually-hidden">Contact</h1>', false);
        $this->post('/contact', $this->input())->assertNotFound();
        $this->post('/contact', [])->assertNotFound();

        $block->delete();

        $this->post('/contact', $this->input())->assertNotFound();
        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_deleting_an_edition_keeps_its_messages(): void
    {
        $event = Event::factory()->create();
        $message = ContactMessage::factory()->create(['event_id' => $event->id]);

        $event->delete();

        $this->assertNull($message->fresh()->event_id);
    }

    public function test_the_migration_adds_the_page_only_where_it_is_empty(): void
    {
        $without = Event::factory()->create();
        $with = Event::factory()->create();
        EventBlock::factory()->create(['event_id' => $with->id, 'page' => BlockPage::Contact, 'type' => BlockType::TextImage, 'position' => 1]);
        $migration = require database_path('migrations/2026_12_27_000350_give_editions_contact_blocks.php');

        $migration->up();
        $migration->up();

        $types = fn (Event $event) => $event->blocks()->forPage(BlockPage::Contact)->ordered()->get()->map(fn (EventBlock $block) => $block->type->value)->all();
        $this->assertSame(['contact-form', 'columns'], $types($without));
        $this->assertSame(['text-image'], $types($with));
        // Only the contact page is added.
        $this->assertSame(2, $without->blocks()->count());
    }
}
