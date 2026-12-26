<?php

namespace HelloSquare\Addons\Phone\Livewire;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Models\User;
use HelloSquare\Addons\Phone\CallLog;
use HelloSquare\Addons\Phone\Enums\CallDirection;
use HelloSquare\Addons\Phone\Enums\CallStatus;
use HelloSquare\Addons\Phone\Models\PhoneCall;
use HelloSquare\Addons\Phone\PhonePermission;
use HelloSquare\Addons\Phone\Recordings;
use HelloSquare\Addons\Phone\Telephony;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Call history (D-057): totals, every call with its result, talk time and recording, and the
 * missed calls still waiting for a call back. Staff see their own calls; "see every staff
 * member's calls" sees everyone's (and missed incoming calls, which belong to the whole team).
 */
#[Layout('layouts::admin')]
#[Title('Calls')]
class Calls extends Component
{
    use WithPagination;

    public const RANGES = ['today' => 'Today', 'yesterday' => 'Yesterday', '7' => 'Last 7 days', '30' => 'Last 30 days', 'all' => 'All time'];

    public const TABS = ['all' => 'All calls', 'callback' => 'Missed — call back', 'in' => 'Incoming', 'out' => 'Outgoing', 'recorded' => 'Recordings'];

    #[Url(except: 'all')]
    public string $tab = 'all';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'today')]
    public string $range = 'today';

    #[Url(except: '')]
    public string $staff = '';

    #[Url(except: '')]
    public string $result = '';

    /** @var list<int|string> calls whose recording is ticked for deleting */
    public array $selected = [];

    /** Everything the Recordings tab finds, also on the other pages. */
    public bool $selectAll = false;

    public function mount(): void
    {
        $this->authorizeView();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'search', 'range', 'staff', 'result'], true)) {
            $this->resetPage();
            $this->reset('selected', 'selectAll');
        }
        if ($property === 'selected') {
            $this->selectAll = false;
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, self::TABS) ? $tab : 'all';
        $this->reset('selected', 'selectAll');
        $this->resetPage();
    }

    /** Take a missed call off the call-back list without calling (e.g. sorted out on WhatsApp). */
    public function markHandled(string $uuid): void
    {
        $this->authorizeView();
        $call = PhoneCall::query()->awaitingCallback()->where('uuid', $uuid)->firstOrFail();
        // The call itself stands in as "handled"; staff who see only their own calls may still clear team missed calls.
        $call->forceFill(['called_back_by_id' => $call->id])->save();
        $this->dispatch('hs-toast', message: 'Marked as handled.');
    }

    /** Tick every recording on this page, or untick all. */
    public function togglePage(): void
    {
        $ids = $this->tab === 'recorded' ? $this->query()->latest('started_at')->paginate(10)->pluck('id')->all() : [];
        $all = $ids !== [] && array_diff($ids, array_map('intval', $this->selected)) === [];
        $this->selected = $all ? [] : $ids;
        $this->selectAll = false;
    }

    /** Delete the ticked recordings for good. The calls stay in the history. */
    public function deleteRecordings(Recordings $recordings, AuditLogger $audit): void
    {
        $this->authorize(PhonePermission::MANAGE);
        if ($this->tab !== 'recorded' || (! $this->selectAll && $this->selected === [])) {
            return;
        }
        $calls = $this->query();
        if (! $this->selectAll) {
            $calls->whereIn('id', array_map('intval', $this->selected));
        }
        $removed = $recordings->delete($calls);
        $audit->log('calls.recordings_deleted', null, [], ['count' => $removed]);
        $this->reset('selected', 'selectAll');
        $this->resetPage();
        $this->dispatch('hs-toast', message: $removed === 1 ? '1 recording deleted.' : $removed.' recordings deleted.');
    }

    private function authorizeView(): void
    {
        $user = auth()->user();
        abort_unless($user->can(PhonePermission::USE) || $user->can(PhonePermission::VIEW_ALL), 403);
    }

    private function seesAll(): bool
    {
        return auth()->user()->can(PhonePermission::VIEW_ALL);
    }

    /**
     * Own calls, plus the team's missed incoming calls (nobody owns those yet).
     *
     * @return Builder<PhoneCall>
     */
    private function visible(): Builder
    {
        $q = PhoneCall::query();
        if (! $this->seesAll()) {
            $id = auth()->id();
            $q->where(fn ($w) => $w->where('user_id', $id)->orWhere(fn ($m) => $m->whereNull('user_id')->where('direction', CallDirection::Incoming->value)));
        }

        return $q;
    }

    /** @return array{0: ?Carbon, 1: ?Carbon} */
    private function period(): array
    {
        return match ($this->range) {
            'today' => [now()->startOfDay(), null],
            'yesterday' => [now()->subDay()->startOfDay(), now()->subDay()->endOfDay()],
            '7', '30' => [now()->subDays((int) $this->range - 1)->startOfDay(), null],
            default => [null, null],
        };
    }

    /**
     * @param  Builder<PhoneCall>  $q
     * @return Builder<PhoneCall>
     */
    private function inPeriod(Builder $q): Builder
    {
        [$start, $end] = $this->period();

        return $q->when($start, fn ($q) => $q->where('started_at', '>=', $start))
            ->when($end, fn ($q) => $q->where('started_at', '<=', $end))
            ->when($this->seesAll() && ctype_digit($this->staff), fn ($q) => $q->where('user_id', (int) $this->staff));
    }

    /** @return Builder<PhoneCall> */
    private function query(): Builder
    {
        $term = trim($this->search);
        $number = $term !== '' ? CallLog::cleanNumber($term) : null;
        $q = $this->visible();

        if ($this->tab === 'callback') {
            // Every missed call still waiting, whatever the date: nothing should drop off the list.
            $q->awaitingCallback();
        } elseif ($this->tab === 'recorded') {
            // Whatever the date, so old files can be found and deleted.
            $q->whereNotNull('recording_path')
                ->when($this->seesAll() && ctype_digit($this->staff), fn ($q) => $q->where('user_id', (int) $this->staff));
        } else {
            $this->inPeriod($q);
            $q->when(in_array($this->tab, ['in', 'out'], true), fn ($q) => $q->where('direction', $this->tab))
                ->when(CallStatus::tryFrom($this->result), fn ($q, $s) => $q->where('status', $s->value));
        }

        return $q->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
            ->where('phone', 'like', '%'.($number ?? preg_replace('/\D/', '', $term)).'%')
            ->orWhereHas('order', fn ($o) => $o->where('order_number', 'like', '%'.$term.'%'))
            ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', '%'.$term.'%'))));
    }

    public function render(Telephony $phone): View
    {
        $base = $this->inPeriod($this->visible());
        $finished = (clone $base)->whereNotNull('ended_at');
        $stats = [
            'total' => (clone $finished)->count(),
            'in' => (clone $finished)->where('direction', 'in')->count(),
            'out' => (clone $finished)->where('direction', 'out')->count(),
            'answered' => (clone $finished)->where('status', CallStatus::Answered->value)->count(),
            'missed' => (clone $finished)->where('status', CallStatus::Missed->value)->count(),
            'talk' => (int) (clone $finished)->sum('talk_seconds'),
        ];
        $user = auth()->user();

        return view('phone::calls', [
            'calls' => $this->query()->with(['user:id,name', 'order:id,order_number', 'customer:id,name'])->latest('started_at')->paginate(10),
            'stats' => $stats,
            'awaiting' => $this->visible()->awaitingCallback()->count(),
            'ranges' => self::RANGES,
            'tabs' => self::TABS,
            'results' => ['' => 'All'] + collect(CallStatus::cases())->reject(fn ($s) => $s === CallStatus::Ringing)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all(),
            'people' => $this->seesAll() ? User::query()->whereIn('id', PhoneCall::query()->select('user_id')->whereNotNull('user_id')->distinct())->orderBy('name')->get(['id', 'name']) : collect(),
            'seesAll' => $this->seesAll(),
            'showPhone' => $user->can(P::ViewCustomerPhone->value),
            'canCall' => $phone->canUse($user),
            'telephony' => $phone,
            'canDelete' => $user->can(PhonePermission::MANAGE),
            'usage' => $this->tab === 'recorded' && $this->seesAll() ? Recordings::usage() : null,
        ]);
    }
}
