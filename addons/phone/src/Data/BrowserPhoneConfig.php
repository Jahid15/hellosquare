<?php

namespace HelloSquare\Addons\Phone\Data;

/**
 * Sign-in details for the browser phone. Contains the staff member's own SIP password:
 * return it only to that staff member, with no-store caching, and never log it.
 */
final readonly class BrowserPhoneConfig
{
    /**
     * @param  list<array{urls: list<string>, username?: string, credential?: string}>  $iceServers
     */
    public function __construct(
        public string $mode,          // sip | demo
        public string $extension,
        public string $displayName,
        public ?string $wsServer = null,
        public ?string $sipUri = null,
        public ?string $username = null,
        public ?string $password = null,
        public array $iceServers = [],
        public string $connection = 'pbx', // pbx | ip
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'mode' => $this->mode,
            'extension' => $this->extension,
            'displayName' => $this->displayName,
            'wsServer' => $this->wsServer,
            'sipUri' => $this->sipUri,
            'username' => $this->username,
            'password' => $this->password,
            'iceServers' => $this->iceServers,
            'connection' => $this->connection,
        ];
    }
}
