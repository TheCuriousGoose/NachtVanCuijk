<?php

namespace Tests\Feature\Panel\Messages;

use App\Models\ContactMessage;
use Tests\Feature\Panel\PanelTestCase;

class ContactMessageTest extends PanelTestCase
{
    public function test_the_list_is_newest_first_and_says_what_is_unread(): void
    {
        ContactMessage::factory()->read()->create(['name' => 'Oud Bericht', 'created_at' => now()->subDay()]);
        ContactMessage::factory()->create(['name' => 'Nieuw Bericht']);

        $this->actingAs($this->panelUser())->get(route('panel.messages.index'))->assertOk()
            ->assertSeeInOrder(['Nieuw Bericht', 'Ongelezen', 'Oud Bericht', 'Gelezen'])
            ->assertSee('1 bericht is nog ongelezen.')
            ->assertSee('1 nieuw')
            ->assertSee('contact-message-list__row--unread', false);
    }

    public function test_the_list_has_pages(): void
    {
        ContactMessage::factory()->count(26)->sequence(fn ($sequence) => [
            'name' => 'Afzender '.($sequence->index + 1),
            'created_at' => now()->subMinutes($sequence->index),
        ])->create();
        $this->actingAs($this->panelUser());

        $this->get(route('panel.messages.index'))->assertSee('26 resultaten')->assertSee('Afzender 25')->assertDontSee('Afzender 26');
        $this->get(route('panel.messages.index', ['page' => 2]))->assertSee('Afzender 26');
    }

    public function test_opening_a_message_marks_it_read_and_it_can_be_unread_or_deleted(): void
    {
        $message = ContactMessage::factory()->create(['name' => 'Jan', 'email' => 'jan@example.com', 'message' => "Eerste regel\nTweede regel"]);
        $this->actingAs($this->panelUser());

        $this->get(route('panel.messages.show', $message))->assertOk()
            ->assertSee("Eerste regel\nTweede regel", false)
            ->assertSee('href="mailto:jan@example.com?subject=Re%3A%20', false)
            ->assertDontSee('1 nieuw');
        $this->assertNotNull($message->fresh()->read_at);

        $this->post(route('panel.messages.unread', $message))->assertRedirect(route('panel.messages.index'));
        $this->assertNull($message->fresh()->read_at);

        $this->delete(route('panel.messages.destroy', $message))->assertRedirect(route('panel.messages.index'))->assertSessionHas('success');
        $this->assertModelMissing($message);
    }

    public function test_what_a_visitor_typed_is_escaped_and_cannot_change_the_reply(): void
    {
        $message = ContactMessage::factory()->create([
            'name' => '<script>alert(1)</script>',
            'email' => 'a?bcc=x&y@example.com',
            'message' => '<img src=x onerror=alert(2)>',
        ]);
        $this->actingAs($this->panelUser());

        foreach ([route('panel.messages.index'), route('panel.messages.show', $message)] as $url) {
            $this->get($url)->assertOk()->assertDontSee('<script>alert(1)', false)->assertDontSee('<img src=x', false)->assertSee('&lt;script&gt;', false);
        }

        $this->get(route('panel.messages.show', $message))->assertSee('mailto:a%3Fbcc%3Dx%26y@example.com?subject=', false);
    }

    public function test_the_dashboard_names_unread_messages(): void
    {
        $this->activeEvent();
        $this->actingAs($this->panelUser());

        $this->get(route('panel.home'))->assertDontSee('ongelezen');

        ContactMessage::factory()->count(2)->create();

        $this->get(route('panel.home'))->assertSee('Er zijn 2 ongelezen berichten.')->assertSee(route('panel.messages.index'), false);
    }

    public function test_guests_see_and_change_nothing(): void
    {
        $message = ContactMessage::factory()->create();

        $this->get(route('panel.messages.index'))->assertRedirect(route('panel.login'));
        $this->get(route('panel.messages.show', $message))->assertRedirect(route('panel.login'));
        $this->post(route('panel.messages.unread', $message))->assertRedirect(route('panel.login'));
        $this->delete(route('panel.messages.destroy', $message))->assertRedirect(route('panel.login'));

        $this->assertNull($message->fresh()->read_at);
    }

    public function test_a_message_can_be_marked_as_answered_and_back(): void
    {
        $message = ContactMessage::factory()->create();
        $this->actingAs($this->panelUser());

        $this->post(route('panel.messages.answered', $message), ['answered' => '1'])->assertSessionHas('success');
        $this->assertNotNull($message->fresh()->answered_at);
        $this->get(route('panel.messages.index'))->assertSee('Beantwoord');

        $this->post(route('panel.messages.answered', $message), ['answered' => '0']);
        $this->assertNull($message->fresh()->answered_at);
        $this->get(route('panel.messages.index'))->assertDontSee('Beantwoord');
    }
}
