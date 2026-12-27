@props(['name' => 'g-recaptcha-response'])
@php
    $siteKey = config('services.recaptcha.site_key');
@endphp
<div {{ $attributes->class(['recaptcha']) }}>
    @if (filled($siteKey))
        {{-- "g-recaptcha" is the class Google's script looks for. --}}
        <div class="g-recaptcha" data-sitekey="{{ $siteKey }}"></div>
        @once
            @push('scripts')
                <script src="https://www.google.com/recaptcha/api.js" async defer></script>
            @endpush
        @endonce
    @endif
    @error($name)
        <span class="recaptcha__error" role="alert">{{ $message }}</span>
    @enderror
</div>
