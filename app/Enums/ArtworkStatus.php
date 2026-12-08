<?php

namespace App\Enums;

enum ArtworkStatus: string
{
    case Draft = 'draft';
    case Processing = 'processing';
    case PendingReview = 'pending_review';
    case ChangesRequested = 'changes_requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Archived = 'archived';
}
