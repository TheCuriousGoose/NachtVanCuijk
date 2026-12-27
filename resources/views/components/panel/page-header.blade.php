@props(['title'])
<div {{ $attributes->class(['panel-page-header']) }}>
    <h1 class="panel-page-header__title">{{ $title }}</h1>
    @if (! $slot->isEmpty())
        <div class="panel-page-header__actions">{{ $slot }}</div>
    @endif
</div>
