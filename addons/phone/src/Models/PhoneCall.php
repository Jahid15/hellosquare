<?php

namespace HelloSquare\Addons\Phone\Models;

use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Models\User;
use HelloSquare\Addons\Phone\Enums\CallDirection;
use HelloSquare\Addons\Phone\Enums\CallStatus;
use HelloSquare\Addons\Phone\Enums\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One phone call with a customer. Times are set by the server when it hears about each
 * step (never taken from the browser), so talk time cannot be faked.
 *
 * @property int $id
 * @property string $uuid
 * @property string|null $pbx_call_id
 * @property CallDirection $direction
 * @property CallStatus $status
 * @property string $phone
 * @property int|null $user_id
 * @property string|null $extension
 * @property Connection|null $connection
 * @property int|null $customer_id
 * @property int|null $order_id
 * @property string $source
 * @property Carbon $started_at
 * @property Carbon|null $answered_at
 * @property Carbon|null $ended_at
 * @property int $talk_seconds
 * @property string|null $end_reason
 * @property string|null $recording_url
 * @property string|null $recording_path
 * @property int $recording_parts
 * @property int $recording_bytes
 * @property int|null $called_back_by_id
 * @property-read User|null $user
 * @property-read Customer|null $customer
 * @property-read Order|null $order
 */
class PhoneCall extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'direction' => CallDirection::class,
            'status' => CallStatus::class,
            'connection' => Connection::class,
            'recording_parts' => 'integer',
            'recording_bytes' => 'integer',
            'started_at' => 'datetime',
            'answered_at' => 'datetime',
            'ended_at' => 'datetime',
            'talk_seconds' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Missed incoming calls nobody has called back yet.
     *
     * @param  Builder<PhoneCall>  $q
     * @return Builder<PhoneCall>
     */
    public function scopeAwaitingCallback(Builder $q): Builder
    {
        return $q->where('direction', CallDirection::Incoming->value)
            ->where('status', CallStatus::Missed->value)
            ->whereNull('called_back_by_id');
    }

    /** "1m 05s", "42s". */
    public function talkTime(): string
    {
        return self::duration($this->talk_seconds);
    }

    public static function duration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.'s';
        }
        if ($seconds < 3600) {
            return intdiv($seconds, 60).'m '.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT).'s';
        }

        return intdiv($seconds, 3600).'h '.intdiv($seconds % 3600, 60).'m';
    }
}
