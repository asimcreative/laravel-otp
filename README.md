# Laravel OTP: secure one-time passwords with hashed codes and rate limits

Laravel OTP is a free, open-source one-time password package for Laravel 12 and 13 that generates and verifies login and verification codes safely: codes are stored hashed, compared in constant time, used once, scoped to a purpose, and protected by attempt limits, lockouts and request rate limits. It is built by [Muhammad Asim Saleem](https://www.asimsaleem.dev).

[![CI](https://github.com/asimcreative/laravel-otp/actions/workflows/ci.yml/badge.svg)](https://github.com/asimcreative/laravel-otp/actions/workflows/ci.yml) [![Latest Version](https://img.shields.io/packagist/v/asimcreative/laravel-otp.svg)](https://packagist.org/packages/asimcreative/laravel-otp) [![Total Downloads](https://img.shields.io/packagist/dt/asimcreative/laravel-otp.svg)](https://packagist.org/packages/asimcreative/laravel-otp) [![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4.svg?style=flat-square&logo=php&logoColor=white)](https://www.php.net) [![Laravel](https://img.shields.io/badge/Laravel-12%20%7C%2013-FF2D20.svg?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com) [![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square)](LICENSE)

```bash
composer require asimcreative/laravel-otp
```

Most hand-rolled OTP code stores the code in plain text, compares it with `==`, lets it be reused, never limits guesses and happily accepts a password-reset code on the login screen. This package does the boring parts properly:

```php
use AsimCreative\Otp\Facades\Otp;

$otp = Otp::generate($user->email, 'login');      // "482913", valid for 10 minutes
$user->notify(new OtpNotification($otp));

Otp::verify($user->email, $request->code, 'login'); // true once, then false forever
```

## Features

- Numeric or alphanumeric codes, configurable length and expiry, drawn from `random_int()`.
- Stored **hashed** (HMAC-SHA256 keyed with your app key), never in plain text.
- Constant-time comparison with `hash_equals()`.
- Single use: a verified code is consumed atomically.
- Purpose scoping: a `login` code never works for `phone-verify`.
- Max wrong attempts per code, then a lockout for the identifier and purpose.
- Rate limit on how many codes an identifier can request, per window and per day.
- `OtpGenerated`, `OtpVerified` and `OtpFailed` events.
- `ValidOtp` validation rule with translatable messages.
- Example mail notification and an `otp:prune` command.

## Requirements

- PHP 8.2+
- Laravel 12 or 13
- `APP_KEY` set (or `OTP_HASH_KEY`)

## Installation

```bash
composer require asimcreative/laravel-otp
php artisan migrate
```

The service provider, the `Otp` facade and the migration are registered automatically. Publish what you want to customise:

```bash
php artisan vendor:publish --tag=otp-config
php artisan vendor:publish --tag=otp-migrations     # then set otp.load_migrations to false
php artisan vendor:publish --tag=otp-translations
```

## Storage: database table, not cache

Codes are stored in an `otp_codes` table. The cache was considered and rejected as the primary store because:

- attempt counting and single use need an atomic read-modify-write; the table uses a row lock (`SELECT ... FOR UPDATE`, taken before the lockout is read), an atomic `attempts = attempts + 1` and a conditional `UPDATE ... WHERE consumed_at IS NULL`, which most cache drivers cannot do;
- a `cache:clear` during a deploy would silently invalidate every outstanding code and, worse, reset every lockout;
- rows give you an audit trail of attempts and lockouts.

The cache is still used for the generation rate limit (Laravel's `RateLimiter`), where losing state only means a user can request a code a bit sooner. Keys are SHA-256 hashes, so e-mail addresses and phone numbers never appear in cache keys.

| Column | Purpose |
| --- | --- |
| `identifier` | e-mail, phone number, user id... (normalised: trimmed, lower-case) |
| `purpose` | `login`, `phone-verify`, `password-reset`... |
| `code_hash` | `HMAC-SHA256(key, purpose + identifier + code)` |
| `attempts` | wrong guesses for this code |
| `expires_at` | expiry time |
| `consumed_at` | set when verified, or when burned by a lockout |
| `locked_until` | set when `max_attempts` is reached |

## Configuration

`config/otp.php`, with `.env` overrides:

| Key | Env | Default | Meaning |
| --- | --- | --- | --- |
| `length` | `OTP_LENGTH` | `6` | 4 to 32 characters |
| `type` | `OTP_TYPE` | `numeric` | `numeric` or `alphanumeric` (no 0/O/1/I/L) |
| `expiry_minutes` | `OTP_EXPIRY_MINUTES` | `10` | |
| `max_attempts` | `OTP_MAX_ATTEMPTS` | `5` | wrong codes before lockout |
| `lockout_minutes` | `OTP_LOCKOUT_MINUTES` | `15` | |
| `rate_limit.max_codes` | `OTP_RATE_LIMIT_MAX` | `3` | codes per identifier and purpose... |
| `rate_limit.per_minutes` | `OTP_RATE_LIMIT_MINUTES` | `10` | ...in this window |
| `rate_limit.max_codes_per_day` | `OTP_RATE_LIMIT_DAILY_MAX` | `10` | codes per identifier and purpose in any 24 hours; `0` turns it off |
| `rate_limit.cache_store` | `OTP_RATE_LIMIT_STORE` | default | |
| `hash_key` | `OTP_HASH_KEY` | `APP_KEY` | rotating it invalidates outstanding codes |
| `connection` / `table` | `OTP_DB_CONNECTION` | default / `otp_codes` | |
| `normalize_identifiers` | | `true` | trim + lower-case identifiers |
| `load_migrations` | | `true` | |

## Usage

### Generate and send

```php
use AsimCreative\Otp\Exceptions\OtpLockedException;
use AsimCreative\Otp\Exceptions\OtpThrottledException;
use AsimCreative\Otp\Facades\Otp;
use AsimCreative\Otp\Notifications\OtpNotification;
use Illuminate\Support\Facades\Notification;

try {
    $otp = Otp::generate($request->email, 'login');
} catch (OtpThrottledException|OtpLockedException $e) {
    return back()->withErrors(['email' => $e->getMessage()]); // $e->retryAfterSeconds
}

Notification::route('mail', $request->email)->notify(new OtpNotification($otp));
```

`generate()` returns a `GeneratedOtp` with `code`, `identifier`, `purpose`, `expiresAt` and `expiresInMinutes()`. This is the only place the plain code exists. Generating a new code deletes the previous one for the same identifier and purpose.

Override the defaults per call:

```php
use AsimCreative\Otp\CodeType;

Otp::generate($phone, 'phone-verify', length: 4, expiryMinutes: 5);
Otp::generate($email, 'email-verify', length: 8, type: CodeType::Alphanumeric);
```

### Verify

```php
if (Otp::verify($request->email, $request->code, 'login')) {
    Auth::login(User::where('email', $request->email)->firstOrFail());
}
```

Need the reason? Use `check()`:

```php
$result = Otp::check($request->email, $request->code, 'login');

$result->successful();          // bool
$result->status;                // VerificationStatus::Verified|Invalid|Expired|NotFound|Locked
$result->attemptsRemaining;     // e.g. 2 after a wrong code
$result->retryAfterSeconds;     // set when locked
```

Input is normalised before comparing: spaces, dashes and invisible characters are removed, Arabic and Urdu digits become `0-9` and the input is upper-cased, so `482 913`, `abcd-23ef` and `۴۸۲۹۱۳` work.

### Validation rule

```php
use AsimCreative\Otp\Rules\ValidOtp;

$request->validate([
    'email' => ['required', 'email'],
    'code' => ['required', 'string', new ValidOtp($request->input('email'), 'login')],
]);
```

The rule **consumes** a correct code, so do not call `verify()` again afterwards. Messages live in `otp::validation.invalid|expired|locked` and can be published and translated.

### Events

| Event | Properties |
| --- | --- |
| `Events\OtpGenerated` | `identifier`, `purpose`, `expiresAt` |
| `Events\OtpVerified` | `identifier`, `purpose` |
| `Events\OtpFailed` | `identifier`, `purpose`, `reason` (`VerificationStatus`), `attemptsRemaining`, `causedLockout()` |

The plain code is deliberately **not** in `OtpGenerated`: queued listeners are serialized into your jobs table and failed jobs table. Send the code from the value returned by `generate()`.

```php
Event::listen(OtpFailed::class, function (OtpFailed $event) {
    if ($event->causedLockout()) {
        Log::warning('OTP lockout', ['identifier' => $event->identifier, 'purpose' => $event->purpose]);
    }
});
```

### Mail notification

`Notifications\OtpNotification` is a ready-to-use example: subject, the code in bold, the expiry and a "never share this code" line. It is not queued on purpose (see Security notes). Copy it into your app to add SMS or WhatsApp channels.

### Other helpers

```php
Otp::invalidate($email, 'login');      // drop the outstanding code
Otp::isLocked($email, 'login');        // bool
Otp::clearRateLimit($email, 'login');  // e.g. after a support agent verified the user
Otp::prune(24);                        // same as php artisan otp:prune --hours=24
```

Schedule the cleanup:

```php
// routes/console.php
Schedule::command('otp:prune')->daily();
```

## API

| Class | Purpose |
| --- | --- |
| `OtpService` (facade `Otp`) | `generate()`, `verify()`, `check()`, `invalidate()`, `isLocked()`, `clearRateLimit()`, `prune()` |
| `GeneratedOtp` | `code`, `identifier`, `purpose`, `expiresAt`, `expiresInMinutes()`; masked in `dump()`/`print_r()` |
| `VerificationResult` | `status`, `attemptsRemaining`, `retryAfterSeconds`, `successful()` |
| `VerificationStatus` | `Verified`, `Invalid`, `Expired`, `NotFound`, `Locked` |
| `CodeGenerator` | `generate(length, CodeType)`, `normalize(input)` |
| `OtpHasher` | `hash()`, `check()` (HMAC-SHA256, `hash_equals`) |
| `Rules\ValidOtp` | validation rule; `result()` returns the last `VerificationResult` |
| `Exceptions\OtpThrottledException`, `OtpLockedException` | `identifier`, `purpose`, `retryAfterSeconds` |

## Security notes

- **Why HMAC and not `hash('sha256')`**: a 6 digit code has one million values, so an unkeyed hash from a leaked database is reversed instantly. The HMAC key lives in your environment, not the database. The identifier and purpose are part of the signed message, so a hash copied to another row or purpose does not verify.
- **Why not bcrypt**: the key already stops offline guessing, codes live for minutes and online guessing is capped by `max_attempts`. HMAC keeps verification fast and constant-time.
- With the defaults an attacker who stays under the lockout gets 4 wrong guesses per code, 3 codes per 10 minutes and 10 codes per 24 hours: about 40 guesses a day against one million possible 6-digit codes. Without the daily cap the 10-minute windows would add up to more than 1,700 guesses a day. Tighten `max_attempts` or the daily cap, or lengthen codes, for high-value flows.
- Lockouts are per identifier and purpose. A lockout can be triggered by someone who only knows the victim's e-mail address; keep `lockout_minutes` modest and consider additional per-IP throttling on your routes (`throttle` middleware). Keep another way to sign in available so a locked-out user is not stuck.
- All limits in this package count per identifier. An attacker who tries one guess against each of many accounts never reaches them, so also throttle the verify route per IP and watch the overall failure rate.
- SQLite ignores `FOR UPDATE`. The attempt counter is still incremented atomically there, but for concurrent production traffic use MySQL, MariaDB or PostgreSQL. The test suite runs on SQLite.
- Do not queue the notification unless your queue storage is encrypted or short-lived: queued jobs store the code in plain text. Never log the code.
- `GeneratedOtp::__debugInfo()` masks the code in `dump()`/`dd()`, and code parameters are marked `#[\SensitiveParameter]` so they are redacted from stack traces.
- Rotating `OTP_HASH_KEY` (or `APP_KEY` when it is used) invalidates all outstanding codes, which is usually what you want after a key leak.
- Responses should not reveal whether an identifier exists. Show the same "if the address exists we sent a code" message either way.

## FAQ

### Is Laravel OTP free?

Yes. It is open source under the MIT License and installs from Packagist with `composer require asimcreative/laravel-otp`, followed by `php artisan migrate`.

### Which Laravel and PHP versions are supported?

Laravel 12 and 13 on PHP 8.2 or newer, with `APP_KEY` (or `OTP_HASH_KEY`) set. CI runs the tests on PHP 8.2, 8.3 and 8.4 with Laravel 12, on PHP 8.3 and 8.4 with Laravel 13, and once with the lowest allowed dependency versions.

### Are OTP codes stored in plain text?

No. Codes are stored as an HMAC-SHA256 keyed with your app key (or `OTP_HASH_KEY`), compared with `hash_equals()`, and consumed atomically after one successful verification.

### Can I send the code by SMS or WhatsApp?

The package generates and verifies codes and ships an example mail notification. Copy that notification into your app and add an SMS or WhatsApp channel; the package does not send messages itself.

### Is this for authenticator apps (TOTP)?

No. It creates random codes that you deliver to the user (by e-mail, SMS or another channel) and verify once. It does not implement time-based codes for authenticator apps.

### How many guesses does an attacker get?

With the defaults, 4 wrong guesses per code before the 5th locks the identifier, at most 3 codes per 10 minutes and at most 10 codes per 24 hours for one identifier and purpose: about 40 guesses a day against one million possible 6-digit codes. Tighten `max_attempts` or `rate_limit.max_codes_per_day`, or use longer codes, for high-value flows. These limits count per identifier, so also throttle your routes per IP.

## Testing

```bash
composer install
composer test
```

Tests cover generation, hashing, expiry with `Carbon::setTestNow()`, wrong attempts and lockout, reuse, purpose mismatch, rate limiting, events, the validation rule, the notification and pruning. The suite runs against Laravel 13 by default; to test the lowest supported versions (Laravel 12):

```bash
composer update --prefer-lowest
composer test
```

## Security

To report a vulnerability, see [SECURITY.md](SECURITY.md).

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

MIT. See [LICENSE](LICENSE).

Built by [Muhammad Asim Saleem](https://www.asimsaleem.dev).
