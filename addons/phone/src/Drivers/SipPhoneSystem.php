<?php

namespace HelloSquare\Addons\Phone\Drivers;

use HelloSquare\Addons\Phone\Contracts\PhoneSystem;
use HelloSquare\Addons\Phone\Data\BrowserPhoneConfig;
use HelloSquare\Addons\Phone\Models\PhoneExtension;

/**
 * Any standard PBX reached with SIP over a secure WebSocket (WSS) and WebRTC audio.
 * The browser does the calling; the server only hands each staff member their own line.
 */
class SipPhoneSystem implements PhoneSystem
{
    /**
     * @param  list<string>  $stunTurnUrls  e.g. stun:stun.l.google.com:19302, turn:turn.example.com:3478
     */
    public function __construct(
        private readonly ?string $wsServer,
        private readonly ?string $domain,
        private readonly array $stunTurnUrls = [],
        private readonly ?string $turnUsername = null,
        private readonly ?string $turnPassword = null,
    ) {}

    public function key(): string
    {
        return 'sip';
    }

    public function isConfigured(): bool
    {
        return self::validWsUrl($this->wsServer) && self::validDomain($this->domain);
    }

    public function browserConfig(PhoneExtension $extension, string $displayName): BrowserPhoneConfig
    {
        $ice = [];
        foreach ($this->stunTurnUrls as $url) {
            $entry = ['urls' => [$url]];
            if (str_starts_with($url, 'turn') && $this->turnUsername) {
                $entry['username'] = $this->turnUsername;
                $entry['credential'] = (string) $this->turnPassword;
            }
            $ice[] = $entry;
        }

        return new BrowserPhoneConfig(
            mode: 'sip',
            extension: $extension->extension,
            displayName: $displayName,
            wsServer: $this->wsServer,
            sipUri: 'sip:'.$extension->sip_username.'@'.$this->domain,
            username: $extension->sip_username,
            password: (string) $extension->sip_password,
            iceServers: $ice,
            connection: $extension->connection->value,
        );
    }

    /**
     * Browsers only allow secure WebSockets from an https admin page. The one exception is a phone bridge
     * on the same computer while trying things out locally.
     */
    public static function validWsUrl(?string $url): bool
    {
        if (is_string($url) && app()->environment(['local', 'testing']) && preg_match('#^ws://(127\.0\.0\.1|localhost):\d{2,5}(/[A-Za-z0-9._~/-]*)?$#i', $url)) {
            return true;
        }

        return is_string($url) && (bool) preg_match('#^wss://[a-z0-9.-]+(:\d{2,5})?(/[A-Za-z0-9._~/-]*)?$#i', $url);
    }

    public static function validDomain(?string $domain): bool
    {
        return is_string($domain) && (bool) preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*(:\d{2,5})?$/i', $domain);
    }

    public static function validIceUrl(string $url): bool
    {
        return (bool) preg_match('~^(stun|turns?):[a-z0-9.-]+(:\d{2,5})?(\?transport=(udp|tcp))?$~i', $url);
    }
}
