<?php

namespace HelloSquare\Addons\Phone\Enums;

/**
 * How a call ended. "ringing" is the only open state; the rest are final.
 * Missed = an incoming call nobody answered. No answer / busy = the customer did not pick up.
 */
enum CallStatus: string
{
    case Ringing = 'ringing';
    case Answered = 'answered';
    case NoAnswer = 'no_answer';
    case Busy = 'busy';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Missed = 'missed';

    public function label(): string
    {
        return match ($this) {
            self::Ringing => 'Ringing',
            self::Answered => 'Answered',
            self::NoAnswer => 'No answer',
            self::Busy => 'Busy',
            self::Failed => 'Failed',
            self::Cancelled => 'Cancelled',
            self::Missed => 'Missed',
        };
    }

    public function chipClass(): string
    {
        return match ($this) {
            self::Ringing => 'c-info',
            self::Answered => 'c-delivered',
            self::NoAnswer, self::Busy => 'c-pending',
            self::Failed, self::Missed => 'c-failed',
            self::Cancelled => 'c-draft',
        };
    }

    public function isFinal(): bool
    {
        return $this !== self::Ringing;
    }

    /** The customer could not be reached: counts as an unanswered confirmation call. */
    public function isUnreached(): bool
    {
        return in_array($this, [self::NoAnswer, self::Busy, self::Failed], true);
    }
}
