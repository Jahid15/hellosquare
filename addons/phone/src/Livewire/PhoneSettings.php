<?php

namespace HelloSquare\Addons\Phone\Livewire;

use App\Domain\Access\AuditLogger;
use App\Domain\Settings\SettingsRepository;
use App\Models\User;
use HelloSquare\Addons\Phone\Drivers\SipPhoneSystem;
use HelloSquare\Addons\Phone\Enums\Connection;
use HelloSquare\Addons\Phone\Models\PhoneExtension;
use HelloSquare\Addons\Phone\PhonePermission;
use HelloSquare\Addons\Phone\Recordings;
use HelloSquare\Addons\Phone\Telephony;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Settings → Phone, D-057: switch the office phone on, set up one or both ways to call (an IP number
 * through the phone bridge, a PBX such as EcomDrive VoiceDrive), give staff their lines and choose
 * whether calls are recorded. Off by default.
 */
#[Layout('layouts::admin')]
#[Title('Phone')]
class PhoneSettings extends Component
{
    public bool $enabled = false;

    /** Practice mode: pretend calls only (local copies and demo mode). */
    public bool $practice = false;

    public string $ipServer = '';

    public string $ipDomain = '';

    public string $wsServer = '';

    public string $sipDomain = '';

    public string $iceServers = '';

    public string $turnUsername = '';

    public string $turnPassword = '';

    public string $recordingUrl = '';

    public bool $record = false;

    public string $recordDays = '90';

    // Add / edit a staff line.
    public ?int $editingId = null;

    public string $lineUser = '';

    public string $lineConnection = 'ip';

    public string $lineExtension = '';

    public string $lineUsername = '';

    public string $linePassword = '';

    public bool $lineEnabled = true;

    public function mount(SettingsRepository $s, Telephony $phone): void
    {
        $this->authorize(PhonePermission::MANAGE);
        $this->enabled = (bool) $s->get('phone.enabled', false);
        $this->practice = $phone->driverKey() === 'demo';
        $this->ipServer = (string) $s->get('phone.ip_ws_server', '');
        $this->ipDomain = (string) $s->get('phone.ip_sip_domain', '');
        $this->record = Recordings::enabled();
        $this->recordDays = (string) Recordings::keepDays();
        $this->wsServer = (string) $s->get('phone.ws_server', '');
        $this->sipDomain = (string) $s->get('phone.sip_domain', '');
        $this->iceServers = (string) $s->get('phone.ice_servers', 'stun:stun.l.google.com:19302');
        $this->turnUsername = (string) $s->get('phone.turn_username', '');
        $this->recordingUrl = (string) $s->get('phone.recording_url', '');
    }

