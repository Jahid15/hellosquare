{{-- Office phone: every call with this order's number since the order came in (core slot order.show.calls). --}}
                        @if ($phoneCalls->isNotEmpty())
                            {{-- Office phone (D-057): every call with this number since the order came in. --}}
                            <div style="border-top:1px dashed var(--line);padding-top:12px;display:flex;flex-direction:column;gap:8px">
                                <p class="k">Office phone calls <a href="{{ route('admin.calls.index', ['search' => $order->order_number, 'range' => 'all']) }}" wire:navigate class="link" style="float:right">All</a></p>
                                @foreach ($phoneCalls as $pc)
                                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:6px 10px;font-size:13px" wire:key="pc-{{ $pc->id }}">
                                        <span class="chip {{ $pc->status->chipClass() }}">{{ $pc->status->label() }}</span>
                                        <span>{{ $pc->direction->label() }}@if ($pc->talk_seconds) · {{ $pc->talkTime() }}@endif</span>
                                        <span class="muted">{{ $pc->started_at->diffForHumans() }}@if ($pc->user) · {{ $pc->user->name }}@endif</span>
                                        @if ($pc->status->value === 'answered' && ($seesAllCalls || $pc->user_id === auth()->id()) && app(\HelloSquare\Addons\Phone\Telephony::class)->hasRecording($pc))
                                            <audio controls preload="none" src="{{ route('admin.calls.recording', $pc) }}" style="height:30px;width:100%"></audio>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
