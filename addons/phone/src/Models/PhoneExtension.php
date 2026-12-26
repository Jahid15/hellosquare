<?php

namespace HelloSquare\Addons\Phone\Models;

use App\Models\User;
use HelloSquare\Addons\Phone\Enums\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A staff member's own line: an extension on the shop's PBX, or an IP number. The SIP password is encrypted at rest,
 * hidden from arrays/JSON, and only sent to that staff member's own browser phone.
 *
 * @property int $id
 * @property int $user_id
 * @property Connection $connection
 * @property string $extension
 * @property string $sip_username
 * @property string|null $sip_password
 * @property bool $enabled
 * @property Carbon|null $last_seen_at
 * @property-read User $user
 */
class PhoneExtension extends Model
{
    protected $fillable = ['user_id', 'connection', 'extension', 'sip_username', 'sip_password', 'enabled'];

    protected $attributes = ['connection' => 'pbx'];

    protected $hidden = ['sip_password'];

    protected function casts(): array
    {
        return [
            'connection' => Connection::class,
            'sip_password' => 'encrypted',
            'enabled' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
