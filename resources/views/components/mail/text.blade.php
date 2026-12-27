{{ $slot }}

--
{!! route('home') !!}
@if ($site->publicEmail() !== null)
{!! $site->publicEmail() !!}
@endif
{{ $footer ?? '' }}
