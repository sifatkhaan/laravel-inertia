<?php

namespace App\Enums;

enum ArtistStatus: string
{
    case Draft = 'draft';
    case PendingPayment = 'pending_payment';
    case PendingReview = 'pending_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Suspended = 'suspended';
}
