{{-- Where a link goes: a choice from the list, or a typed path or address. --}}
@props(['link' => null])
@php
    $choices = \App\Support\Settings\MenuLink::choices();
    $listed = $link !== null && isset($choices[$link]);
    $pages = array_filter($choices, fn (string $key) => str_starts_with($key, 'page:'), ARRAY_FILTER_USE_KEY);
@endphp
<x-form.field name="target" label="Gaat naar" required>
    <x-form.select :selected="$link === null ? null : ($listed ? $link : 'custom')" placeholder="Maak een keuze">
        <optgroup label="Pagina's van de website">
            @foreach ($pages as $value => $text)
                <option value="{{ $value }}" @selected(old('target', $link) === $value)>{{ $text }}</option>
            @endforeach
        </optgroup>
        <optgroup label="Uit Instellingen">
            @foreach (array_diff_key($choices, $pages) as $value => $text)
                <option value="{{ $value }}" @selected(old('target', $link) === $value)>{{ $text }}</option>
            @endforeach
        </optgroup>
        <option value="custom" @selected(old('target', $link === null || $listed ? null : 'custom') === 'custom')>Een ander adres</option>
    </x-form.select>
</x-form.field>
<x-form.field name="address" label="Adres" :hint="'Alleen bij Een ander adres: een pad op deze site (zoals '.route('about', absolute: false).') of een https:// adres.'">
    <x-form.input :value="$link === null || $listed ? null : $link" maxlength="2048" />
</x-form.field>
