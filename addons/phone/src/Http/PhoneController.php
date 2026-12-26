<?php

namespace HelloSquare\Addons\Phone\Http;

use App\Domain\Access\Permission as P;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Http\Controllers\Controller;
use HelloSquare\Addons\Phone\CallLog;
use HelloSquare\Addons\Phone\Enums\CallDirection;
use HelloSquare\Addons\Phone\Models\PhoneCall;
use HelloSquare\Addons\Phone\Models\PhoneExtension;
use HelloSquare\Addons\Phone\Recordings;
use HelloSquare\Addons\Phone\Telephony;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The admin browser phone's own endpoints (D-057). Every route needs "use the office phone";
 * each action also checks the person has a working line. Call times are stamped here.
 */
class PhoneController extends Controller
{
    public function __construct(private readonly Telephony $phone) {}

    /** This staff member's sign-in details (their own SIP password: never cached, never logged). */
    public function config(Request $request): JsonResponse
    {
        $config = $this->phone->browserConfig($request->user());
        if (! $config) {
            return $this->private(['enabled' => false]);
        }
        PhoneExtension::query()->where('user_id', $request->user()->id)->update(['last_seen_at' => now()]);

        return $this->private(['enabled' => true] + $config->toArray());
    }

    public function start(Request $request, CallLog $log): JsonResponse
    {
        $this->ensureLine($request);
        $data = $request->validate([
            'direction' => ['required', Rule::enum(CallDirection::class)],
            'number' => ['required', 'string', 'max:40'],
            'order_id' => ['nullable', 'integer'],
        ]);
        if (CallLog::cleanNumber($data['number']) === null) {
            return response()->json(['message' => 'That is not a phone number.'], 422);
        }
        // Dialling a typed number (not a customer's) is the same right as seeing full numbers.
        $call = $log->start($request->user(), CallDirection::from($data['direction']), $data['number'], $data['order_id'] ?? null);

        return $this->private(['call' => $call->uuid]);
    }

    public function answered(Request $request, PhoneCall $call, CallLog $log): JsonResponse
    {
        $this->ensureLine($request);
        $this->ensureOwnLeg($request, $call);
        $log->answered($call, $request->user());

        // Asked at the start of every call, so switching recording on or off counts from the next call.
        return $this->private(['ok' => true, 'record' => Recordings::enabled()]);
    }

    public function ended(Request $request, PhoneCall $call, CallLog $log): JsonResponse
    {
        $this->ensureLine($request);
        $this->ensureOwnLeg($request, $call);
        $data = $request->validate(['reason' => ['required', 'string', Rule::in(['hangup', 'no_answer', 'busy', 'failed', 'cancelled', 'rejected', 'missed'])]]);
        $call = $log->ended($call, $request->user(), $data['reason']);

        return $this->private(['status' => $call->status->value, 'label' => $call->status->label(), 'talk' => $call->talkTime()]);
    }

    /** Who is calling: the customer, their latest orders and the last call, for the ringing screen. */
    public function lookup(Request $request): JsonResponse
    {
        $this->ensureLine($request);
        $number = CallLog::cleanNumber((string) $request->query('number', ''));
        if (! $number) {
            return $this->private(['known' => false]);
        }
        $user = $request->user();
        $customer = $user->can(P::ManageCustomers->value) ? Customer::query()->where('phone', $number)->first() : null;
        $orders = collect();
        $count = 0;
        if ($user->can(P::ManageOrders->value)) {
            $q = Order::query()->where('shipping_phone', $number);
            $count = (clone $q)->count();
            $orders = $q->latest('placed_at')->limit(3)->get(['id', 'order_number', 'status', 'total', 'shipping_name', 'placed_at']);
        }
        $last = PhoneCall::query()->with('user:id,name')->where('phone', $number)->whereNotNull('ended_at')->latest('started_at')->first();

        return $this->private([
            'known' => $customer !== null || $count > 0,
            'name' => $customer?->name ?: $orders->first()?->shipping_name,
            'customerUrl' => $customer ? route('admin.customers.show', $customer) : null,
            'number' => $user->can(P::ViewCustomerPhone->value) ? $number : Phone::mask($number),
            'ordersCount' => $count,
            'orders' => $orders->map(fn (Order $o) => [
                'id' => $o->id,
                'number' => $o->order_number,
                'url' => route('admin.orders.show', $o),
                'status' => $o->status->label(),
                'chip' => $o->status->chipClass(),
                'total' => Money::format($o->total),
                'when' => $o->placed_at->diffForHumans(),
                'open' => ! $o->status->isFinal(),
            ])->values(),
            'callsCount' => PhoneCall::query()->where('phone', $number)->count(),
            'lastCall' => $last ? [
                'when' => $last->started_at->diffForHumans(),
                'status' => $last->status->label(),
                'by' => $last->user?->name,
                'direction' => $last->direction->label(),
            ] : null,
        ]);
    }

    private function ensureLine(Request $request): void
    {
        abort_unless($this->phone->canUse($request->user()), 403, 'The office phone is not set up for you.');
    }

    /** Staff report only on their own calls, or on incoming calls still ringing for everyone. */
    private function ensureOwnLeg(Request $request, PhoneCall $call): void
    {
        $mine = $call->user_id === $request->user()->id;
        $sharedRing = $call->direction === CallDirection::Incoming && $call->answered_at === null;
        abort_unless($mine || $sharedRing, 403);
    }

    /** @param array<string, mixed> $data */
    private function private(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }
}
