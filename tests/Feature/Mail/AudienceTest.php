<?php

namespace Tests\Feature\Mail;

use App\Enums\MailingAudience;
use App\Models\Mailing;
use App\Models\MailOptOut;
use App\Services\Mail\Audience;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AudienceTest extends TestCase
{
    use CreatesAudiences;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createEditions();
    }

    public function test_addresses_are_unique_whatever_their_case_and_take_the_latest_first_name(): void
    {
        $this->signup($this->previous, 'Jan@Example.com', ['first_name' => 'Jantje']);
        $this->signup($this->previous, 'jan@example.COM', ['first_name' => 'Jan']);
        $this->signup($this->previous, 'kim@example.com', ['first_name' => 'Kim']);

        $mailing = Mailing::factory()->make();

        $this->assertSame(
            [['email' => 'jan@example.com', 'first_name' => 'Jan'], ['email' => 'kim@example.com', 'first_name' => 'Kim']],
            app(Audience::class)->recipients($mailing)->all(),
        );
        $this->assertSame(2, app(Audience::class)->count($mailing));
    }

    public function test_previous_leaves_out_who_already_signed_up_for_the_current_edition(): void
    {
        $this->signup($this->previous, 'returning@example.com');
        $this->signup($this->previous, 'gone@example.com');
        $this->signup($this->current, 'RETURNING@example.com');
        $this->signup($this->current, 'new@example.com');

        $this->assertSame(['gone@example.com'], $this->emails(Mailing::factory()->make()));
        $this->assertSame(
            ['gone@example.com', 'returning@example.com'],
            $this->emails(Mailing::factory()->make(['exclude_current' => false])),
        );
    }

    public function test_previous_without_a_current_edition_is_everyone(): void
    {
        $this->signup($this->previous, 'jan@example.com');
        $this->signup($this->current, 'kim@example.com');
        $this->current->update(['is_active' => false]);

        $this->assertSame(['jan@example.com', 'kim@example.com'], $this->emails(Mailing::factory()->make()));
    }

    public function test_consented_takes_only_who_asked_for_it(): void
    {
        $this->signup($this->previous, 'yes@example.com', ['wants_updates' => true]);
        $this->signup($this->previous, 'no@example.com');
        $this->signup($this->current, 'current@example.com', ['wants_updates' => true]);

        $mailing = Mailing::factory()->make(['audience' => MailingAudience::Consented]);

        $this->assertSame(['yes@example.com'], $this->emails($mailing));

        $mailing->exclude_current = false;

        $this->assertSame(['current@example.com', 'yes@example.com'], $this->emails($mailing));
    }

    public function test_one_edition_can_be_chosen_including_the_current_one(): void
    {
        $this->signup($this->previous, 'old@example.com');
        $this->signup($this->current, 'new@example.com');

        $this->assertSame(['old@example.com'], $this->emails(Mailing::factory()->forEdition($this->previous)->make()));
        // exclude_current must not empty the audience of the current edition itself.
        $this->assertSame(['new@example.com'], $this->emails(Mailing::factory()->forEdition($this->current)->make()));
    }

    public function test_an_edition_mailing_without_edition_reaches_nobody(): void
    {
        $this->signup($this->previous, 'old@example.com');

        $mailing = Mailing::factory()->make(['audience' => MailingAudience::Edition, 'event_id' => null]);

        $this->assertSame([], $this->emails($mailing));
    }

    public function test_opted_out_and_invalid_addresses_are_never_included(): void
    {
        $this->signup($this->previous, 'jan@example.com', ['wants_updates' => true]);
        $this->signup($this->previous, 'Out@Example.com');
        $this->signup($this->previous, 'not-an-address', ['wants_updates' => true]);
        $this->signup($this->previous, 'two@@example.com');
        $this->signup($this->previous, '');
        MailOptOut::add(' OUT@example.com ');
        // Even consent ticked again later does not undo an opt-out.
        $this->signup($this->previous, 'out@example.com', ['wants_updates' => true]);

        foreach ([MailingAudience::Previous, MailingAudience::Consented] as $audience) {
            $mailing = Mailing::factory()->make(['audience' => $audience]);

            $this->assertSame(['jan@example.com'], $this->emails($mailing));
            $this->assertSame(1, app(Audience::class)->count($mailing));
        }
    }

    /** @return list<string> */
    private function emails(Mailing $mailing): array
    {
        return app(Audience::class)->recipients($mailing)->pluck('email')->sort()->values()->all();
    }
}
