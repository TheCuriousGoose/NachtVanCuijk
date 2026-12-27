{{-- Plain text version of the mail layout. --}}
{{ $slot }}

--
https://nachtvancuijk.nl
@if (app(\App\Services\Settings\SiteSettings::class)->publicEmail() !== null)
{!! app(\App\Services\Settings\SiteSettings::class)->publicEmail() !!}
@endif
{{ $footer ?? '' }}