    public function save(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(PhonePermission::MANAGE);
        foreach (['wsServer', 'ipServer'] as $field) {
            $this->{$field} = trim($this->{$field});
        }
        foreach (['sipDomain', 'ipDomain'] as $field) {
            $this->{$field} = self::domain($this->{$field});
        }
        $practice = $this->practice && Telephony::demoAllowed();
        $server = function ($a, $v, $fail) {
            if ($v !== '' && ! SipPhoneSystem::validWsUrl($v)) {
                $fail('Use a secure address that starts with wss://, like '.($a === 'ipServer' ? 'wss://your-shop.com/phone-bridge' : 'wss://pbx.example.com:8089/ws'));
            }
        };
        $domain = function ($a, $v, $fail) {
            if ($v !== '' && ! SipPhoneSystem::validDomain($v)) {
                $fail('Use the server address only, like sip.example.com');
            }
        };
        $this->validate([
            // Either way is optional, but a half-filled one never works.
            'ipServer' => ['required_with:ipDomain', 'nullable', 'string', 'max:255', $server],
            'ipDomain' => ['required_with:ipServer', 'nullable', 'string', 'max:255', $domain],
            'wsServer' => ['required_with:sipDomain', 'nullable', 'string', 'max:255', $server],
            'sipDomain' => ['required_with:wsServer', 'nullable', 'string', 'max:255', $domain],
            'enabled' => [function ($a, $v, $fail) use ($practice) {
                if ($v && ! $practice && $this->ipServer === '' && $this->wsServer === '') {
                    $fail('Set up an IP number or a PBX below to switch the phone on.');
                }
            }],
            'recordDays' => ['required', Rule::in(array_map('strval', array_keys(Recordings::KEEP)))],
            'iceServers' => ['nullable', 'string', 'max:1000', function ($a, $v, $fail) {
                foreach (preg_split('/[\s,]+/', trim((string) $v)) ?: [] as $url) {
                    if ($url !== '' && ! SipPhoneSystem::validIceUrl($url)) {
                        $fail('"'.Str::limit($url, 40).'" is not a STUN/TURN address (stun:host:port or turn:host:port).');

                        return;
                    }
                }
            }],
            'turnUsername' => ['nullable', 'string', 'max:120'],
            'turnPassword' => ['nullable', 'string', 'max:255'],
            'recordingUrl' => ['nullable', 'string', 'max:500', 'regex:~^https://\S+$~i'],
        ], [
            'ipServer.required_with' => 'Enter the phone bridge address too.',
            'ipDomain.required_with' => 'Enter the company\'s server address too.',
            'wsServer.required_with' => 'Enter the PBX WebSocket address too.',
            'sipDomain.required_with' => 'Enter the PBX address too.',
            'recordingUrl.regex' => 'Use an https:// link, with {call_id} where the call id goes.',
        ]);

        $s->set('phone.enabled', $this->enabled);
        $s->set('phone.driver', $practice ? 'demo' : 'sip');
        $s->set('phone.ip_ws_server', $this->ipServer ?: null);
        $s->set('phone.ip_sip_domain', $this->ipDomain ?: null);
        $s->set('phone.record', $this->record);
        $s->set('phone.record_days', (int) $this->recordDays);
        $s->set('phone.ws_server', $this->wsServer ?: null);
        $s->set('phone.sip_domain', $this->sipDomain ?: null);
        $s->set('phone.ice_servers', trim($this->iceServers) ?: null);
        $s->set('phone.turn_username', trim($this->turnUsername) ?: null);
        if (trim($this->turnPassword) !== '') {
            $s->set('phone.turn_password', trim($this->turnPassword), secret: true);
            $this->turnPassword = '';
        }
        $s->set('phone.recording_url', trim($this->recordingUrl) ?: null);

        $audit->log('settings.phone_updated', null, [], ['enabled' => $this->enabled, 'practice' => $practice, 'ip_server' => $this->ipServer, 'pbx_server' => $this->wsServer, 'record' => $this->record, 'record_days' => (int) $this->recordDays]);
        $this->dispatch('hs-toast', message: 'Phone settings saved.');
    }

    /** A new secret address for the PBX's call records; the old one stops working at once. */
    public function newWebhookToken(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(PhonePermission::MANAGE);
        $s->set('phone.webhook_token', Str::random(48), secret: true);
        $audit->log('settings.phone_webhook_rotated');
        $this->dispatch('hs-toast', message: 'New call record address made. Update it on your PBX.');
    }

    public function editLine(?int $id = null): void
    {
        $this->authorize(PhonePermission::MANAGE);
        $this->resetErrorBag();
        $line = $id ? PhoneExtension::query()->findOrFail($id) : null;
        $this->editingId = $line->id ?? 0;
        $this->lineUser = (string) ($line->user_id ?? '');
        // A new line starts on the way that is set up.
        $this->lineConnection = $line ? $line->connection->value : ($this->ready(Connection::Pbx) && ! $this->ready(Connection::IpNumber) ? 'pbx' : 'ip');
        $this->lineExtension = (string) ($line->extension ?? '');
        $this->lineUsername = (string) ($line->sip_username ?? '');
        $this->linePassword = '';
        $this->lineEnabled = $line->enabled ?? true;
    }

    public function cancelLine(): void
    {
        $this->reset('editingId', 'lineUser', 'lineConnection', 'lineExtension', 'lineUsername', 'linePassword', 'lineEnabled');
    }

