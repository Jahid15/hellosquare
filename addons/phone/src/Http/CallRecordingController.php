<?php

namespace HelloSquare\Addons\Phone\Http;

use App\Domain\Access\AuditLogger;
use App\Http\Controllers\Controller;
use HelloSquare\Addons\Phone\Models\PhoneCall;
use HelloSquare\Addons\Phone\PhonePermission;
use HelloSquare\Addons\Phone\Recordings;
use HelloSquare\Addons\Phone\Telephony;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Saves the browser phone's recording and plays recordings back (our own file, or the PBX's link).
 * Staff hear their own calls; "see every staff member's calls" hears all. Every listen is written to
 * the audit log.
 */
class CallRecordingController extends Controller
{
    public function show(Request $request, PhoneCall $call, Telephony $phone, Recordings $recordings, AuditLogger $audit): Response
    {
        $user = $request->user();
        abort_unless($user->can(PhonePermission::VIEW_ALL) || $call->user_id === $user->id, 403);
        $file = $recordings->file($call);
        $url = $file ? null : $phone->recordingUrl($call);
        abort_if(! $file && ($url === null || ! preg_match('~^https?://~i', $url)), 404);

        // The player asks for a file in pieces; one listen is one line in the log.
        if (preg_match('/^bytes=[1-9]/', (string) $request->header('Range')) !== 1) {
            $audit->log('calls.recording_opened', $call, [], ['call' => $call->uuid]);
        }

        return $file
            ? response()->file($file, ['Content-Type' => str_ends_with($file, '.webm') ? 'audio/webm' : 'audio/mp4'])
            : redirect()->away((string) $url);
    }

    /** The next few seconds of a running call, from the browser of the staff member on it. */
    public function store(Request $request, PhoneCall $call, Telephony $phone, Recordings $recordings): JsonResponse
    {
        abort_unless($phone->canUse($request->user()) && $call->user_id === $request->user()->id, 403);
        abort_unless(Recordings::enabled(), 403, 'Call recording is off.');
        $part = $request->validate(['part' => ['required', 'integer', 'min:0', 'max:5000']])['part'];
        $bytes = (string) $request->getContent();
        abort_if($bytes === '' || strlen($bytes) > Recordings::MAX_PART_BYTES, 422, 'That recording part has the wrong size.');
        abort_unless($recordings->append($call, (int) $part, $bytes), 409, 'That recording part does not fit this call.');

        return response()->json(['ok' => true])->header('Cache-Control', 'private, no-store');
    }
}
