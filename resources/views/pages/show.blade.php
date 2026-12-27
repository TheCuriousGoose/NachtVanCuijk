{{-- Every page of the website that is built from blocks; each block type has its own component. --}}
<x-public.blocks :page="$page->value" :title="$page->title()" :event="$event" :blocks="$blocks" :preview="$preview" :data="$data" />
