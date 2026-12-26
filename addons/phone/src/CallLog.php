<?php

namespace HelloSquare\Addons\Phone;

use App\Domain\Access\Permission as P;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderNote;
use App\Domain\Orders\OrderStatusService;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Support\Phone;
use App\Models\User;
use HelloSquare\Addons\Phone\Enums\CallDirection;
use HelloSquare\Addons\Phone\Enums\CallStatus;
use HelloSquare\Addons\Phone\Enums\Connection;
use HelloSquare\Addons\Phone\Models\PhoneCall;
use HelloSquare\Addons\Phone\Models\PhoneExtension;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Records every call and what it means for the order (D-057).
 *
 * The browser phone reports each step (started, answered, ended). The server stamps the time
 * itself, so talk time cannot be faked from the browser. When an outgoing call about an order
 * ends, the order gets one more confirmation attempt and a call note, exactly like the manual
 * "Log call" buttons; an unreached customer moves a Pending order to "Call not received".
 * Orders that EcomDrive manages only get the note and the count: their status belongs to EcomDrive.
 */
class CallLog
{
    /** Calls to the same number within this window are one incoming call ringing on several phones. */
    public const RING_WINDOW_SECONDS = 120;

    /** An unanswered call the agent stopped after ringing this long counts as "No answer". */
    public const NO_ANSWER_AFTER_SECONDS = 15;

    /** Longest believable call; protects reports from a phone left "in call" overnight. */
    public const MAX_TALK_SECONDS = 4 * 3600;

    public function __construct(private readonly OrderStatusService $statuses, private readonly OrderSync $orderSync) {}

    /** Store numbers like orders do (01XXXXXXXXX); other numbers keep their digits (and a leading +). */
    public static function cleanNumber(string $raw): ?string
    {
        if ($bd = Phone::normalize($raw)) {
            return $bd;
        }
        $digits = preg_replace('/[^\d+]/', '', $raw) ?? '';
        $digits = ltrim(substr($digits, 0, 1) === '+' ? '+'.str_replace('+', '', substr($digits, 1)) : str_replace('+', '', $digits));

        return strlen($digits) >= 3 && strlen($digits) <= 20 ? $digits : null;
    }

    /**
     * A call starts: an agent dials out, or a call rings in on an agent's browser phone.
     * Ringing legs of one incoming call (several agents' phones) are merged into one call.
     */
    public function start(User $user, CallDirection $direction, string $number, ?int $orderId = null): PhoneCall
    {
        $phone = self::cleanNumber($number) ?? throw new \InvalidArgumentException('Invalid phone number.');
        $line = PhoneExtension::query()->where('user_id', $user->id)->first();

        return DB::transaction(function () use ($user, $direction, $phone, $orderId, $line) {
            if ($direction === CallDirection::Incoming) {
                $leg = PhoneCall::query()->lockForUpdate()
                    ->where('direction', CallDirection::Incoming->value)
                    ->where('phone', $phone)
                    ->whereIn('status', [CallStatus::Ringing->value, CallStatus::Missed->value])
                    ->whereNull('answered_at')
                    ->where('started_at', '>=', now()->subSeconds(self::RING_WINDOW_SECONDS))
                    ->latest('started_at')->first();
                if ($leg) {
                    return $leg;
                }
            }

            $order = $this->orderFor($user, $direction, $phone, $orderId);
            $call = PhoneCall::query()->create([
                'uuid' => (string) Str::uuid(),
                'direction' => $direction,
                'status' => CallStatus::Ringing,
                'phone' => $phone,
                // An incoming call belongs to whoever answers it; until then nobody.
                'user_id' => $direction === CallDirection::Outgoing ? $user->id : null,
                'extension' => $direction === CallDirection::Outgoing ? $line?->extension : null,
                'connection' => $line?->connection,
                'customer_id' => $order->customer_id ?? Customer::query()->where('phone', $phone)->value('id'),
                'order_id' => $order?->id,
                'source' => 'browser',
                'started_at' => now(),
            ]);

            if ($direction === CallDirection::Outgoing) {
                // Calling a number back clears its missed calls from the "call back" list.
                PhoneCall::query()->awaitingCallback()->where('phone', $phone)->update(['called_back_by_id' => $call->id]);
            }

            return $call;
        });
    }

