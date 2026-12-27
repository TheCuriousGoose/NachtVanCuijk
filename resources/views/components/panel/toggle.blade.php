@props(['url', 'field', 'label', 'checked' => false])
<span {{ $attributes->class(['panel-toggle']) }}>
    <input class="panel-toggle__input" type="checkbox" autocomplete="off" data-toggle-url="{{ $url }}" data-toggle-field="{{ $field }}" aria-label="{{ $label }}" @checked($checked)>
    <span class="panel-toggle__status" data-toggle-status role="alert"></span>
</span>
