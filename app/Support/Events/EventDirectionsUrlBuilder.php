<?php

namespace App\Support\Events;

use App\Models\Event;

final class EventDirectionsUrlBuilder
{
    public static function build(Event $event): string
    {
        return 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($event->location_label.', '.$event->address_label);
    }
}
