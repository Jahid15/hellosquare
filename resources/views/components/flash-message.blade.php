{{-- The message kept for this page (session 'status'). app.js reads it once and shows it as the island. --}}
@if (session('status'))
    <template data-hs-flash data-message="{{ session('status') }}"></template>
@endif
