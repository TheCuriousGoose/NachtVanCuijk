{{-- Plain text version of the mail layout. --}}
{{ $slot }}

--
https://nachtvancuijk.nl
@if (app(\App\Services\SiteSettings::class)->publicEmail() !== null)
{!! app(\App\Services\SiteSettings::class)->publicEmail() !!}
@endif
{{ $footer ?? '' }}
