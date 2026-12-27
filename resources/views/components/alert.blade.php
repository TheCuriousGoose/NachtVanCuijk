@props(['type' => 'info', 'message' => null])
@if (filled($message) || ! $slot->isEmpty())
    <div {{ $attributes->class(['alert', 'alert--'.$type])->merge(['role' => $type === 'error' ? 'alert' : 'status']) }}>
        {{ $slot->isEmpty() ? $message : $slot }}
    </div>
@endif
