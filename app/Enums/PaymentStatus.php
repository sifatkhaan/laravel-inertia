<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Initiated = 'initiated';
    case Success = 'success';
    /** Online money that arrived but needs a person: flagged as risky, paid twice, or the wrong amount. */
    case Review = 'review';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
}
