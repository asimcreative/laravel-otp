<?php

declare(strict_types=1);

namespace AsimCreative\Otp;

enum VerificationStatus: string
{
    case Verified = 'verified';
    case Invalid = 'invalid';
    case Expired = 'expired';
    case NotFound = 'not_found';
    case Locked = 'locked';
}
