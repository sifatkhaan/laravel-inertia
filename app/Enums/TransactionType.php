<?php

namespace App\Enums;

enum TransactionType: string
{
    case Sale = 'sale';
    case Commission = 'commission';
    case Refund = 'refund';
    case Payout = 'payout';
    case Adjustment = 'adjustment';
}
