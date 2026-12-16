<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Facades;

use AsimCreative\Otp\OtpService;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \AsimCreative\Otp\GeneratedOtp generate(string $identifier, string $purpose = 'default', ?int $length = null, ?\AsimCreative\Otp\CodeType $type = null, ?int $expiryMinutes = null)
 * @method static bool verify(string $identifier, string $code, string $purpose = 'default')
 * @method static \AsimCreative\Otp\VerificationResult check(string $identifier, string $code, string $purpose = 'default')
 * @method static int invalidate(string $identifier, string $purpose = 'default')
 * @method static bool isLocked(string $identifier, string $purpose = 'default')
 * @method static void clearRateLimit(string $identifier, string $purpose = 'default')
 * @method static int prune(int $olderThanHours = 24)
 *
 * @see OtpService
 */
final class Otp extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return OtpService::class;
    }
}
