<?php

namespace App\Mail;

use App\Mail\Concerns\UsesSiteSettings;
use App\Models\Mailing;
use App\Models\MailingRecipient;
use App\Services\Editions\CurrentEdition;
use App\Support\Content\EditionText;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * One mail of a mailing. Without a recipient it is a preview or test: no unsubscribe link works
 * then. Preview the HTML with (new MailingMail($mailing))->render().
 */
class MailingMail extends Mailable
{
    use Queueable, SerializesModels, UsesSiteSettings;

    /** Mail programs ignore most style sheets, so the Markdown output gets its styles inline. */
    private const INLINE_STYLES = [
        '<p>' => '<p style="margin:0 0 16px;">',
        '<h1>' => '<h1 style="margin:0 0 16px; font-size:24px; line-height:1.2;">',
        '<h2>' => '<h2 style="margin:0 0 12px; font-size:20px; line-height:1.2;">',
        '<h3>' => '<h3 style="margin:0 0 12px; font-size:18px; line-height:1.2;">',
        '<ul>' => '<ul style="margin:0 0 16px; padding-left:24px;">',
        '<ol>' => '<ol style="margin:0 0 16px; padding-left:24px;">',
        '<a ' => '<a style="color:#4a1791;" ',
        '<img ' => '<img style="max-width:100%; height:auto;" ',
    ];

    public function __construct(
        public Mailing $mailing,
        public ?MailingRecipient $recipient = null,
        public ?string $firstName = null,
    ) {}

    public static function unsubscribeUrl(MailingRecipient $recipient): string
    {
        // Signed without the host, so the link stays valid behind a proxy or after a move to https.
        return url(URL::signedRoute('mailings.unsubscribe', ['recipient' => $recipient->getKey()], absolute: false));
    }

    public function envelope(): Envelope
    {
        return $this->siteEnvelope($this->subjectLine());
    }

    public function headers(): Headers
    {
        if ($this->recipient === null) {
            return new Headers;
        }

        return new Headers(text: [
            'List-Unsubscribe' => '<'.self::unsubscribeUrl($this->recipient).'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        $placeholders = $this->placeholders();

        // Markdown first, the values afterwards and escaped: a name can never add markup or a link.
        $html = Str::markdown($this->mailing->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $html = strtr(strtr(EditionText::fillLinks($html), self::INLINE_STYLES), array_map('e', $placeholders));

        $hasButton = filled($this->mailing->button_label)
            && preg_match('~^(https?://|mailto:)~i', (string) $this->mailing->button_url) === 1;

        return new Content(
            view: 'mail.mailing',
            text: 'mail.mailing-text',
            with: [
                'title' => $this->subjectLine(),
                'bodyHtml' => $html,
                'bodyText' => strtr($this->mailing->body, $placeholders),
                'buttonLabel' => $hasButton ? $this->mailing->button_label : null,
                'buttonUrl' => $hasButton ? $this->mailing->button_url : null,
                'unsubscribeUrl' => $this->recipient === null ? null : self::unsubscribeUrl($this->recipient),
            ],
        );
    }

    private function subjectLine(): string
    {
        return trim((string) preg_replace('/\s+/', ' ', strtr($this->mailing->subject, $this->placeholders())));
    }

    /**
     * The values are those of the current edition at the moment of sending.
     *
     * @return array<string, string>
     */
    private function placeholders(): array
    {
        $name = trim((string) preg_replace('/\s+/', ' ', $this->firstName ?? $this->recipient?->first_name ?? 'Voornaam'));

        return ['{voornaam}' => $name === '' ? 'daar' : $name] + EditionText::values(app(CurrentEdition::class)->active());
    }
}
