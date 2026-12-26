<?php

namespace HelloSquare\Addons\Phone;

use HelloSquare\Addons\Phone\Models\PhoneCall;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Call recordings made by the browser phone. Both voices are mixed in the staff member's browser and sent
 * here in small parts during the call, so closing the browser loses only the last few seconds. Files are
 * kept on the private disk (never a public link) and removed after the number of days the owner chose.
 */
class Recordings
{
    public const DISK = 'local';

    public const FOLDER = 'call-recordings';

    /** Days to keep => label; 0 keeps everything. */
    public const KEEP = [30 => '30 days', 90 => '90 days', 180 => '6 months', 365 => '1 year', 0 => 'Until I delete them'];

    public const MAX_PART_BYTES = 2 * 1024 * 1024;

    private const MAX_FILE_BYTES = 100 * 1024 * 1024;

    /** The last part arrives just after the call ends. */
    private const LATE_MINUTES = 5;

    public static function enabled(): bool
    {
        return (bool) settings('phone.record', false);
    }

    public static function keepDays(): int
    {
        return (int) settings('phone.record_days', 90);
    }

    /** Add the next part. A part sent twice is ignored; a part out of order or for a finished call is refused. */
    public function append(PhoneCall $call, int $part, string $bytes): bool
    {
        return DB::transaction(function () use ($call, $part, $bytes) {
            $call = PhoneCall::query()->lockForUpdate()->findOrFail($call->id);
            if ($part < $call->recording_parts) {
                return true;
            }
            if ($part !== $call->recording_parts || ! $call->answered_at || $call->ended_at?->lt(now()->subMinutes(self::LATE_MINUTES))) {
                return false;
            }

            $disk = Storage::disk(self::DISK);
            $path = $call->recording_path;
            if ($part === 0) {
                $type = self::typeOf($bytes);
                if ($type === null) {
                    return false;
                }
                $path = self::FOLDER.'/'.$call->started_at->format('Y/m').'/'.$call->uuid.'.'.$type;
                $disk->put($path, '');
            } elseif ($path === null || $call->recording_bytes + strlen($bytes) > self::MAX_FILE_BYTES) { // deleted meanwhile, or too long
                return false;
            }
            if (file_put_contents($disk->path($path), $bytes, FILE_APPEND) !== strlen($bytes)) {
                return false; // the disk is full: the browser tries again
            }
            $call->forceFill(['recording_path' => $path, 'recording_parts' => $part + 1, 'recording_bytes' => $call->recording_bytes + strlen($bytes)])->save();

            return true;
        });
    }

    /** Where the file is, or null when there is none. */
    public function file(PhoneCall $call): ?string
    {
        return $call->recording_path && Storage::disk(self::DISK)->exists($call->recording_path)
            ? Storage::disk(self::DISK)->path($call->recording_path)
            : null;
    }

    /**
     * Delete the recordings of these calls for good. The calls themselves stay in the history; a call that is
     * still going on is left alone.
     *
     * @param  Builder<PhoneCall>  $calls
     */
    public function delete(Builder $calls): int
    {
        $removed = 0;
        $calls->clone()->reorder()->whereNotNull('recording_path')->whereNotNull('ended_at')
            ->chunkById(200, function ($chunk) use (&$removed) {
                foreach ($chunk as $call) {
                    Storage::disk(self::DISK)->delete($call->recording_path);
                    $call->forceFill(['recording_path' => null, 'recording_bytes' => 0])->save();
                    $removed++;
                }
            });

        return $removed;
    }

    /** @return array{files: int, size: string} */
    public static function usage(): array
    {
        $calls = PhoneCall::query()->whereNotNull('recording_path');

        return ['files' => $calls->count(), 'size' => number_format((int) $calls->sum('recording_bytes') / 1048576, 1).' MB'];
    }

    /** Remove recordings older than the owner wants to keep. */
    public function prune(): int
    {
        $days = self::keepDays();
        if ($days <= 0) {
            return 0;
        }

        return $this->delete(PhoneCall::query()->where('started_at', '<', now()->subDays($days)));
    }

    /** Only real sound files from a browser recorder: WebM (Chrome, Edge, Firefox) or MP4 (Safari). */
    private static function typeOf(string $bytes): ?string
    {
        return match (true) {
            str_starts_with($bytes, "\x1A\x45\xDF\xA3") => 'webm',
            substr($bytes, 4, 4) === 'ftyp' => 'm4a',
            default => null,
        };
    }
}