    /** The customer (outgoing) or the agent (incoming) picked up. */
    public function answered(PhoneCall $call, User $user): PhoneCall
    {
        return DB::transaction(function () use ($call, $user) {
            $call = PhoneCall::query()->lockForUpdate()->findOrFail($call->id);
            if ($call->answered_at) {
                return $call;
            }
            // A ringing leg reported as missed by one phone can still be answered on another.
            $stillRinging = $call->status === CallStatus::Ringing
                || ($call->status === CallStatus::Missed && $call->started_at->gte(now()->subSeconds(self::RING_WINDOW_SECONDS)));
            if (! $stillRinging) {
                return $call;
            }

            $call->forceFill([
                'status' => CallStatus::Answered,
                'answered_at' => now(),
                'ended_at' => null,
                'end_reason' => null,
                'user_id' => $call->user_id ?? $user->id,
                'extension' => $call->extension ?? PhoneExtension::query()->where('user_id', $user->id)->value('extension'),
            ])->save();

            return $call;
        });
    }

    /**
     * The call is over. $reason comes from the browser phone: hangup, no_answer, busy, failed,
     * cancelled, rejected or missed. Ending twice changes nothing.
     */
    public function ended(PhoneCall $call, User $user, string $reason): PhoneCall
    {
        $finished = DB::transaction(function () use ($call, $reason) {
            $call = PhoneCall::query()->lockForUpdate()->findOrFail($call->id);
            if ($call->ended_at) {
                return null;
            }
            $now = now();

            if ($call->answered_at) {
                $status = CallStatus::Answered;
                $talk = min(self::MAX_TALK_SECONDS, max(0, (int) $call->answered_at->diffInSeconds($now)));
            } else {
                $talk = 0;
                $rang = (int) $call->started_at->diffInSeconds($now);
                $status = $call->direction === CallDirection::Incoming
                    ? CallStatus::Missed
                    : match ($reason) {
                        'busy', 'rejected' => CallStatus::Busy,
                        'failed' => CallStatus::Failed,
                        'no_answer' => CallStatus::NoAnswer,
                        default => $rang >= self::NO_ANSWER_AFTER_SECONDS ? CallStatus::NoAnswer : CallStatus::Cancelled,
                    };
            }

            $call->forceFill([
                'status' => $status,
                'ended_at' => $now,
                'talk_seconds' => $talk,
                'end_reason' => Str::limit(preg_replace('/[^a-z_]/', '', $reason) ?? '', 60, ''),
            ])->save();

            return $call;
        });

        if ($finished === null) {
            return $call->refresh();
        }
        $this->noteOnOrder($finished, $user);

        return $finished;
    }

    /** Link the order staff called about (they must be allowed to see orders), or for an incoming call the customer's latest open order. */
    private function orderFor(User $user, CallDirection $direction, string $phone, ?int $orderId): ?Order
    {
        if (! $user->can(P::ManageOrders->value)) {
            return null;
        }
        if ($orderId) {
            return Order::query()->find($orderId);
        }
        if ($direction === CallDirection::Incoming) {
            return Order::query()->where('shipping_phone', $phone)
                ->where('placed_at', '>=', now()->subDays(60))
                ->latest('placed_at')->get()
                ->first(fn (Order $o) => ! $o->status->isFinal());
        }

        return null;
    }

    /** One more confirmation attempt + a call note, and "Call not received" for an unreached Pending order. */
    private function noteOnOrder(PhoneCall $call, User $user): void
    {
        if ($call->direction !== CallDirection::Outgoing || ! $call->order_id || $call->status === CallStatus::Cancelled) {
            return;
        }
        $order = Order::query()->find($call->order_id);
        if (! $order) {
            return;
        }

        $order->forceFill([
            'confirmation_attempts' => $order->confirmation_attempts + 1,
            'last_contacted_at' => $call->ended_at ?? now(),
        ])->save();

        $what = $call->status === CallStatus::Answered
            ? 'Call answered · '.$call->talkTime()
            : $call->status->label();
        OrderNote::query()->create([
            'order_id' => $order->id,
            'user_id' => $call->user_id,
            'type' => 'call',
            'body' => $what.' (attempt '.$order->confirmation_attempts.', office phone)',
        ]);

        if ($call->status->isUnreached() && $order->status === OrderStatus::Pending
            && $user->can(P::UpdateOrderStatus->value) && ! $this->orderSync->manages($order)) {
            $this->statuses->transition($order, OrderStatus::NoAnswer, $user, 'Office phone: '.$call->status->label());
        }
    }

