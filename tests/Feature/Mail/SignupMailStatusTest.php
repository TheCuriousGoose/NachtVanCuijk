<?php

namespace Tests\Feature\Mail;

use App\Models\Signup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** Consent and the fate of the confirmation mail on the public signup. */
class SignupMailStatusTest extends TestCase
{
    use CreatesAudiences;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['services.recaptcha.site_key' => null, 'services.recaptcha.secret_key' => null]);
        $this->createEditions();
    }

    #[DataProvider('consent')]
    public function test_consent_is_stored_only_when_ticked(array $input, bool $expected): void
    {
        $this->post('/inschrijven', $this->input() + $input)->assertRedirect(route('signup.confirmation'));

        $this->assertSame($expected, Signup::sole()->wants_updates);
    }

    public static function consent(): array
    {
        return [
            'box not sent' => [[], false],
            'ticked' => [['wants_updates' => '1'], true],
            'ticked without a value' => [['wants_updates' => 'on'], true],
            'hidden zero' => [['wants_updates' => '0'], false],
        ];
    }

    public function test_the_confirmation_is_recorded(): void
    {
        $this->post('/inschrijven', $this->input())->assertSessionHas('signup_ticket');

        $this->assertNotNull(Signup::sole()->confirmation_sent_at);
        $this->assertNull(Signup::sole()->confirmation_failed_at);
    }

    public function test_a_failed_confirmation_is_recorded_and_can_be_sent_again(): void
    {
        $broken = true;
        Event::listen(MessageSending::class, function () use (&$broken): void {
            if ($broken) {
                throw new RuntimeException('Mail server down.');
            }
        });

        $this->post('/inschrijven', $this->input())->assertRedirect(route('signup.confirmation'));

        $signup = Signup::sole();
        $this->assertNull($signup->confirmation_sent_at);
        $this->assertNotNull($signup->confirmation_failed_at);

        $broken = false;
        $this->assertTrue($signup->sendConfirmation());

        $this->assertNotNull($signup->fresh()->confirmation_sent_at);
        $this->assertNull($signup->fresh()->confirmation_failed_at);
    }

    /** @return array<string, string> */
    private function input(): array
    {
        return [
            'first_name' => 'Jan',
            'last_name' => 'Jansen',
            'student_number' => '123456',
            'email' => 'jan@example.com',
            'visitor' => '1',
            'snack_car' => '0',
        ];
    }
}
