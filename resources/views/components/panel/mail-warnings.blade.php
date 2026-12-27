@unless (\App\Services\Mail\MailSettings::delivers())
    <x-alert type="warning">
        E-mails komen nu niet aan: de website verstuurt ze niet echt. Vraag dit aan wie de server beheert.
        <details class="panel-fold">
            <summary class="panel-fold__toggle">Technische uitleg</summary>
            <p class="panel-fold__text">De mailer staat op "{{ config('mail.default') }}". Stel in <code>.env</code> een SMTP-server in (zie docs/mail.md).</p>
        </details>
    </x-alert>
@endunless
@unless (\App\Services\Mail\SchedulerHeartbeat::ranRecently())
    <x-alert type="warning">
        Mailings worden nu niet verstuurd: de planner op de server draait niet. Vraag dit aan wie de server beheert.
        <details class="panel-fold">
            <summary class="panel-fold__toggle">Technische uitleg</summary>
            <p class="panel-fold__text">De planner (<code>php artisan schedule:run</code>, elke minuut) heeft de laatste 5 minuten niet gelopen. Alleen een queue-worker is niet genoeg. Lokaal start <code>php artisan dev</code> de planner mee. Zie docs/mail.md.</p>
        </details>
    </x-alert>
@endunless