    /**
     * A call record pushed by the PBX itself (calls from desk phones and mobile apps too, and the
     * recording link). Matches the browser phone's own record of the same call when there is one.
     *
     * @param  array{call_id: string, hs_call_id?: ?string, direction: string, number: string, extension?: ?string, status: string, started_at: string, answered_at?: ?string, ended_at?: ?string, talk_seconds?: ?int, recording_url?: ?string}  $r
     */
    public function recordFromPbx(array $r): PhoneCall
    {
        $direction = CallDirection::from($r['direction']);
        $phone = self::cleanNumber($r['number']) ?? throw new \InvalidArgumentException('Invalid phone number.');
        $started = Carbon::parse($r['started_at']);
        $answered = ! empty($r['answered_at']) ? Carbon::parse($r['answered_at']) : null;
        $ended = ! empty($r['ended_at']) ? Carbon::parse($r['ended_at']) : null;
        $extension = $r['extension'] ?? null;
        $user = $extension ? PhoneExtension::query()->where('connection', Connection::Pbx->value)->where('extension', $extension)->value('user_id') : null;
        $status = CallStatus::tryFrom($r['status']) ?? ($answered ? CallStatus::Answered : ($direction === CallDirection::Incoming ? CallStatus::Missed : CallStatus::NoAnswer));
        $talk = $r['talk_seconds'] ?? ($answered && $ended ? (int) $answered->diffInSeconds($ended) : 0);

        return DB::transaction(function () use ($r, $direction, $phone, $started, $answered, $ended, $extension, $user, $status, $talk) {
            // Exact match: the browser phone sends our call id in the X-HS-Call-Id SIP header.
            $call = PhoneCall::query()->lockForUpdate()->where('pbx_call_id', $r['call_id'])->first()
                ?? (! empty($r['hs_call_id']) && Str::isUuid($r['hs_call_id'])
                    ? PhoneCall::query()->lockForUpdate()->where('uuid', $r['hs_call_id'])->whereNull('pbx_call_id')->first() : null)
                ?? PhoneCall::query()->lockForUpdate()
                    ->whereNull('pbx_call_id')
                    ->where('direction', $direction->value)
                    ->where('phone', $phone)
                    ->whereBetween('started_at', [$started->copy()->subSeconds(90), $started->copy()->addSeconds(90)])
                    ->when($extension && $direction === CallDirection::Outgoing, fn ($q) => $q->where('extension', $extension))
                    ->get()
                    ->sortBy(fn (PhoneCall $c) => abs($c->started_at->diffInSeconds($started, false)))
                    ->first();

            $values = [
                'pbx_call_id' => $r['call_id'],
                'recording_url' => $r['recording_url'] ?? null,
            ];
            if (! $call) {
                return PhoneCall::query()->create($values + [
                    'uuid' => (string) Str::uuid(),
                    'direction' => $direction,
                    'status' => $status,
                    'phone' => $phone,
                    'user_id' => $user,
                    'extension' => $extension,
                    'connection' => Connection::Pbx,
                    'customer_id' => Customer::query()->where('phone', $phone)->value('id'),
                    'source' => 'pbx',
                    'started_at' => $started,
                    'answered_at' => $answered,
                    'ended_at' => $ended ?? $started,
                    'talk_seconds' => min(self::MAX_TALK_SECONDS, max(0, (int) $talk)),
                ]);
            }

            // The PBX's own talk time is the most accurate; keep what the browser saw otherwise.
            if ($call->ended_at && $answered && $talk > 0) {
                $values['talk_seconds'] = min(self::MAX_TALK_SECONDS, (int) $talk);
            }
            $call->forceFill(array_filter($values, fn ($v) => $v !== null))->save();

            return $call;
        });
    }
}
