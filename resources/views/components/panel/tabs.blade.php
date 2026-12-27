{{-- The sections of one part of the panel. tabs: label => [address, whether it is the current one]. --}}
@props(['tabs', 'label'])
<nav {{ $attributes->class(['panel-tabs']) }} aria-label="{{ $label }}">
    @foreach ($tabs as $name => [$url, $current])
        <a class="panel-tabs__tab" href="{{ $url }}" @if ($current) aria-current="page" @endif>{{ $name }}</a>
    @endforeach
</nav>
