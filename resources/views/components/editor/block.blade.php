{{-- One block by itself, placed as on the public page. --}}
<x-dynamic-component :component="'blocks.'.$block->type->value" :block="$block" :event="$event" :data="$data" :page="$page" :heading="$heading" :reverse="$reverse" />
