{{-- An App\Support\Images\PageImage with its widths and focus point. Lazy unless told otherwise; nothing without a photo. --}}
@props(['image', 'sizes' => '100vw'])
@if ($image !== null)
    <img src="{{ $image->src }}" srcset="{{ $image->srcset }}" sizes="{{ $sizes }}" width="{{ $image->width }}" height="{{ $image->height }}" alt="{{ $image->alt }}" style="--focus: {{ $image->objectPosition }}" {{ $attributes->merge(['loading' => 'lazy']) }}>
@endif
