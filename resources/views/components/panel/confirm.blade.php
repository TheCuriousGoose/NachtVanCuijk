{{-- A confirmation step without JavaScript: the popover attribute opens and closes the dialog. --}}
@props(['id', 'action', 'title', 'label', 'method' => 'POST', 'confirm' => null, 'danger' => false, 'trigger' => 'quiet small', 'icon' => null])
<div {{ $attributes->class(['panel-confirm']) }}>
    <x-button type="button" :variant="$trigger" popovertarget="{{ $id }}">@if ($icon)<x-icon :name="$icon" /> @endif{{ $label }}</x-button>
    <dialog class="panel-confirm__dialog" id="{{ $id }}" popover aria-labelledby="{{ $id }}-title">
        <h2 class="panel-confirm__title" id="{{ $id }}-title">{{ $title }}</h2>
        @if (! $slot->isEmpty())
            <div class="panel-confirm__body">{{ $slot }}</div>
        @endif
        <form class="panel-confirm__actions" method="POST" action="{{ $action }}">
            @csrf
            @if (strtoupper($method) !== 'POST')
                @method($method)
            @endif
            <x-button type="button" variant="secondary small" popovertarget="{{ $id }}" popovertargetaction="hide" autofocus>Annuleren</x-button>
            <x-button :variant="$danger ? 'danger small' : 'small'">{{ $confirm ?? $label }}</x-button>
        </form>
    </dialog>
</div>