    public function saveLine(AuditLogger $audit): void
    {
        $this->authorize(PhonePermission::MANAGE);
        $id = $this->editingId ?: null;
        $this->lineExtension = trim($this->lineExtension);
        $ip = $this->lineConnection === Connection::IpNumber->value;
        // An IP number signs in with the number itself; the field is only shown for a PBX.
        $this->lineUsername = $ip ? $this->lineExtension : (trim($this->lineUsername) ?: $this->lineExtension);
        $this->validate([
            'lineUser' => ['required', 'integer', Rule::exists('users', 'id'), Rule::unique('phone_extensions', 'user_id')->ignore($id)],
            'lineConnection' => ['required', Rule::enum(Connection::class)],
            // One IP number can ring on several staff phones; a PBX extension belongs to one person.
            'lineExtension' => ['required', 'string', 'max:32', $ip ? 'regex:/^\+?[0-9]{6,20}$/' : 'regex:/^[A-Za-z0-9_.-]+$/', ...($ip ? [] : [Rule::unique('phone_extensions', 'extension')->where('connection', Connection::Pbx->value)->ignore($id)])],
            'lineUsername' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_.@+-]+$/'],
            'linePassword' => [$id ? 'nullable' : 'required', 'string', 'max:128'],
        ], [
            'lineUser.unique' => 'This staff member already has a line.',
            'lineExtension.unique' => 'Another staff member has this extension.',
            'lineExtension.regex' => $ip ? 'Enter the number only, like 09600000000.' : 'Use letters, numbers, dots and dashes only.',
            'linePassword.required' => $ip ? 'Enter the password the company gave with the number.' : 'Enter the extension\'s password (PIN) from the PBX.',
        ]);

        $line = $id ? PhoneExtension::query()->findOrFail($id) : new PhoneExtension;
        $line->fill([
            'user_id' => (int) $this->lineUser,
            'connection' => $this->lineConnection,
            'extension' => $this->lineExtension,
            'sip_username' => $this->lineUsername,
            'enabled' => $this->lineEnabled,
        ]);
        if ($this->linePassword !== '') {
            $line->sip_password = $this->linePassword;
        }
        $line->save();

        $audit->log($id ? 'phone.line_updated' : 'phone.line_added', $line, [], ['user_id' => $line->user_id, 'extension' => $line->extension, 'enabled' => $line->enabled]);
        $this->cancelLine();
        $this->dispatch('hs-toast', message: 'Line saved.');
    }

    public function removeLine(int $id, AuditLogger $audit): void
    {
        $this->authorize(PhonePermission::MANAGE);
        $line = PhoneExtension::query()->findOrFail($id);
        $audit->log('phone.line_removed', $line, ['user_id' => $line->user_id, 'extension' => $line->extension]);
        $line->delete();
        $this->dispatch('hs-toast', message: 'Line removed. Past calls are kept.');
    }

    private static function domain(string $value): string
    {
        return trim(preg_replace('~^sips?:~i', '', trim($value)) ?? '');
    }

    /** Follows the form, not the saved setting, so the badges change as the owner types. */
    private function ready(Connection $connection): bool
    {
        [$server, $domain] = $connection === Connection::IpNumber ? [$this->ipServer, $this->ipDomain] : [$this->wsServer, $this->sipDomain];

        return SipPhoneSystem::validWsUrl(trim($server)) && SipPhoneSystem::validDomain(self::domain($domain));
    }

    public function render(SettingsRepository $s): View
    {
        $token = (string) $s->get('phone.webhook_token', '');

        return view('phone::settings', [
            'demoAllowed' => Telephony::demoAllowed(),
            'ipReady' => $this->ready(Connection::IpNumber),
            'pbxReady' => $this->ready(Connection::Pbx),
            'keep' => Recordings::KEEP,
            'usage' => Recordings::usage(),
            'turnSaved' => (bool) $s->get('phone.turn_password'),
            'webhookUrl' => $token !== '' ? route('webhooks.phone', $token) : null,
            'lines' => PhoneExtension::query()->with('user:id,name')->orderBy('extension')->get(),
            'staff' => User::query()->orderBy('name')->get(['id', 'name']),
            'httpsAdmin' => str_starts_with((string) config('app.url'), 'https://') || app()->environment('local'),
        ]);
    }
}
