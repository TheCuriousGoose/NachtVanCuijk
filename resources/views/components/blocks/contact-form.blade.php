{{-- The form of the contact page. Removing or hiding the block also closes the address it posts to. --}}
@props(['block', 'event', 'data' => [], 'page' => 'contact', 'heading' => 'h2', 'reverse' => false])
@php
    $title = \App\Support\Content\EditionText::plain($block->title, $event);
    $preview = $data['preview'] ?? false;
    $status = session('contact_status');
    $editor = \App\Support\Content\EditorMarkup::from($data, $event);
    // In the preview and the editor nothing can be sent: the form has no address.
    $inert = $editor->on || $preview;
@endphp
<section{{ $editor->block($block) }} class="public-section public-section--page public-contact">
    <div class="public-section__inner public-section__inner--form">
        @if ($editor->on || filled($title))
            <{{ $heading }} class="public-section__title"{{ $editor->field('title') }}>{{ $editor->text($block->title) }}</{{ $heading }}>
        @endif
        <x-editor.rich :editor="$editor" name="body" :text="$block->body" :event="$event" class="public-contact__intro" />

        {{-- Focus moves to the message, so a screen reader reads it out after the reload. --}}
        @if ($status)
            <x-alert type="success" :message="$status" class="public-contact__alert" tabindex="-1" autofocus />
        @endif
        <x-alert type="error" :message="session('error')" class="public-contact__alert" tabindex="-1" autofocus />
        @if ($errors->any())
            <x-alert type="error" class="public-contact__alert" tabindex="-1" autofocus>Je bericht is niet verstuurd. Kijk bij de velden met een melding.</x-alert>
        @endif

        <form class="public-contact__form"@if ($inert) method="dialog"@else method="POST" action="{{ route('contact.store') }}"@endif>
            @csrf
            {{-- Only programs fill this in. --}}
            <div class="public-contact__trap" aria-hidden="true">
                <label for="website">Laat dit veld leeg</label>
                <input type="text" id="website" name="{{ \App\Http\Requests\Public\StoreContactMessageRequest::TRAP }}" tabindex="-1" autocomplete="off">
            </div>

            <div class="public-contact__fields">
                <x-form.field name="name" label="Naam" required>
                    <x-form.input autocomplete="name" maxlength="100" />
                </x-form.field>
                <x-form.field name="email" label="E-mailadres" required>
                    <x-form.input type="email" autocomplete="email" maxlength="255" />
                </x-form.field>
            </div>
            <x-form.field name="message" label="Bericht" required>
                <x-form.textarea rows="6" maxlength="5000" />
            </x-form.field>

            <x-recaptcha />
            <p class="public-contact__privacy">We gebruiken je naam, e-mailadres en bericht alleen om je vraag te beantwoorden.</p>
            @if ($preview)
                <p class="public-contact__privacy">In het voorbeeld kun je niets versturen.</p>
            @endif
            <div>
                <x-button variant="large" :disabled="$preview"><x-editor.label :editor="$editor" :block="$block" :event="$event" /></x-button>
            </div>
        </form>
    </div>
</section>
