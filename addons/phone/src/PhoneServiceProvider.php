<?php

namespace HelloSquare\Addons\Phone;

use App\Addons\AddonServiceProvider;
use App\Domain\Access\AddonPermission;
use App\Domain\Access\Role;
use App\Models\User;
use HelloSquare\Addons\Phone\Livewire\Calls;
use HelloSquare\Addons\Phone\Livewire\PhoneSettings;
use HelloSquare\Addons\Phone\Models\PhoneCall;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;

/**
 * Office phone (PBX): a browser phone for any WebRTC PBX, every call saved on the order.
 * Plugs into the core through Hooks: permissions, sidebar items, the admin page end (the phone
 * widget) and the order page (calls about the order).
 */
final class PhoneServiceProvider extends AddonServiceProvider
{
    protected string $slug = 'phone';

    public function register(): void
    {
        $this->app->singleton(Telephony::class);
    }

    public function boot(): void
    {
        $this->bootAddon();

        Livewire::component('phone.calls', Calls::class);
        Livewire::component('phone.settings', PhoneSettings::class);

        Artisan::command('phone:prune-recordings', fn (Recordings $recordings) => $this->info($recordings->prune().' old recordings removed.'))
            ->purpose('Remove call recordings older than the owner wants to keep');
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('phone:prune-recordings')->dailyAt('04:20')->withoutOverlapping());

        $hooks = $this->hooks();
        $hooks->permission(new AddonPermission(PhonePermission::USE, 'Make and answer calls with the office phone (PBX)', 'Phone calls', [Role::Admin, Role::Manager, Role::Sales]));
        $hooks->permission(new AddonPermission(PhonePermission::VIEW_ALL, 'See every staff member\'s calls and recordings (others see only their own)', 'Phone calls', [Role::Admin, Role::Manager]));
        $hooks->permission(new AddonPermission(PhonePermission::MANAGE, 'Manage the office phone (PBX) settings and staff lines', 'Settings & integrations', [Role::Admin]));

        // Calls shows once the phone is switched on, for staff who use it or see all calls.
        $hooks->menuItem(null, ['label' => 'Calls', 'icon' => 'phone', 'route' => 'admin.calls.index', 'show' => fn () => (bool) settings('phone.enabled', false)
            && (auth()->user()?->can(PhonePermission::USE) || auth()->user()?->can(PhonePermission::VIEW_ALL))], after: 'Orders');
        $hooks->menuItem('Settings', ['label' => 'Phone', 'route' => 'admin.settings.phone', 'can' => PhonePermission::MANAGE], after: 'Telegram');

        if (method_exists($hooks, 'microphone')) { // HelloSquare 1.3.0 and older do not have it; calls need a newer version
            $hooks->microphone(fn (): bool => ($user = auth()->user()) instanceof User && app(Telephony::class)->canUse($user));
        }
        $hooks->slot('admin.body.end', 'phone::widget');
        $hooks->slot('order.show.calls', 'phone::order-calls', function (array $data): array {
            $user = auth()->user();
            $order = $data['order'];
            $sees = $user && ($user->can(PhonePermission::USE) || $user->can(PhonePermission::VIEW_ALL));

            return [
                'seesAllCalls' => (bool) $user?->can(PhonePermission::VIEW_ALL),
                'phoneCalls' => $sees
                    ? PhoneCall::query()->with('user:id,name')
                        ->where(fn ($q) => $q->where('order_id', $order->id)->orWhere(fn ($q) => $q->where('phone', $order->shipping_phone)->where('started_at', '>=', $order->placed_at)))
                        ->latest('started_at')->limit(6)->get()
                    : collect(),
            ];
        });
    }
}
