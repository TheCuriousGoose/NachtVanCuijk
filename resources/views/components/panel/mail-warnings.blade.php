{{-- Why a mail may never arrive. Renders nothing when all is well. --}}
@unless (\App\Services\Mail\MailSettings::delivers())
    <x-alert type="warning">
        E-mail wordt niet echt verstuurd: de mailer staat op "{{ config('mail.default') }}". Stel in <code>.env</code> een SMTP-server in (zie docs/mail.md).
    </x-alert>
@endunless
@unless (\App\Services\Mail\SchedulerHeartbeat::ranRecently())
    <x-alert type="warning">
        De planner heeft de laatste 5 minuten niet gelopen: mailings blijven in de wachtrij staan. Zie docs/mail.md.
    </x-alert>
@endunless
