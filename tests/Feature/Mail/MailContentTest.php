<?php

namespace Tests\Feature\Mail;

use App\Mail\MailingMail;
use App\Mail\SignupConfirmation;
use App\Mail\TestMail;
use App\Models\Classroom;
use App\Models\Mailing;
use App\Models\MailingRecipient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MailContentTest extends TestCase
{
    use CreatesAudiences;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createEditions();
    }

    public function test_placeholders_are_filled_in_subject_and_body(): void
    {
        $mail = $this->mail(['subject' => '{voornaam}, {editie}', 'body' => 'Op **{datum}** om {tijd}, {voornaam}!'], 'Jan');

        $mail->assertHasSubject('Jan, Nacht van Cuijk XX');
        $mail->assertSeeInHtml('<strong>5 maart 2027</strong> om 17:00, Jan!', false);
        $mail->assertSeeInText('Op **5 maart 2027** om 17:00, Jan!');
    }

    public function test_placeholders_have_a_fallback_without_an_edition_or_name(): void
    {
        $this->current->update(['is_active' => false]);

        $mail = $this->mail(['subject' => '{editie}', 'body' => 'Hoi {voornaam}, {datum} {tijd}'], '');

        $mail->assertHasSubject('Nacht van Cuijk');
        $mail->assertSeeInHtml('Hoi daar, Datum volgt 17:00', false);
    }

    #[DataProvider('hostileNames')]
    public function test_a_first_name_cannot_add_markup_or_links(string $name, string $visible): void
    {
        $mail = $this->mail(['body' => 'Hoi {voornaam}!'], $name);

        $mail->assertSeeInHtml("Hoi {$visible}!", false);
        $mail->assertDontSeeInHtml('<script', false);
        $mail->assertDontSeeInHtml('<strong>', false);
        $mail->assertDontSeeInHtml('href="http://evil.test', false);
        $mail->assertDontSeeInHtml('href="javascript:', false);
    }

    public static function hostileNames(): array
    {
        return [
            'html' => ['<script>x()</script>', '&lt;script&gt;x()&lt;/script&gt;'],
            'markdown link' => ['[klik](javascript:x)', '[klik](javascript:x)'],
            'markdown bold' => ['**Jan**', '**Jan**'],
            'link element' => ['<a href="http://evil.test">Jan</a>', '&lt;a href=&quot;http://evil.test&quot;&gt;Jan&lt;/a&gt;'],
            'bare url' => ['http://evil.test', 'http://evil.test'],
        ];
    }

    public function test_line_breaks_in_a_name_or_subject_cannot_add_headers(): void
    {
        $mail = $this->mail(['subject' => "Hoi {voornaam}\r\nBcc: x@evil.test"], "Jan\r\nBcc: y@evil.test");

        $mail->assertHasSubject('Hoi Jan Bcc: y@evil.test Bcc: x@evil.test');
    }

    public function test_html_and_unsafe_links_in_the_body_are_removed(): void
    {
        $mail = $this->mail(['body' => "<script>x()</script>\n\n<img src=x onerror=y()>\n\n[een](javascript:x()) [twee](data:text/html,x) [drie](https://nachtvancuijk.nl)"]);

        $mail->assertDontSeeInHtml('<script', false);
        $mail->assertDontSeeInHtml('onerror', false);
        $mail->assertDontSeeInHtml('javascript:', false);
        $mail->assertDontSeeInHtml('data:text', false);
        $mail->assertSeeInHtml('href="https://nachtvancuijk.nl">drie</a>', false);
    }

    public function test_the_button_needs_a_label_and_a_web_or_mail_address(): void
    {
        $mail = $this->mail(['button_label' => 'Schrijf je in', 'button_url' => 'https://nachtvancuijk.nl/inschrijven']);

        $mail->assertSeeInHtml('href="https://nachtvancuijk.nl/inschrijven"', false);
        $mail->assertSeeInHtml('Schrijf je in');
        $mail->assertSeeInText('Schrijf je in: https://nachtvancuijk.nl/inschrijven');

        $unsafe = $this->mail(['button_label' => 'Klik', 'button_url' => 'javascript:x()']);

        $unsafe->assertDontSeeInHtml('javascript:', false);
        $unsafe->assertDontSeeInText('javascript:');
    }

    public function test_a_sent_mailing_carries_the_unsubscribe_headers_and_link(): void
    {
        config(['mail.from' => ['address' => 'info@denachtvancuijk.nl', 'name' => 'Nacht Van Cuijk']]);
        config(['mail.reply_to' => ['address' => 'team@denachtvancuijk.nl', 'name' => 'Team']]);
        Mail::purge();
        $recipient = MailingRecipient::factory()->create(['email' => 'jan@example.com', 'first_name' => 'Jan']);

        Mail::to($recipient->email)->send(new MailingMail($recipient->mailing, $recipient));

        [$sent] = $this->sentMails();
        $url = MailingMail::unsubscribeUrl($recipient);
        $this->assertStringStartsWith(url("/uitschrijven/{$recipient->id}?signature="), $url);
        $this->assertStringNotContainsString('jan', $url);
        $this->assertSame("<{$url}>", $sent->getHeaders()->get('List-Unsubscribe')->getBodyAsString());
        $this->assertSame('List-Unsubscribe=One-Click', $sent->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString());
        $this->assertSame('info@denachtvancuijk.nl', $sent->getFrom()[0]->getAddress());
        $this->assertSame('team@denachtvancuijk.nl', $sent->getReplyTo()[0]->getAddress());
        $this->assertStringContainsString('href="'.e($url).'"', $sent->getHtmlBody());
        $this->assertStringContainsString("Uitschrijven voor deze mails: {$url}", $sent->getTextBody());
        $this->assertStringContainsString('alt="Nacht van Cuijk"', $sent->getHtmlBody());
        $this->assertStringContainsString('src="'.url('images/logo.png').'"', $sent->getHtmlBody());
    }

    public function test_a_preview_has_no_working_unsubscribe_link(): void
    {
        $mail = new MailingMail(Mailing::factory()->create());

        $html = $mail->render();

        $this->assertStringContainsString('Hoi Voornaam', $html);
        $this->assertStringContainsString('de link werkt alleen in de echte mailing', $html);
        $this->assertStringNotContainsString('uitschrijven/', $html);
        $this->assertSame([], $mail->headers()->text);
    }

    public function test_the_confirmation_shows_the_signup_at_a_glance(): void
    {
        $classroom = Classroom::factory()->create(['number' => '1.19C']);
        $signup = $this->signup($this->current, 'jan@example.com', ['first_name' => 'Jan', 'last_name' => 'Jansen', 'classroom_id' => $classroom->id]);
        $visitor = $this->signup($this->current, 'kim@example.com', ['is_visitor' => true]);

        $mail = new SignupConfirmation($signup);

        foreach (['Nacht van Cuijk XX', '17:00 <span', '>Naam</span><br><strong>Jan Jansen</strong>', '>Plek</span><br><strong>1.19C</strong>', '>5</span>', '>maart</span>'] as $part) {
            $mail->assertSeeInHtml($part, false);
        }

        (new SignupConfirmation($visitor))->assertSeeInHtml('>Plek</span><br><strong>Bezoeker</strong>', false);
    }

    public function test_the_confirmation_takes_the_end_time_and_address_from_the_edition(): void
    {
        $this->current->update([
            'ends_at' => $this->current->starts_at->copy()->addDay()->setTime(8, 30),
            'location_name' => 'Sporthal De Kwel',
            'location_address' => "Sportlaan 1, 5432 AB 't Dorp",
        ]);
        $mail = new SignupConfirmation($this->signup($this->current->fresh(), 'jan@example.com'));

        foreach (['t/m</span> 8:30', 'Sporthal De Kwel<br>Sportlaan 1', 'uur op Sportlaan 1'] as $part) {
            $mail->assertSeeInHtml($part, false);
        }

        $mail->assertSeeInText("uur op Sportlaan 1, 5432 AB 't Dorp.");
        $mail->assertDontSeeInHtml('Koning Willem 1 College');
    }

    public function test_the_test_mail_uses_the_same_layout_and_has_a_text_version(): void
    {
        Mail::to('jan@example.com')->send(new TestMail);

        [$sent] = $this->sentMails();
        $this->assertSame('Nacht van Cuijk - Testmail', $sent->getSubject());
        $this->assertStringContainsString('alt="Nacht van Cuijk"', $sent->getHtmlBody());
        $this->assertStringContainsString('dan werkt het versturen', $sent->getTextBody());
        $this->assertStringNotContainsString('<', $sent->getTextBody());
    }

    /** @param array<string, mixed> $attributes */
    private function mail(array $attributes, string $firstName = 'Jan'): MailingMail
    {
        return new MailingMail(Mailing::factory()->create($attributes), firstName: $firstName);
    }
}
