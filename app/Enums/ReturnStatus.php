<?php

namespace App\Enums;

/**
 * requested → approved (the artwork is coming back) → received → refunded,
 * or requested/approved → rejected. "received" is also where a return lands when
 * the team refunds without needing the artwork back.
 */
enum ReturnStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Received = 'received';
    case Refunded = 'refunded';
    case Rejected = 'rejected';

    /** @return list<string> */
    public static function open(): array
    {
        return [self::Requested->value, self::Approved->value, self::Received->value];
    }
}
