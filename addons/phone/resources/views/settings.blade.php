<div style="display:flex;flex-direction:column;gap:20px">
    <x-admin.page-head title="Phone" :crumbs="['Settings' => null]" form="phone-form" target="save" discard>
        <x-slot:actions>
            <a href="{{ route('admin.calls.index') }}" wire:navigate class="btn btn-outline"><x-admin.lucide name="phone" /> Call history</a>
        </x-slot:actions>
    </x-admin.page-head>

    <form id="phone-form" wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Office phone">
                    <x-slot:actions>
                        @if (! $enabled)<span class="chip c-draft">Off</span>
                        @elseif ($practice)<span class="chip c-info">Practice</span>
                        @elseif ($ipReady || $pbxReady)<span class="chip c-active">Ready</span>
                        @else<span class="chip c-pending">Needs an IP number or a PBX</span>@endif
                    </x-slot:actions>
                    <x-admin.settings-switch label="Use the office phone in the admin" help="Staff with a line below get a phone button at the bottom right, and the Call buttons on orders and customers use it. Every call is saved on the order and the customer." wire:model.live="enabled" />
                    @error('enabled')<span class="err">{{ $message }}</span>@enderror
                    @if ($demoAllowed)
                        <x-admin.settings-switch label="Practice mode" help="Pretend calls only: the phone rings, answers and hangs up by itself, and nothing is dialled. Not offered on a live shop." wire:model.live="practice" />
                    @endif
                    @unless ($httpsAdmin)<div class="banner-note warn"><span>Browsers only allow the microphone on an https:// admin address. Switch your site to https before staff use the phone.</span></div>@endunless
                    <p class="help">There are two ways to call. Set up the one you have, or both: they do not disturb each other, and each staff line below says which one it uses.</p>
                </x-admin.settings-card>

                <x-admin.settings-card>
                    <x-slot:head>1. IP number (096…)</x-slot:head>
                    <x-slot:actions>@if ($ipReady)<span class="chip c-active">Set up</span>@else<span class="chip c-draft">Not set up</span>@endif</x-slot:actions>
                    <p class="help">Choose this when a VoIP company gave you <b>a number, a password and a server address</b> (the details for apps like Zoiper or MicroSIP). Calls are paid from the number's balance.</p>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Company's server address" for="ipDomain" error="ipDomain" help="“Server”, “Domain” or “Host” in the company's panel.">
                            <input id="ipDomain" class="input" type="text" wire:model.blur="ipDomain" placeholder="sip.example.com" autocomplete="off" spellcheck="false">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Your phone bridge address" for="ipServer" error="ipServer" help="The small program on your server that connects the browser to the company.">
                            <input id="ipServer" class="input" type="text" wire:model.blur="ipServer" placeholder="wss://your-shop.com/phone-bridge" autocomplete="off" spellcheck="false">
                        </x-admin.settings-field>
                    </div>
                    <div class="banner-note warn"><span><b>The phone bridge must run on a server in Bangladesh.</b> The VoIP company we tested (registercamp.com) worked from a Bangladeshi internet address, but from our server outside Bangladesh we could not make it work. So with a server abroad, do not expect this to work unless the company opens its server for your server's IP address. Your shop itself can stay on any server: only the bridge has to be in Bangladesh. Other companies may have the same rule, so ask before you buy.</span></div>
                    <div class="banner-note"><span><b>Tested with registercamp.com only.</b> Want to use another company? Read its SIP or API documentation first and compare it with the list below. If it works differently, change the project to fit it (the add-on's <b>bridge</b> folder), yourself or with your developer or AI assistant.</span></div>
                    <details>
                        <summary style="cursor:pointer">What you need from the company</summary>
                        <ul class="help" style="margin:8px 0 0;padding-left:18px;list-style:disc;display:flex;flex-direction:column;gap:4px">
                            <li><b>SIP username</b> (usually the number) and <b>password</b>: go in a staff line below.</li>
                            <li><b>SIP domain or server IP</b>: goes in “Company's server address” and in the bridge's settings.</li>
                            <li><b>Port</b>: usually 5060. Another port goes in the bridge's settings.</li>
                            <li><b>Outbound proxy</b>: only when it differs from the server; then the bridge's settings get the proxy instead.</li>
                            <li><b>UDP</b> transport and the <b>G.711</b> codec (PCMA or PCMU) must be allowed.</li>
                        </ul>
                    </details>
                    <p class="help">The bridge needs a VPS, not shared hosting. Setup steps are in the add-on's README, “Using an IP number”.</p>
                </x-admin.settings-card>

                <x-admin.settings-card>
                    <x-slot:head>2. PBX (office phone system)</x-slot:head>
                    <x-slot:actions>@if ($pbxReady)<span class="chip c-active">Set up</span>@else<span class="chip c-draft">Not set up</span>@endif</x-slot:actions>
                    <p class="help">Choose this when you have <b>extensions</b> (like 101 or 102) on a phone system: EcomDrive VoiceDrive, Asterisk, FreePBX or a hosted PBX. No phone bridge is needed.</p>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="PBX address (SIP domain)" for="sipDomain" error="sipDomain" help="The server name your desk phones use.">
                            <input id="sipDomain" class="input" type="text" wire:model.blur="sipDomain" placeholder="pbx.example.com" autocomplete="off" spellcheck="false">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="PBX WebSocket address (WSS)" for="wsServer" error="wsServer" help="Ask your PBX provider for it.">
                            <input id="wsServer" class="input" type="text" wire:model.blur="wsServer" placeholder="wss://pbx.example.com:8089/ws" autocomplete="off" spellcheck="false">
                        </x-admin.settings-field>
                    </div>
                    <div class="banner-note"><span><b>EcomDrive VoiceDrive:</b> use each staff member's extension and PIN (EcomDrive → Call Center → My Phone Setup → App Setup) and ask EcomDrive support for the WSS address of your PBX server. Calls made here also show in EcomDrive's call reports.</span></div>
                </x-admin.settings-card>

                {{-- Staff lines --}}
                <x-admin.settings-card title="Staff lines" sub="Who can call, and through which way. Only the staff member receives their own password.">
                    <x-slot:actions>
                        <button type="button" wire:click="editLine" class="btn btn-outline btn-sm"><x-admin.lucide name="plus" /> Add a line</button>
                    </x-slot:actions>
                    @if ($editingId !== null)
                        @php $ip = $lineConnection === 'ip'; @endphp
                        <div class="card" style="padding:16px;display:flex;flex-direction:column;gap:12px;background:var(--surface-2)" wire:key="line-form">
                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px">
                                <x-admin.settings-field label="Staff member" for="lineUser" error="lineUser">
                                    <select id="lineUser" class="input" wire:model="lineUser">
                                        <option value="">Choose…</option>
                                        @foreach ($staff as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
                                    </select>
                                </x-admin.settings-field>
                                <x-admin.settings-field label="Calls through" for="lineConnection" error="lineConnection">
                                    <select id="lineConnection" class="input" wire:model.live="lineConnection">
                                        <option value="ip">IP number (096…)</option>
                                        <option value="pbx">PBX extension</option>
                                    </select>
                                </x-admin.settings-field>
                                <x-admin.settings-field :label="$ip ? 'IP number' : 'Extension'" for="lineExtension" error="lineExtension" :help="$ip ? 'Several staff can share one number; incoming calls then ring for all of them.' : null">
                                    <input id="lineExtension" class="input" type="text" wire:model="lineExtension" placeholder="{{ $ip ? '09600000000' : 'e.g. 102' }}" autocomplete="off">
                                </x-admin.settings-field>
                                @unless ($ip)
                                    <x-admin.settings-field label="SIP username" for="lineUsername" error="lineUsername" help="Usually the extension.">
                                        <input id="lineUsername" class="input" type="text" wire:model="lineUsername" placeholder="same as extension" autocomplete="off">
                                    </x-admin.settings-field>
                                @endunless
                                <x-admin.settings-field :label="$ip ? 'Password' : 'Password / PIN'" for="linePassword" error="linePassword">
                                    <input id="linePassword" class="input" type="password" wire:model="linePassword" autocomplete="new-password" placeholder="{{ $editingId ? '•••••••• saved: type to replace' : '' }}">
                                </x-admin.settings-field>
                            </div>
                            <x-admin.settings-switch label="Line is active" wire:model="lineEnabled" />
                            <div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap">
                                <button type="button" wire:click="cancelLine" class="btn btn-ghost btn-sm">Cancel</button>
                                <button type="button" wire:click="saveLine" wire:loading.attr="disabled" wire:target="saveLine" class="btn btn-primary btn-sm">Save line</button>
                            </div>
                        </div>
                    @endif
                    <div class="scroll-x">
                        <table class="tbl" style="min-width:640px">
                            <thead><tr><th scope="col">Staff member</th><th scope="col">Calls through</th><th scope="col">Number</th><th scope="col">Status</th><th scope="col">Last signed in</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                            <tbody>
                                @forelse ($lines as $line)
                                    <tr wire:key="line-{{ $line->id }}">
                                        <td class="v">{{ $line->user?->name ?? '—' }}</td>
                                        <td>{{ $line->connection->label() }}</td>
                                        <td style="font-variant-numeric:tabular-nums">{{ $line->extension }}@if ($line->sip_username !== $line->extension)<div class="sub sm">{{ $line->sip_username }}</div>@endif</td>
                                        <td>@if (! $line->enabled)<span class="chip c-draft">Off</span>@elseif ($practice || ($line->connection->value === 'ip' ? $ipReady : $pbxReady))<span class="chip c-active">Active</span>@else<span class="chip c-pending">{{ $line->connection->label() }} not set up</span>@endif</td>
                                        <td class="muted" style="white-space:nowrap">{{ $line->last_seen_at?->diffForHumans() ?? 'Never' }}</td>
                                        <td class="r" style="white-space:nowrap">
                                            <button type="button" wire:click="editLine({{ $line->id }})" class="btn btn-ghost btn-xs">Edit</button>
                                            <button type="button" wire:click="removeLine({{ $line->id }})" wire:confirm="Remove this line? Past calls are kept." class="btn btn-ghost btn-xs" style="color:var(--bad-ink)">Remove</button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6"><div class="empty">No lines yet. Add one for each staff member who makes or answers calls.</div></td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <p class="help">Staff also need the <b>Make and answer calls with the office phone</b> permission (Roles &amp; permissions).</p>
                </x-admin.settings-card>
            </div>

            <div style="flex:1 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Call recording">
                    <x-slot:actions>@if ($record)<span class="chip c-active">On</span>@else<span class="chip c-draft">Off</span>@endif</x-slot:actions>
                    <x-admin.settings-switch label="Record calls" help="On: every answered call is recorded, from the next call. Off: no new call is recorded; recordings you already have stay. Works with an IP number and with a PBX." wire:model.live="record" />
                    <x-admin.settings-field label="Keep recordings for" for="recordDays" error="recordDays" help="Older recordings are deleted by themselves every night. The calls stay in the history.">
                        <select id="recordDays" class="input" wire:model="recordDays">
                            @foreach ($keep as $days => $label)<option value="{{ $days }}">{{ $label }}</option>@endforeach
                        </select>
                    </x-admin.settings-field>
                    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between">
                        <span class="sub">{{ number_format($usage['files']) }} {{ \Illuminate\Support\Str::plural('recording', $usage['files']) }} · {{ $usage['size'] }}</span>
                        <a href="{{ route('admin.calls.index', ['tab' => 'recorded']) }}" wire:navigate class="btn btn-outline btn-sm">Listen or delete</a>
                    </div>
                    <p class="help">One hour of talking takes about 11 MB on your server. Tell customers that calls are recorded. Staff see “Recording” in the phone during the call.</p>
                </x-admin.settings-card>

                <x-admin.settings-card title="Connection help" sub="Only change these if calls connect but you cannot hear each other.">
                    <x-admin.settings-field label="STUN / TURN servers" for="iceServers" error="iceServers" help="One per line, e.g. stun:stun.l.google.com:19302 or turn:turn.example.com:3478">
                        <textarea id="iceServers" class="input" rows="3" wire:model="iceServers" spellcheck="false" style="font-size:13px"></textarea>
                    </x-admin.settings-field>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px">
                        <x-admin.settings-field label="TURN username" for="turnUsername" error="turnUsername">
                            <input id="turnUsername" class="input" type="text" wire:model="turnUsername" autocomplete="off">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="TURN password" for="turnPassword" error="turnPassword">
                            <input id="turnPassword" class="input" type="password" wire:model="turnPassword" autocomplete="new-password" placeholder="{{ $turnSaved ? '•••••••• saved' : '' }}">
                        </x-admin.settings-field>
                    </div>
                </x-admin.settings-card>

                <x-admin.settings-card title="Call records from the PBX" sub="Optional, for a PBX only. Lets calls from desk phones and mobile apps appear too, with their recordings.">
                    @if ($webhookUrl)
                        <x-admin.settings-field label="Send finished calls to" for="hook" help="Keep this address secret: it lets the PBX write call records.">
                            <div style="display:flex;gap:8px" x-data>
                                <input id="hook" class="input" type="text" value="{{ $webhookUrl }}" readonly style="font-size:12.5px" x-ref="u">
                                <button type="button" class="btn btn-outline btn-sm" x-on:click="navigator.clipboard.writeText($refs.u.value); $dispatch('hs-toast', { message: 'Copied.' })">Copy</button>
                            </div>
                        </x-admin.settings-field>
                        <button type="button" wire:click="newWebhookToken" wire:confirm="Make a new address? The old one stops working at once." class="btn btn-ghost btn-sm">Make a new address</button>
                    @else
                        <button type="button" wire:click="newWebhookToken" class="btn btn-outline btn-sm">Make an address for the PBX</button>
                    @endif
                    <x-admin.settings-field label="Recording link" for="recordingUrl" error="recordingUrl" help="If the PBX does not send recording links: a pattern with {call_id} (and optionally {date} as 2026/12/14).">
                        <input id="recordingUrl" class="input" type="text" wire:model="recordingUrl" placeholder="https://pbx.example.com/recordings/{call_id}.wav" spellcheck="false">
                    </x-admin.settings-field>
                    <p class="help">Setup steps for Asterisk / FreePBX are in the add-on's README.</p>
                </x-admin.settings-card>
            </div>
        </div>
    </form>
</div>
