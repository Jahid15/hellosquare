<?php

use App\Models\User;
use HelloSquare\Addons\Phone\Enums\Connection;
use HelloSquare\Addons\Phone\Livewire\Calls;
use HelloSquare\Addons\Phone\Livewire\PhoneSettings;
use HelloSquare\Addons\Phone\Models\PhoneCall;
use HelloSquare\Addons\Phone\Models\PhoneExtension;
use HelloSquare\Addons\Phone\PhonePermission;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

const WEBM = "\x1A\x45\xDF\xA3";

beforeEach(function () {
    Storage::fake('local');
    settings()->set('phone.enabled', true);
    settings()->set('phone.driver', 'sip');
    settings()->set('phone.ip_ws_server', 'wss://shop.example.com/phone-bridge');
    settings()->set('phone.ip_sip_domain', 'sip.voip.example.com');
    settings()->set('phone.ws_server', 'wss://pbx.example.com:8089/ws');
    settings()->set('phone.sip_domain', 'pbx.example.com');
});

function caller(string $connection, string $number, string ...$more): User
{
    $user = staff();
    $user->givePermissionTo([PhonePermission::USE, ...$more]);
    PhoneExtension::query()->create(['user_id' => $user->id, 'connection' => $connection, 'extension' => $number, 'sip_username' => $number, 'sip_password' => 'pw-'.$number]);

    return $user;
}

function phoneManager(): User
{
    $user = staff();
    $user->givePermissionTo([PhonePermission::MANAGE, PhonePermission::VIEW_ALL]);

    return $user;
}

/** An answered call of this person, as the browser phone makes it. */
function answeredCall(User $user): PhoneCall
{
    $uuid = test()->actingAs($user)->postJson(route('admin.phone.start'), ['direction' => 'out', 'number' => '01712345678'])->assertOk()->json('call');
    test()->postJson(route('admin.phone.answered', $uuid))->assertOk();

    return PhoneCall::query()->where('uuid', $uuid)->firstOrFail();
}

