{{-- The one page head of every page that saves something: breadcrumb, then a slim row that stays under the top bar
     while the page scrolls. Always in this order: title | status, extra buttons, Cancel or Discard, the main button.
     form:    id of the <form wire:submit="…"> the main button submits (works from outside the form).
     click:   a Livewire action for the main button instead of a form.
     target:  what "Saving…" waits for, e.g. "save,logo".
     cancel:  address to go back to. discard: reload the saved values (settings pages, which have nowhere to go back to).
     Slots:   status (chips, short hints), actions (extra buttons, e.g. Preview or Save as draft). --}}
@props([
    'title', 'crumbs' => [], 'here' => null, 'form' => null, 'click' => null, 'target' => 'save', 'label' => 'Save changes',
    'saving' => 'Saving…', 'cancel' => null, 'discard' => false, 'disabled' => false, 'status' => null, 'actions' => null,
])
@php($chev = '<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"></path></svg>')
<nav class="crumb" aria-label="Breadcrumb"><a href="{{ route('admin.dashboard') }}" wire:navigate>Home</a>{!! $chev !!}@foreach ($crumbs as $name => $url)@if ($url)<a href="{{ $url }}" wire:navigate>{{ $name }}</a>@else<span>{{ $name }}</span>@endif{!! $chev !!}@endforeach<b aria-current="page">{{ $here ?? $title }}</b></nav>
<div data-page-head class="sticky-head">
    <div class="sticky-head-row">
        <h1 class="h1" title="{{ $title }}">{{ $title }}</h1>
        <div class="sticky-head-acts">
            {{ $status }}
            {{ $actions }}
            @if ($cancel)
                <a href="{{ $cancel }}" wire:navigate class="btn btn-outline hide-phone">Cancel</a>
            @elseif ($discard)
                <button type="button" class="btn btn-outline hide-phone" title="Go back to the saved values" x-data x-on:click="Livewire.navigate(window.location.pathname + window.location.search)">Discard</button>
            @endif
            @if ($form || $click)
                <button @if ($form) type="submit" form="{{ $form }}" @else type="button" wire:click="{{ $click }}" @endif class="btn btn-primary" wire:loading.attr="disabled" wire:target="{{ $target }}" @disabled($disabled)>
                    <span wire:loading.remove wire:target="{{ $target }}">{{ $label }}</span>
                    <span wire:loading wire:target="{{ $target }}">{{ $saving }}</span>
                </button>
            @endif
        </div>
    </div>
</div>
