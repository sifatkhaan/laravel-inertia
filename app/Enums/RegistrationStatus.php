<?php

namespace App\Enums;

enum RegistrationStatus: string
{
    case Due = 'due';
    case Paid = 'paid';
    case Waived = 'waived';
    case Discounted = 'discounted';
    case Expired = 'expired';
}
