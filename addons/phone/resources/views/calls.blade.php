@php
    use App\Domain\Support\Phone;
    use HelloSquare\Addons\Phone\Models\PhoneCall;
    $svg = 'fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
    $tiles = [
        ['Total calls', number_format($stats['total']), 't-brand'],
        ['Incoming', number_format($stats['in']), 't-violet'],
        ['Outgoing', number_format($stats['out']), 't-green'],
        ['Missed', number_format($stats['missed']), 't-red'],
        ['Talk time', PhoneCall::duration($stats['talk']), 't-orange'],
    ];
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <h1 class="h1">Calls</h1>
            <p class="sub">{{ $seesAll ? 'Every call with customers, made or received on the office phone.' : 'Your calls with customers, and missed calls for the team.' }}</p>
        </div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            @if ($canCall)<button type="button" class="btn btn-primary" data-hs-dialpad><x-admin.lucide name="phone" /> New call</button>@endif
            @can(\HelloSquare\Addons\Phone\PhonePermission::MANAGE)<a href="{{ route('admin.settings.phone') }}" wire:navigate class="btn btn-outline"><x-admin.lucide name="settings" /> Phone settings</a>@endcan
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:16px">
        @foreach ($tiles as [$label, $value, $tone])
            <div class="card" style="padding:16px 20px"><p class="sub">{{ $label }}</p><p class="num">{{ $value }}</p></div>
        @endforeach
    </div>

    <div class="tabs" role="tablist">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" wire:click="setTab('{{ $key }}')" @class(['tab', 'on' => $tab === $key]) aria-selected="{{ $tab === $key ? 'true' : 'false' }}">
                {{ $label }}@if ($key === 'callback' && $awaiting > 0) <span class="count">{{ $awaiting }}</span>@endif
            </button>
        @endforeach
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <div class="search" style="flex:1 1 260px;max-width:420px"><input class="input" type="search" wire:model.live.debounce.300ms="search" placeholder="Number, order or customer" aria-label="Search calls" autocomplete="off"><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!}><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg></div>
        <span style="margin-left:auto;display:flex;gap:12px;flex-wrap:wrap">
            @if ($seesAll && $people->isNotEmpty())<x-admin.select-menu label="Staff:" model="staff" :value="$staff" :options="['' => 'Everyone'] + $people->pluck('name', 'id')->all()" />@endif
            @if ($tab !== 'callback' && $tab !== 'recorded')
                <x-admin.select-menu label="Result:" model="result" :value="$result" :options="$results" />
                <x-admin.select-menu label="" lead="calendar" aria="Date range" model="range" :value="$range" :options="$ranges" />
            @endif
        </span>
    </div>

    @if ($tab === 'recorded')
        @php
            $tick = $canDelete && $calls->isNotEmpty();
            $pageDone = $tick && $calls->getCollection()->every(fn ($c) => in_array($c->id, array_map('intval', $selected), true));
        @endphp
        <div class="card" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;padding:12px 20px">
            @if ($selectAll)<b>All {{ number_format($calls->total()) }} selected</b>
            @elseif ($selected)<b>{{ count($selected) }} selected</b>
            @else<span class="sub">{{ $usage ? number_format($usage['files']).' '.\Illuminate\Support\Str::plural('recording', $usage['files']).', '.$usage['size'].' on this server' : 'Your recorded calls' }}</span>@endif
            @if ($tick)
                @if (! $selectAll && ($pageDone && $calls->hasPages()))<button type="button" wire:click="$set('selectAll', true)" class="btn btn-outline btn-sm">Select all {{ number_format($calls->total()) }}</button>@endif
                @if ($selectAll || $selected)
                    <button type="button" wire:click="deleteRecordings" wire:confirm="Delete {{ $selectAll ? 'all '.number_format($calls->total()) : count($selected) }} recording(s) for good? This cannot be undone. The calls stay in the history." wire:loading.attr="disabled" class="btn btn-danger-solid btn-sm">Delete recordings</button>
                    <button type="button" wire:click="$set('selected', [])" class="btn btn-ghost btn-sm">Clear</button>
                @endif
            @endif
        </div>
    @endif

    <section class="card" style="overflow:hidden;">
        <div class="scroll-x">
            <table class="tbl" style="min-width:900px">
                <thead>
                    <tr>
                        @if ($tab === 'recorded' && $canDelete)<th scope="col" style="width:44px"><input type="checkbox" wire:click="togglePage" @checked($selectAll || ($pageDone ?? false)) @disabled($calls->isEmpty()) aria-label="Select all on this page"></th>@endif
                        <th scope="col" style="width:14%">Time</th>
                        <th scope="col" style="width:20%">Number</th>
                        <th scope="col" style="width:14%">Staff</th>
                        <th scope="col" style="width:10%">Direction</th>
                        <th scope="col" style="width:11%">Result</th>
                        <th scope="col" style="width:9%">Talk time</th>
                        <th scope="col" style="width:22%">Recording</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($calls as $call)
                        @php $rec = $call->status->value === 'answered' && ($seesAll || $call->user_id === auth()->id()) ? $telephony->hasRecording($call) : false; @endphp
                        <tr wire:key="call-{{ $call->id }}">
                            @if ($tab === 'recorded' && $canDelete)<td><input type="checkbox" value="{{ $call->id }}" @if ($selectAll) checked disabled wire:key="tick-all-{{ $call->id }}" @else wire:model.live="selected" wire:key="tick-{{ $call->id }}" @endif aria-label="Select this recording"></td>@endif
                            <td><time datetime="{{ $call->started_at->toIso8601String() }}" title="{{ $call->started_at->format('j M Y, g:i:s a') }}">{{ $call->started_at->format($call->started_at->isToday() ? 'g:i a' : 'j M, g:i a') }}</time></td>
                            <td>
                                <span style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                                    <span class="v" style="font-variant-numeric:tabular-nums">{{ $showPhone ? $call->phone : Phone::mask($call->phone) }}</span>
                                    @if ($canCall && $showPhone)
                                        <button type="button" class="icon-btn" style="width:26px;height:26px;border:1px solid var(--brand);color:var(--link)" data-hs-call data-number="{{ $call->phone }}" data-order="{{ $call->order_id }}" data-name="{{ $call->customer?->name }}" title="Call {{ $call->phone }}" aria-label="Call {{ $call->phone }}"><x-icon name="phone" class="i-sm" /></button>
                                    @endif
                                </span>
                                <span class="sub sm">
                                    {{ $call->customer?->name }}
                                    @if ($call->order)<a href="{{ route('admin.orders.show', $call->order_id) }}" wire:navigate class="link">#{{ $call->order->order_number }}</a>@endif
                                </span>
                            </td>
                            <td>{{ $call->user?->name ?? '—' }}@if ($call->extension)<div class="sub sm">{{ $call->connection?->prefix() ?? 'Ext.' }} {{ $call->extension }}</div>@endif</td>
                            <td>
                                <span style="display:inline-flex;align-items:center;gap:6px">
                                    @if ($call->direction->value === 'in')
                                        <svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" {!! $svg !!} style="color:var(--link)"><path d="M17 7 7 17"></path><path d="M17 17H7V7"></path></svg>
                                    @else
                                        <svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" {!! $svg !!} style="color:var(--good-ink)"><path d="M7 17 17 7"></path><path d="M7 7h10v10"></path></svg>
                                    @endif
                                    {{ $call->direction->label() }}
                                </span>
                            </td>
                            <td>
                                @if ($call->ended_at === null && $call->status->value === 'answered')<span class="chip c-info">On call</span>
                                @else<span class="chip {{ $call->status->chipClass() }}">{{ $call->status->label() }}</span>@endif
                                @if ($call->called_back_by_id && $call->called_back_by_id !== $call->id)<div class="sub sm">Called back</div>
                                @elseif ($call->called_back_by_id === $call->id)<div class="sub sm">Handled</div>@endif
                            </td>
                            <td style="font-variant-numeric:tabular-nums">{{ $call->talk_seconds ? $call->talkTime() : '—' }}</td>
                            <td>
                                @if ($tab === 'callback')
                                    <span style="display:flex;gap:6px;flex-wrap:wrap">
                                        @if ($canCall && $showPhone)<button type="button" class="btn btn-primary btn-xs" data-hs-call data-number="{{ $call->phone }}" data-order="{{ $call->order_id }}" data-name="{{ $call->customer?->name }}">Call back</button>@endif
                                        <button type="button" wire:click="markHandled('{{ $call->uuid }}')" class="btn btn-ghost btn-xs">Mark handled</button>
                                    </span>
                                @elseif ($rec)
                                    <audio controls preload="none" src="{{ route('admin.calls.recording', $call) }}" style="height:32px;max-width:100%"></audio>
                                @else
                                    <span class="k">{{ $call->status->value === 'answered' ? 'No recording' : '—' }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><div class="empty">{{ match ($tab) { 'callback' => 'No missed calls waiting. Well done.', 'recorded' => 'No recordings. Switch recording on in Settings → Phone.', default => 'No calls in this period.' } }}</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($calls->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$calls" noun="calls" one="call" /></div>@endif
    </section>
</div>
