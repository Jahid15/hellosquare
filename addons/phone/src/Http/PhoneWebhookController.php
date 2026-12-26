<?php

namespace HelloSquare\Addons\Phone\Http;

use App\Http\Controllers\Controller;
use HelloSquare\Addons\Phone\CallLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * POST /webhooks/phone/{token}: the PBX reports a finished call (D-057). The random {token}
 * (Settings → Phone shows the full address) authenticates the PBX. Repeats of the same
 * call_id update the same row, so the PBX may retry safely. See docs/guides/PHONE.md.
 */
class PhoneWebhookController extends Controller
{
    public function __invoke(Request $request, string $token, CallLog $log): JsonResponse
    {
        $expected = (string) settings('phone.webhook_token', '');
        if ($expected === '' || ! hash_equals($expected, $token)) {
            Log::warning('Phone webhook with wrong URL token', ['ip' => $request->ip()]);
            abort(404);
        }

        $data = $request->validate([
            'call_id' => ['required', 'string', 'max:191'],
            'hs_call_id' => ['nullable', 'string', 'max:64'],
            'direction' => ['required', Rule::in(['in', 'out', 'inbound', 'outbound', 'incoming', 'outgoing'])],
            'number' => ['required', 'string', 'max:40'],
            'extension' => ['nullable', 'string', 'max:32'],
            'status' => ['nullable', 'string', 'max:32'],
            'started_at' => ['required', 'date'],
            'answered_at' => ['nullable', 'date'],
            'ended_at' => ['nullable', 'date'],
            'talk_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'recording_url' => ['nullable', 'url:https,http', 'max:500'],
        ]);
        $data['direction'] = in_array($data['direction'], ['in', 'inbound', 'incoming'], true) ? 'in' : 'out';
        $data['status'] = self::status($data['status'] ?? null);

        if (CallLog::cleanNumber($data['number']) === null) {
            return response()->json(['message' => 'Unknown number format.'], 422);
        }
        $call = $log->recordFromPbx($data);

        return response()->json(['ok' => true, 'call' => $call->uuid]);
    }

    /** Asterisk CDR words (ANSWERED, NO ANSWER, BUSY, FAILED) and ours. */
    private static function status(?string $raw): string
    {
        $s = strtolower(str_replace([' ', '-'], '_', trim((string) $raw)));

        return match ($s) {
            'answered', 'answer', 'completed' => 'answered',
            'no_answer', 'noanswer' => 'no_answer',
            'busy' => 'busy',
            'failed', 'congestion', 'chanunavail' => 'failed',
            'cancelled', 'canceled', 'cancel' => 'cancelled',
            'missed', 'abandoned' => 'missed',
            default => '',
        };
    }
}
