<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Rules;

use AsimCreative\Otp\OtpService;
use AsimCreative\Otp\VerificationResult;
use AsimCreative\Otp\VerificationStatus;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates a submitted code:
 *
 *     $request->validate([
 *         'email' => ['required', 'email'],
 *         'code' => ['required', 'string', new ValidOtp($request->input('email'), 'login')],
 *     ]);
 *
 * A correct code is consumed by the rule, exactly like OtpService::verify().
 * Do not verify it a second time in the controller.
 */
final class ValidOtp implements ValidationRule
{
    private ?VerificationResult $result = null;

    private readonly ?string $identifier;

    /**
     * @param  mixed  $identifier  Usually raw request input, so anything that is not a string or integer
     *                             (such as the array from "email[]=x") just makes the code invalid.
     */
    public function __construct(
        mixed $identifier,
        private readonly string $purpose = OtpService::DEFAULT_PURPOSE,
    ) {
        $this->identifier = is_string($identifier) || is_int($identifier) ? (string) $identifier : null;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->identifier === null || trim($this->identifier) === '' || ! is_string($value) || trim($value) === '') {
            $fail('otp::validation.invalid')->translate();

            return;
        }

        $this->result = app(OtpService::class)->check($this->identifier, $value, $this->purpose);

        $key = match ($this->result->status) {
            VerificationStatus::Verified => null,
            VerificationStatus::Expired => 'otp::validation.expired',
            VerificationStatus::Locked => 'otp::validation.locked',
            VerificationStatus::Invalid, VerificationStatus::NotFound => 'otp::validation.invalid',
        };

        if ($key !== null) {
            $fail($key)->translate([
                'minutes' => (string) max(1, (int) ceil(($this->result->retryAfterSeconds ?? 60) / 60)),
                'attempts' => (string) ($this->result->attemptsRemaining ?? 0),
            ]);
        }
    }

    /**
     * The outcome of the last validation, e.g. to show remaining attempts.
     */
    public function result(): ?VerificationResult
    {
        return $this->result;
    }
}