function sendPart(PhoneCall $call, int $part, string $bytes)
{
    return test()->call('POST', route('admin.phone.record', $call).'?part='.$part, server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/octet-stream'], content: $bytes);
}

function recordedCall(User $user, int $daysAgo = 0): PhoneCall
{
    $uuid = (string) Str::uuid();
    Storage::disk('local')->put($path = 'call-recordings/2026/01/'.$uuid.'.webm', WEBM.'sound');

    return PhoneCall::query()->create(['uuid' => $uuid, 'direction' => 'out', 'status' => 'answered', 'phone' => '01711111111', 'user_id' => $user->id, 'started_at' => now()->subDays($daysAgo), 'answered_at' => now()->subDays($daysAgo), 'ended_at' => now()->subDays($daysAgo), 'talk_seconds' => 10, 'recording_path' => $path, 'recording_parts' => 1, 'recording_bytes' => 9]);
}

it('lets an IP number and a PBX work side by side, each line on its own way', function () {
    $ip = caller('ip', '09600000000');
    $pbx = caller('pbx', '102');

    $this->actingAs($ip)->getJson(route('admin.phone.config'))->assertOk()
        ->assertJson(['connection' => 'ip', 'wsServer' => 'wss://shop.example.com/phone-bridge', 'sipUri' => 'sip:09600000000@sip.voip.example.com']);
    $this->actingAs($pbx)->getJson(route('admin.phone.config'))->assertOk()
        ->assertJson(['connection' => 'pbx', 'wsServer' => 'wss://pbx.example.com:8089/ws', 'sipUri' => 'sip:102@pbx.example.com']);

    // Taking one away leaves the other alone.
    settings()->set('phone.ip_ws_server', null);
    $this->actingAs($ip)->getJson(route('admin.phone.config'))->assertJson(['enabled' => false]);
    $this->actingAs($pbx)->getJson(route('admin.phone.config'))->assertJson(['enabled' => true]);
    expect(answeredCall($pbx)->connection)->toBe(Connection::Pbx);
});

it('saves each way on its own, refuses a half-filled one, and shares an IP number but not an extension', function () {
    [$a, $b, $c] = [staff(), staff(), staff()];
    $page = Livewire::actingAs(phoneManager())->test(PhoneSettings::class)
        ->assertSee('must run on a server in Bangladesh')->assertSee('Tested with registercamp.com only.')->assertSee('What you need from the company')
        ->set('ipServer', '')->call('save')->assertHasErrors('ipServer')
        ->set('ipDomain', '')->call('save')->assertHasNoErrors()
        ->set('wsServer', '')->set('sipDomain', '')->call('save')->assertHasErrors('enabled')
        ->set('ipServer', 'wss://shop.example.com/bridge')->set('ipDomain', 'sip:sip2.example.com')->call('save')->assertHasNoErrors();
    expect(settings('phone.ip_sip_domain'))->toBe('sip2.example.com')->and(settings('phone.ws_server'))->toBeNull();

    foreach ([$a, $b] as $user) {
        $page->call('editLine')->assertSet('lineConnection', 'ip')->set('lineUser', (string) $user->id)->set('lineExtension', '09600000000')->set('linePassword', 'x')
            ->call('saveLine')->assertHasNoErrors();
    }
    $page->call('editLine')->set('lineUser', (string) $c->id)->set('lineExtension', 'abc')->set('linePassword', 'x')->call('saveLine')->assertHasErrors('lineExtension');
    expect(PhoneExtension::query()->where('extension', '09600000000')->count())->toBe(2);
});

it('records from the next call once switched on, and stops with the next call once switched off', function () {
    $user = caller('ip', '09600000000');
    $answer = fn () => $this->actingAs($user)->postJson(route('admin.phone.answered', $this->postJson(route('admin.phone.start'), ['direction' => 'out', 'number' => '01712345678'])->json('call')))->json('record');

    expect($answer())->toBeFalse();
    sendPart(answeredCall($user), 0, WEBM)->assertForbidden();

    settings()->set('phone.record', true);
    expect($answer())->toBeTrue();
    settings()->set('phone.record', false);
    expect($answer())->toBeFalse();
});

it('builds the recording from its parts, in order, and only for the person on the call', function () {
    settings()->set('phone.record', true);
    $user = caller('pbx', '101');
    $other = caller('pbx', '102');
    $call = answeredCall($user);

    sendPart($call, 0, '<?php echo 1;')->assertStatus(409); // not a sound file
    sendPart($call, 0, WEBM.'one')->assertOk();
    sendPart($call, 0, WEBM.'one')->assertOk(); // sent again after a lost answer
    sendPart($call, 2, 'three')->assertStatus(409);
    $this->actingAs($other);
    sendPart($call, 1, 'bad')->assertForbidden();
    $this->actingAs($user);
    sendPart($call, 1, 'two')->assertOk();

    $call->refresh();
    expect(Storage::disk('local')->get($call->recording_path))->toBe(WEBM.'onetwo')->and($call->recording_bytes)->toBe(10);

    $this->postJson(route('admin.phone.ended', $call), ['reason' => 'hangup'])->assertOk();
    sendPart($call, 2, 'end')->assertOk();
    $this->travel(10)->minutes();
    sendPart($call, 3, 'late')->assertStatus(409);

    $this->get(route('admin.calls.recording', $call))->assertOk()->assertHeader('Content-Type', 'audio/webm');
    $this->actingAs($other)->get(route('admin.calls.recording', $call))->assertForbidden();
});

it('deletes ticked recordings or all of them, only for people who manage the phone', function () {
    $user = caller('ip', '09600000000', PhonePermission::VIEW_ALL);
    $calls = collect(range(1, 12))->map(fn ($i) => recordedCall($user, $i));

    Livewire::actingAs($user)->test(Calls::class)->call('setTab', 'recorded')->assertDontSee('Select all on this page')
        ->set('selected', [$calls[0]->id])->call('deleteRecordings')->assertForbidden();

    $page = Livewire::actingAs(phoneManager())->test(Calls::class)->call('deleteRecordings')
        ->call('setTab', 'recorded')->assertSee('12 recordings')
        ->set('selected', [$calls[0]->id])->call('deleteRecordings');
    Storage::disk('local')->assertMissing($calls[0]->recording_path);
    expect(PhoneCall::query()->whereNotNull('recording_path')->count())->toBe(11);

    $page->call('togglePage')->assertSee('10 selected')->assertSee('Select all 11')->set('selectAll', true)->assertSee('All 11 selected')->call('deleteRecordings');
    expect(PhoneCall::query()->whereNotNull('recording_path')->count())->toBe(0)
        ->and(PhoneCall::query()->count())->toBe(12)
        ->and(Storage::disk('local')->allFiles('call-recordings'))->toBe([]);
});

it('removes recordings older than the chosen time every night', function () {
    $user = caller('ip', '09600000000');
    $old = recordedCall($user, 40);
    $new = recordedCall($user, 10);

    settings()->set('phone.record_days', 0);
    $this->artisan('phone:prune-recordings')->assertSuccessful();
    Storage::disk('local')->assertExists($old->recording_path);

    settings()->set('phone.record_days', 30);
    $this->artisan('phone:prune-recordings')->assertSuccessful();
    Storage::disk('local')->assertMissing($old->recording_path)->assertExists($new->recording_path);
});
