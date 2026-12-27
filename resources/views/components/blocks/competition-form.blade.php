@props(['block', 'event', 'data' => [], 'page' => 'competitions', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkupRenderer::from($data, $event);
    $preview = $data['preview'] ?? false;
    $inert = $editor->on || $preview;
    $games = $data['games'] ?? collect();
    $title = \App\Support\Content\EventPlaceholders::plain($block->title, $event);
@endphp
<section{{ $editor->block($block) }} class="public-section public-section--page">
    <div class="public-section__inner">
        <header class="public-section__header">
            @if ($editor->on || filled($title))
                <{{ $heading }} class="public-section__title"{{ $editor->field('title') }}>{{ $editor->text($block->title) }}</{{ $heading }}>
            @endif
            <x-editor.block-text :editor="$editor" name="body" :text="$block->body" :event="$event" class="public-section__intro" />
        </header>

        @unless ($inert)
            <x-alert type="success" :message="session('success')" class="form-alert" tabindex="-1" autofocus />
            <x-alert type="error" :message="session('error')" class="form-alert" tabindex="-1" autofocus />
            @if ($errors->any())
                <x-alert type="error" class="form-alert" tabindex="-1" autofocus>Je aanmelding is niet verstuurd. Kijk bij de velden met een melding.</x-alert>
            @endif
        @endunless

        @if (! $event)
            <x-alert>Aanmelden voor competities kan zodra de datum bekend is.</x-alert>
        @elseif ($games->isEmpty())
            <x-alert>Er zijn nog geen competities bekend.</x-alert>
        @else
            @php
                $gamesError = $errors->first('games') ?: $errors->first('games.*');

                $emailError = null;
                $unknown = 'Meld je eerst aan';
                if ($event->signups_open && str_starts_with($errors->first('email'), $unknown)) {
                    $emailError = new \Illuminate\Support\HtmlString('<a href="'.e(route('signup.create')).'">'.$unknown.'</a>'.e(substr($errors->first('email'), strlen($unknown))));
                }
            @endphp
            <form class="competitions__form" @if ($inert) method="dialog" @else method="POST" action="{{ route('competitions.store') }}" @endif>
                @csrf
                <fieldset aria-label="Competities" @if ($gamesError) aria-describedby="games-error" @endif>
                    <div class="competitions__games">
                        @foreach ($games as $game)
                            <x-public.game-card :id="$game->id" :title="$game->title" :image="$game->image_path" />
                        @endforeach
                    </div>
                    @if ($gamesError)
                        <p class="competitions__error" id="games-error">{{ $gamesError }}</p>
                    @endif
                </fieldset>
                <div class="competitions__details">
                    <x-form.field name="email" label="E-mailadres" hint="Let op: vul geen KW1C-adres in." :error="$emailError" required class="competitions__field">
                        <x-form.input type="email" autocomplete="email" maxlength="255" placeholder="Je e-mailadres hier..." />
                    </x-form.field>
                    @unless ($inert)
                        <x-recaptcha />
                    @endunless
                    @if ($preview)
                        <p>In het voorbeeld kun je niets versturen.</p>
                    @endif
                    <x-button variant="large" :disabled="$preview"><x-editor.button-label :editor="$editor" :block="$block" :event="$event" /></x-button>
                </div>
            </form>
        @endif

        @if ($editor->on && (! $event || $games->isEmpty()))
            {{ $editor->note(true, 'De knop van het formulier, dat nu niet te zien is:') }}
            <x-button type="button" variant="large"><x-editor.button-label :editor="$editor" :block="$block" :event="$event" /></x-button>
        @endif
    </div>
</section>
