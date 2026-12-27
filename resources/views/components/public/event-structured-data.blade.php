@props(['event' => null])
@php
    $data = null;

    if ($event !== null && ! $event->hasPassed()) {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => $event->name,
            'startDate' => $event->starts_at->toIso8601String(),
            'endDate' => $event->endMoment()->toIso8601String(),
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'eventStatus' => 'https://schema.org/EventScheduled',
            'location' => ['@type' => 'Place', 'name' => $event->location_label, 'address' => $event->address_label],
            'image' => [asset('images/share.jpg')],
            'organizer' => ['@type' => 'Organization', 'name' => app(\App\Services\Settings\SiteSettings::class)->organisationName(), 'url' => route('home')],
            'url' => route('home'),
        ];
    }
@endphp
@if ($data !== null)
<script type="application/ld+json">{!! json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
@endif
