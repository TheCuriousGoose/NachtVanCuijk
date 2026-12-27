{{-- A photo: as x-public.image, and in the editor marked, or a place to put one when there is none. --}}
@props(['editor', 'name', 'image', 'sizes' => '100vw', 'placeholder' => true])
@if ($editor->on && $image === null && $placeholder)<span class="editor-add-photo" data-editor-image="{{ $name }}">Foto toevoegen</span>@else<x-public.image :image="$image" :sizes="$sizes" :attributes="$attributes" :data-editor-image="$editor->on ? $name : null" />@endif
