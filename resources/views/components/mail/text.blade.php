{{-- Plain text version of the mail layout. --}}
{{ $slot }}

--
https://nachtvancuijk.nl
@if ($site->publicEmail() !== null)
{!! $site->publicEmail() !!}
@endif
{{ $footer ?? '' }}
