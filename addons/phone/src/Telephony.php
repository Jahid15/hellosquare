<?php

namespace HelloSquare\Addons\Phone;

use App\Domain\Settings\AppMode;
use App\Models\User;
use HelloSquare\Addons\Phone\Contracts\PhoneSystem;
use HelloSquare\Addons\Phone\Data\BrowserPhoneConfig;
use HelloSquare\Addons\Phone\Drivers\DemoPhoneSystem;
use HelloSquare\Addons\Phone\Drivers\SipPhoneSystem;
use HelloSquare\Addons\Phone\Enums\Connection;
use HelloSquare\Addons\Phone\Models\PhoneCall;
use HelloSquare\Addons\Phone\Models\PhoneExtension;

/**
 * Office phone (PBX) settings and who may use the browser phone (D-057).
 *
 * A shop can call through an IP number (phone bridge), a PBX, or both: each connection has its own
 * settings and every staff line says which one it uses.
 *
 * Off until the owner switches it on in Settings → Phone. Shops that run their orders in
 * EcomDrive can leave it off and keep using EcomDrive's own phone (VoiceDrive), or sign this
 * browser phone in to the same VoiceDrive extensions: it is a standard SIP PBX.
 */
class Telephony
{
    public function enabled(): bool
    {
        return (bool) settings('phone.enabled', false);
    }

    /** The demo phone is offered only where it cannot fool anyone: demo mode, local and tests. */
    public static function demoAllowed(): bool
    {
        return AppMode::isDemo() || app()->environment(['local', 'testing']);
    }

    public function driverKey(): string
    {
        $key = (string) settings('phone.driver', self::demoAllowed() ? 'demo' : 'sip');

        return $key === 'demo' && ! self::demoAllowed() ? 'sip' : $key;
    }

    /** The phone system behind one connection. */
    public function system(Connection $connection): PhoneSystem
    {
        if (app()->bound(PhoneSystem::class)) {
            return app(PhoneSystem::class);
        }

        if ($this->driverKey() === 'demo') {
            return new DemoPhoneSystem;
        }

        return new SipPhoneSystem(
            settings($connection->serverKey()),
            settings($connection->domainKey()),
            self::iceList((string) settings('phone.ice_servers', '')),
            settings('phone.turn_username'),
            settings('phone.turn_password'),
        );
    }

    public function extensionFor(User $user): ?PhoneExtension
    {
        return PhoneExtension::query()->where('user_id', $user->id)->where('enabled', true)->first();
    }

    /** Is the phone switched on, set up, and is this person allowed and given a line? */
    public function canUse(User $user): bool
    {
        return $this->enabled()
            && $user->can(PhonePermission::USE)
            && ($line = $this->extensionFor($user)) !== null
            && $this->system($line->connection)->isConfigured();
    }

    /** Sign-in details for this person's own browser phone, or null when they cannot use it. */
    public function browserConfig(User $user): ?BrowserPhoneConfig
    {
        if (! $this->canUse($user)) {
            return null;
        }
        $extension = $this->extensionFor($user);

        return $this->system($extension->connection)->browserConfig($extension, $user->name.' ('.$extension->extension.')');
    }

    /** Is there anything to play: a recording made by the browser phone, or one on the PBX? */
    public function hasRecording(PhoneCall $call): bool
    {
        return $call->recording_path !== null || $this->recordingUrl($call) !== null;
    }

    /** Where a recording kept by the PBX can be played: its own link, or the owner's link pattern. */
    public function recordingUrl(PhoneCall $call): ?string
    {
        if ($call->recording_url) {
            return $call->recording_url;
        }
        $pattern = (string) settings('phone.recording_url', '');
        if ($pattern === '' || ! $call->pbx_call_id || ! $call->answered_at) {
            return null;
        }

        return strtr($pattern, [
            '{call_id}' => rawurlencode($call->pbx_call_id),
            '{date}' => $call->started_at->format('Y/m/d'),
        ]);
    }

    /** @return list<string> one STUN/TURN address per line or comma; anything malformed is dropped */
    public static function iceList(string $text): array
    {
        $urls = preg_split('/[\s,]+/', trim($text)) ?: [];

        return array_values(array_filter($urls, fn ($u) => $u !== '' && SipPhoneSystem::validIceUrl($u)));
    }
}
