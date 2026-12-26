{{-- Office phone add-on: the floating phone for staff with a line (core slot admin.body.end). @persist keeps
     the call going while staff move between admin pages. resources/js/phone.js (built to public/js) drives it. --}}
@php
    $phoneUser = auth()->user();
    $phoneOn = $phoneUser && app(\HelloSquare\Addons\Phone\Telephony::class)->canUse($phoneUser);
    $demoPhone = $phoneOn && app(\HelloSquare\Addons\Phone\Telephony::class)->driverKey() === 'demo';
@endphp
@if ($phoneOn)
    @persist('hs-phone')
    <div class="hsp" data-hs-phone data-base="{{ \Illuminate\Support\Str::beforeLast(route('admin.phone.config'), '/config') }}" data-csrf="{{ csrf_token() }}">
        <audio data-remote-audio autoplay></audio>
        <div class="hsp-panel card" data-panel hidden role="dialog" aria-label="Office phone">
            <div class="hsp-head">
                <span class="hsp-dot" aria-hidden="true"></span>
                <span class="v" data-status>Connecting…</span>
                <span class="k" data-ext></span>
                <button type="button" class="icon-btn icon-btn-sm" data-close aria-label="Close the phone" style="margin-left:auto"><x-admin.lucide name="x" /></button>
            </div>
            <p class="sub sm" data-message hidden></p>
            <button type="button" class="btn btn-outline btn-sm" data-takeover hidden>Use the phone in this tab</button>
            <div data-idle>
                <div style="display:flex;gap:8px">
                    <input class="input" data-dial-input type="tel" inputmode="tel" autocomplete="off" placeholder="01XXXXXXXXX" aria-label="Number to call">
                    <button type="button" class="btn btn-good" data-dial><x-admin.lucide name="phone" /> Call</button>
                </div>
                @if ($demoPhone)
                    <button type="button" class="btn btn-ghost btn-sm" data-demo-in style="margin-top:8px">Pretend a customer is calling</button>
                @endif
                <a href="{{ route('admin.calls.index') }}" wire:navigate class="link" style="display:inline-block;margin-top:10px;font-size:13px">Call history</a>
            </div>
            <div data-callbox hidden></div>
            @unless ($demoPhone)
                <details data-sound style="margin-top:10px;font-size:13px">
                    <summary style="cursor:pointer">Speaker and microphone</summary>
                    <div style="display:flex;flex-direction:column;gap:8px;margin-top:8px">
                        <p class="sub sm" data-sound-warning role="status" style="color:var(--bad-ink)" hidden></p>
                        <label>Speaker or headphones
                            <select class="input" data-sound-speaker style="width:100%"></select>
                        </label>
                        <label>Microphone
                            <select class="input" data-sound-mic style="width:100%"></select>
                        </label>
                        <button type="button" class="btn btn-outline btn-sm" data-sound-test>Test sound</button>
                    </div>
                </details>
            @endunless
        </div>
        <button type="button" class="hsp-fab" data-fab data-state="connecting" aria-expanded="false" aria-label="Office phone" title="Office phone (drag to move)">
            <x-admin.lucide name="phone" />
            <span class="hsp-time" data-fab-time></span>
        </button>
    </div>
    @endpersist
    <link rel="stylesheet" href="{{ addon_asset('phone', 'phone.css') }}">
    <script type="module" src="{{ addon_asset('phone', 'js/phone.js') }}" data-navigate-once></script>
@endif
