<?php

namespace App\Enums;

enum PayoutStatus: string
{
    // Set up automatically for the artist's checked account; waits for their code, or for the time to pass.
    case Scheduled = 'scheduled';
    case Requested = 'requested';
    case Processing = 'processing';
    case Paid = 'paid';
    case Rejected = 'rejected';
    // The artist took the request back before it was sent (step 4.2).
    case Cancelled = 'cancelled';

    /** Still waiting to be sent: the money is set aside and no second request can be made. */
    public static function open(): array
    {
        return [self::Scheduled->value, self::Requested->value, self::Processing->value];
    }
}
